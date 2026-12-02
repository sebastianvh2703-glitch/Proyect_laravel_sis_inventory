@extends('plantillas.app')

@section('titulo', 'Usuarios')
@section('titulo_modulo', 'Usuarios')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/3.1.2/css/buttons.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de usuarios</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarUsuario">
                <i class="bi bi-plus-lg"></i> Nuevo usuario
            </button>
        </div>

        <div id="usuarioDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaUsuarios" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaUsuarios"></span>
                <button id="reintentarTablaUsuarios" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtUsuario" class="table table-striped table-hover align-middle" style="width: 100%">
                <thead>
                    <tr>
                        <th>ID</th>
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
    <script src="https://cdn.datatables.net/buttons/3.1.2/js/buttons.html5.min.js"></script>
    <script src="{{ asset('js/modulos/usuario.js') }}"></script>
@endpush
