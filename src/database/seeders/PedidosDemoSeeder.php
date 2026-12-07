<?php

namespace Database\Seeders;

use App\Enums\EstadoPedido;
use App\Enums\Rol;
use App\Enums\TipoEntrega;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FlujoPedidoService;
use App\Services\PedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Pedidos de prueba en distintos estados, para ver el tablero del personal (Fase 4).
 *
 * Usa los MISMOS servicios que la aplicación (PedidoService y FlujoPedidoService):
 * así los pedidos reservan/consumen stock y tienen historial como si fueran reales.
 * Como el pago llega en la Fase 5, el "pagado" se simula con una transición del sistema.
 *
 * Solo crea pedidos en restaurantes que todavía no tienen ninguno (idempotente).
 */
class PedidosDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenancy = app(TenantManager::class);
        $pedidos = app(PedidoService::class);
        $flujo = app(FlujoPedidoService::class);

        foreach (Tenant::where('activo', true)->get() as $tenant) {
            $tenancy->setTenant($tenant);

            $cliente = User::where('rol', Rol::Cliente)->first();
            $cocina = User::where('rol', Rol::Cocina)->first();
            $productos = Producto::disponibles()->orderBy('id')->take(2)->get();

            if (Pedido::exists() || ! $cliente || ! $cocina || $productos->count() < 2) {
                continue;
            }

            // PedidoService exige que el restaurante esté abierto: "viajamos" a una hora de atención.
            Carbon::setTestNow(); // partir del reloj real (no del restaurante anterior)
            $momento = today()->setTimeFromTimeString($tenant->hora_apertura)->addHour();
            Carbon::setTestNow($momento->isFuture() ? $momento->subDay() : $momento);

            $lineas = fn (int $cantidad) => [
                ['producto_id' => $productos[0]->id, 'cantidad' => $cantidad],
                ['producto_id' => $productos[1]->id, 'cantidad' => 1],
            ];

            // [tipo de entrega, hasta qué estado llevarlo]
            $escenarios = [
                [TipoEntrega::Retiro, EstadoPedido::PendientePago],
                [TipoEntrega::Delivery, EstadoPedido::Pagado],
                [TipoEntrega::Retiro, EstadoPedido::Pagado],
                [TipoEntrega::Delivery, EstadoPedido::EnPreparacion],
                [TipoEntrega::Delivery, EstadoPedido::Listo],
            ];

            foreach ($escenarios as $i => [$tipo, $hasta]) {
                Carbon::setTestNow(now()->addMinutes(3)); // llegan con unos minutos de diferencia
                $pedido = $pedidos->crear($cliente, $lineas(2), $tipo, 'Av. de prueba '.($i + 1), $i === 1 ? 'Sin cubiertos' : null);

                if ($hasta === EstadoPedido::PendientePago) {
                    continue;
                }
                $flujo->cambiarEstado($pedido, EstadoPedido::Pagado, null, 'Pago simulado (datos de prueba)');

                if (in_array($hasta, [EstadoPedido::EnPreparacion, EstadoPedido::Listo], true)) {
                    $flujo->aceptar($pedido, $cocina);
                }
                if ($hasta === EstadoPedido::Listo) {
                    $flujo->marcarListo($pedido, $cocina);
                }
            }
        }

        Carbon::setTestNow();
        $tenancy->setTenant(null);
    }
}
