@extends('plantillas.app')

@section('titulo', 'Estados')
@section('titulo_modulo', 'Estados')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de estados</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarEstado">
                <i class="bi bi-plus-lg"></i> Nuevo estado
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtEstado" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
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
    <script src="{{ asset('js/modulos/estado.js') }}"></script>
@endpush
