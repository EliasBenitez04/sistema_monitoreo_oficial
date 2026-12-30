<?php

namespace App\Http\Controllers;

use App\Exports\AccesoriosMovimientosExport;
use App\Exports\AccesoriosRetencionExport;
use Illuminate\Support\Collection;
use App\Services\AccesoriosMovimientosService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;

class AccesoriosDashboardController extends Controller
{
    public function __construct()
    {
        // Consulta para ADMIN y visualizador; exportaciones solo para ADMIN.
        $this->middleware(['auth', 'role:ADMIN|visualizador_accesorios'])
            ->only(['index', 'detalleAgrupado', 'movimientos']);
        $this->middleware(['auth', 'role:ADMIN'])
            ->only(['exportar', 'exportarStock', 'exportarRetencion', 'exportarMovimientos']);
    }

    public function index(Request $request)
    {
        if (!Schema::hasTable('accesorios_articulos')
            || !Schema::hasTable('accesorios_compras')
            || !Schema::hasTable('ot_logistica_remisiones')
            || !Schema::hasColumn('ot_logistica_remisiones', 'accesorio_articulo_id')) {
            return view('accesorios.configurar');
        }

        return view('accesorios.dashboard', $this->datos($request));
    }

    public function exportar(Request $request)
    {
        if (!Schema::hasTable('accesorios_articulos')
            || !Schema::hasTable('accesorios_compras')) {
            return redirect()->route('accesorios.index')
                ->with('error', 'Primero hay que ejecutar la migración de Accesorios.');
        }

        $datos = $this->datos($request);
        $filas = $datos['rankingCompleto'];
        $nombre = 'monitoreo_accesorios_' . $datos['desde'] . '_' . $datos['hasta'] . '.csv';

        return response()->streamDownload(function () use ($filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, [
                'CODIGO', 'DESCRIPCION', 'LINEA', 'VENTAS NETAS UN',
                'INGRESOS NETOS Gs', 'DESCUENTOS Gs', 'COSTO PROMEDIO Gs',
                'COSTO VENDIDO ESTIMADO Gs', 'MARGEN BRUTO ESTIMADO %',
                'STOCK CALCULADO', 'VENTAS ULTIMOS 30 DIAS',
                'COBERTURA ESTIMADA DIAS', 'REPOSICION SUGERIDA 30 DIAS'
            ], ';');
            foreach ($filas as $fila) {
                fputcsv($salida, [
                    $fila->codigo, $fila->descripcion, $fila->linea,
                    $fila->unidades, $fila->importe, $fila->descuentos,
                    $fila->costo_promedio, $fila->costo_estimado, $fila->margen,
                    $fila->stock, $fila->velocidad30, $fila->cobertura_dias,
                    $fila->reposicion,
                ], ';');
            }
            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportarStock(Request $request)
    {
        if (!Schema::hasTable('accesorios_articulos')
            || !Schema::hasTable('accesorios_compras')) {
            return redirect()->route('accesorios.index')->with(
                'error', 'Primero completá la migración de Accesorios.'
            );
        }

        $datos = $this->datos($request);
        $catalogo = $datos['catalogo']->keyBy('id');
        $filas = $datos['stockDatos']['detalle'];
        $corte = $datos['hasta'];
        return response()->streamDownload(function () use ($catalogo, $filas, $corte) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'CODIGO', 'DESCRIPCION', 'SUCURSAL', 'ENTRADAS RECIBIDAS',
                'SALIDAS REMITIDAS', 'VENTAS NETAS ACUMULADAS',
                'EN TRANSITO AL DESTINO', 'AJUSTE MANUAL', 'STOCK AJUSTADO', 'CORTE'
            ], ';');
            foreach ($filas as $articuloId => $locales) {
                $articulo = $catalogo->get((int) $articuloId);
                if (!$articulo) {
                    continue;
                }
                foreach ($locales as $local) {
                    fputcsv($out, [
                        $articulo->codigo, $articulo->descripcion, $local->sucursal,
                        $local->entradas, $local->salidas, $local->ventas,
                        $local->en_transito, $local->ajuste, $local->saldo, $corte,
                    ], ';');
                }
            }
            fclose($out);
        }, 'stock_accesorios_' . $corte . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }


    public function exportarRetencion(Request $request)
    {
        $datos = $this->datosDetalleFiltrado($request);
        $servicio = new \App\Services\AccesoriosStockService();
        $stock = $servicio->calcular($datos['catalogo']->pluck('id')->all(), $datos['hasta'], $datos['sucursal']);
        $retencion = $servicio->retencion($datos['catalogo'], $stock, $datos['hasta'],
            $request->input('orden_detalle') ?: 'dias');

        return Excel::download(
            new AccesoriosRetencionExport($retencion, $datos['hasta']),
            'accesorios_menor_movimiento_' . $datos['hasta'] . '.xlsx',
            \Maatwebsite\Excel\Excel::XLSX
        );
    }

    public function movimientos(Request $request, AccesoriosMovimientosService $servicio)
    {
        $datos = $this->datosMovimientos($request, $servicio);
        $pagina = (int) ($request->input('page') ?: 1);
        $filas = $datos['articulos'];
        $datos['articulos'] = new LengthAwarePaginator(
            array_slice($filas, ($pagina - 1) * 30, 30), count($filas), 30, $pagina,
            ['path' => $request->url(), 'query' => $datos['filtros'] + ['mes' => $datos['mesDetalle']],
                'fragment' => 'articulos']
        );
        $datos['lineas'] = DB::table('accesorios_articulos')->whereNotNull('linea')
            ->distinct()->orderBy('linea')->pluck('linea');

        return view('accesorios.movimientos', $datos);
    }

    public function exportarMovimientos(Request $request, AccesoriosMovimientosService $servicio)
    {
        $datos = $this->datosMovimientos($request, $servicio, true);
        return Excel::download(new AccesoriosMovimientosExport($datos),
            "movimientos_accesorios_{$datos['desde']}_{$datos['hasta']}.xlsx");
    }

    private function datosMovimientos(Request $request, AccesoriosMovimientosService $servicio, bool $exportar = false): array
    {
        $request->validate(['mes' => 'nullable|date_format:Y-m', 'page' => 'nullable|integer|min:1|max:1000000']);
        $datos = $this->datosDetalleFiltrado($request);
        $mesDetalle = $exportar ? '' : (string) $request->input('mes');
        if ($mesDetalle !== '' && ($mesDetalle < substr($datos['desde'], 0, 7) || $mesDetalle > substr($datos['hasta'], 0, 7))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['mes' => 'Elegí un mes dentro del período.']);
        }
        $filtros = $request->only(['linea', 'buscar', 'fco', 'fecha_envio']) + [
            'desde' => $datos['desde'], 'hasta' => $datos['hasta'], 'sucursal' => $datos['sucursal'],
        ];
        $informe = $servicio->calcular($datos['catalogo'], $datos['desde'], $datos['hasta'],
            $datos['sucursal'], $mesDetalle, $exportar);
        $alcance = match ($datos['sucursal']) {
            '' => 'Casa Central y locales',
            AccesoriosMovimientosService::LOCALES => 'Solo locales',
            default => $datos['sucursal'],
        };
        return $datos + $informe + compact('mesDetalle', 'filtros', 'alcance');
    }

    /** Filtros compartidos por los detalles y sus exportaciones completas. */
    private function datosDetalleFiltrado(Request $request): array
    {
        $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
            'sucursal' => 'nullable|string|max:120',
            'fco' => 'nullable|string|max:50',
            'fecha_envio' => 'nullable|date_format:Y-m-d',
            'linea' => 'nullable|string|max:100',
            'buscar' => 'nullable|string|max:100',
            'tipo' => 'nullable|in:ventas,stock,retencion',
            'orden_detalle' => 'nullable|in:codigo,cantidad,dias,antiguedad',
        ]);

        if (!Schema::hasTable('accesorios_articulos')
            || !Schema::hasTable('accesorios_compras')
            || !Schema::hasTable('ot_logistica_remisiones')
            || !Schema::hasColumn('ot_logistica_remisiones', 'accesorio_articulo_id')) {
            abort(503, 'El módulo de Accesorios todavía no está configurado.');
        }

        $desde = $request->input('desde') ?: now()->startOfYear()->toDateString();
        $hasta = $request->input('hasta') ?: now()->toDateString();
        if ($desde > $hasta) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'hasta' => 'La fecha de inicio no puede ser posterior a la fecha final.',
            ]);
        }

        $sucursal = trim((string) $request->input('sucursal', ''));
        $catalogo = $this->catalogoFiltrado(
            trim((string) $request->input('linea', '')),
            trim((string) $request->input('buscar', '')),
            trim((string) $request->input('fco', '')),
            (string) $request->input('fecha_envio', '')
        )->orderBy('a.codigo')->get(['a.id', 'a.codigo', 'a.descripcion', 'a.linea']);
        return compact('desde', 'hasta', 'sucursal', 'catalogo');
    }

    /**
     * Detalle por código y sucursal bajo exactamente los mismos filtros del dashboard.
     * Las ventas incluyen NCR negativas; el stock reutiliza el cálculo documental.
     */
    public function detalleAgrupado(Request $request)
    {
        $datos = $this->datosDetalleFiltrado($request);
        $desde = $datos['desde'];
        $hasta = $datos['hasta'];
        $sucursal = $datos['sucursal'];
        $catalogo = $datos['catalogo'];
        $ids = $catalogo->pluck('id')->all();
        $tipo = $request->input('tipo', 'ventas');
        $ordenDetalle = $request->input('orden_detalle') ?: ($tipo === 'retencion' ? 'dias' : 'codigo');

        if ($tipo === 'retencion') {
            $servicio = new \App\Services\AccesoriosStockService();
            $stock = $servicio->calcular($ids, $hasta, $sucursal);
            $retencion = $servicio->retencion($catalogo, $stock, $hasta, $ordenDetalle);
            return view('accesorios.detalle_retencion', compact('retencion', 'hasta', 'sucursal'));
        }

        $gruposMap = [];

        $agregar = function (int $id, string $codigo, string $descripcion, string $local, int $cantidad, string $clave = '', int $ajuste = 0) use (&$gruposMap) {
            if (!isset($gruposMap[$id])) {
                $gruposMap[$id] = (object) [
                    'articulo_id' => $id,
                    'codigo' => $codigo,
                    'descripcion' => $descripcion,
                    'locales' => [],
                    'subtotal' => 0,
                ];
            }
            $gruposMap[$id]->locales[] = (object) [
                'sucursal' => trim($local) !== '' ? trim($local) : 'Sin sucursal',
                'cantidad' => $cantidad,
                'sucursal_key' => $clave,
                'ajuste' => $ajuste,
            ];
            $gruposMap[$id]->subtotal += $cantidad;
        };

        if ($tipo === 'stock' && count($ids)) {
            $stock = (new \App\Services\AccesoriosStockService())->calcular($ids, $hasta, $sucursal);
            foreach ($catalogo as $articulo) {
                foreach ($stock['detalle']->get($articulo->id, []) as $local) {
                    // También mostramos cero: ADMIN puede corregir existencias
                    // aunque el saldo documental sea cero o negativo.
                    $agregar((int) $articulo->id, $articulo->codigo, $articulo->descripcion,
                        (string) $local->sucursal, (int) $local->saldo,
                        (string) $local->sucursal_key, (int) $local->ajuste);
                }
            }
        } elseif ($tipo === 'ventas' && count($ids) && Schema::hasTable('ventas')) {
            $stockServicio = new \App\Services\AccesoriosStockService();
            $aliases = $sucursal !== '' ? $stockServicio->aliasesPara($sucursal) : [];
            $ventas = DB::table('ventas as v')
                ->join('accesorios_articulos as a', function ($join) {
                    $join->on(DB::raw('UPPER(BTRIM(v.codigo))'), '=', 'a.codigo');
                })
                ->whereIn('a.id', $ids)
                ->whereBetween('v.fecha', [$desde, $hasta])
                ->when($sucursal !== '', function ($q) use ($aliases) {
                    $q->whereIn(DB::raw('UPPER(BTRIM(v.local))'), $aliases);
                })
                ->select('a.id', 'a.codigo', 'a.descripcion', 'v.local')
                ->selectRaw('COALESCE(SUM(v.cantidad),0) AS cantidad')
                ->groupBy('a.id', 'a.codigo', 'a.descripcion', 'v.local')
                ->orderBy('a.codigo')->orderBy('v.local')
                ->get();

            foreach ($ventas as $venta) {
                $agregar((int) $venta->id, $venta->codigo, $venta->descripcion,
                    (string) $venta->local, (int) $venta->cantidad);
            }
        }

        $grupos = collect(array_values($gruposMap))
            ->map(function ($grupo) use ($ordenDetalle) {
                usort($grupo->locales, function ($a, $b) use ($ordenDetalle) {
                    return ($ordenDetalle === 'cantidad' ? ($b->cantidad <=> $a->cantidad) : 0)
                        ?: strcmp($a->sucursal, $b->sucursal);
                });
                return $grupo;
            })
            ->sort(function ($a, $b) use ($ordenDetalle) {
                return ($ordenDetalle === 'cantidad' ? ($b->subtotal <=> $a->subtotal) : 0)
                    ?: strcmp($a->codigo, $b->codigo);
            })->values();
        $total = (int) $grupos->sum('subtotal');

        $puedeEditarStock = $tipo === 'stock'
            && $hasta === now()->toDateString()
            && Schema::hasTable('accesorios_stock_ajustes')
            && auth()->user()->hasRole('ADMIN');

        return view('accesorios.detalle_agrupado', compact(
            'grupos', 'total', 'tipo', 'desde', 'hasta', 'sucursal',
            'puedeEditarStock'
        ));
    }

    /**
     * Selecciona el mismo catálogo para el panel, las ventas y el detalle.
     * Un filtro FCO elige códigos, sin atribuir ventas a esa compra concreta.
     */
    private function catalogoFiltrado(string $linea, string $buscar, string $fco, string $fechaEnvio)
    {
        return DB::table('accesorios_articulos as a')
            ->when($linea !== '', function ($q) use ($linea) {
                $q->where('a.linea', $linea);
            })
            ->when($buscar !== '', function ($q) use ($buscar) {
                $q->where(function ($b) use ($buscar) {
                    $operador = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                    $b->where('a.codigo', $operador, '%' . $buscar . '%')
                        ->orWhere('a.descripcion', $operador, '%' . $buscar . '%');
                });
            })
            ->when($fco !== '' || $fechaEnvio !== '', function ($q) use ($fco, $fechaEnvio) {
                $q->whereIn('a.id', DB::table('accesorios_compras')
                    ->select('articulo_id')
                    ->when($fco !== '', function ($b) use ($fco) {
                        $b->where('fco_nro', $fco);
                    })
                    ->when($fechaEnvio !== '', function ($b) use ($fechaEnvio) {
                        $b->where('fecha_envio', $fechaEnvio);
                    }));
            });
    }

    private function datos(Request $request): array
    {
        $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
            'sucursal' => 'nullable|string|max:120',
            'fco' => 'nullable|string|max:50',
            'fecha_envio' => 'nullable|date_format:Y-m-d',
            'linea' => 'nullable|string|max:100',
            'buscar' => 'nullable|string|max:100',
            'orden' => 'nullable|in:ventas,importe,stock,margen,cobertura',
            'agrupacion' => 'nullable|in:dia,semana,mes',
        ]);

        $conVentas = Schema::hasTable('ventas');
        $conRemisiones = Schema::hasTable('ot_logistica_remisiones');
        $ultimaVenta = $conVentas ? DB::table('ventas as v')
            ->join('accesorios_articulos as a', function ($join) {
                $join->on(DB::raw('UPPER(BTRIM(v.codigo))'), '=', 'a.codigo');
            })->max('v.fecha') : null;

        // El corte del stock corresponde a "hasta"; por defecto, hoy.
        $fechaReferencia = now()->toDateString();
        $desde = $request->input('desde') ?: Carbon::parse($fechaReferencia)->startOfYear()->toDateString();
        $hasta = $request->input('hasta') ?: $fechaReferencia;
        if ($desde > $hasta) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'hasta' => 'La fecha de inicio no puede ser posterior a la fecha final.',
            ]);
        }

        $sucursal = trim((string) $request->input('sucursal', ''));
        $stockServicio = new \App\Services\AccesoriosStockService();
        $aliasesSucursal = $sucursal !== '' ? $stockServicio->aliasesPara($sucursal) : [];
        $codigoSucursalFiltro = $sucursal !== '' ? $stockServicio->codigoPara($sucursal) : null;
        $fco = trim((string) $request->input('fco', ''));
        $fechaEnvio = (string) $request->input('fecha_envio', '');
        $linea = trim((string) $request->input('linea', ''));
        $buscar = trim((string) $request->input('buscar', ''));
        $orden = (string) $request->input('orden', 'ventas');
        $agrupacion = (string) $request->input('agrupacion', 'mes');
        $diasPeriodo = max(1, Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) + 1);

        $opciones = [
            'sucursales' => $conVentas
                ? DB::table('ventas as v')->join('accesorios_articulos as a', function ($join) {
                    $join->on(DB::raw('UPPER(BTRIM(v.codigo))'), '=', 'a.codigo');
                })->whereNotNull('v.local')->where('v.local', '<>', '')
                    ->distinct()->orderBy('v.local')->pluck('v.local')->all()
                : [],
            'fcos' => DB::table('accesorios_compras')->distinct()->orderByDesc('fco_nro')->pluck('fco_nro')->all(),
            'fechasEnvio' => DB::table('accesorios_compras')->distinct()->orderByDesc('fecha_envio')->pluck('fecha_envio')->all(),
            'lineas' => DB::table('accesorios_articulos')->whereNotNull('linea')->distinct()->orderBy('linea')->pluck('linea')->all(),
        ];

        $catalogo = $this->catalogoFiltrado($linea, $buscar, $fco, $fechaEnvio)
            ->orderBy('a.codigo')
            ->get(['a.id', 'a.codigo', 'a.descripcion', 'a.linea']);

        $ids = $catalogo->pluck('id')->all();
        $codigos = $catalogo->pluck('codigo')->all();

        // Referencias por código al corte. El FCO solo restringe el universo de códigos.
        $costos = DB::table('accesorios_compras')
            ->whereIn('articulo_id', $ids)
            ->where('fecha_envio', '<=', $hasta)->where('cantidad_compra', '>', 0)
            ->select('articulo_id')
            ->selectRaw('SUM(cantidad_compra) AS unidades')
            ->selectRaw('SUM(cantidad_compra * costo_unitario) AS inversion')
            ->selectRaw('SUM(cantidad_compra * precio_venta) AS venta_potencial')
            ->groupBy('articulo_id')->get()->keyBy('articulo_id');

        $baseCompras = DB::table('accesorios_compras')
            ->whereBetween('fecha_envio', [$desde, $hasta])->where('cantidad_compra', '>', 0)
            ->whereIn('articulo_id', $ids)
            ->when($fco !== '', function ($q) use ($fco) {
                $q->where('fco_nro', $fco);
            })
            ->when($fechaEnvio !== '', function ($q) use ($fechaEnvio) {
                $q->where('fecha_envio', $fechaEnvio);
            })
            ->selectRaw('COUNT(*) AS documentos, COALESCE(SUM(cantidad_compra),0) AS unidades,
                COALESCE(SUM(cantidad_compra*costo_unitario),0) AS inversion');
        $comprasFiltradas = (clone $baseCompras)->first();
        $porCompra = $baseCompras->addSelect('articulo_id')->groupBy('articulo_id')->get()->keyBy('articulo_id');

        $baseVentas = null;
        $ventaPorCodigo = collect();
        $sucursales = collect();
        $evolucion = collect();
        $evolucionPeriodosCompletos = true;
        $velocidad = collect();
        $kpi = (object) [
            'importe' => 0, 'lista' => 0, 'descuento' => 0,
            'unidades' => 0, 'brutas' => 0, 'devoluciones' => 0, 'tickets' => 0,
        ];

        if ($conVentas && count($ids)) {
            $baseVentas = DB::table('ventas as v')
                ->join('accesorios_articulos as a', function ($join) {
                    $join->on(DB::raw('UPPER(BTRIM(v.codigo))'), '=', 'a.codigo');
                })
                ->whereIn('a.id', $ids)
                ->when($sucursal !== '', function ($q) use ($aliasesSucursal) {
                    $q->whereIn(DB::raw('UPPER(BTRIM(v.local))'), $aliasesSucursal);
                });

            $periodoVentas = (clone $baseVentas)->whereBetween('v.fecha', [$desde, $hasta]);
            $kpi = (clone $periodoVentas)->selectRaw("
                COALESCE(SUM(v.p_venta),0) AS importe,
                COALESCE(SUM(v.p_lista),0) AS lista,
                COALESCE(SUM(v.descuento),0) AS descuento,
                COALESCE(SUM(v.cantidad),0) AS unidades,
                COALESCE(SUM(CASE WHEN v.cantidad>0 THEN v.cantidad ELSE 0 END),0) AS brutas,
                COALESCE(SUM(CASE WHEN v.cantidad<0 THEN -v.cantidad ELSE 0 END),0) AS devoluciones,
                COUNT(DISTINCT CASE WHEN v.cantidad>0
                    THEN COALESCE(v.local,'') || '|' || COALESCE(v.comprobante,'') END) AS tickets
            ")->first();

            $ventaPorCodigo = (clone $periodoVentas)
                ->select('a.id')
                ->selectRaw('COALESCE(SUM(v.cantidad),0) AS unidades')
                ->selectRaw('COALESCE(SUM(v.p_venta),0) AS importe')
                ->selectRaw('COALESCE(SUM(v.descuento),0) AS descuento')
                ->groupBy('a.id')->get()->keyBy('id');

            $sucursales = (clone $periodoVentas)
                ->select('v.local')
                ->selectRaw('SUM(v.p_venta) AS importe, SUM(v.cantidad) AS unidades')
                ->groupBy('v.local')->orderByRaw('SUM(v.p_venta) DESC')->limit(12)->get();

            // La evolución mantiene exactamente los filtros aplicados a ventas.
            // Semana: lunes a domingo según DATE_TRUNC('week') de PostgreSQL.
            // Para rangos habituales también rellenamos días/semanas/meses sin
            // ventas con cero, evitando saltos engañosos en el gráfico.
            $expresionPeriodo = $agrupacion === 'dia'
                ? "TO_CHAR(v.fecha, 'YYYY-MM-DD')"
                : ($agrupacion === 'semana'
                    ? "TO_CHAR(DATE_TRUNC('week', v.fecha), 'YYYY-MM-DD')"
                    : "TO_CHAR(v.fecha, 'YYYY-MM')");

            $serieReal = (clone $periodoVentas)
                ->selectRaw($expresionPeriodo . ' AS periodo')
                ->selectRaw('SUM(v.p_venta) AS importe, SUM(v.cantidad) AS unidades')
                ->groupByRaw($expresionPeriodo)
                ->orderBy('periodo')
                ->get()
                ->keyBy('periodo');

            $cursor = Carbon::parse($desde);
            if ($agrupacion === 'semana') {
                $cursor->startOfWeek(Carbon::MONDAY);
            } elseif ($agrupacion === 'mes') {
                $cursor->startOfMonth();
            }
            $finPeriodo = Carbon::parse($hasta);
            $periodos = collect();
            while ($cursor->lte($finPeriodo) && $periodos->count() < 370) {
                $clave = $cursor->format($agrupacion === 'mes' ? 'Y-m' : 'Y-m-d');
                $real = $serieReal->get($clave);
                $periodos->push((object) [
                    'periodo' => $clave,
                    'importe' => (float) ($real->importe ?? 0),
                    'unidades' => (int) ($real->unidades ?? 0),
                ]);
                if ($agrupacion === 'dia') {
                    $cursor->addDay();
                } elseif ($agrupacion === 'semana') {
                    $cursor->addWeek();
                } else {
                    $cursor->addMonthNoOverflow();
                }
            }

            // Para rangos extraordinariamente largos no ocultamos las ventas:
            // mostramos los períodos con movimiento y advertimos que se omiten
            // intervalos sin ventas para mantener el gráfico manejable.
            $evolucionPeriodosCompletos = $cursor->gt($finPeriodo);
            $evolucion = $evolucionPeriodosCompletos
                ? $periodos
                : $serieReal->values();

            $inicio30 = Carbon::parse($hasta)->subDays(29)->toDateString();
            $velocidad = (clone $baseVentas)->whereBetween('v.fecha', [$inicio30, $hasta])
                ->select('a.id')->selectRaw('GREATEST(0, SUM(v.cantidad)) AS unidades')
                ->groupBy('a.id')->get()->keyBy('id');
        }

        // Preparar las etiquetas del gráfico en el controlador y no dentro de
        // directivas Blade del ciclo: así cada barra tiene su título/altura
        // inicializados tanto con datos como en períodos sin ventas.
        $escalaEvolucion = max(
            1,
            abs((float) $evolucion->max('importe')),
            abs((float) $evolucion->min('importe'))
        );
        $evolucion = $evolucion->map(function ($p) use ($agrupacion, $escalaEvolucion) {
            $fecha = Carbon::parse($p->periodo . ($agrupacion === 'mes' ? '-01' : ''));
            if ($agrupacion === 'dia') {
                $etiqueta = $fecha->format('d/m');
                $descripcion = $fecha->format('d/m/Y');
            } elseif ($agrupacion === 'semana') {
                $finSemana = $fecha->copy()->addDays(6);
                $etiqueta = $fecha->format('d/m') . '–' . $finSemana->format('d/m');
                $descripcion = 'Semana del ' . $fecha->format('d/m/Y')
                    . ' al ' . $finSemana->format('d/m/Y');
            } else {
                $etiqueta = $fecha->format('m/y');
                $descripcion = $fecha->format('m/Y');
            }

            $importe = (float) $p->importe;
            $p->etiqueta = $etiqueta;
            $p->descripcion = $descripcion;
            $p->altura = max(3, min(100, abs($importe) / $escalaEvolucion * 100));
            $p->negativo = $importe < 0;
            return $p;
        })->values();

        // Saldo de accesorios por local: recepciones - salidas - ventas netas.
        // Se acumula desde el inicio histórico hasta "hasta"; "desde" filtra
        // las estadísticas comerciales, no recorta el saldo del inventario.
        $stockDatos = $stockServicio->calcular($ids, $hasta, $sucursal);
        $informe = (new AccesoriosMovimientosService($stockServicio))->calcular($catalogo, $desde, $hasta, $sucursal);
        $auditoria = $this->conciliar($informe, $stockDatos, $catalogo, $comprasFiltradas, $porCompra, $sucursal === '' && $fco === '' && $fechaEnvio === '');
        $retencion = $stockServicio->retencion($catalogo, $stockDatos, $hasta);
        $stockPorCodigo = $stockDatos['porCodigo'];
        $saldosSucursal = $stockDatos['porSucursal'];
        $stockFuente = 'Stock: entradas recibidas - salidas - ventas netas + ajustes manuales auditados';
        $stockCorte = $hasta;

        $opciones['sucursales'] = collect($opciones['sucursales'])
            ->merge($stockDatos['sucursalesDisponibles'])
            ->unique()->sort()->values()->all();

        $remisiones = (object) [
            'movimientos' => 0, 'recibidas' => 0, 'transito' => 0,
            'deposito_central' => 0, 'central_locales' => 0, 'documentos' => 0,
        ];
        $pendientes = collect();

        if ($conRemisiones && count($ids)) {
            [$emision, $recepcion] = \App\Services\AccesoriosStockService::fechasEfectivas();
            $baseRemisiones = DB::table('ot_logistica_remisiones as r')
                ->whereIn('r.accesorio_articulo_id', $ids)
                ->where('r.cantidad', '>', 0)
                ->whereRaw("($emision) <= ?", [$hasta]);

            if ($sucursal !== '') {
                $baseRemisiones->where(function ($q) use ($aliasesSucursal, $codigoSucursalFiltro) {
                    $q->whereIn(DB::raw('UPPER(BTRIM(r.sucursal_destino))'), $aliasesSucursal);
                    if ($codigoSucursalFiltro !== null) {
                        $q->orWhere('r.cod_sucursal_destino', $codigoSucursalFiltro);
                    }
                });
            }

            // Indicadores por ETAPA del circuito; no se suman como inventario.
            // El mismo artículo puede figurar en Depósito→Central y Central→local.
            $origenCentral = "(r.cod_sucursal_salida = 1
                OR (COALESCE(r.cod_sucursal_salida,0) = 0 AND UPPER(BTRIM(COALESCE(r.sucursal_salida,''))) IN ('CASA CENTRAL','CENTRAL')))";
            $destinoCentral = "(r.cod_sucursal_destino = 1
                OR (COALESCE(r.cod_sucursal_destino,0) = 0 AND UPPER(BTRIM(COALESCE(r.sucursal_destino,''))) IN ('CASA CENTRAL','CENTRAL')))";
            $origenDeposito = "(UPPER(COALESCE(r.sucursal_salida,'')) LIKE '%DEPOSITO%'
                OR UPPER(COALESCE(r.sucursal_salida,'')) LIKE '%DEPÓSITO%'
                OR UPPER(COALESCE(r.sucursal_salida,'')) LIKE '%INSUMOS%'
                OR UPPER(COALESCE(r.sucursal_salida,'')) LIKE '%TEJIDOS%')";
            $distribucion = "($origenCentral AND NOT $destinoCentral
                AND (COALESCE(r.cod_sucursal_destino,0) > 0
                     OR BTRIM(COALESCE(r.sucursal_destino,'')) <> ''))";

            $remisiones = (clone $baseRemisiones)->whereRaw("($emision) >= ?", [$desde])->selectRaw("
                COALESCE(SUM(r.cantidad),0) AS movimientos,
                COALESCE(SUM(CASE WHEN $distribucion AND ($recepcion) <= ?
                    THEN r.cantidad ELSE 0 END),0) AS recibidas,
                COALESCE(SUM(CASE WHEN ($recepcion) IS NULL OR ($recepcion) > ?
                    THEN r.cantidad ELSE 0 END),0) AS transito,
                COALESCE(SUM(CASE WHEN $origenDeposito AND $destinoCentral
                    AND ($recepcion) <= ? THEN r.cantidad ELSE 0 END),0) AS deposito_central,
                COALESCE(SUM(CASE WHEN $distribucion
                    THEN r.cantidad ELSE 0 END),0) AS central_locales,
                COUNT(DISTINCT COALESCE(r.serie,'') || '|' || COALESCE(r.numero_remision,'')
                    || '|' || COALESCE(CAST(r.cod_sucursal_destino AS TEXT),'')) AS documentos
            ", [$hasta, $hasta, $hasta])->first();

            $pendientes = (clone $baseRemisiones)
                ->whereRaw("(($recepcion) IS NULL OR ($recepcion) > ?)", [$hasta])
                ->orderByRaw("($emision) ASC")->orderBy('r.id')
                ->limit(8)
                ->get(['r.serie', 'r.numero_remision', 'r.codigo', 'r.cantidad',
                    'r.fecha_remision', 'r.sucursal_destino']);
        }

        $remisiones->transito = $saldosSucursal->sum('en_transito');
        $ranking = collect();
        $conStock = $stockPorCodigo->isNotEmpty();
        $productosConStock = 0;
        $productosCriticos = 0;
        $productosReponer = 0;
        $gananciaEstimacion = 0;
        $costoEstimacion = 0;
        $valorCatalogo = 0;

        foreach ($catalogo as $articulo) {
            $c = $costos->get($articulo->id);
            $v = $ventaPorCodigo->get($articulo->id);
            $st = $stockPorCodigo->get($articulo->id);
            $p30 = $velocidad->get($articulo->id);
            $compradas = (int) ($c->unidades ?? 0);
            $unidades = (int) ($v->unidades ?? 0);
            $importe = (float) ($v->importe ?? 0);
            $ref = $informe['costos'][$articulo->id];
            $costoPromedio = $ref['costo_uds'] ? $ref['costo'] / $ref['costo_uds'] : null;
            $estimacion = $costoPromedio !== null ? $unidades * $costoPromedio : null;
            $margen = $estimacion !== null && $importe > 0
                ? 100 * ($importe - $estimacion) / $importe : null;
            $saldo = $st !== null ? (int) round((float) $st->saldo) : null;
            $unidades30 = max(0, (int) ($p30->unidades ?? 0));
            $diario = $unidades30 / 30;
            $cobertura = ($saldo !== null && $diario > 0)
                ? max(0, $saldo / $diario) : null;
            $reposicion = $saldo !== null && $diario > 0
                ? max(0, (int) ceil(30 * $diario - $saldo)) : null;
            if ($saldo !== null) {
                $productosConStock++;
                if ($cobertura !== null && $cobertura < 7) {
                    $productosCriticos++;
                }
            }
            if ($reposicion !== null && $reposicion > 0) {
                $productosReponer++;
            }
            if ($estimacion !== null) {
                $costoEstimacion += $estimacion;
                $gananciaEstimacion += $importe - $estimacion;
            }
            $valorCatalogo += (float) ($c->inversion ?? 0);

            $fila = (object) [
                'id' => (int) $articulo->id,
                'codigo' => $articulo->codigo,
                'descripcion' => $articulo->descripcion,
                'linea' => $articulo->linea,
                'unidades' => $unidades,
                'importe' => round($importe, 2),
                'descuentos' => round((float) ($v->descuento ?? 0), 2),
                'compradas' => $compradas,
                'costo_promedio' => $costoPromedio !== null ? round($costoPromedio, 2) : null,
                'costo_estimado' => $estimacion !== null ? round($estimacion, 2) : null,
                'margen' => $margen !== null ? round($margen, 2) : null,
                'stock' => $saldo,
                'velocidad30' => $unidades30,
                'cobertura_dias' => $cobertura !== null ? round($cobertura, 1) : null,
                'reposicion' => $reposicion,
            ];
            $ranking->push($fila);
        }

        $ranking = $ranking->sort(function ($a, $b) use ($orden) {
            if ($orden === 'stock') {
                return ($a->stock === null ? 1 : ($b->stock === null ? -1 : $a->stock <=> $b->stock))
                    ?: strcmp($a->codigo, $b->codigo);
            }
            if ($orden === 'margen') {
                return ($a->margen === null ? 1 : ($b->margen === null ? -1 : $a->margen <=> $b->margen))
                    ?: strcmp($a->codigo, $b->codigo);
            }
            if ($orden === 'cobertura') {
                return ($a->cobertura_dias === null ? 1 : ($b->cobertura_dias === null ? -1 : $a->cobertura_dias <=> $b->cobertura_dias))
                    ?: strcmp($a->codigo, $b->codigo);
            }
            $campo = $orden === 'importe' ? 'importe' : 'unidades';
            return ($b->$campo <=> $a->$campo) ?: strcmp($a->codigo, $b->codigo);
        })->values();

        $rankingCompleto = $ranking;
        $pagina = max(1, (int) $request->query('page', 1));
        $rankingPagina = new LengthAwarePaginator(
            $ranking->forPage($pagina, 20)->values(),
            $ranking->count(), 20, $pagina, [
                'path' => $request->url(),
                'query' => $request->except('page'),
            ]
        );

        $alertas = [];
        if (!$conStock) {
            $alertas[] = ['tipo' => 'warning', 'titulo' => 'Sin movimientos para calcular stock',
                'texto' => 'No hay remisiones ni ventas enlazadas a los códigos seleccionados hasta el corte indicado.'];
        } else {
            // El stock documental se recalcula al abrir, sin depender del último Excel de stock.
            if ($productosCriticos) {
                $alertas[] = ['tipo' => 'danger', 'titulo' => $productosCriticos . ' códigos con cobertura crítica',
                    'texto' => 'Menos de 7 días estimados, usando ventas netas de los últimos 30 días.'];
            }
            if ($productosReponer) {
                $alertas[] = ['tipo' => 'warning', 'titulo' => $productosReponer . ' códigos con reposición sugerida',
                    'texto' => 'Cantidad orientativa para alcanzar 30 días de cobertura; verificá stock y pedidos antes de comprar.'];
            }
            if ($productosConStock < $catalogo->count()) {
                $alertas[] = ['tipo' => 'info', 'titulo' => 'Stock parcialmente informado',
                    'texto' => ($catalogo->count() - $productosConStock) . ' códigos no tienen remisiones ni ventas históricas registradas hasta el corte; no se asumen como stock cero.'];
            }
        }
        if ($stockDatos['sinOrigen'] > 0 || $stockDatos['sinDestino'] > 0 || $stockDatos['ventasSinLocal'] > 0) {
            $alertas[] = ['tipo' => 'warning', 'titulo' => 'Movimientos pendientes de identificar',
                'texto' => 'Remisiones sin origen: ' . $stockDatos['sinOrigen']
                    . ' · Sin destino: ' . $stockDatos['sinDestino']
                    . ' · Unidades vendidas sin sucursal: ' . $stockDatos['ventasSinLocal']
                    . '. Revisar antes de cerrar saldos.'];
        }
        $negativos = $saldosSucursal->filter(function ($s) { return $s->saldo < 0; });
        if ($negativos->isNotEmpty()) {
            $alertas[] = ['tipo' => 'danger', 'titulo' => $negativos->count() . ' sucursales con saldo negativo',
                'texto' => 'Hay más salidas y ventas registradas que entradas recibidas. No se ocultan ni corrigen automáticamente.'];
        }
        if ((int) $remisiones->transito > 0) {
            $alertas[] = ['tipo' => 'info', 'titulo' => number_format((int) $remisiones->transito, 0, ',', '.') . ' unidades en tránsito documental',
                'texto' => 'Pendientes al corte, incluidas las emitidas antes del período.'];
        }
        if (!$ultimaVenta) {
            $alertas[] = ['tipo' => 'info', 'titulo' => 'Sin ventas de accesorios importadas',
                'texto' => 'Importá ventas y comprobá que el código coincida con el catálogo de accesorios.'];
        }

        $stockTotal = $conStock ? (int) $stockPorCodigo->sum('saldo') : null;
        $demanda30 = (int) $velocidad->sum('unidades');
        // Un stock parcial no puede convertirse en una cobertura global creíble.
        $coberturaGlobal = $conStock && $productosConStock === $catalogo->count()
            && $demanda30 > 0
            ? round(max(0, $stockTotal / ($demanda30 / 30)), 1)
            : null;
        $facturacion = (float) ($kpi->importe ?? 0);
        $margenEstimado = $facturacion > 0 && $ranking->every(function ($f) {
            return $f->unidades === 0 || $f->costo_promedio !== null;
        }) ? 100 * $gananciaEstimacion / $facturacion : null;
        $costoEstimado = $margenEstimado !== null ? $costoEstimacion : null;
        $gananciaEstimada = $margenEstimado !== null ? $gananciaEstimacion : null;
        $ticketPromedio = (int) ($kpi->tickets ?? 0) > 0
            ? $facturacion / (int) $kpi->tickets : null;

        return compact(
            'desde', 'hasta', 'sucursal', 'fco', 'fechaEnvio', 'linea', 'buscar',
            'orden', 'diasPeriodo', 'opciones', 'catalogo', 'kpi', 'comprasFiltradas',
            'remisiones', 'pendientes', 'sucursales', 'evolucion', 'agrupacion',
            'evolucionPeriodosCompletos', 'rankingCompleto',
            'rankingPagina', 'alertas', 'stockFuente', 'stockCorte', 'stockTotal',
            'saldosSucursal', 'stockDatos', 'retencion', 'auditoria',
            'productosCriticos', 'productosReponer', 'productosConStock',
            'gananciaEstimada', 'costoEstimado', 'margenEstimado', 'ticketPromedio',
            'coberturaGlobal', 'ultimaVenta', 'conVentas', 'conStock', 'conRemisiones'
        );
    }

    private function conciliar(array $informe, array $stock, Collection $catalogo, object $compras, Collection $porCompra, bool $comparable): array
    {
        $general = $informe['general'];
        $positivo = $negativo = 0;
        $faltantes = $detalle = [];
        $codigos = $catalogo->pluck('codigo', 'id');
        foreach ($stock['detalle'] as $id => $locales) {
            foreach ($locales as $local) {
                $positivo += max(0, $local->saldo);
                $negativo += min(0, $local->saldo);
                if ($local->saldo < 0 || $local->ajuste) {
                    $faltantes[] = ['codigo' => $codigos[$id], 'local' => $local];
                }
            }
        }
        $diferencia = 0.0;
        foreach ($informe['articulos'] as $fila) {
            $id = $fila['articulo']->id;
            $ref = $informe['costos'][$id];
            $unitario = $ref['costo_uds'] ? $ref['costo'] / $ref['costo_uds'] : null;
            $unidades = $fila['inicial'] + $fila['entradas'] - $fila['salidas'] + $fila['internos']
                + $fila['ajuste'] - $fila['ventas'] - ($stock['porCodigo'][$id]->saldo ?? 0);
            $campos = ['inicial_gs', 'entradas_gs', 'salidas_gs', 'internos_gs', 'ajuste_gs', 'saldo_gs'];
            $importe = ($fila['ventas'] && $unitario === null) || in_array(null, array_intersect_key($fila, array_flip($campos)), true)
                ? null : round($fila['inicial_gs'] + $fila['entradas_gs'] - $fila['salidas_gs']
                    + $fila['internos_gs'] + $fila['ajuste_gs'] - $fila['ventas'] * $unitario - $fila['saldo_gs'], 2);
            $diferencia = $importe === null || $diferencia === null ? null : $diferencia + $importe;
            $detalle[] = compact('fila', 'ref', 'unitario', 'unidades', 'importe');
        }
        $brecha = $comparable && $general['entradas_gs'] !== null
            ? $compras->inversion - $general['entradas_gs'] : null;
        $comparacion = [];
        if ($comparable) {
            $movimientos = collect($informe['articulos'])->keyBy(fn ($fila) => $fila['articulo']->id);
            foreach ($codigos as $id => $codigo) {
                $compra = $porCompra->get($id);
                $mov = $movimientos->get($id);
                $cantidad = ($compra->unidades ?? 0) - ($mov['entradas'] ?? 0);
                $gs = $mov && $mov['entradas_gs'] === null ? null
                    : ($compra->inversion ?? 0) - ($mov['entradas_gs'] ?? 0);
                if ($cantidad || $gs === null || abs($gs) >= 0.5) {
                    $comparacion[] = compact('codigo', 'cantidad', 'gs');
                }
            }
        }
        return compact('comparacion', 'general', 'positivo', 'negativo', 'faltantes', 'detalle', 'diferencia', 'brecha');
    }
}
