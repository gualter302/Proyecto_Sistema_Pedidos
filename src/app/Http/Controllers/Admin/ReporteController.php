<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RangoFechasRequest;
use App\Services\ReporteService;
use Illuminate\View\View;

/**
 * Reportes del restaurante para el administrador (RF-42, RF-43, RF-44).
 * Controlador delgado: lee el rango y le pide los números a ReporteService.
 */
class ReporteController extends Controller
{
    public function __invoke(RangoFechasRequest $request, ReporteService $reportes): View
    {
        $desde = $request->desde();
        $hasta = $request->hasta();

        return view('admin.reportes.index', [
            'desde' => $desde,
            'hasta' => $hasta,
            'ventas' => $reportes->ventas($desde, $hasta),
            'masVendidos' => $reportes->masVendidos($desde, $hasta),
            'tiempos' => $reportes->tiemposPromedio($desde, $hasta),
        ]);
    }
}
