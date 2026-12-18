<?php

namespace Database\Seeders;

use App\Enums\MetodoPago;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Models\Ingrediente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\InventarioService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pedidos de prueba para que la demo tenga datos en TODAS las pantallas.
 *
 * 1. HISTORIAL de la última semana: pedidos entregados con tiempos realistas en cada
 *    etapa (para los reportes de ventas y de tiempos), más un rechazado, un cancelado
 *    con reembolso y un expirado.
 * 2. PEDIDOS ACTIVOS: uno en cada estado del flujo (pendiente de pago, pagados,
 *    en preparación, listo y en camino) para el tablero de cocina y del repartidor.
 *
 * Usa los MISMOS servicios que la aplicación (PedidoService, FlujoPedidoService,
 * InventarioService): los pedidos reservan y consumen stock, tienen historial, pagos
 * y notificaciones como si fueran reales. Las fechas se fijan con Carbon::setTestNow(),
 * así created_at de cada pedido, pago e historial queda en el momento simulado.
 *
 * Solo crea pedidos en restaurantes que todavía no tienen ninguno (idempotente).
 */
class PedidosDemoSeeder extends Seeder
{
    private PedidoService $pedidos;

    private FlujoPedidoService $flujo;

    private User $cliente;

    private User $cocina;

    private User $repartidor;

    /** Productos con stock de sobra para los pedidos de prueba. */
    private Collection $productos;

    /**
     * La fecha REAL de hoy, tomada antes de simular nada. Ojo: today() depende del reloj
     * simulado, así que después de un setTestNow() ya no sirve para calcular fechas.
     * Inmutable: subDays() devuelve una fecha nueva y no modifica esta.
     */
    private CarbonImmutable $hoy;

    public function run(): void
    {
        Carbon::setTestNow();
        $this->hoy = CarbonImmutable::today();

        $tenancy = app(TenantManager::class);
        $this->pedidos = app(PedidoService::class);
        $this->flujo = app(FlujoPedidoService::class);

        foreach (Tenant::where('activo', true)->get() as $tenant) {
            $tenancy->setTenant($tenant);

            $cliente = User::where('rol', Rol::Cliente)->first();
            $cocina = User::where('rol', Rol::Cocina)->first();
            $repartidor = User::where('rol', Rol::Repartidor)->first();

            if (Pedido::exists() || ! $cliente || ! $cocina || ! $repartidor) {
                continue;
            }

            [$this->cliente, $this->cocina, $this->repartidor] = [$cliente, $cocina, $repartidor];
            mt_srand($tenant->id);   // mismos "aleatorios" en cada ejecución: datos reproducibles

            $this->compraSemanal();
            $this->productos = Producto::disponibles()->with('ingredientes')->orderBy('id')->get()
                ->filter(fn (Producto $p) => ($p->porcionesDisponibles() ?? 999) >= 20)
                ->values();

            if ($this->productos->count() < 2) {
                continue;
            }

            $this->historial($tenant);

            // El historial ya pasó: el cliente "ya vio" esos avisos. Quedan sin leer solo los nuevos.
            $this->cliente->unreadNotifications->markAsRead();

            $this->pedidosActivos($tenant);
        }

        Carbon::setTestNow();
        $tenancy->setTenant(null);
    }

    /**
     * Reposición de stock de hace 7 días, para que una semana de ventas no deje el
     * inventario vacío. Los ingredientes que están bajo el mínimo a propósito (para
     * probar la alerta de bajo stock) no se reponen.
     */
    private function compraSemanal(): void
    {
        Carbon::setTestNow($this->hoy->subDays(7)->setTime(9, 0));

        foreach (Ingrediente::all() as $ingrediente) {
            if ($ingrediente->stock_actual > $ingrediente->stock_minimo) {
                app(InventarioService::class)->registrarEntrada($ingrediente, (float) $ingrediente->stock_actual, null, 'Compra semanal (datos de prueba)');
            }
        }
    }

    /** Pedidos de los últimos 6 días (3 por día) que recorren todo el flujo. */
    private function historial(Tenant $tenant): void
    {
        foreach (range(6, 1) as $diasAtras) {
            // Los pedidos empiezan a la hora de apertura, pero nunca antes de las 11:00 (la pizzería
            // atiende las 24 h y no tendría sentido un historial de madrugada).
            $apertura = $this->hoy->subDays($diasAtras)->setTimeFromTimeString(max($tenant->hora_apertura, '11:00'));

            foreach ([60, 150, 300] as $i => $minutosDesdeApertura) {
                $momento = $apertura->copy()->addMinutes($minutosDesdeApertura);
                $tipo = ($diasAtras + $i) % 2 === 0 ? TipoEntrega::Delivery : TipoEntrega::Retiro;

                match (true) {
                    $diasAtras === 5 && $i === 1 => $this->rechazado($momento),
                    $diasAtras === 3 && $i === 2 => $this->canceladoConReembolso($momento),
                    $diasAtras === 2 && $i === 0 => $this->expirado($momento),
                    default => $this->entregado($momento, $tipo),
                };
            }
        }
    }

    /** Uno en cada estado del flujo, recién llegados, para los tableros. */
    private function pedidosActivos(Tenant $tenant): void
    {
        $inicio = $this->momentoParaPedidosActivos($tenant);

        // Más antiguos primero: en camino y listo; al final, el pendiente de pago.
        $enCamino = $this->crear($inicio, TipoEntrega::Delivery);
        $this->pagar($enCamino, 2);
        $this->en($enCamino, 3, fn ($p) => $this->flujo->aceptar($p, $this->cocina));
        $this->en($enCamino, 15, fn ($p) => $this->flujo->marcarListo($p, $this->cocina));
        $this->en($enCamino, 4, fn ($p) => $this->flujo->tomar($p, $this->repartidor));

        $listo = $this->crear($inicio->copy()->addMinutes(6), TipoEntrega::Delivery);
        $this->pagar($listo, 2);
        $this->en($listo, 4, fn ($p) => $this->flujo->aceptar($p, $this->cocina));
        $this->en($listo, 14, fn ($p) => $this->flujo->marcarListo($p, $this->cocina));

        $enPreparacion = $this->crear($inicio->copy()->addMinutes(14), TipoEntrega::Retiro);
        $this->pagar($enPreparacion, 3);
        $this->en($enPreparacion, 5, fn ($p) => $this->flujo->aceptar($p, $this->cocina));

        $pagadoDelivery = $this->crear($inicio->copy()->addMinutes(22), TipoEntrega::Delivery, 'Sin cubiertos, por favor');
        $this->pagar($pagadoDelivery, 3);

        $pagadoRetiro = $this->crear($inicio->copy()->addMinutes(25), TipoEntrega::Retiro);
        $this->pagar($pagadoRetiro, 2, MetodoPago::Transferencia);

        $this->crear($inicio->copy()->addMinutes(28), TipoEntrega::Delivery);   // pendiente de pago
    }

    /**
     * Los pedidos activos se crean en los últimos 30 minutos si el restaurante está
     * abierto ahora. Si está cerrado (o recién abrió), al final de su último día de atención.
     */
    private function momentoParaPedidosActivos(Tenant $tenant): CarbonInterface
    {
        Carbon::setTestNow();
        $inicio = now()->subMinutes(30);

        if ($tenant->estaAbierto($inicio) && $tenant->estaAbierto(now()) && $inicio->isSameDay(now())) {
            return $inicio;
        }

        $cierre = $this->hoy->setTimeFromTimeString($tenant->hora_cierre);
        $cierre = $cierre->isFuture() ? $cierre->subDay() : $cierre;

        return $cierre->subMinutes(40);
    }

    // ===== Escenarios del historial =====

    private function entregado(CarbonInterface $momento, TipoEntrega $tipo): void
    {
        $pedido = $this->crear($momento, $tipo);
        $this->pagar($pedido, mt_rand(1, 6), mt_rand(0, 3) === 0 ? MetodoPago::Transferencia : MetodoPago::Tarjeta);
        $this->en($pedido, mt_rand(2, 10), fn ($p) => $this->flujo->aceptar($p, $this->cocina));
        $this->en($pedido, mt_rand(12, 25), fn ($p) => $this->flujo->marcarListo($p, $this->cocina));

        if ($tipo === TipoEntrega::Delivery) {
            $this->en($pedido, mt_rand(2, 10), fn ($p) => $this->flujo->tomar($p, $this->repartidor));
            $this->en($pedido, mt_rand(15, 30), fn ($p) => $this->flujo->entregar($p, $this->repartidor));
        } else {
            // Retiro en el local: el cliente pasa a buscarlo y la cocina lo entrega.
            $this->en($pedido, mt_rand(5, 15), fn ($p) => $this->flujo->entregar($p, $this->cocina));
        }
    }

    private function rechazado(CarbonInterface $momento): void
    {
        $pedido = $this->crear($momento, TipoEntrega::Delivery);
        $this->pagar($pedido, 3);
        $this->en($pedido, 4, fn ($p) => $this->flujo->rechazar($p, $this->cocina, 'Se nos terminó el gas, disculpe las molestias'));
    }

    private function canceladoConReembolso(CarbonInterface $momento): void
    {
        $pedido = $this->crear($momento, TipoEntrega::Retiro);
        $this->pagar($pedido, 2);
        $this->en($pedido, 3, fn ($p) => $this->flujo->cancelar($p, $this->cliente, 'Me equivoqué de dirección'));
    }

    private function expirado(CarbonInterface $momento): void
    {
        $pedido = $this->crear($momento, TipoEntrega::Retiro);
        $this->en($pedido, PedidoService::MINUTOS_PARA_PAGAR + 1, fn ($p) => $this->flujo->expirar($p));
    }

    // ===== Ayudantes =====

    /** Crea un pedido en ese momento con 1 o 2 productos al azar. */
    private function crear(CarbonInterface $momento, TipoEntrega $tipo, ?string $notas = null): Pedido
    {
        Carbon::setTestNow($momento);

        $lineas = $this->productos->random(mt_rand(1, 2))
            ->map(fn (Producto $p) => ['producto_id' => $p->id, 'cantidad' => mt_rand(1, 2)])
            ->values()->all();

        // El delivery exige un monto mínimo (RN-03): se suben cantidades hasta alcanzarlo.
        if ($tipo === TipoEntrega::Delivery) {
            $precios = $this->productos->pluck('precio', 'id');
            $subtotal = collect($lineas)->sum(fn ($l) => (float) $precios[$l['producto_id']] * $l['cantidad']);
            $faltante = (float) app(TenantManager::class)->tenant()->monto_minimo - $subtotal;

            if ($faltante > 0) {
                // Se suben unidades del producto más caro del pedido (un cliente real no pide 10 gaseosas).
                $i = collect($lineas)->sortByDesc(fn ($l) => (float) $precios[$l['producto_id']])->keys()->first();
                $lineas[$i]['cantidad'] += (int) ceil($faltante / (float) $precios[$lineas[$i]['producto_id']]);
            }
        }

        return $this->pedidos->crear($this->cliente, $lineas, $tipo, $tipo === TipoEntrega::Delivery ? 'Av. de prueba '.mt_rand(1, 99) : null, $notas);
    }

    private function pagar(Pedido $pedido, int $minutosDespues, MetodoPago $metodo = MetodoPago::Tarjeta): void
    {
        $this->en($pedido, $minutosDespues, fn ($p) => $this->flujo->pagar($p, $this->cliente, $metodo));
    }

    /** Avanza el reloj simulado y ejecuta la acción sobre el pedido. */
    private function en(Pedido $pedido, int $minutosDespues, \Closure $accion): void
    {
        Carbon::setTestNow(now()->addMinutes($minutosDespues));
        $accion($pedido);
    }
}
