@extends('plantillas.app')

@section('titulo', 'Usuarios')
@section('titulo_modulo', 'Usuarios')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/buttons.bootstrap5.min.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 usuarios-page">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div>
                    <h4>Gestión de usuarios</h4>
                    <p>Cuentas, roles y permisos en un solo lugar.</p>
                </div>
            </div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarUsuario">
                <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Nuevo usuario
            </button>
        </div>

        <div class="ayuda-breve mb-2">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Acciones por fila: <i class="bi bi-pencil mx-1" aria-hidden="true"></i>editar datos{!! $puedeAsignarRolesPrivilegiados ? ', <i class="bi bi-gear mx-1" aria-hidden="true"></i>permisos de bienes y <i class="bi bi-person-dash mx-1" aria-hidden="true"></i>activar o desactivar' : '' !!}.</span>
        </div>
        <details class="mb-3">
            <summary class="small texto-suave">¿Qué puede hacer cada rol?</summary>
            <div class="roles-guia">
                <div><strong><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Administrador</strong>Acceso institucional completo.</div>
                <div><strong><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Coordinador</strong>Gestiona solo sus programas y ámbitos autorizados.</div>
                <div><strong><i class="bi bi-person-gear me-1" aria-hidden="true"></i>Asistente</strong>Ejecuta únicamente las operaciones concedidas.</div>
                <div><strong><i class="bi bi-eye me-1" aria-hidden="true"></i>Consulta</strong>Solo lectura dentro de sus ámbitos.</div>
            </div>
        </details>

        <div class="usuarios-filtros" role="group" aria-label="Filtros de usuarios">
            <span class="usuarios-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroRolUsuario" class="form-select" aria-label="Filtrar por rol">
                <option value="">Todos los roles</option>
            </select>
            <select id="filtroEstadoUsuario" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosUsuario" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="usuarioDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaUsuarios" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaUsuarios"></span>
                <button id="reintentarTablaUsuarios" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtUsuario" class="table table-hover align-middle" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>Usuario</th>
                        <th>Personal</th>
                        <th>Rol</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosUsuario"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalUsuario')
    @if ($puedeAsignarRolesPrivilegiados)
        @include('modales.modalPermisosUsuario')
    @endif
@endsection

@push('scripts')
    <script>
        window.urlListar = "{{ route('usuario.lista') }}";
        window.urlAgregar = "{{ route('usuario.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.usuario') }}";
        window.urlEditar = "{{ route('usuario.editar') }}";
        window.urlEliminar = "{{ route('usuario.eliminar') }}";
        window.urlListarPersonales = "{{ route('personal.lista') }}";
        window.urlListarRoles = "{{ route('rol.lista') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
        window.urlGuardarProgramas = "{{ route('usuario.programa.guardar') }}";
        window.usuarioPuedeAsignarRolesPrivilegiados = @json($puedeAsignarRolesPrivilegiados);
    </script>
    <script src="{{ asset('vendor/datatables/buttons.html5.min.js') }}"></script>
    @if ($puedeAsignarRolesPrivilegiados)
        <script src="{{ asset('js/modulos/permisosUsuario.js') }}"></script>
    @endif
    <script src="{{ asset('js/modulos/usuario.js') }}"></script>
@endpush
