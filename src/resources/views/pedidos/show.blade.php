<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pedido {{ $pedido->numero() }}</h2>
            <span class="rounded px-3 py-1 text-sm font-medium {{ $pedido->estado->color() }}">{{ $pedido->estado->etiqueta() }}</span>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            {{-- Pago simulado (Fase 5): solo el cliente dueño y mientras está pendiente (PedidoPolicy::pagar). --}}
            @can('pagar', $pedido)
                <form method="POST" action="{{ route('pedidos.pagar', $pedido) }}"
                      class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 space-y-3">
                    @csrf
                    <p>
                        Pendiente de pago: tienes hasta las <strong>{{ $pedido->expira_en->format('H:i') }}</strong>.
                        Después el pedido expira y se libera el stock.
                    </p>
                    <div class="flex flex-wrap items-center gap-4">
                        @foreach ($metodosPago as $metodo)
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" name="metodo" value="{{ $metodo->value }}" @checked($loop->first) class="border-gray-300 text-indigo-600">
                                {{ $metodo->etiqueta() }}
                            </label>
                        @endforeach
                        <x-primary-button>Pagar ${{ $pedido->total }}</x-primary-button>
                    </div>
                    <p class="text-xs text-amber-700">Pago de prueba: no se piden datos bancarios y siempre se aprueba.</p>
                </form>
            @endcan

            @can('cancelar', $pedido)
                <form method="POST" action="{{ route('pedidos.cancelar', $pedido) }}"
                      onsubmit="return confirm({{ Js::from($pedido->estado === \App\Enums\EstadoPedido::Pagado ? '¿Cancelar el pedido? Se te devolverá el 100 % del pago.' : '¿Cancelar el pedido?') }})">
                    @csrf
                    <button type="submit" class="text-sm text-red-600 hover:text-red-800">
                        Cancelar pedido{{ $pedido->estado === \App\Enums\EstadoPedido::Pagado ? ' (con reembolso)' : '' }}
                    </button>
                </form>
            @endcan

            <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm space-y-1">
                <p><span class="text-gray-500">Fecha:</span> {{ $pedido->created_at->format('d/m/Y H:i') }}</p>
                <p><span class="text-gray-500">Entrega:</span> {{ $pedido->tipo_entrega->etiqueta() }}</p>
                @if ($pedido->direccion)
                    <p><span class="text-gray-500">Dirección:</span> {{ $pedido->direccion }}</p>
                @endif
                @if ($pedido->notas)
                    <p><span class="text-gray-500">Notas:</span> {{ $pedido->notas }}</p>
                @endif
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3 text-right">Cant.</th>
                            <th class="px-4 py-3 text-right">Precio</th>
                            <th class="px-4 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        {{-- nombre y precio salen de la COPIA guardada en el detalle (RN-10), no del producto actual. --}}
                        @foreach ($pedido->detalles as $detalle)
                            <tr>
                                <td class="px-4 py-3">
                                    {{ $detalle->nombre_producto }}
                                    @if ($detalle->notas)
                                        <div class="text-xs text-gray-500">{{ $detalle->notas }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">{{ $detalle->cantidad }}</td>
                                <td class="px-4 py-3 text-right">${{ $detalle->precio_unitario }}</td>
                                <td class="px-4 py-3 text-right">${{ $detalle->subtotal }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="text-right">
                        <tr><td colspan="3" class="px-4 pt-3 text-gray-500">Subtotal</td><td class="px-4 pt-3">${{ $pedido->subtotal }}</td></tr>
                        <tr><td colspan="3" class="px-4 text-gray-500">Envío</td><td class="px-4">${{ $pedido->costo_envio }}</td></tr>
                        <tr class="font-semibold"><td colspan="3" class="px-4 pb-3">Total</td><td class="px-4 pb-3">${{ $pedido->total }}</td></tr>
                    </tfoot>
                </table>
            </div>

            {{-- Acciones del personal (solo aparecen las que PedidoPolicy permite). --}}
            @if (auth()->user()->rol->esPersonal())
                <div class="bg-white shadow-sm sm:rounded-lg p-4">
                    @include('pedidos._acciones')
                </div>
            @endif

            {{-- Pagos y reembolsos (Fase 5). --}}
            @if ($pedido->pagos->isNotEmpty())
                <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm">
                    <h3 class="font-semibold text-gray-800">Pagos</h3>
                    <ul class="mt-3 divide-y divide-gray-100">
                        @foreach ($pedido->pagos as $pago)
                            <li class="flex flex-wrap justify-between gap-2 py-2">
                                <span>
                                    <span @class(['font-medium', 'text-green-700' => $pago->tipo === \App\Enums\TipoPago::Pago, 'text-blue-700' => $pago->tipo === \App\Enums\TipoPago::Reembolso])>{{ $pago->tipo->etiqueta() }}</span>
                                    · {{ $pago->metodo->etiqueta() }} · <span class="font-mono text-xs text-gray-500">{{ $pago->referencia }}</span>
                                </span>
                                <span>{{ $pago->tipo === \App\Enums\TipoPago::Reembolso ? '−' : '' }}${{ $pago->monto }} · {{ $pago->created_at->format('d/m/Y H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Historial de estados (RF-28): quién hizo cada cambio y cuándo. --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-sm font-semibold text-gray-800">Seguimiento</h3>
                <ol class="mt-3 space-y-3 border-s border-gray-200 ps-4 text-sm">
                    @foreach ($pedido->historial as $cambio)
                        <li>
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

            @if (auth()->user()->tieneRol(\App\Enums\Rol::Cliente))
                <a href="{{ route('pedidos.index') }}" class="inline-block text-sm text-indigo-600 hover:text-indigo-800">← Mis pedidos</a>
            @else
                <a href="{{ route('gestion.pedidos') }}" class="inline-block text-sm text-indigo-600 hover:text-indigo-800">← Pedidos en curso</a>
            @endif
        </div>
    </div>
</x-app-layout>
