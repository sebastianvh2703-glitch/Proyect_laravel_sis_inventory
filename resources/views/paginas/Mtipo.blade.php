@extends('plantillas.app')

@section('titulo', 'Tipos')
@section('titulo_modulo', 'Tipos')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de tipos</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarTipo">
                <i class="bi bi-plus-lg"></i> Nuevo tipo
            </button>
        </div>

        <div id="tipoDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaTipos" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaTipos"></span>
                <button id="reintentarTablaTipos" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtTipo" class="table table-striped table-hover align-middle" style="width: 100%">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosTipo"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalTipo')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('tipo.lista') }}";
        window.urlAgregar = "{{ route('tipo.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.tipo') }}";
        window.urlEditar = "{{ route('tipo.editar') }}";
        window.urlEliminar = "{{ route('tipo.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/tipo.js') }}"></script>
@endpush
