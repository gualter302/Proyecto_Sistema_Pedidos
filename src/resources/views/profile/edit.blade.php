<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            {{-- Solo un cliente sin pedidos puede eliminar su cuenta (User::puedeEliminarCuenta). --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @if (auth()->user()->puedeEliminarCuenta())
                        @include('profile.partials.delete-user-form')
                    @else
                        <h2 class="text-lg font-medium text-gray-900">Eliminar cuenta</h2>
                        <p class="mt-1 text-sm text-gray-600">
                            @if (auth()->user()->tieneRol(\App\Enums\Rol::Cliente))
                                Tu cuenta tiene pedidos registrados, por eso se conserva para el historial del restaurante.
                            @else
                                Las cuentas del personal y del administrador no se eliminan: el administrador puede desactivar al personal desde «Personal».
                            @endif
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
