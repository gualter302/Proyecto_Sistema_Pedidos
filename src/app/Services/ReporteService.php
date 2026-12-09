<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Models\DetallePedido;
use App\Models\HistorialEstado;
use App\Models\Pedido;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes del administrador (Fase 7, RF-42, RF-43, RF-44).
 *
 * Todas las consultas pasan por los modelos con BelongsToTenant, así que cada
 * restaurante solo ve SUS números (el global scope agrega "WHERE tenant_id = ...").
 * Los usa la vista del admin y la API, por eso viven en un servicio.
 *
 * El rango se toma por la fecha de creación del pedido, de $desde (00:00) a $hasta (23:59:59).
 */
class ReporteService
{
    /**
     * Un pedido cuenta como VENTA si se pagó y no se devolvió el dinero.
     * Cancelados, rechazados (con reembolso) y expirados (nunca pagados) no suman.
     */
    public const ESTADOS_VENDIDOS = [
        EstadoPedido::Pagado,
        EstadoPedido::EnPreparacion,
        EstadoPedido::Listo,
        EstadoPedido::EnCamino,
        EstadoPedido::Entregado,
    ];

    /** Etapas del pedido para RF-44: [etiqueta, estado de inicio, estado de fin]. */
    public const ETAPAS = [
        'pago' => ['Pago del cliente', EstadoPedido::PendientePago, EstadoPedido::Pagado],
        'espera_cocina' => ['Espera hasta que cocina acepta', EstadoPedido::Pagado, EstadoPedido::EnPreparacion],
        'preparacion' => ['Preparación', EstadoPedido::EnPreparacion, EstadoPedido::Listo],
        'espera_repartidor' => ['Espera del repartidor', EstadoPedido::Listo, EstadoPedido::EnCamino],
        'reparto' => ['Reparto', EstadoPedido::EnCamino, EstadoPedido::Entregado],
        'total' => ['Total (de pagado a entregado)', EstadoPedido::Pagado, EstadoPedido::Entregado],
    ];

    /**
     * RF-42: ventas del rango. Resumen + desglose por día y por tipo de entrega.
     *
     * @return array{pedidos: int, total: string, ticket_promedio: string, no_concretados: array<string, int>, por_dia: Collection, por_tipo: Collection}
     */
    public function ventas(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $vendidos = fn () => $this->enRango(Pedido::query(), $desde, $hasta)->whereIn('estado', self::ESTADOS_VENDIDOS);

        $pedidos = $vendidos()->count();
        $total = (float) $vendidos()->sum('total');

        // DATE(...) funciona igual en PostgreSQL y en SQLite (tests).
        $porDia = $vendidos()
            ->selectRaw('DATE(created_at) as fecha, COUNT(*) as pedidos, SUM(total) as total')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('fecha')
            ->get()
            ->map(fn ($fila) => [
                'fecha' => (string) $fila->fecha,
                'pedidos' => (int) $fila->pedidos,
                'total' => $this->dinero($fila->total),
            ]);

        $porTipo = $vendidos()
            ->selectRaw('tipo_entrega, COUNT(*) as pedidos, SUM(total) as total')
            ->groupBy('tipo_entrega')
            ->get()
            ->map(fn ($fila) => [
                'tipo_entrega' => $fila->tipo_entrega->value,
                'pedidos' => (int) $fila->pedidos,
                'total' => $this->dinero($fila->total),
            ])
            ->values();

        // Pedidos que NO se concretaron, para ver cuánto se pierde.
        $noConcretados = $this->enRango(Pedido::query(), $desde, $hasta)
            ->whereIn('estado', [EstadoPedido::Cancelado, EstadoPedido::Rechazado, EstadoPedido::Expirado])
            ->selectRaw('estado, COUNT(*) as cantidad')
            ->groupBy('estado')
            ->pluck('cantidad', 'estado')
            ->map(fn ($c) => (int) $c);

        return [
            'pedidos' => $pedidos,
            'total' => $this->dinero($total),
            'ticket_promedio' => $this->dinero($pedidos > 0 ? $total / $pedidos : 0),
            'no_concretados' => [
                EstadoPedido::Cancelado->value => $noConcretados[EstadoPedido::Cancelado->value] ?? 0,
                EstadoPedido::Rechazado->value => $noConcretados[EstadoPedido::Rechazado->value] ?? 0,
                EstadoPedido::Expirado->value => $noConcretados[EstadoPedido::Expirado->value] ?? 0,
            ],
            'por_dia' => $porDia,
            'por_tipo' => $porTipo,
        ];
    }

    /**
     * RF-43: productos más vendidos (unidades e ingresos) en pedidos vendidos del rango.
     * Se agrupa por producto_id y se muestra el nombre guardado en el detalle (copia
     * histórica: si luego renombran el producto, el reporte no cambia).
     *
     * @return Collection<int, array{producto_id: int, nombre: string, unidades: int, ingresos: string}>
     */
    public function masVendidos(CarbonInterface $desde, CarbonInterface $hasta, int $limite = 10): Collection
    {
        return DetallePedido::query()
            ->join('pedidos', 'pedidos.id', '=', 'detalle_pedido.pedido_id')
            ->whereIn('pedidos.estado', self::ESTADOS_VENDIDOS)
            ->whereBetween('pedidos.created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->selectRaw('detalle_pedido.producto_id, MAX(detalle_pedido.nombre_producto) as nombre, SUM(detalle_pedido.cantidad) as unidades, SUM(detalle_pedido.subtotal) as ingresos')
            ->groupBy('detalle_pedido.producto_id')
            ->orderByDesc('unidades')
            ->orderByDesc('ingresos')
            ->limit($limite)
            ->get()
            ->map(fn ($fila) => [
                'producto_id' => (int) $fila->producto_id,
                'nombre' => (string) $fila->nombre,
                'unidades' => (int) $fila->unidades,
                'ingresos' => $this->dinero($fila->ingresos),
            ]);
    }

    /**
     * RF-44: minutos promedio de cada etapa, a partir del historial de estados
     * (cada fila guarda cuándo el pedido llegó a un estado). Se miden los pedidos
     * ENTREGADOS del rango, que son los que recorrieron todo el camino.
     *
     * El cálculo se hace en PHP para no depender de funciones de fecha propias de
     * cada base de datos (PostgreSQL en desarrollo, SQLite en los tests).
     *
     * @return array<string, array{etapa: string, minutos: ?float, pedidos: int}>
     */
    public function tiemposPromedio(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $ids = $this->enRango(Pedido::query(), $desde, $hasta)
            ->where('estado', EstadoPedido::Entregado)
            ->pluck('id');

        // pedido_id => [estado => fecha en que llegó a ese estado]
        $llegadas = HistorialEstado::query()
            ->whereIn('pedido_id', $ids)
            ->orderBy('id')
            ->get(['pedido_id', 'estado_nuevo', 'created_at'])
            ->groupBy('pedido_id')
            ->map(fn (Collection $filas) => $filas->mapWithKeys(fn ($h) => [$h->estado_nuevo->value => $h->created_at]));

        $resultado = [];
        foreach (self::ETAPAS as $clave => [$etiqueta, $inicio, $fin]) {
            // Solo los pedidos que pasaron por ambos estados (ej: el retiro en el local no tiene reparto).
            $duraciones = $llegadas
                ->filter(fn ($l) => isset($l[$inicio->value], $l[$fin->value]))
                ->map(fn ($l) => $l[$inicio->value]->diffInSeconds($l[$fin->value]) / 60);

            $resultado[$clave] = [
                'etapa' => $etiqueta,
                'minutos' => $duraciones->isEmpty() ? null : round($duraciones->avg(), 1),
                'pedidos' => $duraciones->count(),
            ];
        }

        return $resultado;
    }

    private function enRango($query, CarbonInterface $desde, CarbonInterface $hasta)
    {
        return $query->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()]);
    }

    /** Las sumas llegan como string (PostgreSQL) o float (SQLite): se normalizan a "12.50". */
    private function dinero(mixed $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }
}
