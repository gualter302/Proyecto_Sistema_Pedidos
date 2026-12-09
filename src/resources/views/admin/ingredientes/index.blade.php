<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Inventario de ingredientes</h2>
            <a href="{{ route('admin.ingredientes.create') }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">
                Nuevo ingrediente
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            {{-- Filtro: todos / solo bajo stock (RF-14) --}}
            <div class="flex flex-wrap gap-2 text-sm">
                <a href="{{ route('admin.ingredientes.index') }}"
                   @class(['rounded-full px-3 py-1 border', 'bg-gray-800 text-white border-gray-800' => ! $soloBajoStock, 'bg-white text-gray-700 border-gray-300' => $soloBajoStock])>
                    Todos
                </a>
                <a href="{{ route('admin.ingredientes.index', ['bajo_stock' => 1]) }}"
                   @class(['rounded-full px-3 py-1 border', 'bg-red-600 text-white border-red-600' => $soloBajoStock, 'bg-white text-red-700 border-red-300' => ! $soloBajoStock])>
                    Bajo stock ({{ $totalBajoStock }})
                </a>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Ingrediente</th>
                            <th class="px-4 py-3 text-right">En bodega</th>
                            <th class="px-4 py-3 text-right">Reservado</th>
                            <th class="px-4 py-3 text-right">Disponible</th>
                            <th class="px-4 py-3 text-right">Mínimo</th>
                            <th class="px-4 py-3 text-right">Recetas</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($ingredientes as $ingrediente)
                            @php $bajo = $ingrediente->estaBajoStock(); @endphp
                            <tr @class(['bg-red-50/60' => $bajo])>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.ingredientes.show', $ingrediente) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $ingrediente->nombre }}</a>
                                    @if ($bajo)
                                        <span class="ms-2 rounded bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Reabastecer</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">{{ Number::format((float) $ingrediente->stock_actual, maxPrecision: 2) }} {{ $ingrediente->unidad->value }}</td>
                                <td class="px-4 py-3 text-right text-gray-500">{{ Number::format((float) $ingrediente->stock_reservado, maxPrecision: 2) }}</td>
                                <td @class(['px-4 py-3 text-right font-medium', 'text-red-700' => $bajo])>{{ Number::format($ingrediente->stockDisponible(), maxPrecision: 2) }}</td>
                                <td class="px-4 py-3 text-right text-gray-500">{{ Number::format((float) $ingrediente->stock_minimo, maxPrecision: 2) }}</td>
                                <td class="px-4 py-3 text-right text-gray-500">{{ $ingrediente->productos_count }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('admin.ingredientes.show', $ingrediente) }}" class="text-indigo-600 hover:text-indigo-800">Stock</a>
                                        <a href="{{ route('admin.ingredientes.edit', $ingrediente) }}" class="text-gray-600 hover:text-gray-900">Editar</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-gray-500">
                                    {{ $soloBajoStock ? 'Ningún ingrediente está bajo el mínimo.' : 'Aún no hay ingredientes.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
