<?php

namespace App\Support;

final class RedistribucionRotacion
{
    public static function codigoValido(string $codigo): bool
    {
        // Hay SKU alfanumericos (incluidos los de proveedores) y codigos
        // con ceros iniciales. No admitir etiquetas de columnas ni temporadas.
        return preg_match('/\A(?=[A-Za-z0-9]*[0-9])[A-Za-z0-9]{3,40}\z/', $codigo) === 1;
    }

    public static function objetivo(int $venta, int $dias, int $cobertura, int $seguridad, int $reserva): int
    {
        $denominador = $dias * 100;
        return max($reserva, intdiv($venta * $cobertura * (100 + $seguridad) + $denominador - 1, $denominador));
    }

    /**
     * Prioridad comercial por SKU completo: primero el destino que mas vende;
     * entre destinos de igual venta, el de menor saldo. Solo tomar de un
     * origen de venta inferior o igual, y nunca de su stock protegido.
     */
    public static function planificar(array $locales, int $dias, int $cobertura, int $seguridad, int $reserva, int $ventaMinima): array
    {
        $origenes = [];
        $destinos = [];
        $movimientos = [];

        foreach ($locales as $local) {
            $local['objetivo'] = self::objetivo($local['venta'], $dias, $cobertura, $seguridad, $reserva);
            $local['saldo'] = $local['stock'];
            if ($local['stock'] > $local['objetivo']) {
                $local['exceso'] = $local['stock'] - $local['objetivo'];
                $origenes[] = $local;
            } elseif ($local['venta'] >= $ventaMinima && $local['stock'] < $local['objetivo']) {
                $local['necesidad'] = $local['objetivo'] - $local['stock'];
                $destinos[] = $local;
            }
        }

        // Se reevalua el saldo de cada destino y origen despues de cada unidad.
        while (true) {
            $mejorDestino = null;
            $mejorOrigen = null;
            foreach ($destinos as $di => $destino) {
                if ($destino['necesidad'] <= 0) {
                    continue;
                }
                $origenElegido = null;
                foreach ($origenes as $oi => $origen) {
                    if ($origen['exceso'] <= 0 || $origen['venta'] > $destino['venta']) {
                        continue;
                    }
                    if ($origenElegido === null || self::compararOrigen($origen, $origenes[$origenElegido]) < 0) {
                        $origenElegido = $oi;
                    }
                }
                if ($origenElegido === null) {
                    continue;
                }
                if ($mejorDestino === null || self::compararDestino($destino, $destinos[$mejorDestino]) < 0) {
                    $mejorDestino = $di;
                    $mejorOrigen = $origenElegido;
                }
            }

            if ($mejorDestino === null) {
                break;
            }

            $clave = $mejorOrigen . ':' . $mejorDestino;
            if (!isset($movimientos[$clave])) {
                $movimientos[$clave] = ['origen' => $mejorOrigen, 'destino' => $mejorDestino, 'cantidad' => 0];
            }
            $movimientos[$clave]['cantidad']++;
            $origenes[$mejorOrigen]['exceso']--;
            $origenes[$mejorOrigen]['saldo']--;
            $destinos[$mejorDestino]['necesidad']--;
            $destinos[$mejorDestino]['saldo']++;
        }

        $resultado = [];
        foreach ($movimientos as $movimiento) {
            $origen = $origenes[$movimiento['origen']];
            $destino = $destinos[$movimiento['destino']];
            if ($origen['sucursal_id'] === $destino['sucursal_id']
                || $origen['saldo'] < $origen['objetivo']
                || $origen['venta'] > $destino['venta']
                || $destino['venta'] < $ventaMinima
                || $destino['saldo'] > $destino['objetivo']) {
                throw new \LogicException('El plan no respeta rotacion o reservas.');
            }
            $resultado[] = ['origen' => $origen, 'destino' => $destino, 'cantidad' => $movimiento['cantidad']];
        }

        return ['movimientos' => $resultado, 'faltante' => array_sum(array_column($destinos, 'necesidad'))];
    }

    /**
     * Valida los totales de todas las rutas de un SKU/local sobre la misma foto.
     * $locales se indexa por "sku:CODIGO:SUCURSAL".
     */
    public static function validarOperaciones(array $operaciones, array $locales, array $ocupados, int $ventaMinima): void
    {
        $enviadas = [];
        $recibidas = [];
        foreach ($operaciones as $op) {
            $origen = 'sku:' . $op['codigo'] . ':' . $op['origen'];
            $destino = 'sku:' . $op['codigo'] . ':' . $op['destino'];
            if (!self::codigoValido($op['codigo']) || $op['cantidad'] <= 0
                || $origen === $destino || !isset($locales[$origen], $locales[$destino])) {
                throw new \InvalidArgumentException('Codigo/local sin stock y venta verificables: ' . $op['codigo'] . '. Reimporte y vuelva a analizar.');
            }
            if (isset($ocupados[$origen]) || isset($ocupados[$destino])) {
                throw new \InvalidArgumentException('Ya existe otra transferencia operativa para ' . $op['codigo'] . '.');
            }
            if ($locales[$destino]['venta'] < $ventaMinima || $locales[$origen]['venta'] > $locales[$destino]['venta']) {
                throw new \InvalidArgumentException('La rotacion cambio o el destino no califica para ' . $op['codigo'] . '.');
            }
            $enviadas[$origen] = ($enviadas[$origen] ?? 0) + $op['cantidad'];
            $recibidas[$destino] = ($recibidas[$destino] ?? 0) + $op['cantidad'];
        }
        foreach ($enviadas as $clave => $cantidad) {
            if (isset($recibidas[$clave]) || $locales[$clave]['stock'] - $cantidad < $locales[$clave]['objetivo']) {
                throw new \InvalidArgumentException('La suma de envios deja al origen sin cobertura: ' . $clave . '. Vuelva a analizar.');
            }
        }
        foreach ($recibidas as $clave => $cantidad) {
            if ($locales[$clave]['stock'] + $cantidad > $locales[$clave]['objetivo']) {
                throw new \InvalidArgumentException('La suma de recepciones supera la necesidad: ' . $clave . '. Vuelva a analizar.');
            }
        }
    }

    private static function compararOrigen(array $a, array $b): int
    {
        return ($a['venta'] <=> $b['venta'])
            ?: ($b['exceso'] <=> $a['exceso'])
            ?: ($a['sucursal_id'] <=> $b['sucursal_id']);
    }

    private static function compararDestino(array $a, array $b): int
    {
        return ($b['venta'] <=> $a['venta'])
            ?: ($a['saldo'] <=> $b['saldo'])
            ?: ($a['sucursal_id'] <=> $b['sucursal_id']);
    }
}
