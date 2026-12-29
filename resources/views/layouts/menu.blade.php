@php
    $menuMariaPirelli = request()->routeIs('maria-pirelli.*', 'accesorios.maria-pirelli.*');
@endphp
@if(auth()->check() && auth()->user()->hasRole('visualizador_accesorios') && !auth()->user()->hasRole('ADMIN'))
    {{-- Menú para las cuentas con acceso de solo lectura. --}}
    <li class="nav-header">ACCESO DE SOLO LECTURA</li>
    <li class="nav-item">
        <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">
            <i class="nav-icon fas fa-house-user"></i>
            <p>Inicio</p>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('accesorios.index') }}" class="nav-link {{ request()->routeIs('accesorios.index', 'accesorios.detalle.resumen') ? 'active' : '' }}">
            <i class="nav-icon fas fa-chart-line"></i>
            <p>Monitoreo de Accesorios</p>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('accesorios.movimientos') }}" class="nav-link {{ request()->routeIs('accesorios.movimientos') ? 'active' : '' }}">
            <i class="nav-icon fas fa-exchange-alt"></i>
            <p>Entradas, salidas y saldo</p>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('accesorios.listado') }}" class="nav-link {{ request()->routeIs('accesorios.listado', 'accesorios.show') ? 'active' : '' }}">
            <i class="nav-icon fas fa-list"></i>
            <p>Artículos y seguimiento</p>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('accesorios.facturas.index') }}" class="nav-link {{ request()->routeIs('accesorios.facturas.index') ? 'active' : '' }}">
            <i class="nav-icon fas fa-file-invoice-dollar"></i>
            <p>Compras · Facturas FCO</p>
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('maria-pirelli.index') }}" class="nav-link {{ $menuMariaPirelli ? 'active' : '' }}">
            <i class="nav-icon fas fa-chart-bar"></i>
            <p>María Pirelli</p>
        </a>
    </li>
@else
<li class="nav-item">
    <a href="{{ route('home') }}" class="nav-link {{ Request::is('home') ? 'active' : '' }}">
        <i class="nav-icon fas fa-house-user"></i>
        <p>Inicio</p>
    </a>
</li>


{{-- ===================== CARGA DE DATOS ===================== --}}
@php
    $menuCargaDatos = request()->routeIs(
        'lineas.*',
        'Departamentos.*',
        'ciudades.*',
        'clientes.*',
        'sucursal.*',
        'articulos.*',
        'stocks.*',
        'maestro-codigos.*',
    );
@endphp


@php
    $menuVentas = request()->routeIs('ventas.*');
@endphp


@php
    $menuConfiguracion = request()->routeIs('usuarios.*', 'permissions.*', 'roles.*');
@endphp


@php
    $menuMonitoreo = request()->routeIs('stock_ventas_sucursales.*', 'RedistribucionSugeridas.*', 'redistribucion-configs.*', 'redistribucion-excel.*');
@endphp


@can('pedido_compras index')

    <li class="nav-header">
        CARGA DE DATOS
    </li>

    <li class="nav-item {{ $menuVentas ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $menuVentas ? 'active' : '' }}">
            <i class="nav-icon fas fa-chart-line"></i>
            <p>
                Ventas
                <i class="right fas fa-angle-left"></i>
            </p>
        </a>

        <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="{{ route('ventas.index') }}"
                   class="nav-link {{ request()->routeIs('ventas.index') ? 'active' : '' }}">
                    <i class="far fa-circle nav-icon"></i>
                    <p>Ventas</p>
                </a>
            </li>

            <li class="nav-item">
                <a href="{{ route('ventas.mayoristas.index') }}"
                   class="nav-link {{ request()->routeIs('ventas.mayoristas.*') ? 'active' : '' }}">
                    <i class="fas fa-truck-loading nav-icon"></i>
                    <p>Mayoristas</p>
                </a>
            </li>

            <li class="nav-item">
                <a href="{{ route('ventas.clientes.index') }}"
                   class="nav-link {{ request()->routeIs('ventas.clientes.*') ? 'active' : '' }}">
                    <i class="fas fa-users nav-icon"></i>
                    <p>Clientes</p>
                </a>
            </li>

            <li class="nav-item">
                <a href="{{ route('ventas.importar.form') }}"
                   class="nav-link {{ request()->routeIs('ventas.importar*') ? 'active' : '' }}">
                    <i class="fas fa-file-import nav-icon"></i>
                    <p>Importar datos</p>
                </a>
            </li>
        </ul>
    </li>

    <li class="nav-item {{ $menuCargaDatos ? 'menu-open' : '' }}">

        <a href="#" class="nav-link {{ $menuCargaDatos ? 'active' : '' }}">

            <i class="nav-icon fas fa-folder-open"></i>

            <p>
                Gestión
                <i class="right fas fa-angle-left"></i>
            </p>

        </a>


        <ul class="nav nav-treeview">

            <li class="nav-item">
                <a href="{{ route('articulos.index') }}"
                    class="nav-link {{ request()->routeIs('articulos.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-boxes"></i>

                    <p>Artículos</p>

                </a>
            </li>

            <li class="nav-item">
                <a href="{{ route('maestro-codigos.index') }}"
                    class="nav-link {{ request()->routeIs('maestro-codigos.index') ? 'active' : '' }}">
                    <i class="nav-icon fas fa-barcode"></i>
                    <p>Listado de Códigos</p>
                </a>
            </li>

            <li class="nav-item">
                <a href="{{ route('maestro-codigos.importar.form') }}"
                    class="nav-link {{ request()->routeIs('maestro-codigos.importar.*') ? 'active' : '' }}">
                    <i class="nav-icon fas fa-file-import"></i>
                    <p>Importar Datos</p>
                </a>
            </li>


            @can('stocks importar')
                <li class="nav-item">
                    <a href="{{ route('stocks.index') }}" class="nav-link {{ request()->routeIs('stocks.*') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-file-upload"></i>

                        <p>Importar Stock</p>

                    </a>
                </li>
            @endcan


            <li class="nav-item">
                <a href="{{ route('lineas.index') }}" class="nav-link {{ request()->routeIs('lineas.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-tshirt"></i>

                    <p>Líneas</p>

                </a>
            </li>


            <li class="nav-item">
                <a href="{{ route('sucursal.index') }}"
                    class="nav-link {{ request()->routeIs('sucursal.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-store"></i>

                    <p>Sucursales</p>

                </a>
            </li>


            <li class="nav-item">
                <a href="{{ route('clientes.index') }}"
                    class="nav-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-address-book"></i>

                    <p>Clientes</p>

                </a>
            </li>


            <li class="nav-item">
                <a href="{{ route('Departamentos.index') }}"
                    class="nav-link {{ request()->routeIs('Departamentos.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-map-marked-alt"></i>

                    <p>Departamentos</p>

                </a>
            </li>


            <li class="nav-item">
                <a href="{{ route('ciudades.index') }}"
                    class="nav-link {{ request()->routeIs('ciudades.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-city"></i>

                    <p>Ciudades</p>

                </a>
            </li>

        </ul>

    </li>

@endcan

{{-- Accesorios: exclusivo para el rol ADMIN. Independiente del permiso de Pedidos. --}}
@role('ADMIN')
    @php
        $menuAccesorios = !$menuMariaPirelli && request()->routeIs('accesorios.*');
    @endphp
    <li class="nav-item {{ $menuAccesorios ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $menuAccesorios ? 'active' : '' }}">
            <i class="nav-icon fas fa-socks"></i>
            <p>Accesorios <i class="right fas fa-angle-left"></i></p>
        </a>
        <ul class="nav nav-treeview">
            <li class="nav-item">
                <a href="{{ route('accesorios.index') }}" class="nav-link {{ request()->routeIs('accesorios.index', 'accesorios.exportar') ? 'active' : '' }}">
                    <i class="fas fa-chart-pie nav-icon"></i><p>Panel de monitoreo</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('accesorios.movimientos') }}" class="nav-link {{ request()->routeIs('accesorios.movimientos') ? 'active' : '' }}">
                    <i class="fas fa-exchange-alt nav-icon"></i><p>Entradas, salidas y saldo</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('accesorios.listado') }}" class="nav-link {{ request()->routeIs('accesorios.listado', 'accesorios.show') ? 'active' : '' }}">
                    <i class="fas fa-list nav-icon"></i><p>Artículos y seguimiento</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('accesorios.facturas.index') }}" class="nav-link {{ request()->routeIs('accesorios.facturas.*') ? 'active' : '' }}">
                    <i class="fas fa-file-invoice-dollar nav-icon"></i><p>Compras · Facturas FCO</p>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('accesorios.importar.form') }}" class="nav-link {{ request()->routeIs('accesorios.importar*') ? 'active' : '' }}">
                    <i class="fas fa-file-import nav-icon"></i><p>Importar datos</p>
                </a>
            </li>
        </ul>
    </li>
    <li class="nav-item">
        <a href="{{ route('maria-pirelli.index') }}" class="nav-link {{ $menuMariaPirelli ? 'active' : '' }}">
            <i class="nav-icon fas fa-chart-bar"></i>
            <p>María Pirelli</p>
        </a>
    </li>
@endrole


{{-- ===================== PEDIDOS ===================== --}}
@php
    $menuPedidos = request()->routeIs(
        'pedido_compras.*',
        'pedidos.*',
        'seguimiento-produccion.*',
        'seguimiento-ingreso-terminacion.*',
        'seguimiento-terminacion.*',
        'seguimiento-pedidos.*'
    );
@endphp

@canany(['pedido_compras index', 'ot dashboard'])
    <li class="nav-header">
        PEDIDOS
    </li>

    <li class="nav-item {{ $menuPedidos ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ $menuPedidos ? 'active' : '' }}">
            <i class="nav-icon fas fa-clipboard-list"></i>
            <p>
                Pedidos
                <i class="right fas fa-angle-left"></i>
            </p>
        </a>

        <ul class="nav nav-treeview">
            @can('pedido_compras index')
                <li class="nav-item">
                    <a href="{{ route('pedido_compras.index') }}"
                        class="nav-link {{ request()->routeIs('pedido_compras.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-shopping-cart"></i>
                        <p>Realizar Pedido</p>
                    </a>
                </li>
            @endcan

            @can('ot dashboard')
                <li class="nav-item">
                    <a href="{{ route('pedidos.index') }}"
                        class="nav-link {{ request()->routeIs('pedidos.index') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-th-large"></i>
                        <p>Panel de Pedidos</p>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('pedidos.importar') }}"
                        class="nav-link {{ request()->routeIs('pedidos.importar') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-file-import"></i>
                        <p>Importar Datos</p>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('seguimiento-produccion.index') }}"
                        class="nav-link {{ request()->routeIs('seguimiento-produccion.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-industry"></i>
                        <p>Producción</p>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('seguimiento-ingreso-terminacion.index') }}"
                        class="nav-link {{ request()->routeIs('seguimiento-ingreso-terminacion.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-sign-in-alt"></i>
                        <p>Ingreso Terminación</p>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="{{ route('seguimiento-terminacion.index') }}"
                        class="nav-link {{ request()->routeIs('seguimiento-terminacion.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-route"></i>
                        <p>Terminación</p>
                    </a>
                </li>
            @endcan
        </ul>
    </li>
@endcanany


{{-- ===================== IA ===================== --}}
{{-- @can('ia index')
    <li class="nav-header">INTELIGENCIA ARTIFICIAL</li>

    <li class="nav-item {{ request()->routeIs('ia.*') ? 'menu-open' : '' }}">
        <a href="#" class="nav-link {{ request()->routeIs('ia.*') ? 'active' : '' }}">
            <i class="nav-icon fas fa-file-image"></i>
            <p>Procesar Imágenes <i class="right fas fa-angle-left"></i></p>
        </a>

        <ul class="nav nav-treeview">

            <li class="nav-item">
                <a href="{{ route('ia.index') }}"
                    class="nav-link {{ request()->routeIs('ia.*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-magic"></i>

                    <p>Eliminar Fondo</p>

                </a>
            </li>

        </ul>

    </li>

@endcan --}}



{{-- ===================== OT ===================== --}}
@can('ot index')

    <li class="nav-item">
        <a href="{{ route('invierno.disponibilidad') }}" class="nav-link {{ request()->routeIs('invierno.*') ? 'active' : '' }}">
            <i class="nav-icon fas fa-snowflake"></i>
            <p>Prendas de invierno</p>
        </a>
    </li>

    <li class="nav-header">
        SEGUIMIENTO OT
    </li>


    <li
        class="nav-item {{ request()->routeIs('ot.*', 'dashboard.ot', 'dashboard.ot-logistica', 'reporte.logistica-semanal*', 'dashboard.ot-atrasadas') ? 'menu-open' : '' }}">

        <a href="#"
            class="nav-link {{ request()->routeIs('ot.*', 'dashboard.ot', 'dashboard.ot-logistica', 'dashboard.ot-atrasadas') ? 'active' : '' }}">

            <i class="nav-icon fas fa-tasks"></i>

            <p>
                OT
                <i class="right fas fa-angle-left"></i>
            </p>

        </a>


        <ul class="nav nav-treeview">


            @can('ot importar')
                <li class="nav-item">

                    <a href="{{ route('ot.index') }}" class="nav-link {{ request()->routeIs('ot.*') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-angle-right"></i>

                        <p>Importar Datos</p>

                    </a>

                </li>
            @endcan



            @can('ot dashboard')
                <li class="nav-item">

                    <a href="{{ route('dashboard.ot') }}"
                        class="nav-link {{ request()->routeIs('dashboard.ot') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-chart-line"></i>

                        <p>Dashboard OT</p>

                    </a>

                </li>
            @endcan



            <li class="nav-item">

                <a href="{{ route('dashboard.ot-logistica') }}"
                    class="nav-link {{ request()->routeIs('dashboard.ot-logistica') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-chart-line"></i>

                    <p>Dashboard Logística</p>

                </a>

            </li>

            <li class="nav-item">

                <a href="{{ route('reporte.logistica-semanal') }}"
                    class="nav-link {{ request()->routeIs('reporte.logistica-semanal*') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-calendar-week"></i>

                    <p>Reporte Semanal</p>

                </a>

            </li>



            <li class="nav-item">

                <a href="{{ route('dashboard.ot-atrasadas') }}"
                    class="nav-link {{ request()->routeIs('dashboard.ot-atrasadas') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-exclamation-triangle"></i>

                    <p>OT Atrasadas</p>

                </a>

            </li>



            {{-- <li class="nav-item">
                <a href="{{ route('ots.historia-general') }}"
                    class="nav-link {{ request()->routeIs('ots.historia-general') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-history"></i>

                    <p>Historia General</p>

                </a>
            </li> --}}



            {{-- <li class="nav-item">
                <a href="{{ route('dashboard.otAnalisis') }}"
                    class="nav-link {{ request()->routeIs('dashboard.otAnalisis') ? 'active' : '' }}">

                    <i class="nav-icon fas fa-chart-line"></i>

                    <p>Análisis de OT</p>

                </a>
            </li> --}}

        </ul>

    </li>

@endcan



{{-- ===================== MONITOREO ===================== --}}
@can('redistribucionsugerencia index')

    <li class="nav-header">
        MONITOREO
    </li>


    <li class="nav-item {{ $menuMonitoreo ? 'menu-open' : '' }}">

        <a href="#" class="nav-link {{ $menuMonitoreo ? 'active' : '' }}">

            <i class="nav-icon fas fa-chart-pie"></i>

            <p>
                MONITOREO
                <i class="right fas fa-angle-left"></i>
            </p>

        </a>


        <ul class="nav nav-treeview">


            @can('redistribucionsugerencia importar')
                <li class="nav-item">

                    <a href="{{ route('stock_ventas_sucursales.index') }}"
                        class="nav-link {{ request()->routeIs('stock_ventas_sucursales.*') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-angle-right"></i>

                        <p>Importar Datos</p>

                    </a>

                </li>
            @endcan




            @can('redistribucionsugerencia index')
                <li class="nav-item">

                    <a href="{{ route('RedistribucionSugeridas.index') }}"
                        class="nav-link {{ request()->routeIs('RedistribucionSugeridas.*') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-chart-line"></i>

                        <p>Redis. Sugerida</p>

                    </a>

                </li>
            @endcan




            {{-- Modulo independiente: redistribucion por importacion Excel --}}
            @can('redistribucionsugerencia index')
                <li class="nav-item">
                    <a href="{{ route('redistribucion-excel.index') }}"
                        class="nav-link {{ request()->routeIs('redistribucion-excel.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-file-excel"></i>
                        <p>Redistribución por Excel</p>
                    </a>
                </li>
            @endcan

            @can('redistribucionsugerencia index')
                <li class="nav-item">
                    <a href="{{ route('redistribucion-configs.index') }}"
                        class="nav-link {{ request()->routeIs('redistribucion-configs.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-sliders-h"></i>
                        <p>Config. Redistribución</p>
                    </a>
                </li>
            @endcan

            @can('redistribucionsugerencia lotes')
                <li class="nav-item">

                    <a href="{{ route('RedistribucionSugeridas.lotes') }}"
                        class="nav-link {{ request()->routeIs('RedistribucionSugeridas.lotes') ? 'active' : '' }}">

                        <i class="nav-icon fas fa-layer-group"></i>

                        <p>Gestión de lotes</p>

                    </a>

                </li>
            @endcan

        </ul>

    </li>

@endcan



{{-- @can('redistribucionsugerencia index') --}}

<li class="nav-header">
    AUDITORIA
</li>


<li class="nav-item {{ request()->routeIs('control.terminacion') ? 'menu-open' : '' }}">

    <a href="#" class="nav-link {{ request()->routeIs('control.terminacion') ? 'active' : '' }}">

        <i class="nav-icon fas fa-layer-group"></i>

        <p>
            TERMINACIÓN
            <i class="right fas fa-angle-left"></i>
        </p>

    </a>


    <ul class="nav nav-treeview">


        {{-- @can('controlterminacion ver') --}}

        <li class="nav-item">

            <a href="{{ route('control.terminacion') }}"
                class="nav-link {{ request()->routeIs('control.terminacion') ? 'active' : '' }}">

                <i class="nav-icon fas fa-angle-right"></i>

                <p>Control de Terminación</p>

            </a>

        </li>

        {{-- @endcan --}}

    </ul>

</li>

{{-- @endcan --}}



{{-- ===================== CONFIGURACIÓN ===================== --}}

<li class="nav-header">
    CONFIGURACIÓN
</li>


<li class="nav-item {{ $menuConfiguracion ? 'menu-open' : '' }}">

    <a href="#" class="nav-link {{ $menuConfiguracion ? 'active' : '' }}">

        <i class="nav-icon fas fa-cog"></i>

        <p>
            Configuración
            <i class="right fas fa-angle-left"></i>
        </p>

    </a>


    <ul class="nav nav-treeview">


        <li class="nav-item">

            <a href="{{ route('usuarios.index') }}"
                class="nav-link {{ request()->routeIs('usuarios.*') ? 'active' : '' }}">

                <i class="nav-icon fas fa-users"></i>

                <p>Usuarios</p>

            </a>

        </li>



        <li class="nav-item">

            <a href="{{ route('permissions.index') }}"
                class="nav-link {{ request()->routeIs('permissions.*') ? 'active' : '' }}">

                <i class="nav-icon fas fa-key"></i>

                <p>Permisos</p>

            </a>

        </li>



        <li class="nav-item">

            <a href="{{ route('roles.index') }}"
                class="nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}">

                <i class="nav-icon fas fa-user-shield"></i>

                <p>Roles</p>

            </a>

        </li>

    </ul>

</li>

{{-- <li class="nav-item">
    <a href="{{ route('redistribucionConfigs.index') }}" class="nav-link {{ Request::is('redistribucionConfigs*') ? 'active' : '' }}">
            <i class="nav-icon fas fa-house-user"></i>
        <p>Redistribucion Configs</p>
    </a>
</li> --}}

@endif
