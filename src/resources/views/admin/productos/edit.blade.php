<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Editar producto: {{ $producto->nombre }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.productos.update', $producto) }}" enctype="multipart/form-data"
                  class="bg-white shadow-sm sm:rounded-lg p-6">
                @csrf
                @method('PUT')
                @include('admin.productos._form')
            </form>
        </div>
    </div>
</x-app-layout>
