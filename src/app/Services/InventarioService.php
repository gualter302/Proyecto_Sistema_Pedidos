<?php

namespace App\Services;

use App\Enums\TipoMovimiento;
use App\Exceptions\StockInsuficienteException;
use App\Models\Ingrediente;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único lugar donde cambia el stock de los ingredientes.
 *
 * Regla: el stock NUNCA se edita directamente en un formulario. Cada cambio pasa
 * por aquí y deja un MovimientoInventario (auditoría: quién, cuándo, cuánto, por qué).
 *
 * Fase 3: reservar() aparta el stock de un pedido nuevo (RN-05).
 * Fase 4: consumir() al entrar en preparación; liberar() al rechazar (y en la Fase 5 al cancelar o expirar).
 */
class InventarioService
{
    /** Reabastecimiento: llegó mercadería (RF-13). */
    public function registrarEntrada(Ingrediente $ingrediente, float $cantidad, ?User $usuario = null, ?string $nota = null): MovimientoInventario
    {
        if ($cantidad <= 0) {
            throw new InvalidArgumentException('La cantidad de una entrada debe ser mayor que cero.');
        }

        return $this->mover($ingrediente, TipoMovimiento::Entrada, $cantidad, $usuario, $nota);
    }

    /**
     * Ajuste por conteo físico: el admin cuenta lo que hay en bodega y el sistema
     * registra la diferencia (positiva o negativa). Ej: decía 500 g, hay 470 g -> ajuste -30.
     */
    public function ajustarA(Ingrediente $ingrediente, float $stockContado, ?User $usuario, string $nota): ?MovimientoInventario
    {
        if ($stockContado < 0) {
            throw new InvalidArgumentException('El stock contado no puede ser negativo.');
        }

        $diferencia = round($stockContado - (float) $ingrediente->stock_actual, 2);

        if ($diferencia == 0.0) {
            return null; // nada que ajustar
        }

        return $this->mover($ingrediente, TipoMovimiento::Ajuste, $diferencia, $usuario, $nota);
    }

    /**
     * Reserva el stock que necesita un pedido nuevo (RF-20, RN-05).
     *
     * Reservar NO descuenta: sube stock_reservado. El stock disponible para otros
     * pedidos (stock_actual - stock_reservado) baja, pero la mercadería sigue en bodega
     * hasta que la cocina empiece a prepararlo (consumir, Fase 4) o el pedido se cancele (liberar, Fase 5).
     *
     * Todo o nada: si a UN ingrediente no le alcanza, no se reserva ninguno.
     *
     * @param  array<int, float>  $necesidades  [ingrediente_id => cantidad total que necesita el pedido]
     *
     * @throws StockInsuficienteException
     */
    public function reservar(array $necesidades, Pedido $pedido, ?User $usuario = null): void
    {
        DB::transaction(function () use ($necesidades, $pedido, $usuario) {
            // Bloqueamos las filas SIEMPRE en el mismo orden (por id). Si dos pedidos
            // piden los mismos ingredientes, ambos esperan en la misma fila y no se
            // bloquean mutuamente (deadlock). Mientras tengamos el lock, nadie más
            // puede reservar ese stock: así dos pedidos no se llevan la última porción (RNF-05).
            $filas = Ingrediente::whereKey(array_keys($necesidades))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $faltantes = collect($necesidades)
                ->filter(fn ($cantidad, $id) => ! $filas->has($id) || round($filas[$id]->stockDisponible(), 2) < round($cantidad, 2))
                ->keys()->all();

            if ($faltantes) {
                throw new StockInsuficienteException($faltantes);
            }

            foreach ($necesidades as $id => $cantidad) {
                $fila = $filas[$id];
                $fila->update(['stock_reservado' => round((float) $fila->stock_reservado + $cantidad, 2)]);

                $fila->movimientos()->create([
                    'tenant_id' => $fila->tenant_id,
                    'user_id' => $usuario?->id,
                    'pedido_id' => $pedido->id,
                    'tipo' => TipoMovimiento::Reserva,
                    'cantidad' => $cantidad,
                    'nota' => "Pedido {$pedido->numero()}",
                ]);
            }
        });
    }

    /**
     * El pedido entra en preparación: lo reservado se DESCUENTA de verdad (RF-29).
     * stock_actual baja y stock_reservado baja en la misma cantidad.
     */
    public function consumir(Pedido $pedido, ?User $usuario = null): void
    {
        $this->cerrarReserva($pedido, TipoMovimiento::Consumo, $usuario);
    }

    /**
     * El pedido se cancela, se rechaza o expira: lo reservado vuelve a estar disponible (RF-34).
     * Solo baja stock_reservado; la mercadería nunca salió de la bodega.
     */
    public function liberar(Pedido $pedido, ?User $usuario = null): void
    {
        $this->cerrarReserva($pedido, TipoMovimiento::Liberacion, $usuario);
    }

    /**
     * Consume o libera lo que el pedido TIENE reservado.
     *
     * La cantidad sale de los movimientos del propio pedido (reservas - consumos - liberaciones),
     * NO de la receta actual: si el admin cambió la receta después de crear el pedido, igual
     * se devuelve exactamente lo que se reservó. Además es idempotente: llamarlo dos veces
     * no descuenta dos veces, porque la segunda vez ya no queda nada pendiente.
     */
    private function cerrarReserva(Pedido $pedido, TipoMovimiento $tipo, ?User $usuario): void
    {
        DB::transaction(function () use ($pedido, $tipo, $usuario) {
            $pendiente = $pedido->movimientos()
                ->get()
                ->groupBy('ingrediente_id')
                ->map(fn ($movs) => round(
                    $movs->where('tipo', TipoMovimiento::Reserva)->sum('cantidad')
                    - $movs->whereIn('tipo', [TipoMovimiento::Consumo, TipoMovimiento::Liberacion])->sum('cantidad'), 2
                ))
                ->filter(fn ($cantidad) => $cantidad > 0);

            if ($pendiente->isEmpty()) {
                return;
            }

            $filas = Ingrediente::whereKey($pendiente->keys())->orderBy('id')->lockForUpdate()->get();

            foreach ($filas as $fila) {
                $cantidad = $pendiente[$fila->id];

                $cambios = ['stock_reservado' => max(0, round((float) $fila->stock_reservado - $cantidad, 2))];
                if ($tipo === TipoMovimiento::Consumo) {
                    $cambios['stock_actual'] = round((float) $fila->stock_actual - $cantidad, 2);
                }
                $fila->update($cambios);

                $fila->movimientos()->create([
                    'tenant_id' => $fila->tenant_id,
                    'user_id' => $usuario?->id,
                    'pedido_id' => $pedido->id,
                    'tipo' => $tipo,
                    'cantidad' => $cantidad,
                    'nota' => "Pedido {$pedido->numero()}",
                ]);
            }
        });
    }

    /**
     * Aplica el movimiento de forma segura.
     *
     * - DB::transaction: el cambio de stock y el registro del movimiento van juntos.
     * - lockForUpdate(): bloquea la fila del ingrediente hasta terminar la transacción.
     *   Si dos personas registran una entrada al mismo tiempo, la segunda espera a que
     *   termine la primera y lee el stock ya actualizado (no se pierde ninguna suma).
     */
    private function mover(Ingrediente $ingrediente, TipoMovimiento $tipo, float $cantidad, ?User $usuario, ?string $nota): MovimientoInventario
    {
        return DB::transaction(function () use ($ingrediente, $tipo, $cantidad, $usuario, $nota) {
            $fila = Ingrediente::whereKey($ingrediente->id)->lockForUpdate()->firstOrFail();

            $nuevo = round((float) $fila->stock_actual + $cantidad, 2);

            // No puede quedar menos de lo que ya está comprometido en pedidos.
            if ($nuevo < (float) $fila->stock_reservado) {
                throw new InvalidArgumentException(
                    "El stock no puede quedar por debajo de lo reservado en pedidos ({$fila->stock_reservado})."
                );
            }

            $fila->update(['stock_actual' => $nuevo]);

            $movimiento = $fila->movimientos()->create([
                'tenant_id' => $fila->tenant_id,
                'user_id' => $usuario?->id,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'nota' => $nota,
            ]);

            // El objeto que recibimos queda con el valor nuevo (para quien lo siga usando).
            $ingrediente->setRawAttributes($fila->getAttributes(), true);

            return $movimiento;
        });
    }
}
