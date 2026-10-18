@extends('plantillas.app')

@section('titulo', 'Salas')
@section('titulo_modulo', 'Salas')
@section('seccion', 'Organización')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de salas</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarSala">
                <i class="bi bi-plus-lg"></i> Nueva sala
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtSala" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Programa</th>
                        <th>Nombre</th>
                        <th>Ubicación</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosSala"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalSala')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('sala.lista') }}";
        window.urlAgregar = "{{ route('sala.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.sala') }}";
        window.urlEditar = "{{ route('sala.editar') }}";
        window.urlEliminar = "{{ route('sala.eliminar') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
    </script>
    <script src="{{ asset('js/modulos/sala.js') }}"></script>
@endpush
