{{-- Vista del componente TableroPedidos. Un componente Livewire debe tener UN solo elemento raíz.
     wire:poll.5s.visible -> cada 5 s vuelve a pedir el render al servidor (solo si la pestaña está visible). --}}
<div wire:poll.5s.visible class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-gray-500">
        <p>Ordenados por llegada (el más antiguo primero). Se actualiza solo cada 5 segundos.</p>
        <p>
            <span wire:loading.remove>Actualizado: {{ $actualizado }}</span>
            <span wire:loading class="text-indigo-600">Actualizando…</span>
        </p>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ $mensaje }}</div>
    @endif
    @if ($error)
        <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    {{-- Clases completas (no armadas con variables) para que Tailwind las detecte al compilar. --}}
    @php $columnasXl = [2 => 'xl:grid-cols-2', 3 => 'xl:grid-cols-3', 5 => 'xl:grid-cols-5'][$columnas->count()] ?? 'xl:grid-cols-3'; @endphp
    <div class="grid gap-4 md:grid-cols-2 {{ $columnasXl }}">
        @foreach ($columnas as $columna)
            <section class="rounded-lg bg-gray-50 p-3">
                <h3 class="mb-3 flex items-center justify-between text-sm font-semibold text-gray-700">
                    {{ $columna['estado']->etiqueta() }}
                    <span class="rounded-full bg-white px-2 text-xs text-gray-500">{{ $columna['pedidos']->count() }}</span>
                </h3>

                <div class="space-y-3">
                    @forelse ($columna['pedidos'] as $pedido)
                        {{-- wire:key: identifica cada tarjeta para que Livewire actualice la correcta
                             (y no se pierda lo que alguien está escribiendo en el motivo de rechazo). --}}
                        <article wire:key="pedido-{{ $pedido->id }}" x-data="{ rechazando: false, motivo: '' }"
                                 class="rounded-md bg-white p-3 text-sm shadow-sm">
                            <div class="flex items-center justify-between">
                                <a href="{{ route('pedidos.show', $pedido) }}" class="font-semibold text-indigo-600 hover:text-indigo-800">{{ $pedido->numero() }}</a>
                                <span class="text-xs text-gray-500" title="{{ $pedido->created_at->format('d/m/Y H:i') }}">{{ $pedido->created_at->diffForHumans() }}</span>
                            </div>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ $pedido->tipo_entrega->etiqueta() }} · {{ $pedido->cliente->name }}
                                @if ($pedido->repartidor) · Repartidor: {{ $pedido->repartidor->name }} @endif
                            </p>
                            @if ($pedido->direccion)
                                <p class="text-xs text-gray-500">{{ $pedido->direccion }}</p>
                            @endif
                            <ul class="mt-2 space-y-0.5">
                                @foreach ($pedido->detalles as $detalle)
                                    <li>
                                        {{ $detalle->cantidad }} × {{ $detalle->nombre_producto }}
                                        @if ($detalle->notas)<span class="text-xs text-amber-700">({{ $detalle->notas }})</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($pedido->notas)
                                <p class="mt-1 text-xs text-amber-700">Nota: {{ $pedido->notas }}</p>
                            @endif

                            {{-- Botones: @can pregunta a PedidoPolicy; wire:click llama al método del componente.
                                 wire:loading.attr="disabled" evita el doble clic mientras responde el servidor. --}}
                            <div class="mt-3 flex flex-wrap items-start gap-2">
                                @can('aceptar', $pedido)
                                    <button type="button" wire:click="aceptar({{ $pedido->id }})" wire:loading.attr="disabled"
                                            class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Aceptar y preparar</button>
                                @endcan

                                @can('rechazar', $pedido)
                                    <button type="button" x-show="! rechazando" @click="rechazando = true"
                                            class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">Rechazar</button>
                                    <div x-show="rechazando" x-cloak class="flex gap-2">
                                        <input x-model="motivo" maxlength="255" placeholder="Motivo del rechazo"
                                               class="w-44 rounded-md border-gray-300 py-1 text-xs shadow-sm">
                                        {{-- $wire: desde Alpine se llama al componente con el motivo escrito. --}}
                                        <button type="button" @click="$wire.rechazar({{ $pedido->id }}, motivo)"
                                                class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-500">Confirmar</button>
                                        <button type="button" @click="rechazando = false" class="text-xs text-gray-500">Cancelar</button>
                                    </div>
                                @endcan

                                @can('marcarListo', $pedido)
                                    <button type="button" wire:click="marcarListo({{ $pedido->id }})" wire:loading.attr="disabled"
                                            class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Marcar listo</button>
                                @endcan

                                @can('tomar', $pedido)
                                    <button type="button" wire:click="tomar({{ $pedido->id }})" wire:loading.attr="disabled"
                                            class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Tomar pedido</button>
                                @endcan

                                @can('entregar', $pedido)
                                    <button type="button" wire:click="entregar({{ $pedido->id }})" wire:loading.attr="disabled"
                                            class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-500">
                                        {{ $pedido->esDelivery() ? 'Marcar entregado' : 'Entregado al cliente' }}
                                    </button>
                                @endcan
                            </div>
                        </article>
                    @empty
                        <p class="text-xs text-gray-400">Sin pedidos.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</div>
