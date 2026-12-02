@php
    use App\Helpers\Permisos;

    $navItemClass = fn (...$routes) => request()->routeIs($routes) ? 'nav-item active' : 'nav-item';
    $rolActual = Permisos::rolActual();
    $esAdmin = Permisos::esAdmin();
    $esCoordinador = Permisos::esCoordinador();
    $esAsistente = Permisos::esAsistente();
    $esConsulta = Permisos::esConsulta();
    $mostrarAdministracion = $esAdmin || $esCoordinador || $esAsistente || $esConsulta;
    $soloCatalogos = $esAsistente && ! $esAdmin && ! $esCoordinador;
@endphp

<aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-header">
        <div class="brand-mark">
            <span class="brand-mark__icon"><i class="bi bi-box-seam"></i></span>
            <div class="brand-mark__text">
                <strong>Inventra</strong>
                <small>Inventario</small>
            </div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">
            <span class="nav-section__label">Principal</span>
            <a href="{{ route('home.index') }}" class="{{ $navItemClass('home.index') }}" title="Resumen general">
                <i class="fa-solid fa-house"></i>
                <span>Resumen general</span>
            </a>
            <a href="{{ route('bien.index') }}" class="{{ $navItemClass('bien.index') }}" title="Bienes institucionales">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>Bienes institucionales</span>
            </a>
            <a href="{{ route('inventario.index') }}" class="{{ $navItemClass('inventario.index') }}" title="Inventarios">
                <i class="fa-solid fa-clipboard-list"></i>
                <span>Inventarios</span>
            </a>
            <a href="{{ route('reporte.index') }}" class="{{ $navItemClass('reporte.index') }}" title="Reportes">
                <i class="fa-solid fa-file-excel"></i>
                <span>Reportes</span>
            </a>
            <a href="{{ route('movimientos.index') }}" class="{{ $navItemClass('movimientos.index') }}" title="Movimientos y préstamos">
                <i class="fa-solid fa-arrow-right-arrow-left"></i>
                <span>Movimientos de bienes</span>
            </a>
        </div>

        @if (! $esAsistente)
            <div class="nav-section">
                <span class="nav-section__label">Organización</span>
                <a href="{{ route('programaestudio.index') }}" class="{{ $navItemClass('programaestudio.index') }}" title="Programas de estudio">
                    <i class="fa-solid fa-graduation-cap"></i>
                    <span>Programas de estudio</span>
                </a>
                <a href="{{ route('sala.index') }}" class="{{ $navItemClass('sala.index') }}" title="Salas y ambientes">
                    <i class="fa-solid fa-door-open"></i>
                    <span>Salas y ambientes</span>
                </a>
                <a href="{{ route('grupo.index') }}" class="{{ $navItemClass('grupo.index') }}" title="Grupos de bienes">
                    <i class="fa-solid fa-diagram-project"></i>
                    <span>Grupos de bienes</span>
                </a>
                @if ($esAdmin || $esCoordinador)
                    <a href="{{ route('dependencia.index') }}" class="{{ $navItemClass('dependencia.index') }}" title="Dependencias institucionales">
                        <i class="fa-solid fa-building"></i>
                        <span>Dependencias</span>
                    </a>
                @endif
            </div>
        @else
            <div class="nav-section">
                <span class="nav-section__label">Organización</span>
                <a href="{{ route('sala.index') }}" class="{{ $navItemClass('sala.index') }}" title="Salas y ambientes">
                    <i class="fa-solid fa-door-open"></i>
                    <span>Salas y ambientes</span>
                </a>
                <a href="{{ route('grupo.index') }}" class="{{ $navItemClass('grupo.index') }}" title="Grupos de bienes">
                    <i class="fa-solid fa-diagram-project"></i>
                    <span>Grupos de bienes</span>
                </a>
            </div>
        @endif

        @if ($mostrarAdministracion)
            <div class="nav-section">
                <span class="nav-section__label">Administración</span>

                <a href="{{ route('catalogo.index') }}" class="{{ $navItemClass('catalogo.index') }}" title="Catálogos">
                    <i class="fa-solid fa-tags"></i>
                    <span>Catálogos</span>
                </a>

                @if (! $esAsistente && ! $esConsulta)
                    <a href="{{ route('personal.index') }}" class="{{ $navItemClass('personal.index') }}" title="Personal">
                        <i class="fa-solid fa-user-tie"></i>
                        <span>Personal</span>
                    </a>
                    <a href="{{ route('usuario.index') }}" class="{{ $navItemClass('usuario.index') }}" title="Usuarios y roles">
                        <i class="fa-solid fa-user-shield"></i>
                        <span>Usuarios y roles</span>
                    </a>
                    @if ($esAdmin)
                        <a href="{{ route('alcance-bienes.index') }}" class="{{ $navItemClass('alcance-bienes.index') }}" title="Ámbitos y permisos de bienes">
                            <i class="fa-solid fa-shield-halved"></i>
                            <span>Permisos de bienes</span>
                        </a>
                    @endif
                    <a href="{{ route('institucion.index') }}" class="{{ $navItemClass('institucion.index') }}" title="Institución">
                        <i class="fa-solid fa-building-columns"></i>
                        <span>Institución</span>
                    </a>
                    <a href="#" class="nav-item" title="Configuración">
                        <i class="fa-solid fa-gear"></i>
                        <span>Configuración</span>
                    </a>
                @endif
            </div>
        @endif
    </nav>

    <div class="sidebar-footer">
        <div class="stat-pill">
            <span class="stat-pill__label">Bienes</span>
            <strong>{{ number_format($totalBienesAccesibles, 0, ',', '.') }}</strong>
        </div>
    </div>
</aside>
