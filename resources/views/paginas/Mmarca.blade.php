@extends('plantillas.app')

@section('titulo', 'Marcas')
@section('titulo_modulo', 'Marcas')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de marcas</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarMarca">
                <i class="bi bi-plus-lg"></i> Nueva marca
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtMarca" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosMarca"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalMarca')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('marca.lista') }}";
        window.urlAgregar = "{{ route('marca.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.marca') }}";
        window.urlEditar = "{{ route('marca.editar') }}";
        window.urlEliminar = "{{ route('marca.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/marca.js') }}"></script>
@endpush
