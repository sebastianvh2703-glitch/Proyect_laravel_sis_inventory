@extends('plantillas.app')

@section('titulo', 'Roles')
@section('titulo_modulo', 'Roles')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de roles</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarRol">
                <i class="bi bi-plus-lg"></i> Nuevo rol
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtRol" class="table table-striped table-hover align-middle">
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
