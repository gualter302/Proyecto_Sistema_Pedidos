<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RangoFechasRequest;
use App\Services\ReporteService;
use Illuminate\Http\JsonResponse;

/** GET /api/reportes?desde=&hasta= — los mismos reportes del admin en JSON (solo admin). */
class ReporteController extends Controller
{
    public function __invoke(RangoFechasRequest $request, ReporteService $reportes): JsonResponse
    {
        $desde = $request->desde();
        $hasta = $request->hasta();

        return response()->json([
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'ventas' => $reportes->ventas($desde, $hasta),
            'mas_vendidos' => $reportes->masVendidos($desde, $hasta),
            'tiempos_promedio' => $reportes->tiemposPromedio($desde, $hasta),
        ]);
    }
}
