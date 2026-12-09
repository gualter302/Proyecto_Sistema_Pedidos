{{-- Formulario compartido de productos (crear y editar). --}}
<div class="grid gap-6 lg:grid-cols-2">
    {{-- ===== Columna 1: datos del producto ===== --}}
    <div class="space-y-5">
        <div>
            <x-input-label for="nombre" value="Nombre" />
            <x-text-input id="nombre" name="nombre" type="text" class="mt-1 block w-full"
                          :value="old('nombre', $producto->nombre)" required maxlength="120" autofocus />
            <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <x-input-label for="categoria_id" value="Categoría" />
                <select id="categoria_id" name="categoria_id" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Elegir…</option>
                    @foreach ($categorias as $categoria)
                        <option value="{{ $categoria->id }}" @selected((int) old('categoria_id', $producto->categoria_id) === $categoria->id)>
                            {{ $categoria->nombre }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('categoria_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="precio" value="Precio ($)" />
                <x-text-input id="precio" name="precio" type="number" step="0.01" min="0.01" class="mt-1 block w-full"
                              :value="old('precio', $producto->precio)" required />
                <x-input-error :messages="$errors->get('precio')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="descripcion" value="Descripción (opcional)" />
            <textarea id="descripcion" name="descripcion" rows="3" maxlength="1000"
                      class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('descripcion', $producto->descripcion) }}</textarea>
            <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="imagen" value="Imagen (jpg, png o webp, máx. 2 MB)" />
            @if ($producto->urlImagen())
                <div class="mt-2 flex items-center gap-3">
                    <img src="{{ $producto->urlImagen() }}" alt="" class="h-16 w-16 rounded object-cover">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                        <input type="checkbox" name="quitar_imagen" value="1" class="rounded border-gray-300 text-red-600 focus:ring-red-500">
                        Quitar imagen
                    </label>
                </div>
            @endif
            <input id="imagen" name="imagen" type="file" accept="image/jpeg,image/png,image/webp"
                   class="mt-2 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
            <x-input-error :messages="$errors->get('imagen')" class="mt-2" />
        </div>

        <label for="disponible" class="inline-flex items-center gap-2">
            <input id="disponible" name="disponible" type="checkbox" value="1"
                   class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                   @checked(old('disponible', $producto->disponible))>
            <span class="text-sm text-gray-700">Disponible (visible en el menú)</span>
        </label>
    </div>

    {{-- ===== Columna 2: receta =====
         Alpine.js: x-data crea un pequeño estado en el navegador (la lista de filas).
         x-for dibuja una fila por elemento; los botones agregan o quitan elementos y
         la pantalla se actualiza sola, sin recargar. Los "name" receta[i][...] son los
         que llegan al servidor como un arreglo. --}}
    <div x-data="{ filas: {{ Js::from(count($receta) ? $receta : [['ingrediente_id' => '', 'cantidad' => '']]) }} }">
        <h3 class="text-sm font-semibold text-gray-800">Receta</h3>
        <p class="mt-1 text-xs text-gray-500">Ingredientes y cantidad que se usan para preparar <strong>una</strong> unidad.</p>
        <x-input-error :messages="$errors->get('receta')" class="mt-2" />

        <div class="mt-3 space-y-2">
            <template x-for="(fila, i) in filas" :key="i">
                <div class="flex items-start gap-2">
                    <select :name="`receta[${i}][ingrediente_id]`" x-model="fila.ingrediente_id"
                            class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Ingrediente…</option>
                        @foreach ($ingredientes as $ingrediente)
                            <option value="{{ $ingrediente->id }}">{{ $ingrediente->nombre }} ({{ $ingrediente->unidad->value }})</option>
                        @endforeach
                    </select>
                    <input type="number" step="0.01" min="0.01" placeholder="Cant."
                           :name="`receta[${i}][cantidad]`" x-model="fila.cantidad"
                           class="block w-28 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <button type="button" @click="filas.splice(i, 1)" class="px-2 py-2 text-sm text-red-600 hover:text-red-800" title="Quitar">✕</button>
                </div>
            </template>
        </div>

        {{-- Errores por fila (receta.0.cantidad, receta.1.ingrediente_id...) --}}
        @foreach ($errors->get('receta.*') as $mensajes)
            <x-input-error :messages="$mensajes" class="mt-1" />
        @endforeach

        <button type="button" @click="filas.push({ ingrediente_id: '', cantidad: '' })"
                class="mt-3 text-sm font-medium text-indigo-600 hover:text-indigo-800">+ Agregar ingrediente</button>

        @if ($ingredientes->isEmpty())
            <p class="mt-3 text-sm text-amber-700">Aún no hay ingredientes registrados en este restaurante.</p>
        @endif
    </div>
</div>

<div class="mt-8 flex items-center gap-3">
    <x-primary-button>Guardar</x-primary-button>
    <a href="{{ route('admin.productos.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
</div>
