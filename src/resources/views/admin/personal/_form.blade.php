{{-- Campos compartidos por "crear" y "editar" un empleado. --}}
<div class="space-y-5">
    <div>
        <x-input-label for="name" value="Nombre" />
        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full"
                      :value="old('name', $usuario->name)" required maxlength="255" autofocus />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="email" value="Correo (con él inicia sesión)" />
        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                      :value="old('email', $usuario->email)" required maxlength="255" />
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>

    <div class="max-w-60">
        <x-input-label for="rol" value="Rol" />
        <select id="rol" name="rol" required
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            @foreach (\App\Enums\Rol::personalGestionable() as $rol)
                <option value="{{ $rol->value }}" @selected(old('rol', $usuario->rol?->value) === $rol->value)>{{ $rol->etiqueta() }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('rol')" class="mt-2" />
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <x-input-label for="password" :value="$usuario->exists ? 'Nueva contraseña (vacío = no cambiar)' : 'Contraseña'" />
            <x-text-input id="password" name="password" type="password" class="mt-1 block w-full"
                          autocomplete="new-password" :required="! $usuario->exists" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password_confirmation" value="Repetir contraseña" />
            <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full"
                          autocomplete="new-password" />
        </div>
    </div>
</div>

<div class="mt-6 flex items-center gap-3">
    <x-primary-button>Guardar</x-primary-button>
    <a href="{{ route('admin.personal.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
</div>
