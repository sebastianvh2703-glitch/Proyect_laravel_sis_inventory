@extends('plantillas.app')

@section('titulo', 'Bienes')
@section('titulo_modulo', 'Bienes')
@section('seccion', 'Inventario')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/buttons.bootstrap5.min.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar">
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
                <div><h4>BIENES</h4><p>Localice bienes por ubicación, grupo o estado y revise su información antes de realizar una acción.</p></div>
            </div>
            <div class="modulo-acciones">
                @if (\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente())
                    <a href="{{ route('importacion-bienes.index') }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Importar desde Excel</a>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarBien">
                        <i class="bi bi-plus-lg"></i> Nuevo bien
                    </button>
                @endif
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> El listado reúne identificación, clasificación, ubicación y condición de los bienes.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-eye" aria-hidden="true"></i> detalle; según permisos, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o activar. El detalle expandible aparece cuando se ocultan columnas.</p>
            </div>
        </div>
        <div class="tabla-filtros__titulo mb-2"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar bienes</div>
        <div class="bien-filtros row g-2 mb-3" aria-label="Filtros de bienes">
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienPrograma">Programa</label><select id="filtroBienPrograma" class="form-select"><option value="">Todos los programas</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienSala">Sala</label><select id="filtroBienSala" class="form-select"><option value="">Todas las salas</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienGrupo">Grupo</label><select id="filtroBienGrupo" class="form-select"><option value="">Todos los grupos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienTipo">Tipo</label><select id="filtroBienTipo" class="form-select"><option value="">Todos los tipos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienEstado">Estado físico</label><select id="filtroBienEstado" class="form-select"><option value="">Todos los estados</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroBienEstadoOperativo">Estado operativo</label><select id="filtroBienEstadoOperativo" class="form-select"><option value="">Todos los estados operativos</option></select></div>
            <div class="col-12 col-sm-6 col-lg-3 d-flex align-items-end"><button type="button" id="limpiarFiltrosBienes" class="btn btn-outline-secondary w-100" hidden><i class="bi bi-funnel me-1" aria-hidden="true"></i>Limpiar filtros</button></div>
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
            <table id="dtBien" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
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
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/detalle-tabla-accesible.js') }}"></script>
    <script src="{{ asset('vendor/datatables/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('js/modulos/bien.js') }}"></script>
@endpush
