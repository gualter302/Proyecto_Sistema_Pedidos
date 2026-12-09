{{-- Formulario compartido de ingredientes. La unidad y el stock inicial solo se piden al crear. --}}
@php $creando = ! $ingrediente->exists; @endphp

<div class="space-y-5">
    <div>
        <x-input-label for="nombre" value="Nombre" />
        <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full"
                      :value="old('nombre', $ingrediente->nombre)" required maxlength="100" autofocus />
        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div>
            <x-input-label for="unidad" value="Unidad" />
            @if ($creando)
                <select id="unidad" name="unidad" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    @foreach (\App\Enums\UnidadMedida::cases() as $unidad)
                        <option value="{{ $unidad->value }}" @selected(old('unidad') === $unidad->value)>{{ $unidad->etiqueta() }} ({{ $unidad->value }})</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('unidad')" class="mt-2" />
            @else
                <p class="mt-2 text-sm text-gray-700">{{ $ingrediente->unidad->etiqueta() }} <span class="text-gray-400">(no se cambia: las recetas la usan)</span></p>
            @endif
        </div>

        <div>
            <x-input-label for="stock_minimo" value="Stock mínimo" />
            <x-text-input id="stock_minimo" name="stock_minimo" type="number" step="0.01" min="0" class="mt-1 block w-full"
                          :value="old('stock_minimo', $ingrediente->stock_minimo)" required />
            <p class="mt-1 text-xs text-gray-500">Por debajo de esto se marca para reabastecer.</p>
            <x-input-error :messages="$errors->get('stock_minimo')" class="mt-2" />
        </div>

        @if ($creando)
            <div>
                <x-input-label for="stock_inicial" value="Stock inicial (opcional)" />
                <x-text-input id="stock_inicial" name="stock_inicial" type="number" step="0.01" min="0" class="mt-1 block w-full"
                              :value="old('stock_inicial')" />
                <p class="mt-1 text-xs text-gray-500">Se registra como una entrada.</p>
                <x-input-error :messages="$errors->get('stock_inicial')" class="mt-2" />
            </div>
        @endif
    </div>
</div>

<div class="mt-6 flex items-center gap-3">
    <x-primary-button>Guardar</x-primary-button>
    <a href="{{ $creando ? route('admin.ingredientes.index') : route('admin.ingredientes.show', $ingrediente) }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
</div>
