<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccesoriosMovimientosHoja extends DefaultValueBinder implements FromArray, WithTitle, WithMapping,
    WithHeadings, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    private const CAMPOS = [
        'enviadas' => 'Enviadas de Central', 'ventas' => 'Ventas netas', 'saldo' => 'Saldo final',
        'inicial' => 'Saldo inicial', 'entradas' => 'Entradas', 'salidas' => 'Salidas',
        'internos' => 'Traslados netos', 'ajuste' => 'Ajustes', 'transito' => 'En tránsito',
    ];

    public function __construct(private string $titulo, private array $filas, private string $filtros,
        private bool $conVentas, private bool $detalle = true)
    {
    }

    public function title(): string
    {
        return $this->titulo;
    }

    public function array(): array
    {
        return $this->filas;
    }

    public function headings(): array
    {
        $cabecera = $this->detalle ? ['Período', 'Código', 'Descripción', 'Línea'] : ['Período'];
        foreach (self::CAMPOS as $titulo) {
            $cabecera[] = $titulo . ' (un.)';
            $cabecera[] = $titulo . ' (Gs)';
        }
        $cabecera[] = 'Venta posible (Gs)';
        return [
            ['Accesorios · ' . $this->titulo],
            [$this->filtros],
            [$this->conVentas
                ? 'Ventas netas a importe real. Venta posible a precio promedio. Otros importes a costo promedio de compra al corte del informe, con respaldo de remisiones. Una celda de monto vacía indica falta de referencia.'
                : 'Sin tabla de ventas. El saldo documental está incompleto.'],
            $cabecera,
        ];
    }

    public function map($fila): array
    {
        $valores = [$fila['mes'] ?? 'General'];
        if ($this->detalle) {
            $a = $fila['articulo'];
            array_push($valores, (string) $a->codigo, $a->descripcion, $a->linea);
        }
        foreach (self::CAMPOS as $campo => $titulo) {
            $disponible = $campo !== 'ventas' || $this->conVentas;
            $valores[] = $disponible ? $fila[$campo] : null;
            $valores[] = $disponible ? $fila[$campo . '_gs'] : null;
        }
        $valores[] = $fila['potencial'];
        return $valores;
    }

    public function bindValue(Cell $cell, $value)
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $fin = $sheet->getHighestColumn();
        $ultima = $sheet->getHighestRow();
        $inicio = $this->detalle ? 5 : 2;
        $sheet->freezePane($this->detalle ? 'C5' : 'B5');
        $sheet->setAutoFilter("A4:{$fin}{$ultima}");
        $sheet->setShowGridlines(false);
        $sheet->getColumnDimension('A')->setWidth(16);
        if ($this->detalle) {
            $sheet->getColumnDimension('B')->setWidth(21);
            $sheet->getColumnDimension('C')->setWidth(42);
            $sheet->getColumnDimension('D')->setWidth(21);
        }
        for ($i = $inicio; $i <= Coordinate::columnIndexFromString($fin); $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($col)->setWidth(($i - $inicio) % 2 === 1 || $col === $fin ? 20 : 15);
        }
        if ($ultima >= 5) {
            $desde = Coordinate::stringFromColumnIndex($inicio);
            $sheet->getStyle("{$desde}5:{$fin}{$ultima}")->getNumberFormat()->setFormatCode('#,##0;[Red]-#,##0;0');
        }
        foreach ([1, 2, 3] as $fila) {
            $sheet->mergeCells("A{$fila}:{$fin}{$fila}");
            $sheet->getRowDimension($fila)->setRowHeight($fila === 1 ? 28 : 22);
        }
        $sheet->getRowDimension(4)->setRowHeight(40);
        $sheet->getStyle("A4:{$fin}4")->getAlignment()->setWrapText(true)->setVertical('center');
        $cabecera = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '153D63']],
        ];
        $estilos = [1 => $cabecera, 4 => $cabecera, 3 => ['font' => ['italic' => true, 'size' => 10]]];
        if (!$this->detalle) {
            $estilos[5] = ['font' => ['bold' => true],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'DBEDFC']]];
        }
        return $estilos;
    }
}
