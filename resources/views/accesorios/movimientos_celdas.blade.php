@foreach($columnas as $campo => $titulo)
    <td @class(['mov-negative' => $fila[$campo] < 0, 'mov-closing' => $campo === 'saldo'])>
        @if($fila[$campo] === null || ($campo === 'ventas' && !$conVentas))
            Sin dato
        @else
            <b>{{ $n($fila[$campo]) }}</b>
            <small>{{ $gs($fila[$campo . '_gs']) }}</small>
        @endif
    </td>
@endforeach
<td>{{ $fila['saldo'] === null ? 'Sin dato' : $gs($fila['potencial']) }}</td>
