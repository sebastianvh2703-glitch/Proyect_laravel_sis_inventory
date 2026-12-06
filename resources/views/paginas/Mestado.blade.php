@extends('plantillas.app')

@section('titulo', 'Estados')
@section('titulo_modulo', 'Estados')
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
                <span class="modulo-icono"><i class="bi bi-activity" aria-hidden="true"></i></span>
                <div>
                    <h4>Estados</h4>
                    <p>Condición física de un bien.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarEstado">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo estado
                </button>
            </div>
        </div>

        <div class="ayuda-breve mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Los estados describen en qué condición está un bien (bueno, regular, malo…). Acciones por fila: <i class="bi bi-pencil mx-1" aria-hidden="true"></i>editar, <i class="bi bi-x-circle mx-1" aria-hidden="true"></i>desactivar o activar.</span>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros de estados">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroEstadoEstado" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosEstado" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="estadoDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaEstados" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaEstados"></span>
                <button id="reintentarTablaEstados" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtEstado" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>Nombre</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosEstado"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalEstado')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('estado.lista') }}";
        window.urlAgregar = "{{ route('estado.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.estado') }}";
        window.urlEditar = "{{ route('estado.editar') }}";
        window.urlEliminar = "{{ route('estado.eliminar') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/estado.js') }}"></script>
@endpush
