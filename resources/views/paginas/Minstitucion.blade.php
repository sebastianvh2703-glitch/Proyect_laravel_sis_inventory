@extends('plantillas.app')

@section('titulo', 'Instituciones')
@section('titulo_modulo', 'Instituciones')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de instituciones</h4>
            @if (\App\Helpers\Permisos::esAdmin())
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInstitucion">
                <i class="bi bi-plus-lg"></i> Nueva institución
            </button>
            @endif
        </div>

        <div id="institucionDataTableShell" class="estructura-datatable-shell" aria-busy="false">
            <div id="estadoTablaInstituciones" class="estructura-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="estructura-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaInstituciones"></span>
                <button id="reintentarTablaInstituciones" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtInstitucion" class="table table-striped table-hover align-middle" style="width: 100%">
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
        window.puedeAdministrarInstituciones = @json(\App\Helpers\Permisos::esAdmin());
        window.urlListar = "{{ route('institucion.lista') }}";
        window.urlAgregar = "{{ route('institucion.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.institucion') }}";
        window.urlEditar = "{{ route('institucion.editar') }}";
        window.urlEliminar = "{{ route('institucion.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/institucion.js') }}"></script>
@endpush
