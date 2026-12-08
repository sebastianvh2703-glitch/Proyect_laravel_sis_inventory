@extends('plantillas.app')

@section('titulo', 'Personales')
@section('titulo_modulo', 'Personales')
@section('seccion', 'Administración')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/buttons.bootstrap5.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4 tabla-estandar">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
                <div>
                    <h4>Personal</h4>
                    <p>Personas de la institución: base para cuentas de usuario y responsables de bienes.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                @if($puedeCrearPersonal)
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarPersonal">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo personal
                    </button>
                @endif
            </div>
        </div>

                <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> El registro reúne la identificación y adscripción del personal vinculado al sistema.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o activar. Desactivar a una persona también desactiva su usuario; los botones atenuados explican el motivo.</p>
            </div>
        </div>

        <div class="tabla-filtros" role="group" aria-label="Filtros de personal">
            <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
            <select id="filtroDocumentoPersonal" class="form-select" aria-label="Filtrar por documento">
                <option value="">Todos los documentos</option>
            </select>
            <select id="filtroEstadoPersonal" class="form-select" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <option value="activo">Activos</option>
                <option value="inactivo">Inactivos</option>
            </select>
            <button type="button" id="limpiarFiltrosPersonal" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
        </div>

        <div id="personalDataTableShell" class="catalogo-datatable-shell" aria-busy="false">
            <div id="estadoTablaPersonal" class="catalogo-table-status" role="status" aria-live="polite" aria-atomic="true" hidden>
                <span class="catalogo-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                <span id="mensajeTablaPersonal"></span>
                <button id="reintentarTablaPersonal" type="button" class="btn btn-sm btn-outline-primary" hidden>Reintentar</button>
            </div>
            <table id="dtPersonal" class="table table-hover align-middle tabla-estandar__tabla" style="width: 100%">
                <thead>
                    <tr>
                        <th class="text-center">ID</th>
                        <th>Apellidos y nombres</th>
                        <th>Documento</th>
                        <th>Email</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosPersonal"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalPersonal')
    <div class="modal fade" id="detallePersonal" tabindex="-1" aria-labelledby="detallePersonalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content modal-panel">
                <div class="modal-header">
                    <div class="modulo-titulo">
                        <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                        <div>
                            <h2 id="detallePersonalLabel">Detalle del personal</h2>
                            <p>Solo consulta. Para cambiar datos use Editar.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="organizacion-detail-grid">
                        <article class="organizacion-detail-item"><span><i class="bi bi-person" aria-hidden="true"></i>Apellidos y nombres</span><strong id="detallePersonalNombre">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-card-heading" aria-hidden="true"></i>Documento</span><strong id="detallePersonalDocumento">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-envelope" aria-hidden="true"></i>Correo</span><strong id="detallePersonalEmail">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-telephone" aria-hidden="true"></i>Teléfono</span><strong id="detallePersonalTelefono">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-geo-alt" aria-hidden="true"></i>Dirección</span><strong id="detallePersonalDireccion">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span><div><span id="detallePersonalEstado" class="status-pill">—</span></div></article>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('personal.lista', ['incluir_documento' => 1]) }}";
        window.urlAgregar = "{{ route('personal.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.personal') }}";
        window.urlEditar = "{{ route('personal.editar') }}";
        window.urlEliminar = "{{ route('personal.eliminar') }}";
        window.urlConsultarIdentidad = "{{ route('personal.consultar-identidad') }}";
        window.urlComprobarDocumentoPersonal = "{{ route('personal.comprobar-documento') }}";
        window.consultaIdentidadDisponible = @json($consultaIdentidadDisponible);
        window.codigosConsultaIdentidad = @json($codigosConsultaIdentidad);
        window.modosConsultaIdentidad = @json($modosConsultaIdentidad);
        window.esCoordinadorPersonal = @json($esCoordinador);
        window.puedeCrearPersonal = @json($puedeCrearPersonal);
        window.puedeEditarIdentidad = @json($puedeEditarIdentidad);
        window.puedeSincronizarIdentidad = @json($puedeSincronizarIdentidad);
        window.programasConsultaIdentidad = @json($programasConsultaIdentidad->map(fn ($programa) => ['id' => $programa->idProgramaEstudio, 'nombre' => $programa->nombre])->values());
    </script>
    <script src="{{ asset('js/modulos/consultaIdentidadPersonal.js') }}"></script>
    <script src="{{ asset('vendor/datatables/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/personal.js') }}"></script>
@endpush
