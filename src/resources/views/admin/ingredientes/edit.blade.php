<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Editar ingrediente: {{ $ingrediente->nombre }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <form method="POST" action="{{ route('admin.ingredientes.update', $ingrediente) }}" class="bg-white shadow-sm sm:rounded-lg p-6">
                @csrf
                @method('PUT')
                @include('admin.ingredientes._form')
            </form>

            <form method="POST" action="{{ route('admin.ingredientes.destroy', $ingrediente) }}"
                  onsubmit="return confirm({{ Js::from('¿Eliminar el ingrediente '.$ingrediente->nombre.' y su historial?') }})"
                  class="bg-white shadow-sm sm:rounded-lg p-6 flex flex-wrap items-center justify-between gap-4">
                @csrf
                @method('DELETE')
                <p class="text-sm text-gray-600">Eliminar el ingrediente y su historial de movimientos. No es posible si se usa en alguna receta.</p>
                <x-danger-button>Eliminar</x-danger-button>
            </form>
        </div>
    </div>
</x-app-layout>
