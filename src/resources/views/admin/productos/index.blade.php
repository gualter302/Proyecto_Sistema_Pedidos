<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Productos</h2>
            <a href="{{ route('admin.productos.create', ['categoria' => $categoriaActual]) }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">
                Nuevo producto
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            {{-- Filtro por categoría: es un formulario GET, el filtro queda en la URL (?categoria=2) --}}
            <form method="GET" class="flex items-center gap-2 text-sm">
                <label for="categoria" class="text-gray-600">Categoría:</label>
                <select id="categoria" name="categoria" onchange="this.form.submit()"
                        class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Todas</option>
                    @foreach ($categorias as $categoria)
                        <option value="{{ $categoria->id }}" @selected($categoriaActual === $categoria->id)>{{ $categoria->nombre }}</option>
                    @endforeach
                </select>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3 text-right">Precio</th>
                            <th class="px-4 py-3 text-right" title="Unidades que se pueden preparar con el stock disponible">Se pueden hacer</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($productos as $producto)
                            @php $porciones = $producto->porcionesDisponibles(); @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($producto->urlImagen())
                                            <img src="{{ $producto->urlImagen() }}" alt="" class="h-10 w-10 rounded object-cover">
                                        @else
                                            <div class="h-10 w-10 rounded bg-gray-100"></div>
                                        @endif
                                        <div>
                                            <div class="font-medium text-gray-900">{{ $producto->nombre }}</div>
                                            <div class="text-xs text-gray-500">{{ trans_choice('{0} Sin receta|{1} 1 ingrediente|[2,*] :count ingredientes', $producto->ingredientes->count()) }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $producto->categoria->nombre }}</td>
                                <td class="px-4 py-3 text-right font-medium">${{ $producto->precio }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($porciones === null)
                                        <span class="text-gray-400" title="Sin receta">—</span>
                                    @else
                                        <span @class(['font-medium', 'text-red-600' => $porciones === 0, 'text-amber-600' => $porciones > 0 && $porciones <= 5])>{{ $porciones }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($producto->disponible)
                                        <span class="rounded bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Disponible</span>
                                    @else
                                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Oculto</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('admin.productos.edit', $producto) }}" class="text-indigo-600 hover:text-indigo-800">Editar</a>
                                        <form method="POST" action="{{ route('admin.productos.destroy', $producto) }}"
                                              onsubmit="return confirm({{ Js::from('¿Eliminar el producto '.$producto->nombre.'?') }})">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-800">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-gray-500">No hay productos.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
