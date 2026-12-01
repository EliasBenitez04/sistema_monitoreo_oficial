<?php

namespace App\Console\Commands;

use App\Support\CodigoRemision;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DiagnosticarRemisionesOt extends Command
{
    protected $signature = 'remisiones:diagnosticar {ot : Número de OT, por ejemplo 30916}';
    protected $description = 'Muestra las remisiones y los vínculos de una OT sin modificar datos';

    public function handle(): int
    {
        $ot = DB::table('ot')->where('nro_ot', $this->argument('ot'))->first();
        if (!$ot) {
            $this->error('No se encontró la OT indicada.');
            return self::FAILURE;
        }
        $base = CodigoRemision::base($ot->codigo);
        $this->info("OT {$ot->nro_ot} · Código guardado: {$ot->codigo} · Base: {$base}");
        $candidatas = DB::table('ot')->whereRaw(CodigoRemision::baseSql('codigo') . ' = ?', [$base])
            ->get(['id_ot', 'nro_ot', 'codigo']);
        if ($candidatas->count() > 1) {
            $this->warn('El código corresponde a varias OT: hay que revisar las fechas y los vínculos.');
            $this->table(['ID OT', 'Nro. OT', 'Código'], $candidatas->map(fn ($o) => (array) $o));
        }
        $remisiones = DB::table('ot_logistica_remisiones')
            ->where(function ($q) use ($ot, $base) {
                $q->where('id_ot', $ot->id_ot)
                    ->orWhereRaw(CodigoRemision::baseSql('codigo') . ' = ?', [$base]);
            })->orderBy('fecha_remision')->orderBy('numero_remision')->orderBy('id')->get();
        if ($remisiones->isEmpty()) {
            $this->warn('No hay remisiones importadas de este código. Revisá que sus variantes estén en el archivo ENVIOS.');
            return self::SUCCESS;
        }
        $this->table(['ID', 'Remisión', 'Código completo', 'Origen', 'Destino', 'Cantidad',
            'Emisión', 'Recepción', 'ID OT vinculado', 'Detalle logístico'], $remisiones->map(fn ($r) => [
                $r->id, $r->serie . '-' . $r->numero_remision, $r->codigo,
                $r->cod_sucursal_salida . ' · ' . $r->sucursal_salida,
                $r->cod_sucursal_destino . ' · ' . $r->sucursal_destino,
                $r->cantidad, $r->fecha_remision ?: 'SIN FECHA', $r->fecha_recepcion ?: 'En tránsito',
                $r->id_ot ?? 'SIN VÍNCULO', $r->id_logistica_detalle ?? 'Sin detalle',
            ]));
        $sinVinculo = $remisiones->whereNull('id_ot')->count();
        if ($sinVinculo) {
            $this->warn("{$sinVinculo} líneas sin OT vinculada. Reimportá ENVIOS con el código actualizado para intentar repararlas.");
        }
        $otrasOt = $remisiones->filter(fn ($r) => $r->id_ot !== null && (int) $r->id_ot !== (int) $ot->id_ot)->count();
        if ($otrasOt) {
            $this->warn("{$otrasOt} líneas están asociadas a otra OT. Revisá esos documentos antes de reasignarlos.");
        }
        $this->line('Una remisión emitida desde Casa Central ya es un envío; la recepción confirma su llegada.');
        return self::SUCCESS;
    }
}
