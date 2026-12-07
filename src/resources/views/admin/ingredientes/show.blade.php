<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $ingrediente->nombre }}</h2>
            <div class="flex gap-4 text-sm">
                <a href="{{ route('admin.ingredientes.edit', $ingrediente) }}" class="text-indigo-600 hover:text-indigo-800">Editar datos</a>
                <a href="{{ route('admin.ingredientes.index') }}" class="text-gray-600 hover:text-gray-900">← Inventario</a>
            </div>
        </div>
    </x-slot>

    @php $u = $ingrediente->unidad->value; @endphp

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />

            {{-- Resumen del stock --}}
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([
                    'En bodega' => (float) $ingrediente->stock_actual,
                    'Reservado en pedidos' => (float) $ingrediente->stock_reservado,
                    'Disponible' => $ingrediente->stockDisponible(),
                    'Mínimo' => (float) $ingrediente->stock_minimo,
                ] as $titulo => $valor)
                    <div @class(['bg-white shadow-sm sm:rounded-lg p-4', 'ring-2 ring-red-300' => $titulo === 'Disponible' && $ingrediente->estaBajoStock()])>
                        <div class="text-sm text-gray-500">{{ $titulo }}</div>
                        <div class="text-2xl font-semibold">{{ Number::format($valor, maxPrecision: 2) }} <span class="text-sm font-normal text-gray-500">{{ $u }}</span></div>
                    </div>
                @endforeach
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                {{-- Formulario de movimiento: entrada o ajuste. Alpine cambia textos según el tipo. --}}
                <form method="POST" action="{{ route('admin.ingredientes.movimiento', $ingrediente) }}"
                      x-data="{ tipo: @js(old('tipo', 'entrada')) }"
                      class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4 lg:col-span-1 self-start">
                    @csrf
                    <h3 class="font-semibold text-gray-800">Registrar movimiento</h3>

                    <div class="flex gap-4 text-sm">
                        <label class="inline-flex items-center gap-2"><input type="radio" name="tipo" value="entrada" x-model="tipo" class="text-indigo-600"> Entrada</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" name="tipo" value="ajuste" x-model="tipo" class="text-indigo-600"> Ajuste por conteo</label>
                    </div>

                    <div>
                        <x-input-label for="cantidad">
                            <span x-text="tipo === 'entrada' ? 'Cantidad que llegó ({{ $u }})' : 'Stock contado en bodega ({{ $u }})'"></span>
                        </x-input-label>
                        <x-text-input id="cantidad" name="cantidad" type="number" step="0.01" min="0" class="mt-1 block w-full" :value="old('cantidad')" required />
                        <x-input-error :messages="$errors->get('cantidad')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="nota">
                            <span x-text="tipo === 'entrada' ? 'Nota (opcional)' : 'Motivo del ajuste'"></span>
                        </x-input-label>
                        <x-text-input id="nota" name="nota" type="text" maxlength="255" class="mt-1 block w-full" :value="old('nota')"
                                      placeholder="Ej: proveedor, factura, merma..." />
                        <x-input-error :messages="$errors->get('nota')" class="mt-2" />
                    </div>

                    <x-primary-button>Registrar</x-primary-button>

                    @if ($ingrediente->productos->isNotEmpty())
                        <p class="pt-2 text-xs text-gray-500">Se usa en: {{ $ingrediente->productos->pluck('nombre')->join(', ') }}</p>
                    @endif
                </form>

                {{-- Historial de movimientos (auditoría) --}}
                <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto lg:col-span-2">
                    <h3 class="px-4 pt-4 font-semibold text-gray-800">Historial de movimientos</h3>
                    <table class="mt-2 min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-2">Fecha</th>
                                <th class="px-4 py-2">Tipo</th>
                                <th class="px-4 py-2 text-right">Cantidad</th>
                                <th class="px-4 py-2">Usuario</th>
                                <th class="px-4 py-2">Nota</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($movimientos as $mov)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap text-gray-500">{{ $mov->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-2">{{ $mov->tipo->etiqueta() }}</td>
                                    <td @class(['px-4 py-2 text-right font-medium', 'text-green-700' => $mov->cantidad > 0, 'text-red-700' => $mov->cantidad < 0])>
                                        {{ $mov->cantidad > 0 ? '+' : '' }}{{ Number::format((float) $mov->cantidad, maxPrecision: 2) }} {{ $u }}
                                    </td>
                                    <td class="px-4 py-2 text-gray-600">{{ $mov->usuario?->name ?? 'Sistema' }}</td>
                                    <td class="px-4 py-2 text-gray-600">{{ $mov->nota }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">Sin movimientos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="p-4">{{ $movimientos->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
