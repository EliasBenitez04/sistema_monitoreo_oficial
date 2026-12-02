<?php

namespace App\Http\Controllers;

use App\Models\SeguimientoPedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Services\SeguimientoDiarioTerminacionService;
use App\Support\UltimoProcesoOt;

class SeguimientoPedidoIngresoTerminacionController extends Controller
{
    private const PREFIJO = 'IT';
    private const PROCESO_CIERRE = 'TERMINACION - TERMINACION';

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:ot dashboard');
    }

    public function index(Request $request)
    {
        $buscar = trim((string) $request->input('buscar', ''));
        // Misma fecha de corte del informe gerencial y del análisis IT diario.
        $fechaCorte = Carbon::today()->startOfDay();
        $fechaCorteTexto = $fechaCorte->format('Y-m-d');

        $query = SeguimientoPedido::query()
            ->where('nro_pedido', 'ILIKE', self::PREFIJO . '%')
            ->whereNotNull('fecha_pedido')
            ->whereDate('fecha_pedido', '<=', $fechaCorteTexto)
            ->orderByDesc('id');

        if ($buscar !== '') {
            $query->where('nro_pedido', 'ILIKE', '%' . $buscar . '%');
        }

        // La tabla continúa paginada, pero los KPI se calculan con TODOS
        // los pedidos filtrados, no sólo los de la página visible.
        $pedidos = (clone $query)->paginate(30)->appends($request->query());
        $todosLosPedidos = (clone $query)->get(['id', 'nro_pedido', 'fecha_pedido']);

        $vinculos = collect();
        if ($todosLosPedidos->isNotEmpty()) {
            $vinculos = DB::table('seguimiento_pedido_detalle as spd')
                ->join('seguimiento_pedido as sp', 'sp.id', '=', 'spd.seguimiento_pedido_id')
                ->join('ot as o', 'o.id_ot', '=', 'spd.id_ot')
                ->whereIn('spd.seguimiento_pedido_id', $todosLosPedidos->pluck('id')->all())
                // Igual al informe gerencial y al calendario: sólo vínculos vigentes.
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('pedido_ot_cambios as c')
                        ->whereColumn('c.pedido_id', 'sp.id')
                        ->whereRaw('c.ot_anterior = CAST(o.nro_ot AS TEXT)')
                        ->whereIn('c.accion', ['ANULAR', 'REEMPLAZAR']);
                })
                ->select(
                    'spd.seguimiento_pedido_id',
                    'o.id_ot',
                    'o.cantidad_orden'
                )
                ->get();
        }

        // El mismo número de OT sólo se contabiliza una vez en el KPI
        // global, aunque esté vinculado a varios pedidos.
        $otsUnicas = $vinculos->unique('id_ot')->values();
        $idsOt = $otsUnicas->pluck('id_ot')->all();

        $hitosPorOt = collect();
        if (!empty($idsOt)) {
            $hitosPorOt = DB::table('ot_trazabilidad as tr')
                ->whereIn('tr.id_ot', $idsOt)
                ->whereRaw('UPPER(TRIM(tr.proceso)) = ?', [self::PROCESO_CIERRE])
                ->whereDate('tr.fecha_proceso', '<=', $fechaCorteTexto)
                ->select(
                    'tr.id_ot',
                    DB::raw('SUM(COALESCE(tr.resultado, 0)) as cantidad_ingresada'),
                    DB::raw('MIN(tr.fecha_proceso) as primera_fecha'),
                    DB::raw('MAX(tr.fecha_proceso) as ultima_fecha')
                )
                ->groupBy('tr.id_ot')
                ->get()
                ->keyBy('id_ot');
        }

        $vinculosPorPedido = $vinculos->groupBy('seguimiento_pedido_id');

        $pedidos->getCollection()->transform(function ($pedido) use (
            $vinculosPorPedido,
            $hitosPorOt,
            $fechaCorte
        ) {
            $otsPedido = collect($vinculosPorPedido->get($pedido->id, collect()))
                ->unique('id_ot')->values();

            $pedido->ots_total = $otsPedido->count();
            $pedido->ots_completas = $otsPedido
                ->filter(function ($ot) use ($hitosPorOt) {
                    return $hitosPorOt->has($ot->id_ot);
                })->count();
            $pedido->cantidad_total = (int) $otsPedido->sum('cantidad_orden');
            $pedido->cantidad_ingreso = (int) $otsPedido->sum(
                function ($ot) use ($hitosPorOt) {
                    $hito = $hitosPorOt->get($ot->id_ot);
                    return $hito ? min(
                        max(0, (int) $ot->cantidad_orden),
                        max(0, (int) $hito->cantidad_ingresada)
                    ) : 0;
                }
            );

            $pedido->porcentaje = $pedido->ots_total > 0
                ? min(100, (int) round(
                    $pedido->ots_completas * 100 / $pedido->ots_total
                ))
                : 0;
            $pedido->completo = $pedido->ots_total > 0
                && $pedido->ots_completas >= $pedido->ots_total;

            $primerIngreso = $otsPedido->map(function ($ot) use ($hitosPorOt) {
                return $hitosPorOt->get($ot->id_ot)->primera_fecha ?? null;
            })->filter()->min();
            $ultimoIngreso = $otsPedido->map(function ($ot) use ($hitosPorOt) {
                return $hitosPorOt->get($ot->id_ot)->ultima_fecha ?? null;
            })->filter()->max();

            $pedido->primer_ingreso = $primerIngreso;
            $pedido->ultimo_ingreso = $ultimoIngreso;
            $pedido->dias = null;
            $pedido->dias_en_curso = null;

            if ($pedido->fecha_pedido) {
                $inicio = Carbon::parse($pedido->fecha_pedido)->startOfDay();
                if ($pedido->completo && $ultimoIngreso) {
                    $fin = Carbon::parse($ultimoIngreso)->startOfDay();
                    if ($fin->gte($inicio)) {
                        $pedido->dias = $inicio->diffInDays($fin, false);
                    }
                } elseif (!$pedido->completo) {
                    $pedido->dias_en_curso = max(
                        0, $inicio->diffInDays($fechaCorte, false)
                    );
                }
            }

            return $pedido;
        });

        $otAtendidas = $otsUnicas->filter(function ($ot) use ($hitosPorOt) {
            return $hitosPorOt->has($ot->id_ot);
        })->count();
        $prendasIngresadas = (int) $otsUnicas->sum(function ($ot) use ($hitosPorOt) {
            $hito = $hitosPorOt->get($ot->id_ot);
            return $hito ? min(
                max(0, (int) $ot->cantidad_orden),
                max(0, (int) $hito->cantidad_ingresada)
            ) : 0;
        });

        // Compleción global por pedido independiente de la paginación.
        $pedidosCompletos = $todosLosPedidos->filter(
            function ($pedido) use ($vinculosPorPedido, $hitosPorOt) {
                $otsPedido = collect($vinculosPorPedido->get($pedido->id, collect()))
                    ->unique('id_ot');
                return $otsPedido->isNotEmpty()
                    && $otsPedido->every(function ($ot) use ($hitosPorOt) {
                        return $hitosPorOt->has($ot->id_ot);
                    });
            }
        )->count();

        $resumen = (object) [
            'fecha_corte' => $fechaCorte,
            'pedidos' => $todosLosPedidos->count(),
            'ots' => $otsUnicas->count(),
            'ots_completas' => $otAtendidas,
            'completos' => $pedidosCompletos,
            'prendas' => (int) $otsUnicas->sum('cantidad_orden'),
            'prendas_ingresadas' => $prendasIngresadas,
        ];

        return view('seguimiento_pedidos_ingreso_terminacion.index', compact(
            'pedidos',
            'buscar',
            'resumen'
        ));
    }

    public function seguimientoDiario(Request $request)
    {
        return app(SeguimientoDiarioTerminacionService::class)->mostrar($request);
    }

    public function informeGerencial(Request $request)
    {
        // Mismo universo que el análisis de atención del calendario IT:
        // pedidos solicitados al corte, vínculos activos y OT únicas.
        $hoy = Carbon::today()->startOfDay();
        $fechaCorte = $hoy->format('Y-m-d');

        $pedidos = SeguimientoPedido::query()
            ->where('nro_pedido', 'ILIKE', self::PREFIJO . '%')
            ->whereNotNull('fecha_pedido')
            ->whereDate('fecha_pedido', '<=', $fechaCorte)
            ->select('id', 'nro_pedido', 'fecha_pedido')
            ->orderBy('fecha_pedido')
            ->get();

        $idsPedido = $pedidos->pluck('id')->all();
        $filas = collect();

        if (!empty($idsPedido)) {
            $filas = DB::table('seguimiento_pedido_detalle as spd')
                ->join('seguimiento_pedido as sp', 'sp.id', '=', 'spd.seguimiento_pedido_id')
                ->join('ot as o', 'o.id_ot', '=', 'spd.id_ot')
                ->whereIn('spd.seguimiento_pedido_id', $idsPedido)
                // Una OT anulada o reemplazada ya no constituye carga activa.
                // Exactamente la misma regla de seguimientoDiario().
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('pedido_ot_cambios as c')
                        ->whereColumn('c.pedido_id', 'sp.id')
                        ->whereRaw('c.ot_anterior = CAST(o.nro_ot AS TEXT)')
                        ->whereIn('c.accion', ['ANULAR', 'REEMPLAZAR']);
                })
                ->select(
                    'spd.seguimiento_pedido_id',
                    'sp.nro_pedido',
                    'sp.fecha_pedido',
                    'o.id_ot',
                    'o.nro_ot',
                    'o.codigo',
                    'o.descripcion',
                    'o.cantidad_orden'
                )
                ->orderBy('sp.fecha_pedido')
                ->orderBy('sp.id')
                ->get()
                // La misma OT puede aparecer en más de un pedido IT.
                // El informe muestra todos sus pedidos, pero cuenta la OT una sola vez.
                ->groupBy('id_ot')
                ->map(function ($vinculos) {
                    $ot = clone $vinculos->first();
                    $ot->nro_pedido = $vinculos
                        ->pluck('nro_pedido')->unique()->implode(', ');
                    $ot->pedido_ids = $vinculos
                        ->pluck('seguimiento_pedido_id')->unique()->values();
                    return $ot;
                })
                ->values();
        }

        $idsOt = $filas->pluck('id_ot')->unique()->values()->all();
        $trazas = collect();

        if (!empty($idsOt)) {
            $trazas = DB::table('ot_trazabilidad')
                ->whereIn('id_ot', $idsOt)
                // No anticipar trazas posteriores al corte del informe.
                ->whereDate('fecha_proceso', '<=', $fechaCorte)
                ->select('id_trazabilidad', 'id_ot', 'proceso', 'resultado', 'fecha_proceso')
                ->orderBy('fecha_proceso')
                ->orderBy('id_trazabilidad')
                ->get()
                ->groupBy('id_ot');
        }

        $filas = $filas->map(function ($ot) use ($trazas, $hoy) {
            $historial = collect($trazas->get($ot->id_ot, collect()));

            $cierre = $historial
                ->filter(function ($t) {
                    return strtoupper(trim((string) $t->proceso)) === self::PROCESO_CIERRE;
                })
                ->sortBy('fecha_proceso')
                ->first();

            $ultimoProceso = UltimoProcesoOt::ultimo($historial);

            $completo = $cierre !== null;
            $fechaPedido = $ot->fecha_pedido
                ? Carbon::parse($ot->fecha_pedido)->startOfDay()
                : null;

            $ot->completo = $completo;
            $ot->fecha_cierre = $cierre->fecha_proceso ?? null;
            $ot->proceso_actual = $ultimoProceso->proceso ?? 'SIN PROCESO';
            $ot->fecha_proceso_actual = $ultimoProceso->fecha_proceso ?? null;
            $ot->cantidad_proceso_actual = (int) ($ultimoProceso->resultado ?? 0);
            $ot->dias_pendiente = (!$completo && $fechaPedido)
                ? max(0, $fechaPedido->diffInDays($hoy, false))
                : 0;

            return $ot;
        });

        $pendientes = $filas
            ->where('completo', false)
            ->sort(function ($a, $b) {
                $procesoA = strtoupper(trim((string) $a->proceso_actual));
                $procesoB = strtoupper(trim((string) $b->proceso_actual));

                $cmp = strcmp($procesoA, $procesoB);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return ((int) $b->dias_pendiente) <=> ((int) $a->dias_pendiente);
            })
            ->values();

        $completas = $filas->where('completo', true)->values();

        $totalOt = $filas->count();
        $totalCompletas = $completas->count();
        $totalPendientes = $pendientes->count();
        $avance = $totalOt > 0 ? round(($totalCompletas / $totalOt) * 100, 1) : 0;

        $pedidosConPendiente = $pendientes
            ->flatMap(function ($ot) {
                return $ot->pedido_ids->all();
            })
            ->unique()
            ->count();

        $resumen = (object) [
            'fecha_corte' => $hoy,
            'pedidos' => $pedidos->count(),
            'pedidos_completos' => max(0, $pedidos->count() - $pedidosConPendiente),
            'pedidos_con_pendiente' => $pedidosConPendiente,
            'ots' => $totalOt,
            'ots_completas' => $totalCompletas,
            'ots_pendientes' => $totalPendientes,
            'prendas_pendientes' => (int) $pendientes->sum('cantidad_orden'),
            'avance' => $avance,
        ];

        $porProcesos = $pendientes
            ->groupBy(function ($fila) {
                $proceso = trim((string) $fila->proceso_actual);
                return $proceso !== '' ? $proceso : 'SIN PROCESO';
            })
            ->map(function ($grupo, $proceso) use ($totalPendientes) {
                $otsProceso = $grupo->count();

                return (object) [
                    'proceso' => $proceso,
                    'ots' => $otsProceso,
                    'prendas' => (int) $grupo->sum('cantidad_orden'),
                    'pedidos' => $grupo->flatMap(function ($ot) {
                        return $ot->pedido_ids->all();
                    })->unique()->count(),
                    'porcentaje' => $totalPendientes > 0
                        ? round(($otsProceso / $totalPendientes) * 100, 1)
                        : 0,
                ];
            })
            ->sortByDesc('ots')
            ->values();

        return view('seguimiento_pedidos_ingreso_terminacion.informe_gerencial', compact(
            'pendientes',
            'resumen',
            'porProcesos'
        ));
    }


    public function show($id)
    {
        $pedido = SeguimientoPedido::query()
            ->where('nro_pedido', 'ILIKE', self::PREFIJO . '%')
            ->findOrFail($id);

        $ots = DB::table('seguimiento_pedido_detalle as spd')
            ->join('ot as o', 'o.id_ot', '=', 'spd.id_ot')
            ->where('spd.seguimiento_pedido_id', $pedido->id)
            ->select(
                'o.id_ot',
                'o.nro_ot',
                'o.codigo',
                'o.descripcion',
                'o.cantidad_orden'
            )
            ->orderBy('o.nro_ot')
            ->get();

        $idsOt = $ots->pluck('id_ot')->all();
        $ingresos = collect();

        if (!empty($idsOt)) {
            $ingresos = DB::table('ot_trazabilidad')
                ->whereIn('id_ot', $idsOt)
                ->whereRaw("UPPER(TRIM(proceso)) = ?", [self::PROCESO_CIERRE])
                ->select(
                    'id_ot',
                    DB::raw('SUM(resultado) as cantidad'),
                    DB::raw('MIN(fecha_proceso) as primera_fecha'),
                    DB::raw('MAX(fecha_proceso) as ultima_fecha')
                )
                ->groupBy('id_ot')
                ->get()
                ->keyBy('id_ot');
        }

        $fechaPedido = $pedido->fecha_pedido
            ? Carbon::parse($pedido->fecha_pedido)->startOfDay()
            : null;

        foreach ($ots as $ot) {
            $ingreso = $ingresos->get($ot->id_ot);

            $ot->cantidad_ingreso = min(
                (int) $ot->cantidad_orden,
                (int) ($ingreso->cantidad ?? 0)
            );
            $ot->fecha_ingreso = $ingreso->primera_fecha ?? null;
            $ot->fecha_ingreso_ultima = $ingreso->ultima_fecha ?? null;
            $ot->completo = $ingreso !== null;
            $ot->dias = null;
            $ot->ingreso_previo = false;

            if ($ot->completo && $fechaPedido && $ot->fecha_ingreso) {
                $fechaIngreso = Carbon::parse($ot->fecha_ingreso)->startOfDay();

                if ($fechaIngreso->lt($fechaPedido)) {
                    $ot->ingreso_previo = true;
                } else {
                    $ot->dias = $fechaPedido->diffInDays($fechaIngreso, false);
                }
            }
        }

        $totalOt = $ots->count();
        $completas = $ots->where('completo', true)->count();
        $cantidad = (int) $ots->sum('cantidad_orden');
        $cantidadIngreso = min($cantidad, (int) $ots->sum('cantidad_ingreso'));

        $fechasValidas = $ots->filter(function ($ot) {
            return $ot->completo && !$ot->ingreso_previo && !empty($ot->fecha_ingreso);
        })->pluck('fecha_ingreso')->filter();

        $ultimaFecha = $fechasValidas->max();

        $resumen = (object) [
            'ots' => $totalOt,
            'completas' => $completas,
            'pendientes' => max(0, $totalOt - $completas),
            'cantidad' => $cantidad,
            'cantidad_ingreso' => $cantidadIngreso,
            'porcentaje' => $totalOt > 0
                ? min(100, (int) round(($completas / $totalOt) * 100))
                : 0,
            'completo' => $totalOt > 0 && $completas >= $totalOt,
            'ultima_fecha' => $ultimaFecha,
            'dias' => ($fechaPedido && $ultimaFecha)
                ? $fechaPedido->diffInDays(Carbon::parse($ultimaFecha)->startOfDay(), false)
                : null,
            'dias_en_curso' => ($fechaPedido && $completas < $totalOt)
                ? max(0, $fechaPedido->diffInDays(Carbon::today(), false))
                : null,
        ];

        return view('seguimiento_pedidos_ingreso_terminacion.show', compact(
            'pedido',
            'ots',
            'resumen'
        ));
    }
}
