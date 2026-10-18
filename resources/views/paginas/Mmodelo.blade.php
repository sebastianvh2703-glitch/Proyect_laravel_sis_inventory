@extends('plantillas.app')

@section('titulo', 'Modelos')
@section('titulo_modulo', 'Modelos')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de modelos</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarModelo">
                <i class="bi bi-plus-lg"></i> Nuevo modelo
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtModelo" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Marca</th>
                        <th>Nombre</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosModelo"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalModelo')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('modelo.lista') }}";
        window.urlAgregar = "{{ route('modelo.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.modelo') }}";
        window.urlEditar = "{{ route('modelo.editar') }}";
        window.urlEliminar = "{{ route('modelo.eliminar') }}";
        window.urlListarMarcas = "{{ route('marca.lista') }}";
    </script>
    <script src="{{ asset('js/modulos/modelo.js') }}"></script>
@endpush
