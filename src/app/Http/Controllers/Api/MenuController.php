<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoriaResource;
use App\Models\Categoria;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/menu — menú público del restaurante (RF-41). No pide token, igual que /menu en la web.
 * Misma consulta que el MenuController web: categorías activas con sus productos disponibles.
 */
class MenuController extends Controller
{
    public function __invoke(TenantManager $tenancy): JsonResponse
    {
        $tenant = $tenancy->tenant();

        $categorias = Categoria::activas()
            ->orderBy('orden')->orderBy('nombre')
            ->with(['productos' => fn ($q) => $q->disponibles()->orderBy('nombre')->with('ingredientes')])
            ->get()
            ->filter(fn (Categoria $c) => $c->productos->isNotEmpty())
            ->values();

        return response()->json([
            'restaurante' => [
                'nombre' => $tenant->nombre,
                'abierto' => $tenant->estaAbierto(),
                'horario' => substr($tenant->hora_apertura, 0, 5).' - '.substr($tenant->hora_cierre, 0, 5),
                'monto_minimo_delivery' => $tenant->monto_minimo,
                'costo_envio' => $tenant->costo_envio,
            ],
            'categorias' => CategoriaResource::collection($categorias),
        ]);
    }
}
