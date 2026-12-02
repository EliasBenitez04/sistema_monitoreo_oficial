<?php

namespace App\Services;

use App\Support\PromedioDiarioProduccion;
use App\Support\UltimoProcesoOt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SeguimientoDiarioTerminacionService
{
    /**
     * Calendario y consulta histórica del hito de ingreso o producto terminado.
     *
     * La fecha se elige directamente desde un calendario. Para esa fecha se
     * muestran todas las OT registradas en el proceso objetivo y se cruza cada
     * una contra los pedidos del tipo correspondiente existentes hasta ese día.
     */
    public function mostrar(Request $request, bool $productoTerminado = false)
    {
        $prefijoPedido = $productoTerminado ? 'T' : 'IT';
        $procesoControl = $productoTerminado
            ? 'TERMINACION - PRODUCTO TERMINADO'
            : 'TERMINACION - TERMINACION';
        $siglaProceso = $productoTerminado ? 'PT' : 'T-T';
        $tituloControl = $productoTerminado ? 'Producto Terminado' : 'Ingreso Terminación';
        $rutaBase = $productoTerminado ? 'seguimiento-terminacion' : 'seguimiento-ingreso-terminacion';

        $ultimaFechaProceso = DB::table('ot_trazabilidad')
            ->whereRaw(
                "UPPER(TRIM(proceso)) = ?",
                [$procesoControl]
            )
            ->max('fecha_proceso');

        $fechaInput = trim((string) $request->input('fecha', ''));

        try {
            if ($fechaInput !== '') {
                $fechaControl = Carbon::createFromFormat(
                    '!Y-m-d',
                    $fechaInput
                )->startOfDay();
            } elseif ($ultimaFechaProceso) {
                $fechaControl = Carbon::parse(
                    $ultimaFechaProceso
                )->startOfDay();
            } else {
                $fechaControl = Carbon::today();
            }
        } catch (\Exception $e) {
            $fechaControl = $ultimaFechaProceso
                ? Carbon::parse($ultimaFechaProceso)->startOfDay()
                : Carbon::today();
        }

        $fechaControlTexto = $fechaControl->format('Y-m-d');

        /*
         * Estas son las OT que realmente figuran en el sistema original como
         * el proceso controlado en la fecha elegida.
         *
         * No filtramos por pedido: primero tomamos la salida real del día y
         * después verificamos si cada OT estaba solicitada.
         */
        $salidas = DB::table('ot_trazabilidad as tr')
            ->join('ot as o', 'o.id_ot', '=', 'tr.id_ot')
            ->whereRaw(
                "UPPER(TRIM(tr.proceso)) = ?",
                [$procesoControl]
            )
            ->whereDate(
                'tr.fecha_proceso',
                $fechaControlTexto
            )
            ->select(
                'o.id_ot',
                'o.nro_ot',
                'o.codigo',
                'o.descripcion',
                'o.cantidad_orden',
                DB::raw(
                    'SUM(COALESCE(tr.resultado, 0)) as resultado_dia'
                ),
                DB::raw(
                    'MIN(tr.fecha_proceso) as primera_salida_dia'
                ),
                DB::raw(
                    'COUNT(*) as eventos_dia'
                )
            )
            ->groupBy(
                'o.id_ot',
                'o.nro_ot',
                'o.codigo',
                'o.descripcion',
                'o.cantidad_orden'
            )
            ->orderBy('o.nro_ot')
            ->get();

        $idsSalida = $salidas
            ->pluck('id_ot')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values();

        /*
         * Buscar a qué pedido del tipo seleccionado pertenece cada OT.
         *
         * Para justificar una salida, el pedido debe existir en la fecha
         * seleccionada. Si la OT fue incluida recién en un pedido posterior,
         * para este control sigue siendo una salida SIN PEDIDO.
         */
        $pedidosPorOt = $this->pedidosPorOt($idsSalida, $prefijoPedido);

        $salidas = $salidas
            ->map(function ($salida) use (
                $pedidosPorOt,
                $fechaControlTexto
            ) {
                $pedidosVigentes = collect(
                    $pedidosPorOt->get(
                        (int) $salida->id_ot,
                        collect()
                    )
                )
                    ->filter(function ($item) use (
                        $fechaControlTexto
                    ) {
                        if (!$item->fecha_pedido) {
                            return false;
                        }

                        return date(
                            'Y-m-d',
                            strtotime($item->fecha_pedido)
                        ) <= $fechaControlTexto;
                    })
                    ->map(function ($item) {
                        return (object) [
                            'id' => (int) $item->pedido_id,
                            'nro' => $item->nro_pedido,
                            'fecha' => date(
                                'Y-m-d',
                                strtotime($item->fecha_pedido)
                            ),
                        ];
                    })
                    ->unique(function ($item) {
                        return $item->id;
                    })
                    ->values();

                $salida->pedidos_vigentes = $pedidosVigentes;
                $salida->tiene_pedido = $pedidosVigentes->isNotEmpty();

                return $salida;
            })
            ->values();

        $salidasConPedido = $salidas
            ->where('tiene_pedido', true)
            ->values();

        $salidasSinPedido = $salidas
            ->where('tiene_pedido', false)
            ->values();

        $resumen = (object) [
            'salidas_reales' => $salidas->count(),
            'salidas_con_pedido' => $salidasConPedido->count(),
            'salidas_sin_pedido' => $salidasSinPedido->count(),
            'prendas_programadas' => (int) $salidas->sum(
                'cantidad_orden'
            ),
            'prendas_salida' => (int) $salidas->sum(
                'resultado_dia'
            ),
            'porcentaje_justificado' => $salidas->count() > 0
                ? round(
                    (
                        $salidasConPedido->count()
                        / $salidas->count()
                    ) * 100,
                    1
                )
                : 0,
        ];

        /*
         * Dashboard mensual.
         *
         * Se toma exactamente la misma fuente que el control diario:
         * el proceso controlado. Cada combinación OT/día se cruza contra
         * los pedidos del tipo seleccionado que ya existían en la fecha de esa salida.
         */
        $mesInput = trim((string) $request->input('mes', ''));

        try {
            $mesControl = $mesInput !== ''
                ? Carbon::createFromFormat('!Y-m', $mesInput)->startOfMonth()
                : $fechaControl->copy()->startOfMonth();
        } catch (\Exception $e) {
            $mesControl = $fechaControl->copy()->startOfMonth();
        }

        $inicioMes = $mesControl->copy()->startOfMonth();
        $finMes = $mesControl->copy()->endOfMonth();

        $salidasMes = DB::table('ot_trazabilidad as tr')
            ->join('ot as o', 'o.id_ot', '=', 'tr.id_ot')
            ->whereRaw(
                "UPPER(TRIM(tr.proceso)) = ?",
                [$procesoControl]
            )
            ->whereBetween(
                'tr.fecha_proceso',
                [
                    $inicioMes->copy()->startOfDay()->format('Y-m-d H:i:s'),
                    $finMes->copy()->endOfDay()->format('Y-m-d H:i:s'),
                ]
            )
            ->select(
                DB::raw('DATE(tr.fecha_proceso) as fecha_salida'),
                'o.id_ot',
                'o.nro_ot',
                'o.codigo',
                'o.descripcion',
                'o.cantidad_orden',
                DB::raw(
                    'SUM(COALESCE(tr.resultado, 0)) as resultado_dia'
                )
            )
            ->groupBy(
                DB::raw('DATE(tr.fecha_proceso)'),
                'o.id_ot',
                'o.nro_ot',
                'o.codigo',
                'o.descripcion',
                'o.cantidad_orden'
            )
            ->orderBy(
                DB::raw('DATE(tr.fecha_proceso)')
            )
            ->orderBy('o.nro_ot')
            ->get();

        $idsSalidaMes = $salidasMes
            ->pluck('id_ot')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values();

        $pedidosMesPorOt = $this->pedidosPorOt($idsSalidaMes, $prefijoPedido);

        $salidasMes = $salidasMes
            ->map(function ($salida) use ($pedidosMesPorOt) {
                $fechaSalida = date(
                    'Y-m-d',
                    strtotime($salida->fecha_salida)
                );

                $pedidosVigentes = collect(
                    $pedidosMesPorOt->get(
                        (int) $salida->id_ot,
                        collect()
                    )
                )
                    ->filter(function ($item) use ($fechaSalida) {
                        if (!$item->fecha_pedido) {
                            return false;
                        }

                        return date(
                            'Y-m-d',
                            strtotime($item->fecha_pedido)
                        ) <= $fechaSalida;
                    })
                    ->map(function ($item) {
                        return (object) [
                            'id' => (int) $item->pedido_id,
                            'nro' => $item->nro_pedido,
                            'fecha' => date(
                                'Y-m-d',
                                strtotime($item->fecha_pedido)
                            ),
                        ];
                    })
                    ->unique(function ($item) {
                        return $item->id;
                    })
                    ->values();

                $salida->fecha_salida = $fechaSalida;
                $salida->pedidos_vigentes = $pedidosVigentes;
                $salida->tiene_pedido = $pedidosVigentes->isNotEmpty();

                return $salida;
            })
            ->values();

        $salidasMesPorFecha = $salidasMes->groupBy('fecha_salida');

        $resumenMensual = (object) [
            'dias_con_salida' => $salidasMesPorFecha->count(),
            'registros_ot_dia' => $salidasMes->count(),
            'ots_unicas' => $salidasMes
                ->pluck('id_ot')
                ->unique()
                ->count(),
            'salidas_con_pedido' => $salidasMes
                ->where('tiene_pedido', true)
                ->count(),
            'salidas_sin_pedido' => $salidasMes
                ->where('tiene_pedido', false)
                ->count(),
            // Una misma OT con movimientos en varios días se cuenta una sola vez
            // en cada categoría; registros OT/día siguen auditables por separado.
            'ots_con_pedido' => $salidasMes->where('tiene_pedido', true)
                ->pluck('id_ot')->unique()->count(),
            'ots_sin_pedido' => $salidasMes->where('tiene_pedido', false)
                ->pluck('id_ot')->unique()->count(),
            'prendas_salida' => (int) $salidasMes->sum('resultado_dia'),
            'prendas_con_pedido' => (int) $salidasMes
                ->where('tiene_pedido', true)
                ->sum('resultado_dia'),
            'prendas_sin_pedido' => (int) $salidasMes
                ->where('tiene_pedido', false)
                ->sum('resultado_dia'),
            'porcentaje_justificado' => $salidasMes->count() > 0
                ? round(
                    (
                        $salidasMes
                            ->where('tiene_pedido', true)
                            ->count()
                        / $salidasMes->count()
                    ) * 100,
                    1
                )
                : 0,
        ];

        // Efectividad del volumen: prendas con pedido del tipo seleccionado / prendas procesadas.
        $resumenMensual->efectividad_prendas = $resumenMensual->prendas_salida > 0
            ? round(100 * $resumenMensual->prendas_con_pedido / $resumenMensual->prendas_salida, 1)
            : 0;

        /*
         * Serie diaria del gráfico para el proceso controlado.
         * Se usan las MISMAS remisiones del hito y la misma relación
         * con pedidos del tipo seleccionado que ya alimentan el calendario. No consultar
         * nuevamente ni mezclar con TERMINACION - INGRESO TERMINACION.
         */
        $diasGraficoIt = collect();
        $cursorGrafico = $inicioMes->copy();
        while ($cursorGrafico->lte($finMes)) {
            $diaFecha = $cursorGrafico->format('Y-m-d');
            $movimientosFecha = collect($salidasMesPorFecha->get($diaFecha, collect()));
            $diasGraficoIt->push((object) [
                'fecha' => $diaFecha,
                'habil' => $cursorGrafico->isWeekday(),
                'prendas' => (int) $movimientosFecha->sum('resultado_dia'),
            ]);
            $cursorGrafico->addDay();
        }

        $totalHabilesIt = $diasGraficoIt->where('habil', true)->count();
        $ultimaSalidaMes = $salidasMes->max('fecha_salida');
        $corteGraficoIt = $ultimaSalidaMes
            ? Carbon::parse($ultimaSalidaMes)->startOfDay()
            : null;

        // Un mes histórico cerrado incluye también los días hábiles en
        // cero posteriores a la última salida; un mes actual solo llega
        // hasta el último dato importado.
        if ($corteGraficoIt && $finMes->lt(Carbon::today()->startOfMonth())) {
            $corteGraficoIt = $finMes->copy()->startOfDay();
        }

        $historicoGrafico = PromedioDiarioProduccion::calcular(
            $diasGraficoIt->map(function ($dia) {
                return [
                    'fecha' => $dia->fecha,
                    'prendas' => $dia->prendas,
                    'habil' => $dia->habil,
                ];
            })->all(),
            $corteGraficoIt ? $corteGraficoIt->format('Y-m-d') : null,
            $totalHabilesIt
        );

        $diasGraficoIt = $diasGraficoIt->map(function ($dia) use ($historicoGrafico) {
            foreach ($historicoGrafico[$dia->fecha] as $campo => $valor) {
                $dia->{$campo} = $valor;
            }
            return $dia;
        });

        /*
         * Oportunidad de atención de pedidos del tipo seleccionado.
         * Corte para mes actual = última fecha importada del proceso; para meses
         * cerrados = último día del mes. No se incluyen pedidos futuros.
         * Una OT en varios pedidos cuenta una sola vez.
         * Una salida previa al pedido no se trata como OT pendiente.
         */
        // Los pedidos se evalúan hasta hoy si el mes seleccionado es el actual.
        // El corte de movimientos sigue independiente para el calendario y la proyección.
        $hoyPedidos = Carbon::today()->startOfDay();
        $cortePendientes = $mesControl->format('Y-m') === $hoyPedidos->format('Y-m')
            ? $hoyPedidos
            : ($inicioMes->gt($hoyPedidos) ? null : $finMes->copy()->startOfDay());
        $otsPendientesIt = collect();
        $analisisPendientes = (object) [
            'disponible' => $cortePendientes !== null,
            'fecha_corte' => $cortePendientes,
            'solicitadas' => 0,
            'atendidas' => 0,
            'pendientes' => 0,
            'sin_pedido_mes' => (int) $resumenMensual->salidas_sin_pedido,
            'oportunidad' => 0,
            'porcentaje_atencion' => 0,
        ];

        if ($cortePendientes) {
            $fechaLimite = $cortePendientes->format('Y-m-d');
            $otPedidos = DB::table('seguimiento_pedido_detalle as d')
                ->join('seguimiento_pedido as p', 'p.id', '=', 'd.seguimiento_pedido_id')
                ->join('ot as o', 'o.id_ot', '=', 'd.id_ot')
                ->whereRaw('UPPER(p.nro_pedido) LIKE ?', [$prefijoPedido . '%'])
                ->whereNotNull('p.fecha_pedido')
                ->whereDate('p.fecha_pedido', '<=', $fechaLimite)
                // Mostrar únicamente vínculos activos: una importación anterior
                // pudo haber recreado una OT anulada o reemplazada.
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('pedido_ot_cambios as c')
                        ->whereColumn('c.pedido_id', 'p.id')
                        ->whereRaw('c.ot_anterior = CAST(o.nro_ot AS TEXT)')
                        ->whereIn('c.accion', ['ANULAR', 'REEMPLAZAR']);
                })
                ->select('o.id_ot', 'o.nro_ot', 'o.descripcion', 'o.cantidad_orden',
                    'p.nro_pedido', 'p.fecha_pedido')
                ->get()->groupBy('id_ot');

            $idsPedidosActivos = $otPedidos->keys()->all();
            $primerHito = empty($idsPedidosActivos) ? collect()
                : DB::table('ot_trazabilidad')
                    ->whereIn('id_ot', $idsPedidosActivos)
                    ->whereRaw("UPPER(TRIM(proceso)) = ?", [$procesoControl])
                    ->whereDate('fecha_proceso', '<=', $fechaLimite)
                    ->select('id_ot', DB::raw('MIN(fecha_proceso) as primera_fecha'))
                    ->groupBy('id_ot')
                    ->pluck('primera_fecha', 'id_ot');

            $otsPendientesIt = $otPedidos->map(function ($pedidosOt, $idOt) use ($primerHito) {
                $primeraFecha = $primerHito->get($idOt);
                $base = $pedidosOt->first();
                return (object) [
                    'nro_ot' => $base->nro_ot,
                    'descripcion' => $base->descripcion,
                    'cantidad_orden' => (int) $base->cantidad_orden,
                    'pedidos' => $pedidosOt->pluck('nro_pedido')->unique()->implode(', '),
                    'atendida' => $primeraFecha !== null,
                ];
            })->values();

            $otsPendientes = $otsPendientesIt->where('atendida', false)->values();
            $analisisPendientes->solicitadas = $otsPendientesIt->count();
            $analisisPendientes->atendidas = $otsPendientesIt->where('atendida', true)->count();
            $analisisPendientes->pendientes = $otsPendientes->count();
            $analisisPendientes->oportunidad = min(
                $analisisPendientes->pendientes,
                $analisisPendientes->sin_pedido_mes
            );
            $analisisPendientes->porcentaje_atencion = $analisisPendientes->solicitadas > 0
                ? round($analisisPendientes->atendidas * 100 / $analisisPendientes->solicitadas, 1)
                : 0;
            $otsPendientesIt = $otsPendientes->sortBy('nro_ot')->values();
        }

        $inicioCalendario = $inicioMes
            ->copy()
            ->startOfWeek(Carbon::MONDAY);

        $finCalendario = $finMes
            ->copy()
            ->endOfWeek(Carbon::SUNDAY);

        $semanasCalendario = collect();
        $semanaActual = collect();
        $cursor = $inicioCalendario->copy();

        while ($cursor->lte($finCalendario)) {
            $fechaDia = $cursor->format('Y-m-d');
            $itemsDia = collect(
                $salidasMesPorFecha->get(
                    $fechaDia,
                    collect()
                )
            );

            $conPedidoDia = $itemsDia
                ->where('tiene_pedido', true)
                ->count();

            $sinPedidoDia = $itemsDia
                ->where('tiene_pedido', false)
                ->count();

            $pedidosDia = $itemsDia
                ->flatMap(function ($item) {
                    return $item->pedidos_vigentes
                        ->pluck('nro')
                        ->all();
                })
                ->unique()
                ->sort()
                ->values();

            $semanaActual->push((object) [
                'fecha' => $fechaDia,
                'numero' => (int) $cursor->format('j'),
                'es_mes' => $cursor->month === $mesControl->month,
                'es_hoy' => $fechaDia === Carbon::today()->format('Y-m-d'),
                'seleccionado' => $fechaDia === $fechaControlTexto,
                'ot_total' => $itemsDia->count(),
                'con_pedido' => $conPedidoDia,
                'sin_pedido' => $sinPedidoDia,
                'prendas_salida' => (int) $itemsDia->sum('resultado_dia'),
                'pedidos' => $pedidosDia,
            ]);

            if ($semanaActual->count() === 7) {
                $semanasCalendario->push($semanaActual);
                $semanaActual = collect();
            }

            $cursor->addDay();
        }

        // Consulta por OT independiente de la fecha y mes del calendario.
        $numeroOtBuscado = trim((string) $request->query('ot', ''));
        $resultadoOt = null;
        $errorOt = null;
        if ($numeroOtBuscado !== '') {
            if (!ctype_digit($numeroOtBuscado) || strlen($numeroOtBuscado) > 12) {
                $errorOt = 'Ingresá un número de OT válido (solo números).';
            } else {
                $resultadoOt = $this->buscarOtConMovimientos((int) $numeroOtBuscado, $prefijoPedido);
                if (!$resultadoOt) {
                    $errorOt = 'No se encontró la OT ' . $numeroOtBuscado . '.';
                }
            }
        }

        return view(
            'seguimiento_pedidos_ingreso_terminacion.seguimiento_diario',
            compact(
                'productoTerminado', 'prefijoPedido', 'procesoControl',
                'siglaProceso', 'tituloControl', 'rutaBase',
                'numeroOtBuscado', 'resultadoOt', 'errorOt',
                'fechaControl',
                'salidas',
                'resumen',
                'mesControl',
                'resumenMensual',
                'diasGraficoIt',
                'totalHabilesIt',
                'analisisPendientes',
                'otsPendientesIt',
                'semanasCalendario',
                'salidasMesPorFecha'
            )
        );
    }

    /**
     * Pedidos activos, sin multiplicar movimientos por cada pedido asociado.
     * La vigencia por fecha se aplica al evaluar cada salida diaria.
     */
    private function pedidosPorOt(Collection $idsOt, string $prefijoPedido): Collection
    {
        if ($idsOt->isEmpty()) {
            return collect();
        }

        return DB::table('seguimiento_pedido_detalle as spd')
            ->join('seguimiento_pedido as sp', 'sp.id', '=', 'spd.seguimiento_pedido_id')
            ->join('ot as o', 'o.id_ot', '=', 'spd.id_ot')
            ->whereIn('spd.id_ot', $idsOt->all())
            ->whereRaw('UPPER(sp.nro_pedido) LIKE ?', [$prefijoPedido . '%'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('pedido_ot_cambios as c')
                    ->whereColumn('c.pedido_id', 'sp.id')
                    ->whereRaw('c.ot_anterior = CAST(o.nro_ot AS TEXT)')
                    ->whereIn('c.accion', ['ANULAR', 'REEMPLAZAR']);
            })
            ->select('spd.id_ot', 'sp.id as pedido_id', 'sp.nro_pedido', 'sp.fecha_pedido')
            ->orderBy('sp.fecha_pedido')
            ->orderBy('sp.id')
            ->get()
            ->groupBy('id_ot');
    }

    /**
     * Busca el recorrido histórico completo de una OT por número.
     * No cambia las reglas ni los KPI del seguimiento diario/mensual.
     */
    private function buscarOtConMovimientos(int $numeroOt, string $prefijoPedido): ?object
    {
        $ot = DB::table('ot')
            ->where('nro_ot', $numeroOt)
            ->first(['id_ot','nro_ot','codigo','descripcion','cantidad_orden','estado']);

        if (!$ot) {
            return null;
        }

        $idOt = (int) $ot->id_ot;
        $trazabilidad = DB::table('ot_trazabilidad')
            ->where('id_ot', $idOt)
            ->orderBy('fecha_proceso')
            ->orderBy('id_trazabilidad')
            ->get(['id_trazabilidad','proceso','resultado','fecha_proceso']);

        $ultimoProceso = UltimoProcesoOt::ultimo($trazabilidad);
        $primeraTerminacion = $trazabilidad->first(function ($item) {
            return strtoupper(trim((string) $item->proceso)) === 'TERMINACION - TERMINACION';
        });

        $primerProductoTerminado = $trazabilidad->first(function ($item) {
            return strtoupper(trim((string) $item->proceso)) === 'TERMINACION - PRODUCTO TERMINADO';
        });

        $pedidos = DB::table('seguimiento_pedido_detalle as d')
            ->join('seguimiento_pedido as p', 'p.id', '=', 'd.seguimiento_pedido_id')
            ->where('d.id_ot', $idOt)
            ->whereRaw('UPPER(p.nro_pedido) LIKE ?', [$prefijoPedido . '%'])
            ->select('p.id','p.nro_pedido','p.fecha_pedido')
            ->distinct()
            ->orderBy('p.fecha_pedido')
            ->orderBy('p.id')
            ->get();

        $idsAnulados = collect();
        if ($pedidos->isNotEmpty() && Schema::hasTable('pedido_ot_cambios')) {
            $idsAnulados = DB::table('pedido_ot_cambios')
                ->whereIn('pedido_id', $pedidos->pluck('id')->all())
                ->where('ot_anterior', (string) $ot->nro_ot)
                ->whereIn('accion', ['ANULAR','REEMPLAZAR'])
                ->pluck('pedido_id')->map(function ($id) { return (int) $id; });
        }
        foreach ($pedidos as $pedido) {
            $pedido->vigente = !$idsAnulados->contains((int) $pedido->id);
        }

        $plan = Schema::hasTable('ot_logistica_detalle')
            ? DB::table('ot_logistica_detalle as d')
                ->leftJoin('ot_trazabilidad as t',
                    't.id_trazabilidad', '=', 'd.id_trazabilidad')
                ->where('d.id_ot', $idOt)
                ->orderBy('t.fecha_proceso')
                ->orderBy('d.id')
                ->get(['d.id','d.sucursal','d.cantidad','t.fecha_proceso'])
            : collect();

        // Solamente movimientos asociados a la OT de forma segura.
        // Remisiones sin id_ot no se atribuyen a una OT arbitraria.
        $remisiones = Schema::hasTable('ot_logistica_remisiones')
            ? DB::table('ot_logistica_remisiones')
                ->where('id_ot', $idOt)
                ->orderByRaw('COALESCE(fecha_remision, fecha_creacion) ASC')
                ->orderBy('serie')
                ->orderBy('numero_remision')
                ->orderBy('id')
                ->get(['id','id_ot','serie','numero_remision','codigo',
                    'cantidad','fecha_remision','fecha_creacion','fecha_recepcion',
                    'cod_sucursal_salida','sucursal_salida','cod_sucursal_destino',
                    'sucursal_destino'])
            : collect();

        // Destinos documentados por despachos desde Casa Central.
        // No es stock físico del local: puede haber ventas y redistribuciones.
        $destinosRemitidos = $remisiones
            ->filter(function ($r) {
                $origen = strtoupper(trim((string) $r->sucursal_salida));
                return (int) $r->cod_sucursal_destino !== 1
                    && ((int) $r->cod_sucursal_salida === 1
                        || in_array($origen, ['CASA CENTRAL', 'MATRIZ'], true));
            })
            ->groupBy('cod_sucursal_destino')
            ->map(function ($lineas) {
                $primera = $lineas->first();
                $emitidas = (int) $lineas->sum('cantidad');
                $recibidas = (int) $lineas
                    ->filter(function ($r) { return !empty($r->fecha_recepcion); })
                    ->sum('cantidad');
                return (object) [
                    'sucursal' => $primera->sucursal_destino
                        ?: 'Sucursal ' . $primera->cod_sucursal_destino,
                    'emitidas' => $emitidas,
                    'recibidas' => $recibidas,
                    'en_transito' => max(0, $emitidas - $recibidas)
                ];
            })->sortBy('sucursal')->values();

        $conciliacion = app(\App\Services\LogisticaConciliacionService::class)
            ->conciliarPorIds([$idOt])->get($idOt);

        $movimientos = collect();
        foreach ($trazabilidad as $traza) {
            $movimientos->push((object) [
                'fecha' => $traza->fecha_proceso,
                'tipo' => 'PROCESO',
                'detalle' => $traza->proceso,
                'informacion' => 'Registro de trazabilidad',
                'cantidad' => (int) $traza->resultado,
                'documento' => null,
                'estado' => null
            ]);
        }
        foreach ($plan as $asignacion) {
            $movimientos->push((object) [
                'fecha' => $asignacion->fecha_proceso,
                'tipo' => 'PLAN LOGÍSTICO',
                'detalle' => 'Asignación a ' . $asignacion->sucursal,
                'informacion' => 'Plan por sucursal; no es salida física',
                'cantidad' => (int) $asignacion->cantidad,
                'documento' => null,
                'estado' => null
            ]);
        }
        foreach ($remisiones as $remision) {
            $origen = $remision->sucursal_salida ?: 'Suc. ' . $remision->cod_sucursal_salida;
            $destino = $remision->sucursal_destino ?: 'Suc. ' . $remision->cod_sucursal_destino;
            $retorno = (int) $remision->cod_sucursal_destino === 1
                && (int) $remision->cod_sucursal_salida !== 1;
            $central = (int) $remision->cod_sucursal_salida === 1
                && (int) $remision->cod_sucursal_destino !== 1;
            $tipo = $retorno ? 'DEVOLUCIÓN' : ($central ? 'REMISIÓN CENTRAL' : 'TRASLADO');
            $documento = $remision->serie . '-' . $remision->numero_remision;
            $info = $origen . ' → ' . $destino . ' · Código ' . $remision->codigo;

            $movimientos->push((object) [
                'fecha' => $remision->fecha_remision ?: $remision->fecha_creacion,
                'tipo' => $tipo,
                'detalle' => $origen . ' → ' . $destino,
                'informacion' => $info,
                'cantidad' => (int) $remision->cantidad,
                'documento' => $documento,
                'estado' => $remision->fecha_recepcion ? 'RECIBIDO' : 'EN TRÁNSITO'
            ]);
            if ($remision->fecha_recepcion) {
                $movimientos->push((object) [
                    'fecha' => $remision->fecha_recepcion,
                    'tipo' => 'RECEPCIÓN',
                    'detalle' => 'Recepción en ' . $destino,
                    'informacion' => $info,
                    'cantidad' => (int) $remision->cantidad,
                    'documento' => $documento,
                    'estado' => 'RECIBIDO'
                ]);
            }
        }

        $movimientos = $movimientos->sortBy(function ($item) {
            return (string) $item->fecha . '|'
                . ($item->tipo === 'RECEPCIÓN' ? '2' : '1');
        })->values();

        return (object) [
            'ot' => $ot,
            'pedidos' => $pedidos,
            'trazabilidad' => $trazabilidad,
            'plan' => $plan,
            'remisiones' => $remisiones,
            'destinos_remitidos' => $destinosRemitidos,
            'movimientos' => $movimientos,
            'ultimo_proceso' => $ultimoProceso,
            'primera_terminacion' => $primeraTerminacion,
            'primer_producto_terminado' => $primerProductoTerminado,
            'ultimo_movimiento' => $movimientos->last(),
            'ultima_remision' => $remisiones->last(),
            'conciliacion' => $conciliacion,
            'sin_vinculo_recuperado' => 0
        ];
    }

}
