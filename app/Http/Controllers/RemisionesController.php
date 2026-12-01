<?php

namespace App\Http\Controllers;

use App\Imports\ControlTerminacionRemisionImport;
use App\Imports\RedistribucionRemisionImport;
use App\Support\FormatoArchivoRemisiones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as FormatoExcel;
use Maatwebsite\Excel\Facades\Excel;

class RemisionesController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:redistribucionsugerencia update');
    }

    public function index()
    {
        $ultimaActualizacion = null;

        if (Schema::hasTable('ot_logistica_remisiones')) {
            $ultimaActualizacion = DB::table('ot_logistica_remisiones')
                ->max('updated_at');
        }

        return view('remisiones.index', compact('ultimaActualizacion'));
    }

    public function importar(Request $request)
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('max_input_time', '-1');
        @ini_set('memory_limit', '1536M');
        @ignore_user_abort(true);

        DB::disableQueryLog();

        $request->validate([
            'archivo_envios' => 'required|file|max:102400',
        ]);

        if (!Schema::hasTable('ot_logistica_remisiones')) {
            return back()->with('error', 'Primero debe existir la tabla ot_logistica_remisiones.');
        }

        try {
            $inicio = microtime(true);
            $archivo = $request->file('archivo_envios');
            $formato = FormatoArchivoRemisiones::detectar($archivo);

            Log::info('INICIO IMPORTACION CENTRAL REMISIONES', [
                'archivo' => $archivo->getClientOriginalName(),
                'tamano_bytes' => $archivo->getSize(),
            ]);

            /*
             * IMPORTANTE:
             * La unificación se hace en el CONTROLADOR, no mezclando las reglas
             * de negocio de ambos importadores.
             *
             * 1) Redistribución ejecuta exactamente su importador histórico.
             * 2) OT/Logística ejecuta su importador propio.
             *
             * El usuario selecciona el archivo UNA sola vez, pero internamente
             * cada módulo procesa el mismo archivo con la lógica que ya funcionaba
             * cuando estaban separados.
             */
            $redisImport = new RedistribucionRemisionImport();
            $import = new ControlTerminacionRemisionImport();

            if ($formato === FormatoExcel::XLSX) {
                /*
                 * XLSX grande: se lee UNA SOLA VEZ con XMLReader.
                 * El mismo bloque de filas se entrega a Redistribución y a
                 * OT/Logística, manteniendo separados los dos motores.
                 */
                $import->importarXlsxStreaming(
                    $archivo->getRealPath(),
                    $redisImport
                );
            } else {
                /*
                 * XLS/CSV: compatibilidad con Laravel Excel. Estos formatos
                 * suelen ser mucho menores; cada motor conserva su importador.
                 */
                Excel::import($redisImport, $archivo, null, $formato);
                Excel::import($import, $archivo, null, $formato);
            }

            $segundos = microtime(true) - $inicio;
            $minutos = floor($segundos / 60);
            $segundosRestantes = $segundos - ($minutos * 60);
            $tiempo = $minutos > 0
                ? $minutos . ' min ' . number_format($segundosRestantes, 2, ',', '.') . ' s'
                : number_format($segundosRestantes, 2, ',', '.') . ' s';

            $mensaje = 'Importación finalizada. '
                . 'Líneas: ' . $import->getProcesadas()
                . ' | Nuevas OT/logística: ' . $import->getInsertadas()
                . ' | Actualizadas OT/logística: ' . $import->getActualizadas()
                . ' | Sin cambios OT/logística: ' . $import->getSinCambios()
                . ' | Códigos nuevos de María Pirelli: ' . $import->getCodigosMariaPirelliNuevos()
                . ' | Vinculadas a OT: ' . $import->getVinculadasOt()
                . ' | Vinculadas a logística: ' . $import->getVinculadas()
                . ' | Redistribución procesadas: ' . $redisImport->getProcesadas()
                . ' | Redistribución coincidentes: ' . $redisImport->getCoincidentes()
                . ' | Redistribución nuevas: ' . $redisImport->getInsertadas()
                . ' | Redistribución actualizadas: ' . $redisImport->getActualizadas()
                . ' | Redistribución sin coincidencia: ' . $redisImport->getSinCoincidencia()
                . ' | Redistribución sin saldo: ' . $redisImport->getSinSaldo()
                . ' | Redistribución omitidas: ' . $redisImport->getOmitidas()
                . ' | Redistribución errores: ' . $redisImport->getErrores()
                . ' | Omitidas: ' . $import->getOmitidas()
                . ' | Tiempo total: ' . $tiempo . '.';

            $sinDatosPirelli = $import->resumen()['maria_pirelli_codigos_sin_datos'];
            if ($sinDatosPirelli) {
                $mensaje .= ' María Pirelli: completá fecha, descripción, costo y precio para los códigos '
                    . implode(', ', array_slice($sinDatosPirelli, 0, 15)) . '.';
            }

            Log::info('FIN IMPORTACION CENTRAL REMISIONES', [
                'lineas' => $import->getProcesadas(),
                'redistribucion_procesadas' => $redisImport->getProcesadas(),
                'redistribucion_coincidentes' => $redisImport->getCoincidentes(),
                'redistribucion_nuevas' => $redisImport->getInsertadas(),
                'redistribucion_actualizadas' => $redisImport->getActualizadas(),
                'redistribucion_sin_coincidencia' => $redisImport->getSinCoincidencia(),
                'redistribucion_sin_saldo' => $redisImport->getSinSaldo(),
                'redistribucion_omitidas' => $redisImport->getOmitidas(),
                'redistribucion_errores' => $redisImport->getErrores(),
                'segundos' => round($segundos, 3),
            ]);

            return back()->with('success', $mensaje);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('ERROR IMPORTACION CENTRAL REMISIONES', [
                'error' => $e->getMessage(),
                'archivo' => $e->getFile(),
                'linea' => $e->getLine(),
            ]);

            report($e);

            return back()->with('error', 'No se pudo importar el archivo: ' . $e->getMessage());
        }
    }
}
