@extends('layouts.app')

@push('page_css')
    <link rel="stylesheet" href="{{ asset('css/accesorios-movimientos.css') }}">
@endpush

@section('content')
@php
    $n = fn ($v) => $v === null ? 'Sin dato' : number_format($v, 0, ',', '.');
    $gs = fn ($v) => $v === null ? 'Sin valor' : 'Gs ' . $n($v);
    $fecha = fn ($v) => \Carbon\Carbon::parse($v)->format('d/m/Y');
    $nombreMes = fn ($v) => ucfirst(\Carbon\Carbon::parse($v . '-01')->locale('es')->translatedFormat('F Y'));
    $locales = \App\Services\AccesoriosMovimientosService::LOCALES;
    $panel = $filtros;
    if ($sucursal === $locales) {
        unset($panel['sucursal']);
    }
    $columnas = ['enviadas' => 'Enviadas', 'ventas' => 'Ventas netas', 'saldo' => 'Saldo final',
        'inicial' => 'Inicial', 'entradas' => 'Entradas', 'salidas' => 'Salidas'];
    if ($sucursal === '' || $sucursal === $locales) {
        $columnas['internos'] = 'Traslados ±';
    }
    $columnas += ['ajuste' => 'Ajustes', 'transito' => 'En tránsito'];
    $totalDetalle = $meses[$mesDetalle] ?? $general;
    $detalleUrl = fn ($mes = '') => route('accesorios.movimientos', $filtros + ['mes' => $mes ?: null]) . '#articulos';
@endphp
<main class="acc-mov">
    <header class="mov-head">
        <div>
            <a href="{{ route('accesorios.index', $panel) }}"><i class="fas fa-arrow-left mr-1"></i> Accesorios</a>
            <h1>Entradas, salidas y saldo</h1>
            <p>{{ $alcance }} · {{ $fecha($desde) }} al {{ $fecha($hasta) }}</p>
        </div>
        @role('ADMIN')
            <a class="btn btn-success" href="{{ route('accesorios.movimientos.exportar', $filtros) }}">
                <i class="fas fa-file-excel mr-1"></i> Excel completo
            </a>
        @endrole
    </header>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form class="mov-box mov-filters" method="GET" action="{{ route('accesorios.movimientos') }}">
        <label>Desde<input type="date" class="form-control form-control-sm" name="desde" value="{{ $desde }}" required></label>
        <label>Hasta<input type="date" class="form-control form-control-sm" name="hasta" value="{{ $hasta }}" required></label>
        <label>Sucursal
            <select class="form-control form-control-sm" name="sucursal">
                <option value="">Casa Central y locales</option>
                <option value="{{ $locales }}" @selected($sucursal === $locales)>Solo locales</option>
                @if($sucursal !== '' && $sucursal !== $locales && !$sucursales->contains($sucursal))
                    <option selected value="{{ $sucursal }}">{{ $sucursal }}</option>
                @endif
                @foreach($sucursales as $opcion)
                    <option value="{{ $opcion }}" @selected($sucursal === $opcion)>{{ $opcion }}</option>
                @endforeach
            </select>
        </label>
        <label>Código o descripción<input type="search" name="buscar" maxlength="100" class="form-control form-control-sm" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Buscar artículo"></label>
        <label>Línea
            <select class="form-control form-control-sm" name="linea">
                <option value="">Todas</option>
                @foreach($lineas as $linea)
                    <option @selected(($filtros['linea'] ?? '') === $linea)>{{ $linea }}</option>
                @endforeach
            </select>
        </label>
        <label>Factura de compra<input type="text" name="fco" maxlength="50" class="form-control form-control-sm" value="{{ $filtros['fco'] ?? '' }}" placeholder="N.º FCO"></label>
        <label>Fecha de compra<input type="date" name="fecha_envio" class="form-control form-control-sm" value="{{ $filtros['fecha_envio'] ?? '' }}"></label>
        <div class="d-flex align-items-center">
            <button class="btn btn-primary btn-sm px-3" type="submit">Consultar</button>
            <a class="ml-3" href="{{ route('accesorios.movimientos') }}">Limpiar</a>
        </div>
        @if(isset($filtros['fco']) || isset($filtros['fecha_envio']))
            <div class="mov-all">La compra selecciona los códigos. Se muestran sus movimientos completos sin atribuirlos a una factura de compra específica.</div>
        @endif
    </form>

    @unless($conVentas)
        <div class="alert alert-warning">Falta la tabla de ventas. Los saldos no descuentan ventas y están incompletos.</div>
    @endunless
    @if($sinLocal || $incompletas)
        <div class="alert alert-warning">Revisá el historial antes del cierre. Hay {{ $n($incompletas) }} líneas de remisión con origen o destino sin identificar y {{ $n($sinLocal) }} unidades de venta sin sucursal excluidas del cálculo.</div>
    @endif

    @if(!$catalogo->count())
        <div class="mov-box p-4 text-center">No hay artículos para los filtros seleccionados.</div>
    @elseif($general['saldo'] === null)
        <div class="mov-box p-4 text-center">Sin movimientos registrados al cierre. No hay datos para calcular el saldo de esta selección.</div>
    @else
        <section class="mov-cards" aria-label="Total general del período">
            <div class="mov-box">
                <h2>Enviadas desde Central</h2>
                <strong>{{ $n($general['enviadas']) }} <small>un.</small></strong>
                <p>{{ $gs($general['enviadas_gs']) }} a costo</p>
            </div>
            <div class="mov-box">
                <h2>Vendidas netas</h2>
                <strong>{{ $conVentas ? $n($general['ventas']) : 'Sin dato' }} <small>un.</small></strong>
                <p>{{ $conVentas ? $gs($general['ventas_gs']) . ' facturados' : 'Sin ventas importadas' }}</p>
            </div>
            <div class="mov-box mov-balance">
                <h2>Saldo al {{ $fecha($hasta) }}</h2>
                <strong>{{ $n($general['saldo']) }} <small>un.</small></strong>
                <p>{{ $gs($general['saldo_gs']) }} a costo</p>
                <p>{{ $gs($general['potencial']) }} de venta posible</p>
            </div>
            <div class="mov-box">
                <h2>En tránsito al cierre</h2>
                <strong>{{ $n($general['transito']) }} <small>un.</small></strong>
                <p>{{ $gs($general['transito_gs']) }} sin recibir</p>
            </div>
        </section>

        <section class="mov-box">
            <div class="mov-title">
                <div>
                    <h2>Resumen general y mensual</h2>
                    <p>Elegí un mes para ver sus artículos. Debajo de cada cantidad se muestra el monto en Gs.</p>
                    <p>El saldo incluye {{ $n(end($codigos)) }} de {{ $n($catalogo->count()) }} códigos con historial al cierre.</p>
                </div>
                <a href="{{ $detalleUrl() }}">Ver todos los artículos <i class="fas fa-arrow-down"></i></a>
            </div>
            <div class="mov-scroll">
                <table aria-label="Totales y cierres mensuales">
                    <thead><tr>
                        <th scope="col">Período</th>
                        @foreach($columnas as $titulo)<th scope="col">{{ $titulo }}</th>@endforeach
                        <th scope="col">Venta posible</th>
                    </tr></thead>
                    <tbody>
                        @foreach(['' => $general] + $meses as $mes => $fila)
                            <tr @class(['mov-total' => $mes === '', 'mov-active' => $mes !== '' && $mesDetalle === $mes])>
                                <th scope="row">
                                    <a href="{{ $detalleUrl($mes) }}">{{ $mes ? $nombreMes($mes) : 'Total general' }} <i class="fas fa-chevron-right"></i></a>
                                </th>
                                @include('accesorios.movimientos_celdas')
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mov-notes">
                <b>Saldo final en unidades</b> = inicial + entradas − salidas − ventas netas + ajustes + efecto de traslados internos.
                <details>
                    <summary>Cómo se calculan las cantidades y los montos</summary>
                    <p>El saldo documental incluye el historial anterior al período. Cada mes parte del cierre anterior. Las ventas descuentan las notas de crédito.</p>
                    <p>Las entradas se cuentan al recibir desde fuera del grupo elegido, y las salidas al remitir hacia fuera. Un traslado interno descuenta en origen al salir y suma en destino al recibirse. Si se completa en el mismo mes su efecto es cero.</p>
                    <p>Enviadas muestra las remisiones de Central a los locales elegidos. En tránsito incluye lo que falta recibir en las sucursales seleccionadas, incluso de meses anteriores. Ambas columnas son informativas.</p>
                    <p>Ventas muestra la facturación neta real. Los movimientos se valoran al costo promedio ponderado de las compras del código hasta el corte del informe. Se aplica el mismo costo a todos los meses. Si falta costo o precio se usa la referencia de remisiones recibidas de Insumos a Central. La venta posible usa el precio promedio ponderado y solo saldos positivos por código. «Sin valor» indica que falta una referencia para calcular el monto completo.</p>
                </details>
            </div>
        </section>

        <section id="articulos" class="mov-box">
            <div class="mov-title">
                <div>
                    <h2>Por artículo · {{ $mesDetalle ? $nombreMes($mesDetalle) : 'Todo el período' }}</h2>
                    <p>{{ $n($articulos->total()) }} {{ $articulos->total() === 1 ? 'código' : 'códigos' }} con historial
                        @if($sinDatos) · {{ $n($sinDatos) }} sin movimientos registrados al corte @endif
                        @if($negativos) · <b class="mov-negative">{{ $n($negativos) }} con saldo negativo</b> @endif
                    </p>
                </div>
                @if($mesDetalle)<a href="{{ $detalleUrl() }}">Volver al período completo</a>@endif
            </div>
            <div class="mov-scroll">
                <table aria-label="Movimientos por artículo">
                    <thead><tr>
                        <th scope="col">Artículo</th>
                        @foreach($columnas as $titulo)<th scope="col">{{ $titulo }}</th>@endforeach
                        <th scope="col">Venta posible</th>
                    </tr></thead>
                    <tbody>
                        @forelse($articulos as $fila)
                            <tr>
                                <th scope="row">
                                    <a href="{{ route('accesorios.show', $fila['articulo']->id) }}">{{ $fila['articulo']->codigo }}</a>
                                    <span>{{ $fila['articulo']->descripcion }}</span>
                                </th>
                                @include('accesorios.movimientos_celdas')
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columnas) + 2 }}" class="text-center p-4">Sin movimientos registrados al cierre para esta selección.</td></tr>
                        @endforelse
                    </tbody>
                    @if($articulos->total())
                        <tfoot><tr class="mov-total">
                            <th scope="row">Total del período</th>
                            @include('accesorios.movimientos_celdas', ['fila' => $totalDetalle])
                        </tr></tfoot>
                    @endif
                </table>
            </div>
            @if($articulos->hasPages())
                <div class="mov-pages">{{ $articulos->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
            @endif
        </section>
    @endif
</main>
@endsection
