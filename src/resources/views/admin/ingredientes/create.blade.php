<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Nuevo ingrediente</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.ingredientes.store') }}" class="bg-white shadow-sm sm:rounded-lg p-6">
                @csrf
                @include('admin.ingredientes._form')
            </form>
        </div>
    </div>
</x-app-layout>
