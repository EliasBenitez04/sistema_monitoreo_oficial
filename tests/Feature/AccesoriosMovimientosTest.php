<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccesoriosStockService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccesoriosMovimientosTest extends TestCase
{
    private const PERIODO = ['desde' => '2026-01-15', 'hasta' => '2026-03-15'];
    private const CENTRAL = [1, 'CASA CENTRAL'];
    private const MALL = [4, 'MALL'];
    private const PINEDO = [14, 'PINEDO SHOPPING'];
    private const DEPOSITO = [99, 'DEPÓSITO DE INSUMOS'];

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('BTRIM', 'trim', 1);
        foreach ([
            '2023_12_10_202658_create_permission_tables.php',
            '2026_09_18_141900_create_ot_logistica_remisiones_table.php',
            '2026_10_08_140000_create_ventas_tables.php',
            '2026_10_26_090000_create_accesorios_tracking_tables.php',
            '2026_10_29_100000_create_accesorios_stock_ajustes_table.php',
        ] as $migracion) {
            (require database_path('migrations/' . $migracion))->up();
        }

        DB::table('accesorios_articulos')->insert([
            ['id' => 1, 'codigo' => '00123', 'descripcion' => 'Medias', 'linea' => 'BEBÉ'],
            ['id' => 2, 'codigo' => '00123XL', 'descripcion' => '=1+1', 'linea' => 'JUVENIL'],
        ]);
        foreach ([['A', '2025-12-01', 10000, 30000], ['B', '2026-02-01', 14000, 36000],
            ['C', '2026-03-16', 99999, 99999]] as [$nro, $fecha, $costo, $precio]) {
            DB::table('accesorios_compras')->insert([
                'articulo_id' => 1, 'fco_nro' => $nro, 'fecha_envio' => $fecha,
                'cantidad_compra' => 20, 'costo_unitario' => $costo, 'precio_venta' => $precio,
            ]);
        }

        $this->remitir('1', self::DEPOSITO, self::CENTRAL, 20, '2025-12-02', '2025-12-03');
        $this->remitir('2', self::CENTRAL, self::PINEDO, 8, '2025-12-30', '2026-01-10');
        $this->remitir('3', self::CENTRAL, self::MALL, 5, '2026-01-31', '2026-02-02');
        $this->remitir('4', self::PINEDO, self::MALL, 2, '2026-02-09', '2026-02-09');
        $this->remitir('5', self::CENTRAL, self::MALL, 1, '2026-03-15', '2026-03-16');
        $this->remitir('6', self::MALL, self::MALL, 120, '2026-02-02', '2026-02-02');
        $this->remitir('7', self::CENTRAL, self::MALL, 102, '2026-03-16', null);
        $this->vender('FCR 1', 'PINEDO', '2026-01-11', 2, 60000);
        $this->vender('FCR 2', 'SHOPPING PINEDO', '2026-01-15', 2, 40000);
        $this->vender('NCR 3', 'PINEDO SHOPPING', '2026-02-06', -1, -20000);
        $this->vender('FCR 4', 'MALL', '2026-02-14', 2, 55000);
        $this->vender('FCR 5', 'MALL', '2026-03-16', 10, 99000);
        DB::table('accesorios_stock_ajustes')->insert([
            'accesorio_articulo_id' => 1, 'sucursal_key' => 'S:14', 'sucursal' => 'PINEDO SHOPPING',
            'saldo_anterior' => 5, 'saldo_nuevo' => 7, 'diferencia' => 2, 'fecha_ajuste' => '2026-02-08',
            'usuario_id' => 1,
        ]);
    }

    private function ingresar(string $rol): void
    {
        $usuario = new User(['name' => 'Prueba']);
        $usuario->id = 1;
        $usuario->setRelation('roles', collect([Role::create(['name' => $rol, 'guard_name' => 'web'])]));
        $this->actingAs($usuario);
    }

    private function remitir(string $numero, array $origen, array $destino, int $cantidad, string $fecha,
        ?string $recepcion, int $id = 1): void
    {
        DB::table('ot_logistica_remisiones')->insert([
            'accesorio_articulo_id' => $id, 'serie' => 'A', 'numero_remision' => $numero,
            'codigo' => $id === 1 ? '00123' : '00123XL', 'cantidad' => $cantidad,
            'fecha_remision' => $numero === '5' ? null : $fecha, 'fecha_creacion' => $fecha,
            'fecha_recepcion' => $recepcion, 'cod_sucursal_salida' => $origen[0],
            'sucursal_salida' => $origen[1], 'cod_sucursal_destino' => $destino[0],
            'sucursal_destino' => $destino[1],
        ]);
    }

    private function vender(string $documento, string $local, string $fecha, int $cantidad, int $monto): void
    {
        DB::table('ventas')->insert([
            'codigo' => ' 00123 ', 'local' => $local, 'fecha' => $fecha, 'cantidad' => $cantidad,
            'p_venta' => $monto, 'comprobante' => $documento, 'hash_linea' => sha1($documento),
        ]);
    }

    private function informe(array $filtros = [])
    {
        return $this->get(route('accesorios.movimientos', $filtros + self::PERIODO))->assertOk();
    }

    public function test_panel_y_movimientos_comparten_el_costo_al_corte(): void
    {
        $this->ingresar('ADMIN');
        DB::connection()->getPdo()->sqliteCreateFunction("TO_CHAR", static fn ($date, $format) => substr($date, 0, 7), 2);
        DB::connection()->getPdo()->sqliteCreateFunction("GREATEST", "max", 2);
        $panel = $this->get(route('accesorios.index', self::PERIODO))->assertOk();
        $panel->assertSee('Conciliación de inventario');
        $audit = $panel->viewData('auditoria');
        $this->assertEquals(0, $audit['diferencia']);
        $this->assertEquals(16, $audit['positivo'] + $audit['negativo']);
        $this->assertEquals(36000, $panel->viewData('costoEstimado'));
        $this->assertEquals(280000, $panel->viewData('comprasFiltradas')->inversion);
        $this->assertEquals(280000, $audit["brecha"]);
        $this->assertEquals(20, $audit["comparacion"][0]["cantidad"]);
        $this->assertEquals(192000, $audit['general']['saldo_gs']);
    }

    public function test_general_conserva_apertura_y_ultimo_cierre_y_no_duplica_los_traslados(): void
    {
        $this->ingresar('ADMIN');
        $r = $this->informe();
        $r->assertSee('Excel completo')->assertSee('Enero 2026')->assertSee('Medias')->assertSee('Gs 75.000');
        $total = $r->viewData('general');
        $this->assertSame(18, $total['inicial']);
        $this->assertSame(6, $total['enviadas']);
        $this->assertSame(0, $total['entradas']);
        $this->assertSame(0, $total['salidas']);
        $this->assertSame(-1, $total['internos']);
        $this->assertSame(3, $total['ventas']);
        $this->assertSame(75000.0, $total['ventas_gs']);
        $this->assertSame(2, $total['ajuste']);
        $this->assertSame(16, $total['saldo']);
        $this->assertSame(1, $total['transito']);
        $this->assertSame(72000.0, $total['enviadas_gs']);
        $this->assertSame(192000.0, $total['saldo_gs']);
        $this->assertSame(528000.0, $total['potencial']);
        $meses = $r->viewData('meses');
        $this->assertSame([18, 11, 17], array_column($meses, 'inicial'));
        $this->assertSame([11, 17, 16], array_column($meses, 'saldo'));
        $this->assertSame([5, 0, 1], array_column($meses, 'transito'));
        $this->assertSame([132000.0, 204000.0, 192000.0], array_column($meses, 'saldo_gs'));
        $this->assertSame(1, $r->viewData('sinDatos'));
        $this->assertSame(1, $r->viewData('articulos')->total());
        foreach (['2026-01-31', '2026-02-28', '2026-03-15'] as $corte) {
            $previo = app(AccesoriosStockService::class)->calcular([1], $corte);
            $this->assertSame($previo['porCodigo'][1]->saldo, $meses[substr($corte, 0, 7)]['saldo']);
        }
    }

    public function test_central_locales_y_sucursal_con_alias_y_detalle_mensual(): void
    {
        $this->ingresar('visualizador_accesorios');
        $locales = $this->informe(['sucursal' => '__locales'])->viewData('general');
        $this->assertSame(6, $locales['inicial']);
        $this->assertSame(5, $locales['entradas']);
        $this->assertSame(60000.0, $locales['entradas_gs']);
        $this->assertSame(10, $locales['saldo']);
        $central = $this->informe(['sucursal' => 'CENTRAL'])->viewData('general');
        $this->assertSame(6, $central['salidas']);
        $this->assertSame(6, $central['saldo']);
        $pedido = $this->informe(['sucursal' => 'PINEDO', 'mes' => '2026-02',
            'fco' => 'A', 'fecha_envio' => '2025-12-01', 'linea' => 'BEBÉ', 'buscar' => 'medi']);
        $pedido->assertDontSee('Excel completo')->assertSee('Por artículo · Febrero 2026');
        $fila = $pedido->viewData('articulos')->items()[0];
        $this->assertSame(4, $fila['inicial']);
        $this->assertSame(0, $fila['enviadas']);
        $this->assertSame(2, $fila['salidas']);
        $this->assertSame(24000.0, $fila['salidas_gs']);
        $this->assertSame(-1, $fila['ventas']);
        $this->assertSame(-20000.0, $fila['ventas_gs']);
        $this->assertSame(5, $fila['saldo']);
        $this->assertSame(60000.0, $fila['saldo_gs']);
        $this->assertSame(1, $pedido->viewData('general')['ventas']);
        $mall = $this->informe(['sucursal' => 'MALL'])->viewData('meses');
        $this->assertSame([0, 7, 0], array_column($mall, 'entradas'));
        $this->assertSame([0, 5, 5], array_column($mall, 'saldo'));
        $this->assertSame([5, 0, 1], array_column($mall, 'transito'));
    }

    public function test_saldo_sin_compra_no_oculta_negativos_y_arrastra_meses_sin_movimientos(): void
    {
        $this->ingresar('ADMIN');
        $this->remitir('8', self::DEPOSITO, self::CENTRAL, 4, '2026-01-16', '2026-01-17', 2);
        $r = $this->informe();
        $this->assertSame(4, $r->viewData('general')['entradas']);
        $this->assertSame(20, $r->viewData('general')['saldo']);
        $this->assertNull($r->viewData('general')['saldo_gs']);
        $cortes = $this->informe(['buscar' => '00123XL'])->viewData('meses');
        $this->assertSame([4, 4, 4], array_column($cortes, 'saldo'));
        $this->assertSame([4, 0, 0], array_column($cortes, 'entradas'));
        $this->remitir('9', self::CENTRAL, self::MALL, 9, '2026-02-01', null, 2);
        $negativo = $this->informe(['buscar' => '00123XL']);
        $this->assertSame(-5, $negativo->viewData('general')['saldo']);
        $this->assertSame(9, $negativo->viewData('general')['transito']);
        $negativo->assertSee('1 con saldo negativo');
        $this->informe(['fco' => 'SIN-COINCIDENCIAS'])->assertSee('No hay artículos');
    }

    public function test_valida_fechas_y_mantiene_exportacion_reservada_a_admin(): void
    {
        $this->getJson(route('accesorios.movimientos'))->assertUnauthorized();
        $this->ingresar('visualizador_accesorios');
        $this->get(route('accesorios.movimientos.exportar'))->assertForbidden();
        $this->getJson(route('accesorios.movimientos', ['mes' => '2026-04'] + self::PERIODO))->assertStatus(422);
        $this->getJson(route('accesorios.movimientos', ['hasta' => '2026-01-14'] + self::PERIODO))->assertStatus(422);
        $this->ingresar('OTRO');
        $this->getJson(route('accesorios.movimientos'))->assertForbidden();
    }

    public function test_recepcion_de_otro_anio_y_corte_sin_historial_se_distinguen_de_saldo_cero(): void
    {
        $this->ingresar('ADMIN');
        $this->informe(['buscar' => '00123XL'])->assertSee('No hay datos para calcular el saldo')
            ->assertViewHas('general', fn ($fila) => $fila['saldo'] === null);
        $meses = $this->informe(['desde' => '2025-11-01', 'hasta' => '2026-01-14', 'sucursal' => 'PINEDO'])
            ->viewData('meses');
        $this->assertSame(['2025-11', '2025-12', '2026-01'], array_keys($meses));
        $this->assertSame([null, 0, 6], array_column($meses, 'saldo'));
        $this->assertSame([null, 8, 0], array_column($meses, 'transito'));
        $this->assertSame([0, 8, 0], array_column($meses, 'enviadas'));
        $this->assertSame([0, 0, 8], array_column($meses, 'entradas'));
    }

    public function test_el_total_mensual_no_se_limita_a_los_articulos_de_la_pagina(): void
    {
        $this->ingresar('ADMIN');
        for ($id = 3; $id <= 33; $id++) {
            DB::table('accesorios_articulos')->insert([
                'id' => $id, 'codigo' => 'ACC' . $id, 'descripcion' => 'Artículo ' . $id,
            ]);
            DB::table('accesorios_stock_ajustes')->insert([
                'accesorio_articulo_id' => $id, 'sucursal_key' => 'S:4', 'sucursal' => 'MALL',
                'saldo_anterior' => 0, 'saldo_nuevo' => 1, 'diferencia' => 1,
                'fecha_ajuste' => '2026-02-10', 'usuario_id' => 1,
            ]);
        }
        $r = $this->informe(['sucursal' => 'MALL', 'mes' => '2026-02', 'page' => 2]);
        $this->assertCount(2, $r->viewData('articulos')->items());
        $this->assertSame(32, $r->viewData('articulos')->total());
        $this->assertSame(36, $r->viewData('meses')['2026-02']['saldo']);
        $this->assertStringContainsString('mes=2026-02', $r->viewData('articulos')->previousPageUrl());
        $this->assertStringEndsWith('#articulos', $r->viewData('articulos')->previousPageUrl());
    }

    public function test_excel_general_por_codigo_y_por_mes_con_importes_numericos_y_texto_literal(): void
    {
        $this->ingresar('ADMIN');
        $this->remitir('8', self::DEPOSITO, self::CENTRAL, 4, '2026-01-17', '2026-01-17', 2);
        $r = $this->get(route('accesorios.movimientos.exportar', self::PERIODO));
        $r->assertOk()->assertDownload('movimientos_accesorios_2026-01-15_2026-03-15.xlsx');
        $archivo = $r->baseResponse->getFile()->getPathname();
        try {
            Cell::setValueBinder(new DefaultValueBinder());
            $libro = IOFactory::load($archivo);
            $this->assertSame(['Resumen', 'Por artículo', 'Artículo por mes'], $libro->getSheetNames());
            $resumen = $libro->getSheet(0);
            $this->assertSame(6, $resumen->getCell('B5')->getValue());
            $this->assertSame(3, $resumen->getCell('D5')->getValue());
            $this->assertSame(75000.0, $resumen->getCell('E5')->getValue());
            $this->assertSame(20, $resumen->getCell('F5')->getValue());
            $this->assertNull($resumen->getCell('G5')->getValue());
            $this->assertSame('2026-02', $resumen->getCell('A7')->getValue());
            $codigos = $libro->getSheet(1);
            $this->assertSame('00123', $codigos->getCell('B5')->getValue());
            $this->assertSame(192000.0, $codigos->getCell('J5')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $codigos->getCell('C6')->getDataType());
            $this->assertSame('=1+1', $codigos->getCell('C6')->getValue());
            $mensual = $libro->getSheet(2);
            $this->assertSame(10, $mensual->getHighestDataRow());
            $this->assertSame(11, $mensual->getCell('I5')->getValue());
            $this->assertSame(17, $mensual->getCell('I6')->getValue());
            $this->assertSame(16, $mensual->getCell('I7')->getValue());
        } finally {
            unlink($archivo);
        }
    }
}
