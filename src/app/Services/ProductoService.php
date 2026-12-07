<?php

namespace App\Services;

use App\Models\Producto;
use App\Tenancy\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Lógica de negocio para guardar y eliminar productos.
 *
 * ¿Por qué un servicio y no todo en el controlador?
 * Guardar un producto son VARIOS pasos: datos, imagen y receta. Si los ponemos
 * aquí, el controlador queda corto y esta misma lógica la podrá usar la API
 * (Fase 7) y las pruebas sin repetir código.
 */
class ProductoService
{
    /** Disco donde se guardan las imágenes (storage/app/private). No es público: se sirven por una ruta. */
    public const DISCO = 'local';

    /**
     * Crea o actualiza un producto con su receta.
     *
     * @param  array{categoria_id:int, nombre:string, descripcion:?string, precio:string, disponible:bool, quitar_imagen?:bool, receta?:array}  $datos
     */
    public function guardar(Producto $producto, array $datos, ?UploadedFile $imagen = null): Producto
    {
        $imagenAnterior = $producto->imagen;
        $rutaNueva = null;

        // 1. Guardar el archivo ANTES de la transacción (un archivo no se puede "deshacer" con rollback).
        if ($imagen) {
            // Una carpeta por restaurante: productos/1/xxxx.jpg. En un producto nuevo el
            // tenant_id aún no está asignado (lo pone BelongsToTenant al guardar), por eso
            // se toma del TenantManager.
            $tenantId = $producto->tenant_id ?? app(TenantManager::class)->id();
            $rutaNueva = $imagen->store("productos/{$tenantId}", self::DISCO);
        }

        try {
            // 2. Transacción: producto + receta se guardan juntos o no se guarda nada.
            DB::transaction(function () use ($producto, $datos, $rutaNueva) {
                $producto->fill([
                    'categoria_id' => $datos['categoria_id'],
                    'nombre' => $datos['nombre'],
                    'descripcion' => $datos['descripcion'] ?? null,
                    'precio' => $datos['precio'],
                    'disponible' => $datos['disponible'] ?? true,
                ]);

                if ($rutaNueva) {
                    $producto->imagen = $rutaNueva;
                } elseif (! empty($datos['quitar_imagen'])) {
                    $producto->imagen = null;
                }

                $producto->save();

                // sync() deja la receta exactamente como viene del formulario:
                // agrega los ingredientes nuevos, actualiza cantidades y quita los que ya no están.
                $producto->ingredientes()->sync(
                    collect($datos['receta'] ?? [])->mapWithKeys(fn ($fila) => [
                        $fila['ingrediente_id'] => ['cantidad' => $fila['cantidad']],
                    ])
                );
            });
        } catch (\Throwable $e) {
            // Si la base de datos falló, borramos el archivo recién subido para no dejar basura.
            if ($rutaNueva) {
                Storage::disk(self::DISCO)->delete($rutaNueva);
            }
            throw $e;
        }

        // 3. Solo cuando todo salió bien, se borra la imagen vieja si fue reemplazada o quitada.
        if ($imagenAnterior && $imagenAnterior !== $producto->imagen) {
            Storage::disk(self::DISCO)->delete($imagenAnterior);
        }

        return $producto;
    }

    public function eliminar(Producto $producto): void
    {
        $imagen = $producto->imagen;

        $producto->delete(); // la receta se borra en cascada (FK cascadeOnDelete)

        if ($imagen) {
            Storage::disk(self::DISCO)->delete($imagen);
        }
    }
}
