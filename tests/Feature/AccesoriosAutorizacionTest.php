<?php

namespace Tests\Feature;

use Tests\TestCase;

class AccesoriosAutorizacionTest extends TestCase
{
    public function test_solo_las_consultas_admiten_el_rol_visualizador_de_accesorios(): void
    {
        $lectura = [
            'accesorios.index',
            'accesorios.movimientos',
            'accesorios.detalle.resumen',
            'accesorios.listado',
            'accesorios.show',
            'accesorios.facturas.index',
        ];
        $administracion = [
            'accesorios.exportar',
            'accesorios.movimientos.exportar',
            'accesorios.stock.exportar',
            'accesorios.retencion.exportar',
            'accesorios.stock.ajustar',
            'accesorios.importar.form',
            'accesorios.importar',
            'accesorios.compras.actualizar',
            'accesorios.facturas.actualizar',
        ];

        foreach (array_merge($lectura, $administracion) as $nombre) {
            $ruta = app('router')->getRoutes()->getByName($nombre);
            $this->assertNotNull($ruta, "No existe la ruta: {$nombre}");

            $middlewares = $ruta->gatherMiddleware();
            $this->assertContains('auth', $middlewares, "La ruta {$nombre} requiere autenticación.");
            $rol = in_array($nombre, $lectura, true) ? 'role:ADMIN|visualizador_accesorios' : 'role:ADMIN';
            $this->assertContains($rol, $middlewares, "Rol incorrecto en {$nombre}.");
        }
    }

    public function test_controladores_de_accesorios_tambien_exigen_rol_admin(): void
    {
        foreach ([
            \App\Http\Controllers\AccesoriosController::class,
            \App\Http\Controllers\AccesoriosDashboardController::class,
            \App\Http\Controllers\AccesoriosFacturasController::class,
        ] as $clase) {
            $middle = (new $clase())->getMiddleware();
            $names = array_column($middle, 'middleware');
            $this->assertContains('role:ADMIN', $names, "El controlador {$clase} no protege el rol.");
        }
    }
}
