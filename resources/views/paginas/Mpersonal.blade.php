@extends('plantillas.app')

@section('titulo', 'Personales')
@section('titulo_modulo', 'Personales')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de personal</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarPersonal">
                <i class="bi bi-plus-lg"></i> Nuevo personal
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtPersonal" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Apellidos y nombres</th>
                        <th>DNI</th>
                        <th>Email</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosPersonal"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalPersonal')
    <div class="modal fade" id="detallePersonal" tabindex="-1" aria-labelledby="detallePersonalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-panel">
                <div class="modal-header border-0">
                    <h5 class="modal-title" id="detallePersonalLabel">Detalle del personal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Apellidos y nombres</dt><dd class="col-sm-8" id="detallePersonalNombre">—</dd>
                        <dt class="col-sm-4">DNI</dt><dd class="col-sm-8" id="detallePersonalDni">—</dd>
                        <dt class="col-sm-4">Correo</dt><dd class="col-sm-8" id="detallePersonalEmail">—</dd>
                        <dt class="col-sm-4">Teléfono</dt><dd class="col-sm-8" id="detallePersonalTelefono">—</dd>
                        <dt class="col-sm-4">Dirección</dt><dd class="col-sm-8" id="detallePersonalDireccion">—</dd>
                        <dt class="col-sm-4">Estado</dt><dd class="col-sm-8" id="detallePersonalEstado">—</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('personal.lista') }}";
        window.urlAgregar = "{{ route('personal.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.personal') }}";
        window.urlEditar = "{{ route('personal.editar') }}";
        window.urlEliminar = "{{ route('personal.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/personal.js') }}"></script>
@endpush
