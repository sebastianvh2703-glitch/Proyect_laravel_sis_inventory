@extends('plantillas.app')

@section('titulo', 'Modelos')
@section('titulo_modulo', 'Modelos')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-cpu" aria-hidden="true"></i></span>
                <div>
                    <h4>Modelos</h4>
                    <p>Modelos de cada marca.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarModelo">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo modelo
                </button>
            </div>
        </div>

        <div class="ayuda-breve mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>Cada modelo pertenece a una marca. Acciones por fila: <i class="bi bi-pencil mx-1" aria-hidden="true"></i>editar, <i class="bi bi-x-circle mx-1" aria-hidden="true"></i>desactivar o activar.</span>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros de modelos">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroEstadoModelo" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosModelo" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="modeloDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaModelos" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaModelos"></span>
                <button id="reintentarTablaModelos" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtModelo" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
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
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/modelo.js') }}"></script>
@endpush
