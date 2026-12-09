<?php

namespace App\Console\Commands;

use App\Enums\EstadoPedido;
use App\Exceptions\PedidoException;
use App\Models\Pedido;
use App\Services\FlujoPedidoService;
use App\Tenancy\TenantManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Expira los pedidos que no se pagaron dentro del plazo y libera su stock (RF-31, RF-34, RN-06).
 *
 * Lo ejecuta el scheduler de Laravel cada minuto (routes/console.php). También se puede
 * correr a mano:  docker compose exec -T app php artisan pedidos:expirar
 *
 * Multitenancy: un comando de consola NO tiene subdominio, así que no hay restaurante
 * "actual". Por eso busca en TODOS los restaurantes (withoutGlobalScopes) y, antes de
 * procesar cada pedido, fija su restaurante en el TenantManager, igual que haría un request.
 */
#[Signature('pedidos:expirar')]
#[Description('Expira los pedidos sin pagar cuyo plazo venció y libera el stock reservado')]
class ExpirarPedidos extends Command
{
    public function handle(FlujoPedidoService $flujo, TenantManager $tenancy): int
    {
        $expirados = 0;

        Pedido::withoutGlobalScopes()
            ->with('tenant')
            ->where('estado', EstadoPedido::PendientePago)
            ->where('expira_en', '<=', now())
            ->chunkById(100, function ($pedidos) use ($flujo, $tenancy, &$expirados) {
                foreach ($pedidos as $pedido) {
                    $tenancy->setTenant($pedido->tenant);

                    try {
                        $flujo->expirar($pedido);
                        $expirados++;
                        $this->line("Expirado {$pedido->numero()} ({$pedido->tenant->slug})");
                    } catch (PedidoException $e) {
                        // Ej: el cliente pagó justo en este segundo. El lock de cambiarEstado()
                        // lo detecta y aquí solo lo saltamos; el pedido queda como pagado.
                        $this->warn("Omitido {$pedido->numero()}: {$e->getMessage()}");
                    }
                }
            });

        $tenancy->setTenant(null);
        $this->info("Pedidos expirados: {$expirados}");

        return self::SUCCESS;
    }
}
