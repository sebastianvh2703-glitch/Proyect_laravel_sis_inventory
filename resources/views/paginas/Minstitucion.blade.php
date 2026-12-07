@extends('plantillas.app')

@section('titulo', 'Instituciones')
@section('titulo_modulo', 'Instituciones')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar">
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-bank" aria-hidden="true"></i></span>
                <div><h4>INSTITUCIONES</h4><p>Mantenga los datos que organizan los programas y dependencias vinculados a la institución.</p></div>
            </div>
            <div class="modulo-acciones">
            @if (\App\Helpers\Permisos::esAdmin())
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInstitucion">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva institución
            </button>
            @endif
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Consulte la identificación y los datos de contacto de cada institución.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i> desactivar, según autorización.</p>
            </div>
        </div>
        <div class="tabla-filtros mb-3" role="group" aria-label="Filtros de instituciones">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <label class="visually-hidden" for="filtroEstadoInstitucion">Estado</label>
            <select id="filtroEstadoInstitucion" class="form-select" aria-label="Filtrar instituciones por estado">
                <option value="">Todos los estados</option><option value="Activo">Activas</option><option value="Inactivo">Inactivas</option>
            </select>
            <button type="button" id="limpiarFiltroInstitucion" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="institucionDataTableShell" class="estructura-datatable-shell" aria-busy="false">
            <div id="estadoTablaInstituciones" class="estructura-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="estructura-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaInstituciones"></span>
                <button id="reintentarTablaInstituciones" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtInstitucion" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>RUC</th>
                        <th>NOMBRE</th>
                        <th>DIRECTOR</th>
                        <th class="text-center">ESTADO</th>
                        <th class="text-center">ACCIONES</th>
                    </tr>
                </thead>
                <tbody id="datosInstitucion"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalInstitucion')
    @include('modales.modalInstitucionDetalle')
@endsection

@push('scripts')
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/detalle-tabla-accesible.js') }}"></script>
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
