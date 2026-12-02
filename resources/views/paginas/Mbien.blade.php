@extends('plantillas.app')

@section('titulo', 'Bienes')
@section('titulo_modulo', 'Bienes')
@section('seccion', 'Inventario')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/3.1.2/css/buttons.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de bienes</h4>
            <div class="d-flex gap-2 flex-wrap">
                @if (\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente())
                    <a href="{{ route('importacion-bienes.index') }}" class="btn btn-outline-primary">Importar desde Excel</a>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarBien">
                        <i class="bi bi-plus-lg"></i> Nuevo bien
                    </button>
                @endif
            </div>
        </div>

        <div class="bien-filtros row g-2 mb-3" aria-label="Filtros de bienes">
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienPrograma">Programa</label><select id="filtroBienPrograma" class="form-select"><option value="">Todos los programas</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienSala">Sala</label><select id="filtroBienSala" class="form-select"><option value="">Todas las salas</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienGrupo">Grupo</label><select id="filtroBienGrupo" class="form-select"><option value="">Todos los grupos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienTipo">Tipo</label><select id="filtroBienTipo" class="form-select"><option value="">Todos los tipos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienEstado">Estado físico</label><select id="filtroBienEstado" class="form-select"><option value="">Todos los estados</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienEstadoOperativo">Estado operativo</label><select id="filtroBienEstadoOperativo" class="form-select"><option value="">Todos los estados operativos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3 d-flex align-items-end"><button type="button" id="limpiarFiltrosBienes" class="btn btn-outline-secondary w-100"><i class="fa-solid fa-filter-circle-xmark me-1" aria-hidden="true"></i>Limpiar filtros</button></div>
        </div>
        <div id="bienFiltroActivo" class="organizacion-card-list__active-filter" role="status" hidden><span id="bienFiltroActivoTexto"></span><button type="button" id="quitarFiltroBien" class="btn btn-sm btn-outline-secondary">Quitar filtro</button></div>
        <div id="bienDataTableShell" class="bien-datatable-shell" aria-busy="false">
            <div id="estadoTablaBienes" class="bien-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="bien-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaBienes"></span>
                <button id="reintentarTablaBienes" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <div id="estadoExportacionBienes" class="bien-table-status bien-table-status--export" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span id="mensajeExportacionBienes"></span>
            </div>
            <table id="dtBien" class="table table-striped table-hover align-middle" style="width: 100%">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Sala</th>
                        <th>Grupos</th>
                        <th>Tipo</th>
                        <th>Estado</th>
                        <th>CBI</th>
                        <th>Código patrimonial</th>
                        <th>Color</th>
                        <th>Descripción</th>
                        <th>Estado operativo</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosBien"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalBien')
    @include('modales.modalBienDetalle')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente());
        window.urlListar = "{{ route('bien.lista') }}";
        window.urlAgregar = "{{ route('bien.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.bien') }}";
        window.urlEditar = "{{ route('bien.editar') }}";
        window.urlEliminar = "{{ route('bien.eliminar') }}";
        window.urlAgregarReferenciaHistorica = "{{ route('bien.referencia-historica.agregar') }}";
        window.urlListarSalas = "{{ route('sala.lista') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
        window.urlListarGrupos = "{{ route('grupo.lista') }}";
        window.urlListarTipos = "{{ route('tipo.lista') }}";
        window.urlListarEstados = "{{ route('estado.lista') }}";
        window.urlListarMarcas = "{{ route('marca.lista') }}";
        window.urlListarModelos = "{{ route('modelo.lista') }}";
        window.urlMovimientosBien = "{{ route('movimientos.index') }}";
        window.bienesUrlFilters = window.location.search;
    </script>
    <script src="https://cdn.datatables.net/buttons/3.1.2/js/buttons.html5.min.js"></script>
    <script src="{{ asset('js/modulos/bien.js') }}"></script>
@endpush
