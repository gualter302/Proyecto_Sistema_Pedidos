<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pedidos en curso</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />
            <p class="text-sm text-gray-500">Ordenados por llegada (el más antiguo primero). Recarga la página para ver pedidos nuevos; en la Fase 6 se actualizará sola.</p>

            {{-- Una columna por estado, en el orden del flujo (tablero tipo kanban). --}}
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
                                <article class="rounded-md bg-white p-3 text-sm shadow-sm">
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
                                    <div class="mt-3">
                                        @include('pedidos._acciones')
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
    </div>
</x-app-layout>
