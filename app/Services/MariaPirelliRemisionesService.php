<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MariaPirelliRemisionesService
{
    /** Solo incorpora códigos nuevos del proveedor; conserva los datos del catálogo existente. */
    public function incorporar(Collection $filas): array
    {
        $filas = $filas->filter(function ($fila) {
            $codigo = $fila['cod_proveedor'];
            $nombre = strtoupper(trim(Str::ascii($fila['proveedor'])));
            $nombre = preg_replace('/\s+/', ' ', $nombre);
            return $fila['cantidad'] > 0 && ($codigo === 408 || ($codigo === null
                && in_array($nombre, ['MARIA AMELIA PIRELLI', 'MARIA PIRELLI'], true)));
        });
        if ($filas->isEmpty()) {
            return ['nuevos' => 0, 'sin_datos' => [], 'reconocidos' => []];
        }

        $existentes = DB::table('maria_pirelli_articulos')
            ->whereIn('codigo', $filas->pluck('codigo')->unique()->all())->pluck('codigo')->flip();
        $registros = $sinDatos = [];
        $ahora = now();
        foreach ($filas->sortBy('fecha_remision') as $fila) {
            $codigo = $fila['codigo'];
            if ($existentes->has($codigo) || isset($registros[$codigo])) {
                continue;
            }
            if (!$fila['fecha_remision'] || !$fila['descripcion']
                || $fila['costo_unitario'] === null || $fila['precio_venta'] === null
                || $fila['costo_unitario'] < 0 || $fila['precio_venta'] < 0) {
                $sinDatos[$codigo] = true;
                continue;
            }
            $registros[$codigo] = [
                'codigo' => $codigo, 'descripcion' => $fila['descripcion'],
                'costo_unitario' => $fila['costo_unitario'], 'precio_venta' => $fila['precio_venta'],
                'fecha_envio' => $fila['fecha_remision'], 'linea' => $fila['linea'],
                'created_at' => $ahora, 'updated_at' => $ahora,
            ];
            unset($sinDatos[$codigo]);
        }
        $nuevos = 0;
        foreach (array_chunk($registros, 200) as $lote) {
            $nuevos += DB::table('maria_pirelli_articulos')->insertOrIgnore($lote);
        }
        return [
            'nuevos' => $nuevos, 'sin_datos' => array_keys($sinDatos),
            'reconocidos' => array_merge($existentes->keys()->all(), array_keys($registros)),
        ];
    }
}
