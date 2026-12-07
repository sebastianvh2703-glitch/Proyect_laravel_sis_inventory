@extends('plantillas.app')

@section('titulo', 'Catálogos')
@section('titulo_modulo', 'Catálogos')
@section('seccion', 'Administración')

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar catalogos-page">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-tags" aria-hidden="true"></i></span>
                <div>
                    <h4>Catálogos</h4>
                    <p>Tipos, marcas, modelos, estados y roles que se usan al registrar bienes.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                <button type="button" class="btn btn-primary" id="catalogAddBtn"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><span id="catalogAddTexto">Nuevo tipo</span></button>
            </div>
        </div>

        <div class="catalogo-pestanas" role="tablist" aria-label="Catálogos">
            <button type="button" class="catalog-tab active" data-catalog="tipo" role="tab" aria-selected="true"><i class="bi bi-tags" aria-hidden="true"></i>Tipos de bien</button>
            <button type="button" class="catalog-tab" data-catalog="marca" role="tab" aria-selected="false"><i class="bi bi-bookmark-star" aria-hidden="true"></i>Marcas</button>
            <button type="button" class="catalog-tab" data-catalog="modelo" role="tab" aria-selected="false"><i class="bi bi-cpu" aria-hidden="true"></i>Modelos</button>
            <button type="button" class="catalog-tab" data-catalog="estado" role="tab" aria-selected="false"><i class="bi bi-activity" aria-hidden="true"></i>Estados</button>
            <button type="button" class="catalog-tab" data-catalog="rol" role="tab" aria-selected="false"><i class="bi bi-person-badge" aria-hidden="true"></i>Roles</button>
        </div>

                <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> <span id="catalogAyuda">Los tipos agrupan los bienes (mobiliario, equipo, etc.).</span></p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o activar.</p>
            </div>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros del catálogo">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroEstadoCatalogo" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosCatalogo" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
            <span class="tabla-filtros__resumen"><strong id="catalogTitle">Tipos de bien</strong> · <small id="catalogMeta">0 registros activos</small></span>
        </div>

        <div id="catalogDataTableShell" class="catalog-datatable-shell" aria-busy="false">
            <div id="catalogTableStatus" class="catalog-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalog-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="catalogTableMessage"></span>
                <button id="retryCatalogTable" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="catalogTable" class="table catalog-table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr id="catalogHeaderRow">
                        <th class="text-center">ID</th>
                        <th>Nombre</th>
                        <th>Relación</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="catalogTableBody"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalTipo')
    @include('modales.modalMarca')
    @include('modales.modalModelo')
    @include('modales.modalEstado')
    @include('modales.modalRol')
    @include('modales.modalCatalogoDetalle')
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
@endpush

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.esAsistente = @json(\App\Helpers\Permisos::esAsistente());
        window.permisosCatalogos = @json(\App\Helpers\Permisos::permisosCatalogosActuales());
        window.urlListarTipos = "{{ route('tipo.lista') }}";
        window.urlAgregarTipo = "{{ route('tipo.agregar') }}";
        window.urlObtenerTipo = "{{ route('obtener.tipo') }}";
        window.urlEditarTipo = "{{ route('tipo.editar') }}";
        window.urlEliminarTipo = "{{ route('tipo.eliminar') }}";

        window.urlListarMarcas = "{{ route('marca.lista') }}";
        window.urlAgregarMarca = "{{ route('marca.agregar') }}";
        window.urlObtenerMarca = "{{ route('obtener.marca') }}";
        window.urlEditarMarca = "{{ route('marca.editar') }}";
        window.urlEliminarMarca = "{{ route('marca.eliminar') }}";

        window.urlListarModelos = "{{ route('modelo.lista') }}";
        window.urlAgregarModelo = "{{ route('modelo.agregar') }}";
        window.urlObtenerModelo = "{{ route('obtener.modelo') }}";
        window.urlEditarModelo = "{{ route('modelo.editar') }}";
        window.urlEliminarModelo = "{{ route('modelo.eliminar') }}";

        window.urlListarEstados = "{{ route('estado.lista') }}";
        window.urlAgregarEstado = "{{ route('estado.agregar') }}";
        window.urlObtenerEstado = "{{ route('obtener.estado') }}";
        window.urlEditarEstado = "{{ route('estado.editar') }}";
        window.urlEliminarEstado = "{{ route('estado.eliminar') }}";

        window.urlListarRoles = "{{ route('rol.lista') }}";
        window.urlAgregarRol = "{{ route('rol.agregar') }}";
        window.urlObtenerRol = "{{ route('obtener.rol') }}";
        window.urlEditarRol = "{{ route('rol.editar') }}";
        window.urlEliminarRol = "{{ route('rol.eliminar') }}";

        window.urlListarMarcasCatalogo = "{{ route('marca.lista') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/catalogos.js') }}?v={{ filemtime(public_path('js/modulos/catalogos.js')) }}"></script>
@endpush
