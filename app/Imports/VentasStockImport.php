<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use App\Support\RedistribucionRotacion;

class VentasStockImport implements ToCollection
{

    private array $vistos = [];

    public function collection(Collection $rows)
    {
        if ($rows->isEmpty()) {
            throw new \InvalidArgumentException('El archivo de monitoreo esta vacio.');
        }
        $cabecera = $rows->first();
        $normalizar = static fn ($valor) => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $valor)));
        $esperadas = [
            ['SUCURSAL'], ['LINEA'], ['GRUPO', 'GRUPOPLAN'], ['TALLE'], ['COLOR'],
            ['TEJIDO'], ['CODIGO'], ['TEMPORADA'], ['CANTVTA', 'CANTIDADVENTA', 'CANTVENTA'],
            ['STOCKACTUAL'], ['PERIODO'],
        ];
        foreach ($esperadas as $i => $opciones) {
            if (!in_array($normalizar($cabecera[$i] ?? ''), $opciones, true)) {
                throw new \InvalidArgumentException('Columna ' . ($i + 1) . ' incorrecta. Revise el formato del archivo de monitoreo.');
            }
        }

        // Todas las filas se guardan en la transaccion del controlador.
        // No convertir un dato ausente o invalido en stock/venta cero.
        $enteros = static function ($valor): bool {
            return is_numeric($valor) && is_finite((float) $valor)
                && (float) $valor >= 0 && floor((float) $valor) === (float) $valor;
        };

        foreach ($rows->skip(1) as $indice => $row) {
            if ($row->filter(static fn ($valor) => $valor !== null && trim((string) $valor) !== '')->isEmpty()) {
                continue;
            }
            $fila = $indice + 1;
            $codigo = trim((string) ($row[6] ?? ''));
            if (!$enteros($row[0] ?? null) || (int) $row[0] < 1
                || !RedistribucionRotacion::codigoValido($codigo)
                || !$enteros($row[8] ?? null) || !$enteros($row[9] ?? null)) {
                throw new \InvalidArgumentException('Sucursal, codigo, venta o stock invalido en fila ' . $fila . '.');
            }

            $sucursal_id = (int) $row[0];
            $linea = trim((string) ($row[1] ?? ''));
            $grupo_plan = trim((string) ($row[2] ?? ''));
            $talle = trim((string) ($row[3] ?? ''));
            $color = trim((string) ($row[4] ?? ''));
            $tejido = trim((string) ($row[5] ?? ''));
            $temporada = trim((string) ($row[7] ?? ''));
            $cant_vta = (int) $row[8];
            $stock_actual = (int) $row[9];

            $fecha = $row[10] ?? null;
            if (is_numeric($fecha) && (float) $fecha > 0) {
                $periodo = Date::excelToDateTimeObject($fecha)->format('Y-m-d');
            } else {
                $fecha = trim((string) $fecha);
                $timestamp = $fecha !== '' ? strtotime($fecha) : false;
                if ($timestamp === false) {
                    throw new \InvalidArgumentException('Periodo invalido en fila ' . $fila . '.');
                }
                $periodo = date('Y-m-d', $timestamp);
            }
            $clave = $periodo . ':' . $sucursal_id . ':' . $codigo;
            $datos = [$linea, $grupo_plan, $talle, $color, $tejido, $temporada, $cant_vta, $stock_actual];
            if (isset($this->vistos[$clave])) {
                if ($this->vistos[$clave] !== $datos) {
                    throw new \InvalidArgumentException('Saldos distintos para codigo/local/periodo en fila ' . $fila . '.');
                }
                continue;
            }
            $this->vistos[$clave] = $datos;

            DB::statement(

                "

                INSERT INTO stock_ventas_sucursales
                (

                    sucursal_id,
                    linea,
                    grupo_plan,
                    talle,
                    color,
                    tejido,
                    codigo,
                    temporada,
                    cant_vta,
                    stock_actual,
                    periodo,
                    fecha_importacion

                )

                VALUES
                (

                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    NOW()

                )


                ON CONFLICT
                (

                    sucursal_id,
                    codigo,
                    periodo

                )

                DO UPDATE SET

                    linea = EXCLUDED.linea,

                    grupo_plan = EXCLUDED.grupo_plan,

                    talle = EXCLUDED.talle,

                    color = EXCLUDED.color,

                    tejido = EXCLUDED.tejido,

                    temporada = EXCLUDED.temporada,

                    cant_vta = EXCLUDED.cant_vta,

                    stock_actual = EXCLUDED.stock_actual,

                    fecha_importacion = NOW()

                ",

                [

                    $sucursal_id,
                    $linea,
                    $grupo_plan,
                    $talle,
                    $color,
                    $tejido,
                    $codigo,
                    $temporada,
                    $cant_vta,
                    $stock_actual,
                    $periodo

                ]

            );
        }
    }
}
