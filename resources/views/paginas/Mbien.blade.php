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
                <div><h4>Bienes</h4><p>Consulte y mantenga los bienes institucionales.</p></div>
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
        <div class="tabla-filtros" role="group" aria-label="Filtros de bienes">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroBienPrograma" class="form-select" aria-label="Filtrar por programa"><option value="">Todos los programas</option></select>
            <select id="filtroBienSala" class="form-select" aria-label="Filtrar por sala"><option value="">Todas las salas</option></select>
            <select id="filtroBienGrupo" class="form-select" aria-label="Filtrar por grupo"><option value="">Todos los grupos</option></select>
            <select id="filtroBienTipo" class="form-select" aria-label="Filtrar por tipo"><option value="">Todos los tipos</option></select>
            <select id="filtroBienEstado" class="form-select" aria-label="Filtrar por estado físico"><option value="">Todos los estados físicos</option></select>
            <select id="filtroBienEstadoOperativo" class="form-select" aria-label="Filtrar por estado operativo"><option value="">Todos los estados operativos</option></select>
            <button type="button" id="limpiarFiltrosBienes" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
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
        window.motivosBaja = @json(\App\Models\Bien::MOTIVOS_BAJA);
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
