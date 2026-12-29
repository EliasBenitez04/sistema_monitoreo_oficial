<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AccesoriosMovimientosExport implements WithMultipleSheets
{
    public function __construct(private array $datos)
    {
    }

    public function sheets(): array
    {
        $d = $this->datos;
        $alcance = [$d['alcance'], $d['desde'] . ' al ' . $d['hasta']];
        foreach (['linea' => 'Línea', 'buscar' => 'Búsqueda', 'fco' => 'FCO', 'fecha_envio' => 'Compra'] as $campo => $titulo) {
            if (isset($d['filtros'][$campo])) {
                $alcance[] = $titulo . ' ' . $d['filtros'][$campo];
            }
        }
        $alcance[] = count($d['articulos']) . ' de ' . $d['catalogo']->count() . ' códigos con historial';
        $filtros = implode(' · ', $alcance);
        $resumen = [['mes' => 'General'] + $d['general']];
        foreach ($d['meses'] as $mes => $fila) {
            $resumen[] = ['mes' => $mes] + $fila;
        }

        return [
            new AccesoriosMovimientosHoja('Resumen', $resumen, $filtros, $d['conVentas'], false),
            new AccesoriosMovimientosHoja('Por artículo', $d['articulos'], $filtros, $d['conVentas']),
            new AccesoriosMovimientosHoja('Artículo por mes', $d['mensuales'], $filtros, $d['conVentas']),
        ];
    }
}
