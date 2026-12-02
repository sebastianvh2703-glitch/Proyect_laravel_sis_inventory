@extends('plantillas.app')

@section('titulo', 'Roles')
@section('titulo_modulo', 'Roles')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de roles</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarRol">
                <i class="bi bi-plus-lg"></i> Nuevo rol
            </button>
        </div>

        <div id="rolDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaRoles" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaRoles"></span>
                <button id="reintentarTablaRoles" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtRol" class="table table-striped table-hover align-middle" style="width: 100%">
                <thead>
                    <tr>
                        <th>ID</th>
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
    <script src="{{ asset('js/modulos/rol.js') }}"></script>
@endpush
