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
