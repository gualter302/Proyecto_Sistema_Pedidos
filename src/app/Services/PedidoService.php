<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use App\Exceptions\PedidoException;
use App\Exceptions\StockInsuficienteException;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de los pedidos. Fase 3: crear un pedido (RF-16 a RF-20).
 *
 * El controlador solo valida el FORMATO de los datos (Form Request) y llama aquí.
 * Las reglas del negocio (horario, mínimo, stock, precios) viven en este servicio,
 * así se pueden reutilizar desde la web, la API (Fase 7) o un test.
 */
class PedidoService
{
    /** RN-06: minutos que tiene el cliente para pagar antes de que el pedido expire (Fase 5). */
    public const MINUTOS_PARA_PAGAR = 15;

    public function __construct(
        private TenantManager $tenancy,
        private InventarioService $inventario,
    ) {}

    /**
     * Crea un pedido en estado PENDIENTE_PAGO y reserva su stock.
     *
     * @param  list<array{producto_id:int, cantidad:int, notas?:?string}>  $lineas
     *
     * @throws PedidoException si alguna regla de negocio no se cumple (nada queda guardado)
     */
    public function crear(User $cliente, array $lineas, TipoEntrega $tipoEntrega, ?string $direccion = null, ?string $notas = null): Pedido
    {
        $tenant = $this->tenancy->tenant();

        if (! $tenant || (int) $cliente->tenant_id !== (int) $tenant->id) {
            throw new PedidoException('El cliente no pertenece a este restaurante.');
        }

        // RN-02: solo dentro del horario de atención.
        if (! $tenant->estaAbierto()) {
            throw new PedidoException(sprintf(
                'El restaurante está cerrado. Atiende de %s a %s.',
                substr($tenant->hora_apertura, 0, 5), substr($tenant->hora_cierre, 0, 5),
            ));
        }

        if ($lineas === []) {
            throw new PedidoException('El pedido no tiene productos.');
        }

        if ($tipoEntrega === TipoEntrega::Delivery && blank($direccion)) {
            throw new PedidoException('Para delivery hace falta la dirección de entrega.');
        }

        $productos = $this->productosPedidos($lineas);

        // RF-18: montos. Se calculan en CENTAVOS (enteros) para no arrastrar errores de
        // redondeo de los float (0.1 + 0.2 = 0.30000000000000004).
        $subtotalCentavos = collect($lineas)->sum(
            fn ($linea) => $this->centavos($productos[$linea['producto_id']]->precio) * $linea['cantidad']
        );

        // RN-03: el delivery paga envío y debe llegar al monto mínimo; el retiro no.
        $envioCentavos = 0;
        if ($tipoEntrega === TipoEntrega::Delivery) {
            if ($subtotalCentavos < $this->centavos($tenant->monto_minimo)) {
                throw new PedidoException("El pedido mínimo para delivery es \${$tenant->monto_minimo}.");
            }
            $envioCentavos = $this->centavos($tenant->costo_envio);
        }

        $necesidades = $this->ingredientesNecesarios($lineas, $productos);

        // RNF-04: todo en una transacción. Si la reserva falla, el pedido y sus
        // detalles se deshacen: no queda un pedido "a medias".
        return DB::transaction(function () use ($cliente, $lineas, $productos, $tipoEntrega, $direccion, $notas, $subtotalCentavos, $envioCentavos, $necesidades) {
            $pedido = Pedido::create([
                'cliente_id' => $cliente->id,
                'tipo_entrega' => $tipoEntrega,
                'estado' => EstadoPedido::PendientePago,
                'direccion' => $tipoEntrega === TipoEntrega::Delivery ? $direccion : null,
                'notas' => $notas,
                'subtotal' => $subtotalCentavos / 100,
                'costo_envio' => $envioCentavos / 100,
                'total' => ($subtotalCentavos + $envioCentavos) / 100,
                'expira_en' => now()->addMinutes(self::MINUTOS_PARA_PAGAR),
            ]);

            // Primera entrada del historial: el pedido nace (estado_anterior = null).
            $pedido->historial()->create([
                'user_id' => $cliente->id,
                'estado_nuevo' => EstadoPedido::PendientePago,
            ]);

            foreach ($lineas as $linea) {
                $producto = $productos[$linea['producto_id']];

                $pedido->detalles()->create([
                    'producto_id' => $producto->id,
                    'nombre_producto' => $producto->nombre,   // RN-10: copia
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $producto->precio,   // RN-10: copia
                    'subtotal' => $this->centavos($producto->precio) * $linea['cantidad'] / 100,
                    'notas' => $linea['notas'] ?? null,
                ]);
            }

            try {
                $this->inventario->reservar($necesidades, $pedido, $cliente);
            } catch (StockInsuficienteException $e) {
                // RN-04: decir QUÉ productos no se pueden preparar, no qué ingrediente falta.
                $afectados = $productos
                    ->filter(fn (Producto $p) => $p->ingredientes->pluck('id')->intersect($e->ingredienteIds)->isNotEmpty())
                    ->pluck('nombre')->join(', ');

                throw new PedidoException("No hay stock suficiente para: {$afectados}.");
            }

            return $pedido->load('detalles');
        });
    }

    /**
     * Los productos del pedido, del restaurante actual (global scope), disponibles y de
     * una categoría activa: lo mismo que el cliente ve en el menú.
     *
     * @return Collection<int, Producto> indexados por id
     */
    private function productosPedidos(array $lineas): Collection
    {
        $ids = collect($lineas)->pluck('producto_id')->unique()->values();

        $productos = Producto::disponibles()
            ->whereHas('categoria', fn ($q) => $q->activas())
            ->with('ingredientes')
            ->findMany($ids)
            ->keyBy('id');

        if ($productos->count() !== $ids->count()) {
            throw new PedidoException('Uno de los productos ya no está disponible. Revisa tu pedido.');
        }

        foreach ($lineas as $linea) {
            if ($linea['cantidad'] < 1) {
                throw new PedidoException('La cantidad de cada producto debe ser al menos 1.');
            }
        }

        return $productos;
    }

    /**
     * Suma lo que la receta de cada producto pide, multiplicado por la cantidad.
     * Ej: 2 Margaritas (200 g de queso c/u) + 1 Pepperoni (180 g) = 580 g de queso.
     * Los productos sin receta no reservan nada.
     *
     * @return array<int, float> [ingrediente_id => cantidad]
     */
    private function ingredientesNecesarios(array $lineas, Collection $productos): array
    {
        $necesidades = [];

        foreach ($lineas as $linea) {
            foreach ($productos[$linea['producto_id']]->ingredientes as $ingrediente) {
                $necesidades[$ingrediente->id] = round(
                    ($necesidades[$ingrediente->id] ?? 0) + (float) $ingrediente->pivot->cantidad * $linea['cantidad'], 2
                );
            }
        }

        ksort($necesidades);

        return $necesidades;
    }

    /** "8.50" -> 850 */
    private function centavos(string|float $monto): int
    {
        return (int) round((float) $monto * 100);
    }
}
