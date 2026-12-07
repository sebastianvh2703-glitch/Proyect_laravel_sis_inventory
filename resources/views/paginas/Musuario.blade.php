@extends('plantillas.app')

@section('titulo', 'Usuarios')
@section('titulo_modulo', 'Usuarios')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/buttons.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 usuarios-page tabla-estandar">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div>
                    <h4>Gestión de usuarios</h4>
                    <p>Cuentas, roles y permisos en un solo lugar.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                @unless ($puedeAsignarRolesPrivilegiados)
                    <span id="cupoAltas" class="cupo-altas" role="status" hidden></span>
                @endunless
                <button type="button" class="btn btn-primary" id="btnNuevoUsuario" data-bs-toggle="modal" data-bs-target="#agregarUsuario">
                    <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Nuevo usuario
                </button>
            </div>
        </div>

        <div id="avisoPedidosClave" class="ayuda-breve ayuda-breve--alerta ayuda-breve--accion mb-2" role="status" hidden>
            <i class="bi bi-key" aria-hidden="true"></i>
            <span id="textoPedidosClave"></span>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnAtenderPedido">Atender</button>
        </div>

                <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Administre cuentas, roles, estado de acceso y permisos asignados.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-pencil" aria-hidden="true"></i> editar datos, <i class="bi bi-gear" aria-hidden="true"></i> revisar accesos y permisos, <i class="bi bi-person-dash" aria-hidden="true"></i>/<i class="bi bi-person-check" aria-hidden="true"></i> desactivar o activar. Los botones atenuados explican el motivo.</p>
            </div>
        </div>
        <details class="mb-3">
            <summary class="small texto-suave">¿Qué puede hacer cada rol?</summary>
            <div class="roles-guia">
                <div><strong><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Administrador</strong>Crea y gestiona todas las cuentas, sin límite. No puede desactivarse a sí mismo.</div>
                <div><strong><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Coordinador</strong>Crea y gestiona Asistentes y Consulta de sus ámbitos, con un límite de altas al mes.</div>
                <div><strong><i class="bi bi-person-gear me-1" aria-hidden="true"></i>Asistente</strong>Ejecuta las operaciones concedidas. No gestiona cuentas.</div>
                <div><strong><i class="bi bi-eye me-1" aria-hidden="true"></i>Consulta</strong>Solo lectura dentro de sus ámbitos. No gestiona cuentas.</div>
            </div>
        </details>

        <div class="tabla-filtros" role="group" aria-label="Filtros de usuarios">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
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
            <table id="dtUsuario" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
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
    @include('modales.modalPermisosUsuario')
    @include('modales.modalRestablecer')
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
        window.urlRestablecer = "{{ route('usuario.restablecer') }}";
@unless ($puedeAsignarRolesPrivilegiados)
        window.urlAmbitosPropios = "{{ route('usuario.ambitos-propios') }}";
@endunless
        window.usuarioPuedeAsignarRolesPrivilegiados = @json($puedeAsignarRolesPrivilegiados);
    </script>
    <script src="{{ asset('vendor/datatables/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/permisosUsuario.js') }}"></script>
    <script src="{{ asset('js/modulos/usuario.js') }}"></script>
@endpush
