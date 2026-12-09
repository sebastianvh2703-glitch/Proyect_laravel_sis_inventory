@extends('plantillas.app')

@section('titulo', 'Movimientos')
@section('titulo_modulo', 'Movimientos de bienes')
@section('seccion', 'Inventario')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
<link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
<link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
<link rel="stylesheet" href="{{ asset('css/modulos/movimientos.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
@endpush

@section('content')
@php
    $puede = fn (string $accion) => in_array($accion, $acciones, true);
    $puedePedir = $rol !== 'CONSULTA';
    $razon = 'Su rol no permite esta acción.';
    $hayGestion = $puede('registrar_incidencia') || $puede('cambiar_estado_operativo') || $puede('reactivar');
    $hayOperacion = $puede('trasladar') || $puede('entregar') || $puede('asignar_responsable') || $puede('prestar') || $puedePedir || $hayGestion;
    $tiles = [
        ['grupo' => 'Mover bienes', 'items' => [
            ['op' => 'traslado', 'permiso' => $puede('trasladar'), 'icono' => 'arrow-left-right', 'titulo' => 'Trasladar', 'texto' => 'Cambie de sala un bien de forma permanente.', 'sello' => 'Única vía para cambiar la sala'],
            ['op' => 'entrega', 'permiso' => $puede('entregar'), 'icono' => 'person-check', 'titulo' => 'Entregar a un responsable', 'texto' => 'Para bienes sin responsable: asigne a quien se hará cargo.'],
            ['op' => 'cambio_responsable', 'permiso' => $puede('asignar_responsable'), 'icono' => 'person-gear', 'titulo' => 'Cambiar de responsable', 'texto' => 'Para bienes con responsable: pase la custodia a otra persona.'],
            ['op' => 'prestamo', 'permiso' => $puede('prestar'), 'icono' => 'clock-history', 'titulo' => 'Prestar', 'texto' => 'Entrega temporal con fecha de retorno.'],
            ['op' => 'pedir', 'permiso' => $puedePedir, 'icono' => 'send', 'titulo' => 'Pedir a otra sala', 'texto' => 'Solicite un bien; su encargado decide y se le avisa.'],
        ]],
        ['grupo' => 'Estado del bien', 'items' => [
            ['op' => 'incidencia', 'permiso' => $puede('registrar_incidencia'), 'icono' => 'exclamation-triangle', 'titulo' => 'Reportar pérdida o robo', 'texto' => 'Abre una investigación y bloquea el bien.', 'tono' => 'danger'],
            ['op' => 'estado', 'permiso' => $puede('cambiar_estado_operativo'), 'icono' => 'tools', 'titulo' => 'Enviar a revisión o mantenimiento', 'texto' => 'Retire el bien de uso con su motivo.', 'tono' => 'warning'],
            ['op' => 'reactivar', 'permiso' => $puede('reactivar'), 'icono' => 'check-circle', 'titulo' => 'Reactivar un bien', 'texto' => 'Devuelva al uso un bien ya revisado.', 'tono' => 'success'],
        ]],
    ];
@endphp
<div class="movimientos-page tabla-estandar surface-card p-3 p-md-4 d-grid gap-3">
    <header class="modulo-cabecera">
        <div class="modulo-titulo">
            <span class="modulo-icono"><i class="bi bi-arrow-left-right" aria-hidden="true"></i></span>
            <div><h4>Movimientos</h4><p>Traslade, entregue o preste bienes, atienda solicitudes y consulte el historial.</p></div>
        </div>
        <div class="modulo-acciones">
            <button id="actualizarMovimientos" type="button" class="btn btn-outline-primary"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Actualizar</button>
        </div>
    </header>
    <div class="ayuda-breve ayuda-breve--contextual">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <div class="ayuda-breve__contenido">
            <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Cómo funciona:</span> elija una acción en <strong>Operar</strong> y el asistente le guía paso a paso. Todo queda en el <strong>Historial</strong>: nada se borra, se corrige con un nuevo registro.</p>
            <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Regla de oro:</span> la sala de un bien solo cambia con <strong>Trasladar</strong>. En Bienes únicamente se elige al crear el bien.</p>
        </div>
    </div>

    <section id="panelAlertasBienes" aria-label="Resumen de alertas operativas" aria-busy="true">
        <div class="row g-3">
            <div class="col-6 col-xl-3"><button type="button" class="stat-pill stat-pill--accion w-100" data-ir-alerta="porVencer"><span class="stat-pill__label"><i class="fa-solid fa-calendar-day stat-pill__icon--upcoming" aria-hidden="true"></i><span class="stat-pill__text">Préstamos por vencer</span></span><strong id="cantidadPorVencer">—</strong></button></div>
            <div class="col-6 col-xl-3"><button type="button" class="stat-pill stat-pill--accion w-100" data-ir-alerta="vencidos"><span class="stat-pill__label"><i class="fa-solid fa-triangle-exclamation stat-pill__icon--overdue" aria-hidden="true"></i><span class="stat-pill__text">Préstamos vencidos</span></span><strong id="cantidadVencidos">—</strong></button></div>
            <div class="col-6 col-xl-3"><button type="button" class="stat-pill stat-pill--accion w-100" data-ir-alerta="investigacion"><span class="stat-pill__label"><i class="fa-solid fa-magnifying-glass stat-pill__icon--investigation" aria-hidden="true"></i><span class="stat-pill__text">En investigación</span></span><strong id="cantidadInvestigacion">—</strong></button></div>
            <div class="col-6 col-xl-3"><button type="button" class="stat-pill stat-pill--accion w-100" data-ir-alerta="revision"><span class="stat-pill__label"><i class="fa-solid fa-screwdriver-wrench stat-pill__icon--maintenance" aria-hidden="true"></i><span class="stat-pill__text">En revisión</span></span><strong id="cantidadRevision">—</strong></button></div>
        </div>
        <div id="estadoAlertasBienes" class="small text-muted mt-2" role="status" aria-live="polite">Cargando alertas operativas…</div>
    </section>

    <div id="estadoOpcionesMovimientos" class="small text-muted" role="status" aria-live="polite" aria-busy="true">Cargando opciones de movimientos…</div>
    <button id="reintentarOpcionesMovimientos" type="button" class="btn btn-outline-primary btn-sm justify-self-start" hidden>
        <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Reintentar carga de bienes
    </button>

    <nav class="movimientos-nav" aria-label="Secciones de Movimientos">
        <div class="nav nav-pills" id="movimientosTabs" role="tablist" aria-label="Áreas de trabajo">
            <button class="nav-link active" id="tabOperar" data-bs-toggle="tab" data-bs-target="#areaOperar" type="button" role="tab" aria-controls="areaOperar" aria-selected="true"><i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Operar</button>
            <button class="nav-link" id="tabSolicitudes" data-bs-toggle="tab" data-bs-target="#areaSolicitudes" type="button" role="tab" aria-controls="areaSolicitudes" aria-selected="false"><i class="bi bi-inbox me-1" aria-hidden="true"></i>Solicitudes <span id="contadorSolicitudes" class="badge text-bg-danger ms-1" hidden></span></button>
            <button class="nav-link" id="tabSeguimiento" data-bs-toggle="tab" data-bs-target="#areaSeguimiento" type="button" role="tab" aria-controls="areaSeguimiento" aria-selected="false"><i class="bi bi-bell me-1" aria-hidden="true"></i>Seguimiento</button>
            <button class="nav-link" id="tabHistorial" data-bs-toggle="tab" data-bs-target="#areaHistorial" type="button" role="tab" aria-controls="areaHistorial" aria-selected="false"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Historial</button>
        </div>
    </nav>

    <div class="tab-content movimientos-tab-content" id="contenidoMovimientos">
        <section class="tab-pane fade show active" id="areaOperar" role="tabpanel" aria-labelledby="tabOperar" tabindex="0">
            @if (!$hayOperacion)
            <p class="text-muted mb-0">No tiene operaciones de movimiento o préstamo disponibles.</p>
            @else
            @foreach ($tiles as $grupo)
            <section class="operar-grupo" aria-labelledby="operarGrupo{{ $loop->index }}">
                <h5 id="operarGrupo{{ $loop->index }}" class="operar-grupo__titulo">{{ $grupo['grupo'] }}</h5>
                <div class="operar-tiles">
                    @foreach ($grupo['items'] as $tile)
                    <button type="button" class="operar-tile{{ isset($tile['tono']) ? ' operar-tile--' . $tile['tono'] : '' }}" data-abrir-operacion="{{ $tile['op'] }}"@if (!$tile['permiso']) disabled aria-disabled="true" title="{{ $razon }}"@endif>
                        <span class="operar-tile__icono"><i class="bi bi-{{ $tile['icono'] }}" aria-hidden="true"></i></span>
                        <span class="operar-tile__texto"><strong>{{ $tile['titulo'] }}</strong><small>{{ $tile['texto'] }}</small>@if (!empty($tile['sello']))<em>{{ $tile['sello'] }}</em>@endif</span>
                        <i class="bi bi-chevron-right operar-tile__flecha" aria-hidden="true"></i>
                    </button>
                    @endforeach
                </div>
            </section>
            @endforeach
            @endif
            <div class="ayuda-breve ayuda-breve--accion"><i class="bi bi-lightbulb" aria-hidden="true"></i><span>¿No ve un bien? Solo aparecen los de sus salas y los que pueden recibir la operación. Los que no se pueden usar se muestran atenuados con el motivo.</span></div>
        </section>
        @include('partials.solicitudesBien')
        <section class="tab-pane fade" id="areaSeguimiento" role="tabpanel" aria-labelledby="tabSeguimiento" tabindex="0">
            <div class="ayuda-breve"><i class="bi bi-bell" aria-hidden="true"></i><span>Préstamos por vencer o vencidos, bienes en investigación y en revisión. Los plazos se calculan al consultar y no se cierran solos.</span></div>
            <section id="panelAlertasDetalle" aria-labelledby="tituloAlertasDetalle">
                <h5 id="tituloAlertasDetalle" class="visually-hidden">Alertas y acciones de seguimiento</h5>
                <div id="detalleAlertasBienes"></div>
            </section>
        </section>
        <section class="tab-pane fade" id="areaHistorial" role="tabpanel" aria-labelledby="tabHistorial" tabindex="0">
            <div class="historial-segmento" role="group" aria-label="Qué historial ver">
                <button type="button" class="chip-operacion is-active" data-historial="movimientos" aria-pressed="true"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>Movimientos</button>
                <button type="button" class="chip-operacion" data-historial="prestamos" aria-pressed="false"><i class="bi bi-clock-history" aria-hidden="true"></i>Préstamos</button>
            </div>

            <section id="panelMovimientosHistorial" aria-busy="true" aria-label="Historial de movimientos">
                <div class="ayuda-breve"><i class="bi bi-shield-lock" aria-hidden="true"></i><span>Registro inmutable. Abra el detalle de un traslado o cambio de responsable para <strong>corregirlo</strong>: se añade un nuevo evento y se conserva el original.</span></div>
                <form id="frmFiltroMovimientosBien" class="tabla-filtros tabla-filtros--formulario" role="search" aria-label="Filtros del historial de movimientos">
                    <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
                    <label class="filtro-fecha"><span>Desde</span><input id="filtroMovimientoDesde" type="date" class="form-control"></label>
                    <label class="filtro-fecha"><span>Hasta</span><input id="filtroMovimientoHasta" type="date" class="form-control"></label>
                    <select id="filtroMovimientoTipo" class="form-select" aria-label="Filtrar por tipo">
                        <option value="">Todos los tipos</option>
                        <option value="ENTREGA">Entrega</option><option value="TRASLADO">Traslado</option><option value="CAMBIO_RESPONSABLE">Cambio de responsable</option>
                        <option value="PRESTAMO">Préstamo</option><option value="DEVOLUCION">Devolución</option><option value="CORRECCION">Corrección</option>
                    </select>
                    <select id="filtroMovimientoDependencia" class="form-select" aria-label="Filtrar por dependencia"><option value="">Todas las dependencias</option></select>
                    <select id="filtroMovimientoSala" class="form-select" aria-label="Filtrar por sala"><option value="">Todas las salas</option></select>
                    <select id="filtroMovimientoPersonal" class="form-select" aria-label="Filtrar por responsable"><option value="">Todos los responsables</option></select>
                    <button class="visually-hidden" type="submit">Aplicar filtros</button>
                    <button class="btn btn-sm btn-link" id="limpiarFiltrosMovimientos" type="button" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
                    <details class="filtro-bien" id="detallesFiltroBien">
                        <summary><i class="bi bi-box-seam" aria-hidden="true"></i>Filtrar por un bien concreto</summary>
                        @include('partials.movimientos.selector-bienes', ['fuente' => 'filtroMovimientoBien', 'buscar' => 'buscarFiltroMovimientoBien', 'etiqueta' => 'filtro por bien', 'leyenda' => 'Bien', 'placeholder' => 'Todos los bienes', 'filtro' => true])
                    </details>
                </form>
                <div id="estadoCargaMovimientos" class="inventra-table-state inventra-table-state--inline" role="status" aria-live="polite" aria-atomic="true" aria-busy="true"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span data-table-state-message>Cargando movimientos…</span><button type="button" class="btn btn-sm btn-outline-primary" data-table-state-retry="movimientos" hidden>Reintentar</button></div>
                <div class="movimientos-table-shell catalogo-datatable-shell">
                    <table id="dtMovimientosBien" class="table table-hover align-middle tabla-estandar__tabla" aria-label="Historial de movimientos">
                        <thead>
                            <tr>
                                <th scope="col"><span class="movimiento-detail-header-icon" tabindex="0" role="img" aria-label="Ver detalle" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalle"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span></th>
                                <th scope="col">ID</th>
                                <th scope="col">Fecha</th>
                                <th scope="col">Tipo</th>
                                <th scope="col">Bienes</th>
                                <th scope="col">Ubicación</th>
                                <th scope="col">Grupos</th>
                                <th scope="col">Responsable</th>
                                <th scope="col">Registrado por</th>
                                <th scope="col">Referencia</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <button id="cargarMasMovimientos" type="button" class="btn btn-outline-secondary btn-sm mt-2" hidden><i class="bi bi-chevron-down me-1" aria-hidden="true"></i>Cargar más movimientos</button>
            </section>

            <section id="panelPrestamosHistorial" aria-busy="true" aria-label="Préstamos registrados" hidden>
                <div class="ayuda-breve"><i class="bi bi-clock-history" aria-hidden="true"></i><span>Cada préstamo muestra su plazo y estado. Con permiso, use <i class="bi bi-calendar-plus" aria-hidden="true"></i> para extender el plazo y <i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> para registrar la devolución.</span></div>
                <div class="tabla-filtros" role="group" aria-label="Filtros de préstamos">
                    <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
                    <select id="filtroPrestamoEstado" class="form-select" aria-label="Filtrar préstamos por estado">
                        <option value="">Todos los estados</option><option value="VIGENTE">Vigentes en plazo</option><option value="Vencido">Vencidos</option><option value="DEVUELTO">Devueltos</option>
                    </select>
                    <button type="button" id="limpiarFiltroPrestamo" class="btn btn-sm btn-link" hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
                </div>
                <div id="estadoCargaPrestamos" class="inventra-table-state inventra-table-state--inline" role="status" aria-live="polite" aria-atomic="true" aria-busy="true"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span data-table-state-message>Cargando préstamos…</span><button type="button" class="btn btn-sm btn-outline-primary" data-table-state-retry="prestamos" hidden>Reintentar</button></div>
                <div class="movimientos-table-shell catalogo-datatable-shell">
                    <table id="dtPrestamosBien" class="table table-hover align-middle tabla-estandar__tabla" aria-label="Préstamos registrados">
                        <thead>
                            <tr>
                                <th scope="col"><span class="movimiento-detail-header-icon" tabindex="0" role="img" aria-label="Ver detalle" data-bs-toggle="tooltip" data-bs-placement="top" title="Ver detalle"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span></th>
                                <th scope="col">ID</th>
                                <th scope="col">Destinatario</th>
                                <th scope="col">Bienes</th>
                                <th scope="col">Préstamo</th>
                                <th scope="col">Retorno previsto</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div id="filtroAlertaPrestamoActivo" class="movimiento-alert-focus" role="status" hidden>Mostrando el préstamo <strong data-prestamo-id></strong><button id="quitarFiltroAlertaPrestamo" type="button" class="btn btn-sm btn-outline-secondary ms-2">Quitar filtro</button></div>
                <button id="cargarMasPrestamos" type="button" class="btn btn-outline-secondary btn-sm mt-2" hidden><i class="bi bi-chevron-down me-1" aria-hidden="true"></i>Cargar más préstamos</button>
            </section>
        </section>
    </div>
</div>

@if ($hayOperacion)
@include('partials.movimientos.modal-operacion')
@endif

<div class="modal fade" id="modalAccionPrestamo" tabindex="-1" aria-labelledby="modalAccionPrestamoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="frmAccionPrestamo" class="modal-content">
            <div class="modal-header">
                <h5 id="modalAccionPrestamoTitulo" class="modal-title">Préstamo</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="idPrestamoDetalleAccion"><input type="hidden" id="idPrestamoAccion">
                <div class="campo-extension"><label for="nuevaFechaPrestamo" class="form-label">Nueva fecha de retorno</label><input id="nuevaFechaPrestamo" type="date" class="form-control"></div>
                <div class="campo-devolucion d-grid gap-3" hidden>
                    <label for="salaRetornoPrestamo" class="form-label">Ubicación de retorno</label><select id="salaRetornoPrestamo" class="form-select">
                        <option value="">Proponer ubicación de origen</option>
                    </select>
                    <label for="condicionRetornoPrestamo" class="form-label">Condición física</label><select id="condicionRetornoPrestamo" class="form-select">
                        <option value="NUEVO">Nuevo</option>
                        <option value="BUENO">Bueno</option>
                        <option value="REGULAR">Regular</option>
                        <option value="MALO">Malo</option>
                        <option value="DAÑADO">Dañado</option>
                    </select>
                    <label class="form-check"><input id="requiereRevisionPrestamo" type="checkbox" class="form-check-input"><span class="form-check-label">Requiere revisión</span></label>
                    <label for="daniosRetornoPrestamo" class="form-label">Daños</label><textarea id="daniosRetornoPrestamo" class="form-control" maxlength="2000"></textarea>
                    <label for="personalRecibePrestamo" class="form-label">Persona que recibe</label><select id="personalRecibePrestamo" class="form-select">
                        <option value="">Seleccione Personal</option>
                    </select>
                </div>
                <label for="motivoAccionPrestamo" class="form-label mt-3">Motivo u observaciones</label><textarea id="motivoAccionPrestamo" class="form-control" minlength="5" maxlength="1000" required></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div>
        </form>
    </div>
</div>
@if (in_array('registrar_incidencia', $acciones, true))
<div class="modal fade" id="modalResolverIncidencia" tabindex="-1" aria-labelledby="modalResolverIncidenciaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="frmResolverIncidencia" class="modal-content">
            <div class="modal-header">
                <h5 id="modalResolverIncidenciaTitulo" class="modal-title">Resolver investigación</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body"><input type="hidden" id="idIncidenciaResolver"><input type="hidden" id="resultadoIncidenciaResolver">
                <label for="notaIncidenciaResolver" class="form-label">Resultado de la investigación</label>
                <textarea id="notaIncidenciaResolver" class="form-control" minlength="5" maxlength="3000" required></textarea>
                <div class="form-text">Confirmar registra pérdida o robo. Descartar retira el bloqueo investigativo sin borrar el historial.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Registrar resultado</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    window.movimientosPuedeEditar = @json($rol !== 'CONSULTA');
    window.movimientosAcciones = @json($acciones);
    window.movimientosUrls = {
        index: @json(route('movimientos.index')),
        opciones: @json(route('movimientos.opciones')),
        listar: @json(route('movimientos.lista')),
        gruposSala: @json(url('/movimientos-bienes/salas')),
        prestamos: @json(route('movimientos.prestamos')),
        alertas: @json(route('movimientos.alertas')),
        registrar: @json(route('movimientos.registrar')),
        prestar: @json(route('movimientos.prestar')),
        extender: @json(route('movimientos.extender')),
        devolver: @json(route('movimientos.devolver')),
        incidencia: @json(route('movimientos.incidencia')),
        confirmarIncidencia: @json(route('movimientos.incidencia.confirmar')),
        estadoOperativo: @json(route('movimientos.estado-operativo')),
        revertir: @json(route('movimientos.revertir')),
        reactivar: @json(route('movimientos.reactivar'))
    };
</script>
<script src="{{ asset('vendor/datatables/buttons.html5.min.js') }}"></script>
<script src="{{ asset('js/tabla-estandar.js') }}"></script>
<script src="{{ asset('js/modulos/movimientosBien.js') }}"></script>
<script src="{{ asset('js/modulos/solicitudesBien.js') }}"></script>
<script src="{{ asset('js/modulos/operacionGuiada.js') }}"></script>
@endpush