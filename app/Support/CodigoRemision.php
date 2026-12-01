<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CodigoRemision
{
    public static function completo($valor): string
    {
        $codigo = strtoupper(ltrim(trim((string) $valor), "'’‘`"));
        return preg_replace('/[\s\x{00A0}\x{2007}\x{202F}]+/u', '', $codigo) ?: '';
    }

    /** El código base de producción tiene nueve dígitos; color y talle se conservan en la remisión. */
    public static function base($valor): string
    {
        $codigo = self::completo($valor);
        if (preg_match('/^\d{1,9}$/', $codigo)) {
            return str_pad($codigo, 9, '0', STR_PAD_LEFT);
        }
        if (preg_match('/^\d{9}/', $codigo)) {
            return substr($codigo, 0, 9);
        }
        return $codigo;
    }

    /** Aplica la misma normalización a la OT almacenada, antes de filtrar los candidatos. */
    public static function baseSql(string $columna): string
    {
        $codigo = "UPPER(TRIM(COALESCE({$columna}, '')))";
        foreach (["'", '’', '‘', '`', ' ', "\t", "\n", "\r", "\u{00A0}", "\u{2007}", "\u{202F}"] as $caracter) {
            $literal = str_replace("'", "''", $caracter);
            $codigo = "REPLACE({$codigo}, '{$literal}', '')";
        }
        if (DB::connection()->getDriverName() === 'pgsql') {
            return "CASE WHEN {$codigo} ~ '^[0-9]{1,9}$' THEN LPAD({$codigo}, 9, '0')
                WHEN {$codigo} ~ '^[0-9]{9}' THEN SUBSTR({$codigo}, 1, 9) ELSE {$codigo} END";
        }
        return "CASE WHEN LENGTH({$codigo}) BETWEEN 1 AND 9 AND {$codigo} NOT GLOB '*[^0-9]*'
                THEN SUBSTR('000000000' || {$codigo}, -9, 9)
            WHEN LENGTH({$codigo}) >= 9 AND SUBSTR({$codigo}, 1, 9) NOT GLOB '*[^0-9]*'
                THEN SUBSTR({$codigo}, 1, 9) ELSE {$codigo} END";
    }
}
