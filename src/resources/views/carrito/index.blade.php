<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Mi carrito</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            @if ($lineas->isEmpty())
                <div class="bg-white shadow-sm sm:rounded-lg p-6 text-center text-gray-500">
                    Tu carrito está vacío.
                    <a href="{{ route('menu') }}" class="ms-1 font-medium text-indigo-600 hover:text-indigo-800">Ver el menú</a>
                </div>
            @else
                <div class="grid gap-6 lg:grid-cols-3">
                    {{-- Líneas del carrito: cada una con su propio formulario para cambiar cantidad/notas o quitarla. --}}
                    <div class="lg:col-span-2 bg-white shadow-sm sm:rounded-lg divide-y divide-gray-100">
                        @foreach ($lineas as $linea)
                            <div class="p-4">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <div class="font-medium text-gray-900">{{ $linea->producto->nombre }}</div>
                                        <div class="text-sm text-gray-500">${{ $linea->producto->precio }} c/u</div>
                                    </div>
                                    <div class="font-semibold">${{ number_format($linea->subtotal, 2) }}</div>
                                </div>

                                <div class="mt-3 flex flex-wrap items-end gap-3">
                                    <form method="POST" action="{{ route('carrito.actualizar', $linea->producto) }}" class="flex flex-wrap items-end gap-3">
                                        @csrf
                                        @method('PATCH')
                                        <div>
                                            <label class="block text-xs text-gray-500" for="cantidad-{{ $linea->producto->id }}">Cantidad</label>
                                            <input id="cantidad-{{ $linea->producto->id }}" name="cantidad" type="number" min="1" max="{{ \App\Services\CarritoService::MAX_POR_PRODUCTO }}"
                                                   value="{{ $linea->cantidad }}" class="mt-1 w-20 rounded-md border-gray-300 text-sm shadow-sm">
                                        </div>
                                        <div>
                                            <label class="block text-xs text-gray-500" for="notas-{{ $linea->producto->id }}">Indicaciones</label>
                                            <input id="notas-{{ $linea->producto->id }}" name="notas" type="text" maxlength="255" placeholder="Ej: sin cebolla"
                                                   value="{{ $linea->notas }}" class="mt-1 w-56 rounded-md border-gray-300 text-sm shadow-sm">
                                        </div>
                                        <button type="submit" class="text-sm text-indigo-600 hover:text-indigo-800">Actualizar</button>
                                    </form>
                                    <form method="POST" action="{{ route('carrito.quitar', $linea->producto) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-sm text-red-600 hover:text-red-800">Quitar</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Confirmar pedido. Alpine muestra la dirección solo si eligió delivery. --}}
                    <form method="POST" action="{{ route('pedidos.store') }}"
                          x-data="{ tipo: {{ Js::from(old('tipo_entrega', 'delivery')) }} }"
                          class="bg-white shadow-sm sm:rounded-lg p-5 space-y-4 self-start">
                        @csrf
                        <h3 class="font-semibold text-gray-800">Confirmar pedido</h3>

                        <fieldset class="space-y-2">
                            <legend class="text-sm text-gray-700">¿Cómo lo recibes?</legend>
                            @foreach ($tiposEntrega as $tipo)
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="radio" name="tipo_entrega" value="{{ $tipo->value }}" x-model="tipo"
                                           class="border-gray-300 text-indigo-600">
                                    {{ $tipo->etiqueta() }}
                                </label>
                            @endforeach
                            <x-input-error :messages="$errors->get('tipo_entrega')" />
                        </fieldset>

                        <div x-show="tipo === 'delivery'">
                            <x-input-label for="direccion" value="Dirección de entrega" />
                            <x-text-input id="direccion" name="direccion" type="text" class="mt-1 block w-full" maxlength="255"
                                          :value="old('direccion')" />
                            <x-input-error :messages="$errors->get('direccion')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="notas" value="Notas para el restaurante (opcional)" />
                            <x-text-input id="notas" name="notas" type="text" class="mt-1 block w-full" maxlength="255"
                                          :value="old('notas')" />
                        </div>

                        {{-- Resumen. El cálculo definitivo lo hace PedidoService en el servidor. --}}
                        <dl class="space-y-1 border-t border-gray-100 pt-3 text-sm">
                            <div class="flex justify-between"><dt>Subtotal</dt><dd>${{ number_format($subtotal, 2) }}</dd></div>
                            <div class="flex justify-between" x-show="tipo === 'delivery'"><dt>Envío</dt><dd>${{ $tenant->costo_envio }}</dd></div>
                            <div class="flex justify-between font-semibold">
                                <dt>Total</dt>
                                <dd x-text="tipo === 'delivery' ? {{ Js::from('$'.number_format($subtotal + (float) $tenant->costo_envio, 2)) }} : {{ Js::from('$'.number_format($subtotal, 2)) }}"></dd>
                            </div>
                        </dl>
                        <p class="text-xs text-gray-500" x-show="tipo === 'delivery'">Pedido mínimo para delivery: ${{ $tenant->monto_minimo }}.</p>

                        <x-primary-button class="w-full justify-center">Hacer pedido</x-primary-button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
