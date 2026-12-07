<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Nuevo producto</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            {{-- enctype multipart/form-data: obligatorio para poder enviar archivos (la imagen) --}}
            <form method="POST" action="{{ route('admin.productos.store') }}" enctype="multipart/form-data"
                  class="bg-white shadow-sm sm:rounded-lg p-6">
                @csrf
                @include('admin.productos._form')
            </form>
        </div>
    </div>
</x-app-layout>
