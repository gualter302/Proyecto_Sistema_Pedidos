<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rango de fechas de los reportes (?desde=2026-12-01&hasta=2026-12-07).
 * Lo usan la vista del admin y la API. Sin fechas: los últimos 7 días.
 */
class RangoFechasRequest extends FormRequest
{
    /** Máximo de días por consulta, para que un reporte no recorra años de datos. */
    public const MAX_DIAS = 366;

    public function authorize(): bool
    {
        return true; // el rol lo controla el middleware rol:admin de la ruta
    }

    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return ['desde' => 'fecha desde', 'hasta' => 'fecha hasta'];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($v->errors()->any()) {
                return;   // formato inválido: no se puede comparar
            }

            if ($this->desde()->greaterThan($this->hasta())) {
                $v->errors()->add('hasta', 'La fecha hasta debe ser igual o posterior a la fecha desde.');
            } elseif ($this->desde()->diffInDays($this->hasta()) >= self::MAX_DIAS) {
                $v->errors()->add('desde', 'El rango no puede superar '.self::MAX_DIAS.' días.');
            }
        });
    }

    public function desde(): CarbonImmutable
    {
        return $this->input('desde')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->input('desde'))->startOfDay()
            : $this->hasta()->subDays(6);
    }

    public function hasta(): CarbonImmutable
    {
        return $this->input('hasta')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->input('hasta'))->startOfDay()
            : CarbonImmutable::today();
    }
}
