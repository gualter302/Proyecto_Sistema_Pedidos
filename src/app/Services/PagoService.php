<?php

namespace App\Services;

use App\Enums\MetodoPago;
use App\Enums\TipoPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Registro de cobros y devoluciones (RF-30, RF-33). Pasarela SIMULADA: todo se aprueba.
 *
 * No cambia el estado del pedido: eso es trabajo de FlujoPedidoService, que llama a
 * este servicio dentro de su transacción (pagar -> registrarPago; cancelar/rechazar -> reembolsar).
 */
class PagoService
{
    public function registrarPago(Pedido $pedido, MetodoPago $metodo, ?User $usuario): Pago
    {
        return $this->crear($pedido, TipoPago::Pago, $metodo, (float) $pedido->total, $usuario);
    }

    /**
     * Devuelve el 100 % de lo pagado y aún no reembolsado (RN-07, RN-08).
     * Si el pedido nunca se pagó (o ya se devolvió todo), no hace nada y devuelve null.
     */
    public function reembolsar(Pedido $pedido, ?User $usuario): ?Pago
    {
        $saldo = $pedido->saldoPagado();

        if ($saldo <= 0) {
            return null;
        }

        // Se devuelve por el mismo medio del último pago (el cast ya entrega un MetodoPago).
        $metodo = $pedido->pagos()->where('tipo', TipoPago::Pago)->latest('id')->first()->metodo;

        return $this->crear($pedido, TipoPago::Reembolso, $metodo, $saldo, $usuario);
    }

    private function crear(Pedido $pedido, TipoPago $tipo, MetodoPago $metodo, float $monto, ?User $usuario): Pago
    {
        return $pedido->pagos()->create([
            // tenant_id explícito: el comando de expiración (Fase 5.2) corre sin subdominio.
            'tenant_id' => $pedido->tenant_id,
            'user_id' => $usuario?->id,
            'tipo' => $tipo,
            'metodo' => $metodo,
            'monto' => $monto,
            'referencia' => 'SIM-'.strtoupper(Str::random(12)), // en una pasarela real la da el proveedor
            'estado' => 'aprobado',
        ]);
    }
}
