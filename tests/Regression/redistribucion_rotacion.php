<?php

require __DIR__ . '/../../app/Support/RedistribucionRotacion.php';

use App\Support\RedistribucionRotacion as Rotacion;

function verificar($condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function local(int $id, int $venta, int $stock): array
{
    return ['sucursal_id' => $id, 'venta' => $venta, 'stock' => $stock];
}

function plan(array $locales): array
{
    return Rotacion::planificar($locales, 28, 7, 10, 2, 1);
}

verificar(Rotacion::objetivo(11, 28, 7, 10, 2) === 4, 'Calculo y redondeo del stock protegido');
verificar(Rotacion::objetivo(0, 28, 7, 10, 2) === 2, 'Reserva sin demanda');
verificar(plan([local(1, 11, 4), local(2, 2, 1), local(3, 1, 1)])['movimientos'] === [],
    'Un origen de alta rotacion no puede quedar sin cobertura');
verificar(plan([local(1, 11, 10), local(2, 2, 0)])['movimientos'] === [],
    'No se envia a un destino de menor rotacion aun con excedente');
$p = plan([local(1, 2, 10), local(2, 12, 0), local(3, 5, 1)]);
verificar($p['movimientos'][0]['destino']['sucursal_id'] === 2, 'El de mayor venta tiene prioridad');
verificar($p['movimientos'][0]['cantidad'] === 4, 'Destino de alta rotacion puede recibir mas de una unidad');
verificar($p['movimientos'][0]['origen']['saldo'] === 5, 'Se conserva el saldo acumulando rutas');
verificar($p['movimientos'][1]['cantidad'] === 1 && $p['faltante'] === 0, 'Se abastece al siguiente destino elegible');
$p = plan([local(1, 0, 4), local(2, 20, 0), local(3, 1, 0)]);
verificar(count($p['movimientos']) === 1 && $p['movimientos'][0]['destino']['sucursal_id'] === 2,
    'Cuando escasea el excedente, se asigna a mayor demanda');
verificar($p['movimientos'][0]['origen']['saldo'] === 2, 'Reserva minima aun sin ventas');
$p = plan([local(1, 3, 6), local(2, 3, 0), local(3, 0, 0)]);
verificar(count($p['movimientos']) === 1 && $p['movimientos'][0]['cantidad'] === 2,
    'Igual rotacion permite balancear; destino sin venta no califica');
verificar(Rotacion::codigoValido('060600001NE04') && Rotacion::codigoValido('RE110CVTP'), 'Conserva codigos validos');
verificar(!Rotacion::codigoValido('VERANO') && !Rotacion::codigoValido('AMBOS'), 'Rechaza etiquetas');

$locales = [
    'sku:SKU001:1' => ['venta'=>2, 'stock'=>5, 'objetivo'=>2],
    'sku:SKU001:2' => ['venta'=>12, 'stock'=>1, 'objetivo'=>4],
    'sku:SKU001:3' => ['venta'=>5, 'stock'=>0, 'objetivo'=>2],
];
$mov = static fn (int $o, int $d, int $q) => ['codigo'=>'SKU001', 'origen'=>$o, 'destino'=>$d, 'cantidad'=>$q];
Rotacion::validarOperaciones([$mov(1, 2, 2), $mov(1, 3, 1)], $locales, [], 1);
foreach ([
    [[$mov(1, 2, 2), $mov(1, 3, 2)], []],
    [[$mov(1, 2, 4)], []],
    [[$mov(2, 1, 1)], []],
    [[$mov(1, 4, 1)], []],
    [[$mov(1, 2, 1)], ['sku:SKU001:2'=>true]],
] as [$operaciones, $ocupados]) {
    $rechazado = false;
    try {
        Rotacion::validarOperaciones($operaciones, $locales, $ocupados, 1);
    } catch (InvalidArgumentException $e) {
        $rechazado = true;
    }
    verificar($rechazado, 'Validacion debe rechazar cantidades, nodos invalidos o bloqueados');
}

echo "Regresiones de redistribucion: OK\n";
