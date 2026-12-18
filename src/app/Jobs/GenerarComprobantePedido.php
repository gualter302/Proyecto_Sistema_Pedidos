<?php

namespace App\Jobs;

use App\Models\Pedido;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Fase 9 (Background Job): genera el comprobante PDF de un pedido pagado.
 *
 * Armar un PDF tarda (cientos de milisegundos): si se hiciera dentro del request de
 * "Pagar", el cliente esperaría. Por eso se encola en Redis y lo procesa el contenedor
 * "worker" (php artisan queue:work) en segundo plano. Se despacha con afterCommit para
 * que el worker no lea el pedido antes de que el pago quede guardado.
 *
 * El archivo queda en storage/app/private/comprobantes/{tenant}/pedido-{id}.pdf, dentro
 * del volumen nombrado "storage" (sobrevive a recrear el contenedor).
 */
class GenerarComprobantePedido implements ShouldQueue
{
    use Queueable;

    /** Reintentos si algo falla (por ejemplo, la base no responde por un instante). */
    public int $tries = 3;

    public function __construct(public Pedido $pedido) {}

    public static function ruta(Pedido $pedido): string
    {
        return "comprobantes/{$pedido->tenant_id}/pedido-{$pedido->id}.pdf";
    }

    public function handle(): void
    {
        $pedido = $this->pedido->load(['tenant', 'cliente', 'detalles', 'pagos']);

        // Solo se incrustan las letras usadas de la fuente: el PDF pasa de ~850 KB a pocos KB.
        $pdf = Pdf::setOption(['isFontSubsettingEnabled' => true])
            ->loadView('pdf.comprobante', ['pedido' => $pedido]);
        Storage::disk('local')->put(self::ruta($pedido), $pdf->output());

        Log::info("Comprobante PDF generado para el pedido {$pedido->numero()}", [
            'tenant' => $pedido->tenant->slug,
            'archivo' => self::ruta($pedido),
        ]);
    }
}
