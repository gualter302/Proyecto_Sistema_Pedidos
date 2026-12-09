<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Datos del restaurante</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            <form method="POST" action="{{ route('admin.restaurante.update') }}" class="bg-white shadow-sm sm:rounded-lg p-6">
                @csrf
                @method('PUT')

                <div class="space-y-5">
                    <div>
                        <x-input-label for="nombre" value="Nombre" />
                        <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full"
                                      :value="old('nombre', $tenant->nombre)" required maxlength="255" />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                        <p class="mt-1 text-xs text-gray-500">Subdominio: <span class="font-mono">{{ $tenant->slug }}</span> (no se puede cambiar).</p>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="telefono" value="Teléfono" />
                            <x-text-input id="telefono" name="telefono" type="text" class="mt-1 block w-full"
                                          :value="old('telefono', $tenant->telefono)" maxlength="30" />
                            <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="direccion" value="Dirección" />
                            <x-text-input id="direccion" name="direccion" type="text" class="mt-1 block w-full"
                                          :value="old('direccion', $tenant->direccion)" maxlength="255" />
                            <x-input-error :messages="$errors->get('direccion')" class="mt-2" />
                        </div>
                    </div>

                    {{-- La BD guarda "08:00:00"; el input type=time espera "08:00". --}}
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="hora_apertura" value="Abre a las" />
                            <x-text-input id="hora_apertura" name="hora_apertura" type="time" class="mt-1 block w-full"
                                          :value="old('hora_apertura', substr($tenant->hora_apertura, 0, 5))" required />
                            <x-input-error :messages="$errors->get('hora_apertura')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="hora_cierre" value="Cierra a las" />
                            <x-text-input id="hora_cierre" name="hora_cierre" type="time" class="mt-1 block w-full"
                                          :value="old('hora_cierre', substr($tenant->hora_cierre, 0, 5))" required />
                            <x-input-error :messages="$errors->get('hora_cierre')" class="mt-2" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-input-label for="costo_envio" value="Costo de envío ($)" />
                            <x-text-input id="costo_envio" name="costo_envio" type="number" step="0.01" min="0" class="mt-1 block w-full"
                                          :value="old('costo_envio', $tenant->costo_envio)" required />
                            <x-input-error :messages="$errors->get('costo_envio')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="monto_minimo" value="Pedido mínimo ($)" />
                            <x-text-input id="monto_minimo" name="monto_minimo" type="number" step="0.01" min="0" class="mt-1 block w-full"
                                          :value="old('monto_minimo', $tenant->monto_minimo)" required />
                            <x-input-error :messages="$errors->get('monto_minimo')" class="mt-2" />
                        </div>
                    </div>
                </div>

                <div class="mt-6">
                    <x-primary-button>Guardar</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
