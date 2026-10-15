@extends('plantillas.app')

@section('titulo', 'Instituciones')
@section('titulo_modulo', 'Instituciones')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de instituciones</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInstitucion">
                <i class="bi bi-plus-lg"></i> Nueva institución
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtInstitucion" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>RUC</th>
                        <th>Nombre</th>
                        <th>Director</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosInstitucion"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalInstitucion')
@endsection

@push('scripts')
    <script>
        window.urlListar = "{{ route('institucion.lista') }}";
        window.urlAgregar = "{{ route('institucion.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.institucion') }}";
        window.urlEditar = "{{ route('institucion.editar') }}";
        window.urlEliminar = "{{ route('institucion.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/institucion.js') }}"></script>
@endpush
