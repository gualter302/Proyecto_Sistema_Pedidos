<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Services\ProductoService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve la imagen de un producto: GET /productos/{producto}/imagen
 *
 * Las imágenes se guardan en storage/app/private (no accesible desde la web).
 * Pasar por este controlador tiene una ventaja: {producto} se busca con el
 * global scope, así que desde pizzeria.localhost no se puede ver la imagen
 * de un producto de la cevichería (404).
 */
class ImagenProductoController extends Controller
{
    public function __invoke(Producto $producto): StreamedResponse
    {
        abort_unless($producto->imagen && Storage::disk(ProductoService::DISCO)->exists($producto->imagen), 404);

        return Storage::disk(ProductoService::DISCO)->response($producto->imagen, null, [
            'Cache-Control' => 'public, max-age=86400', // el navegador la guarda 1 día
        ]);
    }
}
