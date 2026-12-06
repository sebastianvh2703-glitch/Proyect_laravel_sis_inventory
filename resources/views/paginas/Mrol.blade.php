@extends('plantillas.app')

@section('titulo', 'Roles')
@section('titulo_modulo', 'Roles')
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
                <span class="modulo-icono"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                <div>
                    <h4>Roles</h4>
                    <p>Perfiles de acceso del sistema.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarRol">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo rol
                </button>
            </div>
        </div>

        <div class="ayuda-breve mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Los roles base (Administrador, Coordinador, Asistente, Consulta) definen lo que cada persona puede hacer. Acciones por fila: <i class="bi bi-pencil mx-1" aria-hidden="true"></i>editar, <i class="bi bi-x-circle mx-1" aria-hidden="true"></i>desactivar o activar.</span>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros de roles">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroEstadoRol" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosRol" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="rolDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaRoles" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaRoles"></span>
                <button id="reintentarTablaRoles" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtRol" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosRol"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalRol')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('rol.lista') }}";
        window.urlAgregar = "{{ route('rol.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.rol') }}";
        window.urlEditar = "{{ route('rol.editar') }}";
        window.urlEliminar = "{{ route('rol.eliminar') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/rol.js') }}"></script>
@endpush
