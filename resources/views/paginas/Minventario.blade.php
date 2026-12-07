@extends('plantillas.app')

@section('titulo', 'Inventarios')
@section('titulo_modulo', 'Inventarios')
@section('seccion', 'Inventario')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
@endpush

@section('content')
    @php $puedeEditar = (bool) ($puedeInventariar ?? false); @endphp
    <div class="surface-card p-3 p-md-4 inventario-page tabla-estandar">
        <div id="inventarioContextualStatus" class="alert alert-warning" role="status" hidden>
            El inventario no esta disponible para esta cuenta. Puedes continuar con el listado autorizado.
        </div>
        @if (!($inventarioContextualDisponible ?? true))
            <div class="alert alert-warning" role="status">El registro ya no está disponible para tu ámbito.</div>
        @endif
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
                <div>
                    <h4>INVENTARIOS</h4>
                    <p>Consulte inventarios por unidad, sala y periodo; abra un registro para revisar sus bienes y responsables.</p>
                </div>
            </div>
            @if ($puedeEditar)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInventario">
                    <i class="bi bi-plus-lg"></i> Nuevo inventario
                </button>
            @else
                <span class="text-muted small" role="status">El permiso funcional «inventariar» es necesario para crear o modificar inventarios.</span>
            @endif
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Cada registro reúne el periodo, la unidad, la sala, responsables, fechas y estado del inventario.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-eye" aria-hidden="true"></i> detalle; según estado y permiso, <i class="bi bi-pencil" aria-hidden="true"></i> editar, <i class="bi bi-check-circle" aria-hidden="true"></i> cerrar o reabrir, <i class="bi bi-slash-circle" aria-hidden="true"></i> anular y <i class="bi bi-x-circle" aria-hidden="true"></i> desactivar.</p>
            </div>
        </div>

        <div class="row g-3 mb-3 align-items-end inventario-filtros-principales">
            <div class="col-md-3">
                <label for="filtroProgramaInventario" class="form-label">Programa</label>
                <select id="filtroProgramaInventario" class="form-select">
                    <option value="">Todos los programas autorizados</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="filtroDependenciaInventario" class="form-label">Dependencia</label>
                <select id="filtroDependenciaInventario" class="form-select">
                    <option value="">Todas las dependencias autorizadas</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="filtroSalaInventario" class="form-label">Sala</label>
                <select id="filtroSalaInventario" class="form-select">
                    <option value="">Todas las salas autorizadas</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="filtroEstadoInventario" class="form-label">Filtrar por estado</label>
                <select id="filtroEstadoInventario" class="form-select">
                    <option value="">Todos</option>
                    <option value="ABIERTO">Abiertos</option>
                    <option value="CERRADO">Cerrados</option>
                    <option value="ANULADO">Anulados</option>
                </select>
            </div>
        </div>

        <details class="inventario-filtros-avanzados mb-3">
            <summary>Más filtros</summary>
            <div class="row g-3 pt-3 align-items-end">
                <div class="col-sm-6 col-xl-3">
                    <label for="filtroTipoInventario" class="form-label">Tipo</label>
                    <select id="filtroTipoInventario" class="form-select">
                        <option value="">Todos</option>
                        <option value="INTERNO">Interno</option>
                        <option value="DRELM">DRELM</option>
                    </select>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label for="filtroPeriodoInventario" class="form-label">Periodo / año</label>
                    <input id="filtroPeriodoInventario" class="form-control" type="text" maxlength="7" placeholder="Ej. 2026 o 2026-I">
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label for="filtroSerieInventario" class="form-label">Serie</label>
                    <input id="filtroSerieInventario" class="form-control" type="text" maxlength="10" placeholder="Buscar serie">
                </div>
                <div class="col-sm-6 col-xl-3">
                    <label for="filtroNumeroInventario" class="form-label">Número de inventario</label>
                    <input id="filtroNumeroInventario" class="form-control" type="text" maxlength="8" inputmode="numeric" placeholder="N.º de inventario">
                </div>
            </div>
        </details>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3 inventario-filtros-acciones">
            <button id="btnLimpiarFiltrosInventario" type="button" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="mostrarAnuladosInventario" @checked(session('inventarios.mostrar_anulados', false))>
                <label class="form-check-label" for="mostrarAnuladosInventario">Mostrar inventarios anulados</label>
            </div>
        </div>

        <div class="inventario-table-shell">
            <div id="inventarioTableStatus" class="inventario-table-status" role="status" aria-live="polite" aria-atomic="true" aria-busy="true">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span data-inventario-table-message>Cargando inventarios…</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-inventario-table-retry hidden><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Reintentar</button>
            </div>
            <table id="dtInventario" class="table table-hover align-middle tabla-estandar__tabla">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>PROGRAMA / DEPENDENCIA</th>
                        <th>SALA</th>
                        <th>CORRELATIVO</th>
                        <th>RESPONSABLES</th>
                        <th>FECHA</th>
                        <th>FECHA CIERRE</th>
                        <th>FECHA ANULACIÓN</th>
                        <th>ESTADO</th>
                        <th class="inventario-col-orden-interno" aria-hidden="true"></th>
                        <th class="text-center">ACCIONES</th>
                    </tr>
                </thead>
                <tbody id="datosInventario"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalInventario')
    @include('modales.modalDetalleInventario')
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/inventario.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/detalle-tabla-accesible.js') }}"></script>
    <script>
        window.puedeEditar = @json($puedeEditar);
        window.puedeInventariar = @json((bool) ($puedeInventariar ?? false));
        window.esAdministradorInventarios = @json((bool) ($esAdministradorInventarios ?? false));
        window.urlListar = "{{ route('inventario.lista') }}";
        window.urlPreferenciaAnulados = "{{ route('inventario.preferencia-anulados') }}";
        window.mostrarAnuladosInventario = @json((bool) session('inventarios.mostrar_anulados', false));
        window.idInventarioContextual = @json($idInventarioContextual ?? null);
        window.urlAgregar = "{{ route('inventario.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.inventario') }}";
        window.urlEditar = "{{ route('inventario.editar') }}";
        window.urlEliminar = "{{ route('inventario.eliminar') }}";
        window.urlCambiarEstado = "{{ route('inventario.estado') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
        window.urlListarDependencias = "{{ route('dependencia.lista') }}";
        window.urlListarSalas = "{{ route('sala.lista') }}";
        window.urlCorrelativoInventario = "{{ route('inventario.correlativo') }}";
        window.urlListarPersonales = "{{ route('personal.lista') }}";
        window.urlListarPersonalesInventario = "{{ route('inventario.personal') }}";
        window.urlListarBienes = "{{ route('bien.lista') }}";
        window.urlListarDetallesInventario = "{{ route('detalleinventario.lista') }}";
        window.urlAgregarDetalleInventario = "{{ route('detalleinventario.agregar') }}";
        window.urlEliminarDetalleInventario = "{{ route('detalleinventario.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/inventario.js') }}"></script>
@endpush
