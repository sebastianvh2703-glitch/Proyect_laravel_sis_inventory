@extends('plantillas.app')

@section('titulo', 'Modelos')
@section('titulo_modulo', 'Modelos')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de modelos</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarModelo">
                <i class="bi bi-plus-lg"></i> Nuevo modelo
            </button>
        </div>

        <div id="modeloDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaModelos" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaModelos"></span>
                <button id="reintentarTablaModelos" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtModelo" class="table table-striped table-hover align-middle" style="width: 100%">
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
