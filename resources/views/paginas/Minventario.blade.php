@extends('plantillas.app')

@section('titulo', 'Inventarios')
@section('titulo_modulo', 'Inventarios')
@section('seccion', 'Inventario')

@section('content')
    @php $puedeEditar = \App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente(); @endphp
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Gestión de inventarios</h4>
            @if ($puedeEditar)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInventario">
                    <i class="bi bi-plus-lg"></i> Nuevo inventario
                </button>
            @endif
        </div>

        <div class="row g-3 mb-3 align-items-end">
            <div class="col-md-3">
                <label for="filtroProgramaInventario" class="form-label">Programa</label>
                <select id="filtroProgramaInventario" class="form-select">
                    <option value="">Todos los programas autorizados</option>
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
            <div class="col-md-3">
                <label for="filtroTipoInventario" class="form-label">Tipo</label>
                <select id="filtroTipoInventario" class="form-select">
                    <option value="">Todos</option>
                    <option value="INTERNO">Interno</option>
                    <option value="DRELM">DRELM</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="filtroPeriodoInventario" class="form-label">Periodo / año</label>
                <input id="filtroPeriodoInventario" class="form-control" type="text" maxlength="7" placeholder="Ej. 2026 o 2026-I">
            </div>
            <div class="col-md-3">
                <label for="filtroSerieInventario" class="form-label">Serie</label>
                <input id="filtroSerieInventario" class="form-control" type="text" maxlength="10">
            </div>
            <div class="col-md-3">
                <label for="filtroNumeroInventario" class="form-label">Número de inventario</label>
                <input id="filtroNumeroInventario" class="form-control" type="text" maxlength="8" inputmode="numeric">
            </div>
            <div class="col-md-3">
                <button id="btnLimpiarFiltrosInventario" type="button" class="btn btn-outline-secondary">Limpiar filtros</button>
            </div>
            <div class="col-md-3">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="mostrarAnuladosInventario" @checked(session('inventarios.mostrar_anulados', false))>
                    <label class="form-check-label" for="mostrarAnuladosInventario">Mostrar inventarios anulados</label>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table id="dtInventario" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Programa</th>
                        <th>Sala</th>
                        <th>Correlativo</th>
                        <th>Coordinador</th>
                        <th>Fecha</th>
                        <th>Fecha cierre</th>
                        <th>Fecha anulación</th>
                        <th>Estado</th>
                        <th class="text-center">Acciones</th>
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
    <link rel="stylesheet" href="{{ asset('css/modulos/inventario.css') }}">
@endpush

@push('scripts')
    <script>
        window.puedeEditar = @json($puedeEditar);
        window.urlListar = "{{ route('inventario.lista') }}";
        window.urlPreferenciaAnulados = "{{ route('inventario.preferencia-anulados') }}";
        window.mostrarAnuladosInventario = @json((bool) session('inventarios.mostrar_anulados', false));
        window.urlAgregar = "{{ route('inventario.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.inventario') }}";
        window.urlEditar = "{{ route('inventario.editar') }}";
        window.urlEliminar = "{{ route('inventario.eliminar') }}";
        window.urlCambiarEstado = "{{ route('inventario.estado') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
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
