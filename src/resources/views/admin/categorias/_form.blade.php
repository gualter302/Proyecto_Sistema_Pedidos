{{-- Campos compartidos por "crear" y "editar" (partial).
     old('campo', $valor): si la validación falló muestra lo que el usuario escribió;
     si no, el valor actual de la categoría. --}}
<div class="space-y-5">
    <div>
        <x-input-label for="nombre" value="Nombre" />
        <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full"
                      :value="old('nombre', $categoria->nombre)" required maxlength="100" autofocus />
        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="descripcion" value="Descripción (opcional)" />
        <x-text-input id="descripcion" name="descripcion" type="text" class="mt-1 block w-full"
                      :value="old('descripcion', $categoria->descripcion)" maxlength="255" />
        <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
    </div>

    <div class="max-w-40">
        <x-input-label for="orden" value="Orden en el menú" />
        <x-text-input id="orden" name="orden" type="number" min="0" max="999" class="mt-1 block w-full"
                      :value="old('orden', $categoria->orden)" required />
        <x-input-error :messages="$errors->get('orden')" class="mt-2" />
    </div>

    <label for="activo" class="inline-flex items-center gap-2">
        <input id="activo" name="activo" type="checkbox" value="1"
               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
               @checked(old('activo', $categoria->activo))>
        <span class="text-sm text-gray-700">Activa (visible en el menú)</span>
    </label>
</div>

<div class="mt-6 flex items-center gap-3">
    <x-primary-button>Guardar</x-primary-button>
    <a href="{{ route('admin.categorias.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
</div>
