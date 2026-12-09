{{-- Seguimiento del pedido. El polling se apaga solo cuando el pedido llega a un estado final. --}}
<div @if (! $pedido->estado->esFinal()) wire:poll.10s.visible @endif class="bg-white shadow-sm sm:rounded-lg p-6 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-semibold text-gray-800">Seguimiento</h3>
        @if (! $pedido->estado->esFinal())
            <span class="text-xs text-gray-400">Se actualiza solo</span>
        @endif
    </div>

    {{-- Barra de progreso (los estados de cancelación/rechazo/expiración se ven en el historial). --}}
    @if (! in_array($pedido->estado, [\App\Enums\EstadoPedido::Cancelado, \App\Enums\EstadoPedido::Rechazado, \App\Enums\EstadoPedido::Expirado], true))
        <ol class="grid gap-2 text-center text-xs" style="grid-template-columns: repeat({{ count($pasos) }}, minmax(0, 1fr))">
            @foreach ($pasos as $paso)
                <li>
                    <div @class([
                        'h-2 rounded-full',
                        'bg-green-500' => $paso['hecho'] && ! $paso['actual'],
                        'bg-indigo-600 animate-pulse' => $paso['actual'] && ! $pedido->estado->esFinal(),
                        'bg-green-600' => $paso['actual'] && $pedido->estado->esFinal(),
                        'bg-gray-200' => ! $paso['hecho'],
                    ])></div>
                    <span @class(['mt-1 block', 'font-semibold text-gray-900' => $paso['actual'], 'text-gray-500' => ! $paso['actual']])>{{ $paso['estado']->etiqueta() }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    {{-- RF-39: tiempo estimado según la carga de la cocina. --}}
    @if ($minutos !== null)
        <p class="rounded-md bg-indigo-50 px-4 py-3 text-sm text-indigo-800">
            @if ($minutos === 0)
                ¡Tu pedido está listo! Puedes pasar a retirarlo.
            @else
                Tiempo estimado: <strong>~{{ $minutos }} min</strong>
                <span class="text-indigo-600">({{ $pedido->esDelivery() ? 'llegada' : 'listo para retirar' }} cerca de las {{ now()->addMinutes($minutos)->format('H:i') }})</span>
                @if ($pedido->estado === \App\Enums\EstadoPedido::PendientePago)
                    <span class="block text-xs text-indigo-600">El tiempo empieza a contar cuando pagas.</span>
                @endif
            @endif
        </p>
    @endif

    {{-- Historial de estados (RF-28): quién hizo cada cambio y cuándo. --}}
    <ol class="space-y-3 border-s border-gray-200 ps-4 text-sm">
        @foreach ($pedido->historial as $cambio)
            <li wire:key="historial-{{ $cambio->id }}">
                <span class="rounded px-2 py-0.5 text-xs font-medium {{ $cambio->estado_nuevo->color() }}">{{ $cambio->estado_nuevo->etiqueta() }}</span>
                <span class="ms-2 text-gray-500">{{ $cambio->created_at->format('d/m/Y H:i') }}</span>
                {{-- El cliente no necesita saber qué empleado fue; el personal sí. --}}
                @if (auth()->user()->rol->esPersonal())
                    <span class="text-gray-500">· {{ $cambio->usuario?->name ?? 'Sistema' }}</span>
                @endif
                @if ($cambio->motivo)
                    <p class="mt-1 text-gray-600">Motivo: {{ $cambio->motivo }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</div>
