@extends('plantillas.app')

@section('titulo', 'Tipos')
@section('titulo_modulo', 'Tipos')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-tags" aria-hidden="true"></i></span>
                <div>
                    <h4>Tipos de bien</h4>
                    <p>Clasificación general de los bienes.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarTipo">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo tipo
                </button>
            </div>
        </div>

        <div class="ayuda-breve mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Los tipos agrupan los bienes (mobiliario, equipo, etc.). Acciones por fila: <i class="bi bi-pencil mx-1" aria-hidden="true"></i>editar, <i class="bi bi-x-circle mx-1" aria-hidden="true"></i>desactivar o activar.</span>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros de tipos">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroEstadoTipo" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosTipo" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="tipoDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaTipos" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaTipos"></span>
                <button id="reintentarTablaTipos" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtTipo" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>Nombre</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosTipo"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalTipo')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('tipo.lista') }}";
        window.urlAgregar = "{{ route('tipo.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.tipo') }}";
        window.urlEditar = "{{ route('tipo.editar') }}";
        window.urlEliminar = "{{ route('tipo.eliminar') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/tipo.js') }}"></script>
@endpush
