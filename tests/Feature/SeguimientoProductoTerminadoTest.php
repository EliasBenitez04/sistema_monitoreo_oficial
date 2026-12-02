<?php

namespace Tests\Feature;

use App\Http\Controllers\SeguimientoPedidoController;
use App\Models\User;
use App\Services\LogisticaConciliacionService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SeguimientoProductoTerminadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 12:00:00');
        $this->prepararConexion();

        Schema::create('ot', function (Blueprint $t) {
            $t->integer('id_ot')->primary();
            $t->integer('nro_ot');
            $t->string('codigo');
            $t->string('descripcion');
            $t->integer('cantidad_orden');
            $t->string('estado')->nullable();
        });
        Schema::create('ot_trazabilidad', function (Blueprint $t) {
            $t->increments('id_trazabilidad');
            $t->integer('id_ot');
            $t->string('proceso');
            $t->integer('resultado')->nullable();
            $t->dateTime('fecha_proceso');
        });
        Schema::create('seguimiento_pedido', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nro_pedido');
            $t->date('fecha_pedido')->nullable();
        });
        Schema::create('seguimiento_pedido_detalle', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('seguimiento_pedido_id');
            $t->integer('id_ot');
        });
        Schema::create('pedido_ot_cambios', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('pedido_id');
            $t->string('ot_anterior');
            $t->string('accion');
        });
        Schema::create('ot_logistica_detalle', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('id_ot');
            $t->integer('id_trazabilidad');
            $t->string('sucursal');
            $t->integer('cantidad');
        });
        (require database_path('migrations/2026_09_18_141900_create_ot_logistica_remisiones_table.php'))->up();

        foreach (range(1, 8) as $id) {
            DB::table('ot')->insert([
                'id_ot' => $id, 'nro_ot' => 31000 + $id,
                'codigo' => '06061789' . $id, 'descripcion' => 'Prenda ' . $id,
                'cantidad_orden' => 100, 'estado' => 'ACTIVO',
            ]);
        }
        $pt = 'TERMINACION - PRODUCTO TERMINADO';
        $this->movimiento(1, 'TERMINACION - TERMINACION', '2026-11-30', 100);
        $this->movimiento(1, $pt, '2026-12-01 08:00:00', 40);
        $this->movimiento(1, ' terminacion - producto terminado ', '2026-12-01 14:00:00', 10);
        $this->movimiento(1, $pt, '2026-12-02', 20);
        $this->movimiento(2, $pt, '2026-12-01', 30);
        $this->movimiento(3, $pt, '2026-12-01', 25);
        $this->movimiento(4, $pt, '2026-12-01', 15);
        $this->movimiento(5, $pt, '2026-12-01', 5);
        $this->movimiento(7, 'TERMINACION - TERMINACION', '2026-12-01', 80);
        $this->movimiento(8, $pt, '2026-11-28', 17);
        $this->pedido('T-1', '2026-11-29', [1, 6]);
        $this->pedido('t-2', '2026-11-30', [1]);
        $this->pedido('T-FUTURO', '2026-12-02', [3]);
        $this->pedido('IT-1', '2026-11-29', [4, 7]);
        $anulado = $this->pedido('T-ANULADO', '2026-11-29', [5]);
        DB::table('pedido_ot_cambios')->insert([
            'pedido_id' => $anulado, 'ot_anterior' => '31005', 'accion' => 'ANULAR',
        ]);
        $this->pedido('T-HISTORICO', '2026-12-01', [8]);

        $this->withoutMiddleware();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $usuario = \Mockery::mock(User::class)->makePartial();
        $usuario->shouldReceive('hasRole')->andReturn(false);
        $usuario->shouldReceive('checkPermissionTo')->andReturn(true);
        $usuario->id = 99;
        $usuario->name = 'Operador';
        $this->actingAs($usuario);
        Gate::before(fn () => true);
    }

    protected function prepararConexion(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function movimiento(int $ot, string $proceso, string $fecha, int $cantidad): int
    {
        return (int) DB::table('ot_trazabilidad')->insertGetId([
            'id_ot' => $ot, 'proceso' => $proceso,
            'fecha_proceso' => Carbon::parse($fecha)->format('Y-m-d H:i:s'), 'resultado' => $cantidad,
        ], 'id_trazabilidad');
    }

    private function pedido(string $numero, string $fecha, array $ots): int
    {
        $id = (int) DB::table('seguimiento_pedido')->insertGetId([
            'nro_pedido' => $numero, 'fecha_pedido' => $fecha,
        ]);
        foreach ($ots as $ot) {
            DB::table('seguimiento_pedido_detalle')->insert([
                'seguimiento_pedido_id' => $id, 'id_ot' => $ot,
            ]);
        }
        return $id;
    }

    private function diario(array $filtros = [])
    {
        return $this->get('/seguimiento-terminacion/seguimiento-diario?' . http_build_query(
            array_merge(['fecha' => '2026-12-01', 'mes' => '2026-12'], $filtros)
        ));
    }

    public function test_suma_todos_los_pases_pt_sin_multiplicar_prendas_por_pedido(): void
    {
        $r = $this->diario()->assertOk();
        $this->assertSame(125, $r->viewData('resumen')->prendas_salida);
        $this->assertSame(5, $r->viewData('resumen')->salidas_reales);
        $primera = $r->viewData('salidas')->firstWhere('id_ot', 1);
        $this->assertSame(50, (int) $primera->resultado_dia);
        $this->assertSame(2, (int) $primera->eventos_dia);
        $this->assertCount(2, $primera->pedidos_vigentes);
        $mes = $r->viewData('resumenMensual');
        $this->assertSame(145, $mes->prendas_salida);
        $this->assertSame(5, $mes->ots_unicas);
        $this->assertSame(6, $mes->registros_ot_dia);
        $this->assertSame(70, $mes->prendas_con_pedido);
        $this->assertSame(75, $mes->prendas_sin_pedido);
        $this->assertSame(145, (int) $r->viewData('diasGraficoIt')->sum('prendas'));
        $dia = $r->viewData('semanasCalendario')->flatten(1)->firstWhere('fecha', '2026-12-01');
        $this->assertSame(125, $dia->prendas_salida);
        $this->assertSame(5, $dia->ot_total);
        $r->assertSee('Control mensual y diario de Producto Terminado')
            ->assertSee('Gráficos de Producto Terminado')
            ->assertSee('CON PEDIDO T · PRENDAS')
            ->assertSee('action="http://localhost/seguimiento-terminacion/seguimiento-diario"', false)
            ->assertSee('ot=31001#resultado-busqueda-ot', false);
    }

    public function test_justifica_solo_pedidos_t_activos_existentes_en_la_fecha(): void
    {
        $r = $this->diario()->assertOk();
        $this->assertSame(1, $r->viewData('resumen')->salidas_con_pedido);
        $this->assertSame(4, $r->viewData('resumen')->salidas_sin_pedido);
        foreach ([2, 3, 4, 5] as $id) {
            $this->assertFalse($r->viewData('salidas')->firstWhere('id_ot', $id)->tiene_pedido);
        }
        $pendientes = $r->viewData('analisisPendientes');
        $this->assertSame(4, $pendientes->solicitadas);
        $this->assertSame(3, $pendientes->atendidas);
        $this->assertSame(1, $pendientes->pendientes);
        $this->assertSame(31006, (int) $r->viewData('otsPendientesIt')->first()->nro_ot);

        $this->movimiento(3, 'TERMINACION - PRODUCTO TERMINADO', '2026-12-02', 10);
        $nuevo = $this->diario(['fecha' => '2026-12-02'])->assertOk();
        $this->assertTrue($nuevo->viewData('salidas')->firstWhere('id_ot', 3)->tiene_pedido);
        $reemplazado = $this->pedido('T-REEMPLAZADO', '2026-11-29', [2]);
        DB::table('pedido_ot_cambios')->insert([
            'pedido_id' => $reemplazado, 'ot_anterior' => '31002', 'accion' => 'REEMPLAZAR',
        ]);
        $this->assertFalse($this->diario()->viewData('salidas')->firstWhere('id_ot', 2)->tiene_pedido);
    }

    public function test_ingreso_terminacion_conserva_su_proceso_y_pedidos_it(): void
    {
        $r = $this->get('/seguimiento-ingreso-terminacion/seguimiento-diario?fecha=2026-12-01')->assertOk();
        $this->assertSame('TERMINACION - TERMINACION', $r->viewData('procesoControl'));
        $this->assertSame('IT', $r->viewData('prefijoPedido'));
        $this->assertSame(80, $r->viewData('resumen')->prendas_salida);
        $this->assertSame(1, $r->viewData('resumen')->salidas_reales);
        $this->assertSame(31007, (int) $r->viewData('salidas')->first()->nro_ot);
        $this->assertSame(1, $r->viewData('resumen')->salidas_con_pedido);
        $r->assertSee('Gráficos de Ingreso Terminación')
            ->assertSee('CON PEDIDO IT · PRENDAS')
            ->assertSee('action="http://localhost/seguimiento-ingreso-terminacion/seguimiento-diario"', false);
    }

    public function test_fecha_inicial_usa_el_ultimo_pt_y_los_meses_sin_datos_renderizan(): void
    {
        $r = $this->get('/seguimiento-terminacion/seguimiento-diario')->assertOk();
        $this->assertSame('2026-12-02', $r->viewData('fechaControl')->format('Y-m-d'));
        $this->assertSame(20, $r->viewData('resumen')->prendas_salida);
        $vacio = $this->diario(['fecha' => '2027-01-01', 'mes' => '2027-01'])->assertOk();
        $this->assertSame(0, $vacio->viewData('resumenMensual')->prendas_salida);
        $this->assertFalse($vacio->viewData('analisisPendientes')->disponible);
        $vacio->assertSee('No hay OT registradas en TERMINACION - PRODUCTO TERMINADO');
        $invalido = $this->diario(['fecha' => 'invalida', 'mes' => 'invalido'])->assertOk();
        $this->assertSame('2026-12-02', $invalido->viewData('fechaControl')->format('Y-m-d'));
    }

    public function test_busqueda_historica_muestra_procesos_plan_envios_devoluciones_y_recepciones(): void
    {
        $traza = $this->movimiento(1, 'LOGISTICA - LOGISTICA Y DISTRIBUCION', '2026-12-03', 70);
        DB::table('ot_logistica_detalle')->insert([
            'id_ot' => 1, 'id_trazabilidad' => $traza, 'sucursal' => 'MALL', 'cantidad' => 30,
        ]);
        foreach ([[1, 4, 'CASA CENTRAL', 'MALL', 30], [4, 1, 'MALL', 'CASA CENTRAL', 5]] as $i => $datos) {
            DB::table('ot_logistica_remisiones')->insert([
                'id_ot' => 1, 'serie' => 'F', 'numero_remision' => (string) (100 + $i),
                'codigo' => '060617891', 'cantidad' => $datos[4],
                'cod_sucursal_salida' => $datos[0], 'cod_sucursal_destino' => $datos[1],
                'sucursal_salida' => $datos[2], 'sucursal_destino' => $datos[3],
                'fecha_remision' => '2026-12-04', 'fecha_creacion' => '2026-12-04',
                'fecha_recepcion' => '2026-12-05',
            ]);
        }
        $this->mock(LogisticaConciliacionService::class, function ($mock) {
            $mock->shouldReceive('conciliarPorIds')->once()->with([1])
                ->andReturn(collect([1 => (object) ['producto_terminado' => 70]]));
        });
        $r = $this->diario(['fecha' => '2026-11-01', 'mes' => '2026-11', 'ot' => '31001'])->assertOk();
        $consulta = $r->viewData('resultadoOt');
        $this->assertSame(10, $consulta->movimientos->count());
        foreach (['PROCESO', 'PLAN LOGÍSTICO', 'REMISIÓN CENTRAL', 'DEVOLUCIÓN', 'RECEPCIÓN'] as $tipo) {
            $this->assertTrue($consulta->movimientos->contains('tipo', $tipo));
        }
        $this->assertSame('T-1', $consulta->pedidos->first()->nro_pedido);
        $this->assertSame('2026-12-01', substr($consulta->primer_producto_terminado->fecha_proceso, 0, 10));
        $r->assertSee('Pedidos T asociados')->assertSee('PASE A PRODUCTO TERMINADO (PT)')
            ->assertSee('F-100')->assertSee('F-101')
            ->assertSee('href="http://localhost/seguimiento-terminacion/1"', false);
        $this->diario(['ot' => 'no-valida'])->assertOk()->assertSee('Ingresá un número de OT válido');
        $this->diario(['ot' => '99999'])->assertOk()->assertSee('No se encontró la OT 99999');
    }

    public function test_ruta_resuelve_el_controlador_y_mantiene_los_permisos_del_modulo(): void
    {
        $route = app('router')->getRoutes()->getByName('seguimiento-terminacion.seguimiento-diario');
        $this->assertSame('seguimiento-terminacion/seguimiento-diario', $route->uri());
        $this->assertSame(SeguimientoPedidoController::class . '@seguimientoDiario', $route->getActionName());
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('permission:ot dashboard', $route->gatherMiddleware());
    }
}
