<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccesoriosMovimientosService
{
    public const LOCALES = '__locales';

    private const FLUJOS = ['enviadas', 'entradas', 'salidas', 'internos', 'ventas', 'ajuste'];
    private const CIERRE = ['saldo', 'saldo_gs', 'transito', 'transito_gs', 'potencial'];

    public function __construct(private AccesoriosStockService $stock)
    {
    }

    /**
     * El histórico previo se reduce a una apertura por código. Las consultas
     * son las mismas para un día, un año o varios meses, sin consultar por fila.
     */
    public function calcular(Collection $catalogo, string $desde, string $hasta, string $sucursal,
        string $mesDetalle = '', bool $exportar = false): array
    {
        $meses = [];
        $fin = CarbonImmutable::parse($hasta);
        for ($mes = CarbonImmutable::parse($desde)->startOfMonth(); $mes->lte($fin); $mes = $mes->addMonth()) {
            $meses[$mes->format('Y-m')] = $this->vacio();
        }

        $ids = $catalogo->pluck('id')->all();
        $historial = $this->historial($ids, $desde, $hasta, $sucursal);
        $compras = $this->compras($ids, $desde, $hasta);
        $periodos = array_keys($meses);
        $articulos = $mensuales = [];
        $sinDatos = $negativos = 0;
        $codigos = array_fill_keys($periodos, 0);
        foreach ($catalogo as $articulo) {
            $id = $articulo->id;
            $eventos = $historial['eventos'][$id] ?? [];
            $referencias = $compras->get($id);
            $resumen = $detalle = null;
            foreach ($this->cierres($periodos, $eventos, $referencias, $historial['respaldo'][$id] ?? []) as $mes => $fila) {
                $codigos[$mes]++;
                $this->sumar($meses[$mes], $fila);
                $this->acumular($resumen, $fila);
                if ($mes === $mesDetalle) {
                    $detalle = $fila;
                }
                if ($exportar) {
                    $mensuales[] = ['articulo' => $articulo, 'mes' => $mes] + $fila;
                }
            }
            $seleccion = $mesDetalle === '' ? $resumen : $detalle;
            if ($seleccion === null) {
                $sinDatos++;
                continue;
            }
            $negativos += (int) ($seleccion['saldo'] < 0);
            $articulos[] = ['articulo' => $articulo] + $seleccion;
        }

        $general = null;
        foreach ($meses as $mes => $fila) {
            // No confundir un corte sin historial con un código agotado.
            if (!$codigos[$mes]) {
                foreach (self::CIERRE as $campo) {
                    $meses[$mes][$campo] = null;
                }
            }
            $this->acumular($general, $meses[$mes]);
        }
        unset($historial['eventos'], $historial['respaldo']);
        return $historial + compact('general', 'meses', 'articulos', 'mensuales', 'codigos', 'sinDatos', 'negativos');
    }

    private function historial(array $ids, string $desde, string $hasta, string $sucursal): array
    {
        $clave = $this->stock->identificar(null, $sucursal);
        $incluye = static fn (?string $local) => $local !== null && ($sucursal === ''
            || ($sucursal === self::LOCALES ? $local !== 'S:1' : $local === $clave));

        $eventos = $sucursales = $respaldo = [];
        $sinLocal = $incompletas = 0;
        $periodo = static fn (string $fecha) => $fecha < $desde ? '' : substr($fecha, 0, 7);
        $anotar = static function ($id, string $mes, string $campo, $valor) use (&$eventos) {
            $eventos[$id][$mes][$campo] = ($eventos[$id][$mes][$campo] ?? 0) + $valor;
        };

        foreach ($this->stock->remisionesHasta($ids, $hasta) as $r) {
            if ($r->origen === $r->destino) {
                continue;
            }
            foreach ([[$r->origen, $r->sucursal_salida], [$r->destino, $r->sucursal_destino]] as [$key, $nombre]) {
                if ($key !== null) {
                    $sucursales[$key] = $this->stock->nombre($key, (string) $nombre);
                }
            }
            // Referencias globales, incluso si se consulta un local sin Central.
            if ($r->recibida && (int) $r->cod_sucursal_salida === 10 && (int) $r->cod_sucursal_destino === 1) {
                $mes = $periodo(max($r->emision, $r->fecha_recepcion));
                $ref = &$respaldo[$r->accesorio_articulo_id][$mes];
                foreach (['costo' => 'costo_unitario', 'precio' => 'precio_venta'] as $campo => $columna) {
                    if ($r->$columna > 0) {
                        $ref[$campo] = ($ref[$campo] ?? 0) + $r->cantidad * $r->$columna;
                        $ref[$campo . '_uds'] = ($ref[$campo . '_uds'] ?? 0) + $r->cantidad;
                    }
                }
                unset($ref);
            }
            $sale = $incluye($r->origen);
            $entra = $incluye($r->destino);
            if (!$sale && !$entra) {
                continue;
            }
            if ((!$r->origen && !$this->stock->esDeposito($r->sucursal_salida))
                || (!$r->destino && !$this->stock->esDeposito($r->sucursal_destino))) {
                $incompletas++;
            }

            $id = $r->accesorio_articulo_id;
            $unidades = (int) $r->cantidad;
            $emision = $periodo($r->emision);
            // El despacho de Central se informa aparte, nunca se vuelve a descontar.
            if ($r->origen === 'S:1' && $r->destino !== null) {
                $anotar($id, $emision, 'enviadas', $unidades);
            }
            if ($sale) {
                $anotar($id, $emision, $entra ? 'internos' : 'salidas', $entra ? -$unidades : $unidades);
            }
            if ($entra) {
                $anotar($id, $emision, 'transito', $unidades);
                if ($r->recibida) {
                    // El saldo histórico requiere que la remisión ya exista al corte.
                    $recepcion = $periodo(max($r->emision, $r->fecha_recepcion));
                    $anotar($id, $recepcion, 'transito', -$unidades);
                    $anotar($id, $recepcion, $sale ? 'internos' : 'entradas', $unidades);
                }
            }
        }

        $conVentas = Schema::hasTable('ventas');
        if ($conVentas && $ids) {
            $ventas = DB::table('ventas as v')
                ->join('accesorios_articulos as a', 'a.codigo', '=', DB::raw('UPPER(TRIM(v.codigo))'))
                ->whereIntegerInRaw('a.id', $ids)->where('v.fecha', '<=', $hasta)
                ->select('a.id', 'v.local')
                ->selectRaw("CASE WHEN v.fecha < ? THEN '' ELSE SUBSTR(CAST(v.fecha AS TEXT), 1, 7) END AS mes", [$desde])
                ->selectRaw('SUM(v.cantidad) AS unidades, SUM(v.p_venta) AS importe')
                ->groupBy('a.id', 'v.local', 'mes')->cursor();
            foreach ($ventas as $venta) {
                $local = $this->stock->identificar(null, $venta->local);
                if ($local === null) {
                    $sinLocal += abs((int) $venta->unidades);
                    continue;
                }
                $sucursales[$local] = $this->stock->nombre($local, $venta->local);
                if ($incluye($local)) {
                    $anotar($venta->id, $venta->mes, 'ventas', (int) $venta->unidades);
                    // p_venta ya es el importe firmado de la línea, incluidas NCR.
                    $anotar($venta->id, $venta->mes, 'ventas_gs', (float) $venta->importe);
                }
            }
        }

        if ($ids && Schema::hasTable('accesorios_stock_ajustes')) {
            $ajustes = DB::table('accesorios_stock_ajustes')->whereIntegerInRaw('accesorio_articulo_id', $ids)
                ->where('fecha_ajuste', '<=', $hasta)
                ->select('accesorio_articulo_id', 'sucursal_key', 'sucursal', 'fecha_ajuste', 'diferencia')
                ->cursor();
            foreach ($ajustes as $a) {
                $sucursales[$a->sucursal_key] = $a->sucursal;
                if ($incluye($a->sucursal_key)) {
                    $anotar($a->accesorio_articulo_id, $periodo($a->fecha_ajuste), 'ajuste', (int) $a->diferencia);
                }
            }
        }

        $sucursales = collect($sucursales)->unique()->sort()->values();
        return compact('respaldo', 'eventos', 'sucursales', 'sinLocal', 'incompletas', 'conVentas');
    }

    private function compras(array $ids, string $desde, string $hasta): Collection
    {
        // El FCO selecciona códigos. Las compras sirven para valorizar y no suman stock.
        return DB::table('accesorios_compras')->whereIntegerInRaw('articulo_id', $ids)
            ->where('fecha_envio', '<=', $hasta)->where('cantidad_compra', '>', 0)
            ->select('articulo_id')
            ->selectRaw("CASE WHEN fecha_envio < ? THEN '' ELSE SUBSTR(CAST(fecha_envio AS TEXT), 1, 7) END AS mes", [$desde])
            ->selectRaw('SUM(CASE WHEN costo_unitario > 0 THEN cantidad_compra ELSE 0 END) AS costo_uds,
                SUM(CASE WHEN costo_unitario > 0 THEN cantidad_compra * costo_unitario ELSE 0 END) AS costo,
                SUM(CASE WHEN precio_venta > 0 THEN cantidad_compra ELSE 0 END) AS precio_uds,
                SUM(CASE WHEN precio_venta > 0 THEN cantidad_compra * precio_venta ELSE 0 END) AS precio')
            ->groupBy('articulo_id', 'mes')->get()->groupBy('articulo_id')->map->keyBy('mes');
    }

    /** Un cierre por código y mes con historial, incluso si el mes no tuvo actividad. */
    private function cierres(array $periodos, array $movimientos, ?Collection $referencias, array $respaldo): iterable
    {
        if (!$movimientos) {
            return;
        }
        $anterior = $movimientos[''] ?? [];
        $saldo = $this->saldo($anterior);
        $transito = $anterior['transito'] ?? 0;
        // Promedios independientes. Nunca mezclar compras y remisiones en un mismo promedio.
        $compras = $remisiones = ['costo' => 0, 'precio' => 0, 'costo_uds' => 0, 'precio_uds' => 0];
        $conHistorial = (bool) $anterior;
        foreach (['', ...$periodos] as $mes) {
            foreach ($compras as $campo => $total) {
                $compras[$campo] += $referencias[$mes]->$campo ?? 0;
                $remisiones[$campo] += $respaldo[$mes][$campo] ?? 0;
            }
            $costo = $compras['costo_uds'] ? $compras : $remisiones;
            $precio = $compras['precio_uds'] ? $compras : $remisiones;
            if ($mes === '') {
                $pendientes = -($anterior['internos'] ?? 0);
                $valorPendiente = $this->valor($pendientes, $costo['costo'], $costo['costo_uds']);
                $valor = $this->valor($saldo, $costo['costo'], $costo['costo_uds']);
                continue;
            }
            $mov = $movimientos[$mes] ?? [];
            $conHistorial = $conHistorial || !empty($mov);
            if (!$conHistorial) {
                continue;
            }
            $fila = $mov + $this->vacio();
            $fila['inicial'] = $saldo;
            $fila['inicial_gs'] = $valor;
            $saldo += $this->saldo($mov);
            $transito += $fila['transito'];
            $fila['saldo'] = $saldo;
            $fila['transito'] = $transito;
            foreach (['enviadas', 'entradas', 'salidas', 'internos', 'ajuste', 'saldo', 'transito'] as $campo) {
                $fila[$campo . '_gs'] = $this->valor($fila[$campo], $costo['costo'], $costo['costo_uds']);
            }
            // Revertir el costo de los traslados pendientes al recibirlos, aunque cambie el promedio.
            $neto = $fila['internos'];
            if ($neto > 0 && $pendientes >= $neto && $valorPendiente !== null) {
                $fila['internos_gs'] = $this->valor($neto, $valorPendiente, $pendientes);
            }
            $pendientes -= $neto;
            $valorPendiente = $pendientes === 0 ? 0.0
                : ($valorPendiente === null || $fila['internos_gs'] === null
                    ? null : $valorPendiente - $fila['internos_gs']);
            $valor = $fila['saldo_gs'];
            $fila['potencial'] = $this->valor(max(0, $saldo), $precio['precio'], $precio['precio_uds']);
            yield $mes => $fila;
        }
    }

    private function saldo(array $mov): int
    {
        return AccesoriosStockService::saldo($mov['entradas'] ?? 0, $mov['salidas'] ?? 0, $mov['ventas'] ?? 0)
            + ($mov['internos'] ?? 0) + ($mov['ajuste'] ?? 0);
    }

    private function valor(int $cantidad, float $importe, int $compradas): ?float
    {
        if ($cantidad === 0) {
            return 0.0;
        }
        return $compradas > 0 ? round($cantidad * $importe / $compradas, 2) : null;
    }

    private function vacio(): array
    {
        $fila = ['potencial' => 0.0];
        foreach (['inicial', ...self::FLUJOS, 'saldo', 'transito'] as $campo) {
            $fila[$campo] = 0;
            $fila[$campo . '_gs'] = 0.0;
        }
        return $fila;
    }

    /** Entre códigos se suma todo. Un importe parcial no se publica como completo. */
    private function sumar(array &$total, array $fila): void
    {
        foreach ($fila as $campo => $valor) {
            $total[$campo] = $valor === null || $total[$campo] === null
                ? null : $total[$campo] + $valor;
        }
    }

    /** Entre meses se acumulan flujos, conservando la primera apertura y el último cierre. */
    private function acumular(?array &$periodo, array $mes): void
    {
        if ($periodo === null) {
            $periodo = $mes;
            return;
        }
        foreach (self::FLUJOS as $campo) {
            $periodo[$campo] += $mes[$campo];
            $gs = $campo . '_gs';
            $periodo[$gs] = $periodo[$gs] === null || $mes[$gs] === null
                ? null : $periodo[$gs] + $mes[$gs];
        }
        foreach (self::CIERRE as $campo) {
            $periodo[$campo] = $mes[$campo];
        }
    }
}
