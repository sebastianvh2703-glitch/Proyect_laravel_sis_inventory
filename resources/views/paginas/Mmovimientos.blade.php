@extends('plantillas.app')

@section('titulo', 'Movimientos')
@section('titulo_modulo', 'Movimientos de bienes')
@section('seccion', 'Inventario')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
@endpush

@section('content')
@php
    $accionesDirectas = array_values(array_intersect($acciones, ['entregar', 'trasladar', 'asignar_responsable']));
    $puedeDirecto = count($accionesDirectas) > 0 || in_array('prestar', $acciones, true);
    $puedePedir = $rol !== 'CONSULTA';
@endphp
<div class="movimientos-page surface-card p-3 p-md-4 d-grid gap-3">
    <header class="modulo-cabecera">
        <div class="modulo-titulo">
            <span class="modulo-icono"><i class="bi bi-arrow-left-right" aria-hidden="true"></i></span>
            <div><h4>Movimientos</h4><p>Traslade, entregue o preste bienes y siga su historial.</p></div>
        </div>
        <div class="modulo-acciones">
            <button id="actualizarMovimientos" type="button" class="btn btn-outline-primary"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Actualizar</button>
        </div>
    </header>
    <div class="ayuda-breve ayuda-breve--contextual">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <div class="ayuda-breve__contenido">
            <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Operar:</span> registre ahora un traslado, entrega o préstamo, o pida un bien a otra sala; el encargado recibe un aviso.</p>
            <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Seguimiento:</span> los plazos vencidos se calculan al consultar; no se cierran automáticamente.</p>
        </div>
    </div>
    <section id="panelAlertasBienes" aria-label="Resumen de alertas operativas" aria-busy="true">
        <div class="row g-3">
            <div class="col-6 col-xl-3">
                <div class="stat-pill w-100"><span class="stat-pill__label"><i class="fa-solid fa-calendar-day stat-pill__icon--upcoming" aria-hidden="true"></i><span class="stat-pill__text">Préstamos por vencer</span></span><strong id="cantidadPorVencer">—</strong></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-pill w-100"><span class="stat-pill__label"><i class="fa-solid fa-triangle-exclamation stat-pill__icon--overdue" aria-hidden="true"></i><span class="stat-pill__text">Préstamos vencidos</span></span><strong id="cantidadVencidos">—</strong></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-pill w-100"><span class="stat-pill__label"><i class="fa-solid fa-magnifying-glass stat-pill__icon--investigation" aria-hidden="true"></i><span class="stat-pill__text">En investigación</span></span><strong id="cantidadInvestigacion">—</strong></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-pill w-100"><span class="stat-pill__label"><i class="fa-solid fa-screwdriver-wrench stat-pill__icon--maintenance" aria-hidden="true"></i><span class="stat-pill__text">En revisión</span></span><strong id="cantidadRevision">—</strong></div>
            </div>
        </div>
        <div id="estadoAlertasBienes" class="small text-muted mt-2" role="status" aria-live="polite">Cargando alertas operativas…</div>
    </section>

    <div id="estadoOpcionesMovimientos" class="small text-muted" role="status" aria-live="polite" aria-busy="true">Cargando opciones de movimientos…</div>
    <button id="reintentarOpcionesMovimientos" type="button" class="btn btn-outline-primary btn-sm justify-self-start" hidden>
        <i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i> Reintentar carga de bienes
    </button>
    <nav class="movimientos-nav" aria-label="Secciones de Movimientos">
        <div class="nav nav-pills" id="movimientosTabs" role="tablist" aria-label="Áreas de trabajo">
            <button class="nav-link active" id="tabOperar" data-bs-toggle="tab" data-bs-target="#areaOperar" type="button" role="tab" aria-controls="areaOperar" aria-selected="true"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Operar</button>
            <button class="nav-link" id="tabSeguimiento" data-bs-toggle="tab" data-bs-target="#areaSeguimiento" type="button" role="tab" aria-controls="areaSeguimiento" aria-selected="false"><i class="bi bi-bell me-1" aria-hidden="true"></i>Seguimiento</button>
            <button class="nav-link" id="tabHistorial" data-bs-toggle="tab" data-bs-target="#areaHistorial" type="button" role="tab" aria-controls="areaHistorial" aria-selected="false"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Historial</button>
            <button class="nav-link" id="tabGestion" data-bs-toggle="tab" data-bs-target="#areaGestion" type="button" role="tab" aria-controls="areaGestion" aria-selected="false"><i class="bi bi-tools me-1" aria-hidden="true"></i>Gestión operativa</button>
            <button class="nav-link" id="tabSolicitudes" data-bs-toggle="tab" data-bs-target="#areaSolicitudes" type="button" role="tab" aria-controls="areaSolicitudes" aria-selected="false"><i class="bi bi-hand-index-thumb me-1" aria-hidden="true"></i>Solicitudes <span id="contadorSolicitudes" class="badge text-bg-danger ms-1" hidden></span></button>
        </div>
    </nav>
    <div class="tab-content movimientos-tab-content" id="contenidoMovimientos">
        <section class="tab-pane fade show active" id="areaOperar" role="tabpanel" aria-labelledby="tabOperar" tabindex="0">
            @if (!$puedeDirecto && !$puedePedir)
            <p class="text-muted mb-0">No tiene operaciones de movimiento o préstamo disponibles.</p>
            @endif
            @if ($puedeDirecto && $puedePedir)
            <div class="modo-operacion" role="group" aria-label="Forma de operar">
                <button type="button" class="modo-operacion__opcion is-active" data-modo-operacion="directo" aria-pressed="true"><i class="bi bi-lightning-charge" aria-hidden="true"></i><span><strong>Registrar ahora</strong><small>El bien está a su cargo o tiene permiso para moverlo.</small></span></button>
                <button type="button" class="modo-operacion__opcion" data-modo-operacion="pedir" aria-pressed="false"><i class="bi bi-send" aria-hidden="true"></i><span><strong>Pedir a otra sala</strong><small>El encargado de la sala recibe un aviso y decide.</small></span></button>
            </div>
            @endif
            @if ($puedeDirecto)
            <div id="modoDirecto" class="modo-directo">
                <div class="chips-operacion" role="group" aria-label="Tipo de operación">
                    @if (in_array('trasladar', $acciones, true))<button type="button" class="chip-operacion is-active" data-operacion-directa="TRASLADO" aria-pressed="true"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>Trasladar</button>@endif
                    @if (in_array('entregar', $acciones, true))<button type="button" class="chip-operacion" data-operacion-directa="ENTREGA" aria-pressed="false"><i class="bi bi-person-check" aria-hidden="true"></i>Entregar</button>@endif
                    @if (in_array('asignar_responsable', $acciones, true))<button type="button" class="chip-operacion" data-operacion-directa="CAMBIO_RESPONSABLE" aria-pressed="false"><i class="bi bi-person-gear" aria-hidden="true"></i>Cambiar responsable</button>@endif
                    @if (in_array('prestar', $acciones, true))<button type="button" class="chip-operacion" data-operacion-directa="PRESTAMO" aria-pressed="false"><i class="bi bi-clock-history" aria-hidden="true"></i>Prestar</button>@endif
                </div>
            <div class="row g-3">
                @if (count(array_intersect($acciones, ['entregar', 'trasladar', 'asignar_responsable'])) > 0)
                <div class="col-12" id="panelOperacionMovimiento">
                    <section class="surface-card p-3 p-md-4 h-100 movimiento-panel">
                        <div class="movimiento-panel__heading"><span class="movimiento-panel__icon"><i class="fa-solid fa-right-left" aria-hidden="true"></i></span>
                            <div>
                                <h5>Registrar entrega, traslado o cambio de responsable</h5>
                                <p>Seleccione los bienes y complete únicamente los datos de esta operación.</p>
                            </div>
                        </div>
                        <form id="frmMovimientoBien" class="d-grid movimiento-form" aria-busy="true">
                            <div class="visually-hidden"><label for="tipoMovimientoBien" class="form-label">Movimiento</label><select id="tipoMovimientoBien" class="form-select" required>
                                    @if (in_array('trasladar', $acciones, true)) <option value="TRASLADO">Traslado</option> @endif
                                    @if (in_array('entregar', $acciones, true)) <option value="ENTREGA">Entrega</option> @endif
                                    @if (in_array('asignar_responsable', $acciones, true)) <option value="CAMBIO_RESPONSABLE">Cambio de responsable</option> @endif
                                </select></div>
                            <fieldset class="selector-bienes" data-selector-bienes data-selector-modo="multiple" data-selector-source="bienesMovimiento" data-selector-label="bienes para movimiento">
                                <legend class="form-label mb-1">Bienes <span class="badge text-bg-secondary" data-selector-conteo>0/100 seleccionados</span></legend>
                                <label class="visually-hidden" for="buscarBienesMovimiento">Buscar bienes para movimiento</label>
                                <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarBienesMovimiento" type="search" class="form-control" data-selector-busqueda placeholder="Buscar por CBI, código, descripción, marca o modelo" autocomplete="off" aria-describedby="ayudaBienesMovimiento"></div>
                                <div id="ayudaBienesMovimiento" class="form-text mb-2">Puede seleccionar hasta 100 bienes dentro de los ámbitos autorizados. Las selecciones se conservan al buscar.</div>
                                <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bienes seleccionados para movimiento"></div>
                                <div class="selector-bienes__resultados" data-selector-resultados role="group" aria-label="Resultados de bienes para movimiento"></div>
                                <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div>
                                <select id="bienesMovimiento" class="selector-bienes__source" multiple tabindex="-1" aria-hidden="true"></select>
                            </fieldset>
                            <div class="row g-3">
                                <div class="col-md-6 campo-sala-destino"><label for="salaDestinoMovimiento" class="form-label">Sala de destino</label><select id="salaDestinoMovimiento" class="form-select">
                                        <option value="">Seleccione sala</option>
                                    </select></div>
                                <div class="col-md-6 campo-personal-destino"><label for="personalDestinoMovimiento" class="form-label">Nuevo responsable</label><select id="personalDestinoMovimiento" class="form-select">
                                        <option value="">Seleccione Personal</option>
                                    </select></div>
                            </div>
                            <section id="panelGruposTraslado" class="border rounded p-3 campo-grupos-destino" hidden aria-labelledby="tituloGruposTraslado" aria-busy="false">
                                <h6 id="tituloGruposTraslado" class="mb-2">Ubicación y grupos actuales</h6>
                                <div id="resumenGruposActuales" class="small text-muted mb-3">Seleccione bienes para revisar su ubicación y grupos actuales.</div>
                                <div id="cargandoGruposDestino" class="small text-muted" role="status" aria-live="polite" hidden>Cargando grupos disponibles de la sala seleccionada…</div>
                                <div id="sinGruposDestino" class="alert alert-info py-2 mb-0" hidden>La sala de destino no tiene grupos. Los bienes quedarán sin grupo.</div>
                                <div id="decisionGruposDestino" hidden>
                                    <p id="salaGruposDestinoEtiqueta" class="small fw-semibold mb-2"></p>
                                    <div class="form-check"><input class="form-check-input" type="radio" name="decisionGruposDestino" id="usarGruposDestino" value="grupos"><label class="form-check-label" for="usarGruposDestino">Asignar grupos seleccionados a todos los bienes</label></div>
                                    <div class="form-check mb-2"><input class="form-check-input" type="radio" name="decisionGruposDestino" id="dejarSinGrupoDestino" value="sin_grupo"><label class="form-check-label" for="dejarSinGrupoDestino">Dejar los bienes sin grupo</label></div>
                                    <div id="selectorGruposDestinoContenedor" hidden>
                                        <fieldset id="selectorGruposDestino" class="selector-grupos" aria-describedby="ayudaGruposDestino">
                                            <legend class="form-label mb-1">Grupos de la sala de destino <span id="conteoGruposDestino" class="badge text-bg-secondary">0 seleccionados</span></legend>
                                            <label class="visually-hidden" for="buscarGruposDestino">Buscar grupos de la sala de destino</label>
                                            <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarGruposDestino" type="search" class="form-control" placeholder="Buscar por nombre o identificador" autocomplete="off" aria-controls="resultadosGruposDestino"></div>
                                            <div id="ayudaGruposDestino" class="form-text mb-2">La selección se aplicará explícitamente a cada bien. Puede conservarla mientras busca.</div>
                                            <div id="gruposDestinoSeleccionados" class="selector-grupos__seleccionados" aria-label="Grupos seleccionados para el traslado"></div>
                                            <div id="resultadosGruposDestino" class="selector-grupos__resultados" role="group" aria-label="Grupos disponibles en la sala de destino"></div>
                                            <div id="estadoSelectorGruposDestino" class="small text-muted mt-2" role="status" aria-live="polite" aria-atomic="true"></div>
                                            <select id="gruposDestinoMovimiento" class="selector-grupos__source" multiple tabindex="-1" aria-hidden="true"></select>
                                        </fieldset>
                                    </div>
                                    <div id="resumenGruposDestino" class="small text-muted mt-2" aria-live="polite"></div>
                                </div>
                                <div id="errorGruposDestino" class="small text-danger" role="alert" hidden></div>
                                <button id="reintentarGruposDestino" class="btn btn-outline-primary btn-sm mt-2" type="button" hidden><i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Reintentar carga de grupos</button>
                            </section>
                            <div><label for="observacionesMovimiento" class="form-label">Observaciones</label><textarea id="observacionesMovimiento" class="form-control" rows="2" maxlength="1000"></textarea></div>
                            <div><label for="referenciaMovimiento" class="form-label">Referencia documental</label><input id="referenciaMovimiento" class="form-control" maxlength="120"></div>
                            <button class="btn btn-primary justify-self-start" type="submit">Registrar movimiento</button>
                        </form>
                    </section>
                </div>
                @endif
                @if (in_array('prestar', $acciones, true))
                <div class="col-12" id="panelOperacionPrestamo" hidden>
                    <section class="surface-card p-3 p-md-4 h-100 movimiento-panel">
                        <div class="movimiento-panel__heading"><span class="movimiento-panel__icon movimiento-panel__icon--loan"><i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i></span>
                            <div>
                                <h5>Registrar préstamo</h5>
                                <p>Defina el destinatario y la fecha prevista de retorno.</p>
                            </div>
                        </div>
                        <form id="frmPrestamoBien" class="d-grid movimiento-form" aria-busy="true">
                            <div><label for="tipoDestinatarioPrestamo" class="form-label">Destinatario</label><select id="tipoDestinatarioPrestamo" class="form-select">
                                    <option value="INTERNO">Personal institucional existente</option>
                                    <option value="EXTERNO">Persona externa</option>
                                </select></div>
                            <fieldset class="selector-bienes" data-selector-bienes data-selector-modo="multiple" data-selector-source="bienesPrestamo" data-selector-label="bienes para préstamo">
                                <legend class="form-label mb-1">Bienes <span class="badge text-bg-secondary" data-selector-conteo>0/100 seleccionados</span></legend>
                                <label class="visually-hidden" for="buscarBienesPrestamo">Buscar bienes para préstamo</label>
                                <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarBienesPrestamo" type="search" class="form-control" data-selector-busqueda placeholder="Buscar por CBI, código, descripción, marca o modelo" autocomplete="off" aria-describedby="ayudaBienesPrestamo"></div>
                                <div id="ayudaBienesPrestamo" class="form-text mb-2">Puede seleccionar hasta 100 bienes. Las selecciones se conservan al buscar.</div>
                                <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bienes seleccionados para préstamo"></div>
                                <div class="selector-bienes__resultados" data-selector-resultados role="group" aria-label="Resultados de bienes para préstamo"></div>
                                <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div>
                                <select id="bienesPrestamo" class="selector-bienes__source" multiple tabindex="-1" aria-hidden="true"></select>
                            </fieldset>
                            <div class="campo-personal-prestamo"><label for="personalPrestamo" class="form-label">Personal destinatario</label><select id="personalPrestamo" class="form-select">
                                    <option value="">Seleccione Personal</option>
                                </select></div>
                            <div class="row g-3 campo-externo-prestamo" hidden>
                                <div class="col-md-6"><label for="nombreExternoPrestamo" class="form-label">Nombre de destinatario externo</label><input id="nombreExternoPrestamo" class="form-control" maxlength="120"></div>
                                <div class="col-md-6"><label for="entidadExternaPrestamo" class="form-label">Entidad</label><input id="entidadExternaPrestamo" class="form-control" maxlength="120"></div>
                            </div>
                            <div><label for="fechaRetornoPrestamo" class="form-label">Fecha prevista de retorno</label><input id="fechaRetornoPrestamo" class="form-control" type="date" required></div>
                            <div><label for="observacionesPrestamo" class="form-label">Observaciones</label><textarea id="observacionesPrestamo" class="form-control" rows="2" maxlength="1000"></textarea></div>
                            <button class="btn btn-primary justify-self-start" type="submit">Crear préstamo</button>
                        </form>
                    </section>
                </div>
                @endif
            </div>
            </div>
            @endif
            @if ($puedePedir)
            <div id="modoPedir" @if ($puedeDirecto) hidden @endif>
                @include('partials.solicitudesBienForm')
            </div>
            @endif
        </section>
        @include('partials.solicitudesBien')
        <section class="tab-pane fade" id="areaSeguimiento" role="tabpanel" aria-labelledby="tabSeguimiento" tabindex="0">
            <section id="panelAlertasDetalle" class="surface-card p-3 p-md-4" aria-labelledby="tituloAlertasDetalle">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span>
                    <div>
                        <h5 id="tituloAlertasDetalle">Alertas y acciones de seguimiento</h5>
                        <p>Consulta las alertas y el estado de los bienes para dar seguimiento a préstamos, devoluciones y situaciones pendientes.</p>
                    </div>
                </div>
                <div id="detalleAlertasBienes" class="mt-3"></div>
            </section>
        </section>
        <section class="tab-pane fade" id="areaGestion" role="tabpanel" aria-labelledby="tabGestion" tabindex="0">
            @if (count(array_intersect($acciones, ['registrar_incidencia', 'corregir', 'cambiar_estado_operativo', 'reactivar'])) === 0)
            <p class="text-muted mb-0">No tiene acciones de gestión operativa disponibles.</p>
            @endif
            @if (in_array('registrar_incidencia', $acciones, true))
            <section class="surface-card p-3 p-md-4">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon movimiento-panel__icon--danger"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span>
                    <div>
                        <h5>Registrar incidencia</h5>
                        <p>Documente una pérdida o un robo relacionado con un bien.</p>
                    </div>
                </div>
                <form id="frmIncidenciaBien" class="row g-3 align-items-end">
                    <div class="col-12">
                        <fieldset class="selector-bienes" data-selector-bienes data-selector-modo="single" data-selector-source="bienIncidencia" data-selector-label="bien para incidencia">
                            <legend class="form-label mb-1">Bien</legend><label class="visually-hidden" for="buscarBienIncidencia">Buscar bien para incidencia</label>
                            <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarBienIncidencia" type="search" class="form-control" data-selector-busqueda placeholder="Buscar bien…" autocomplete="off"></div>
                            <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bien seleccionado para incidencia"></div>
                            <div class="selector-bienes__resultados" data-selector-resultados role="radiogroup" aria-label="Bienes disponibles para incidencia"></div>
                            <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div><select id="bienIncidencia" class="selector-bienes__source" tabindex="-1" aria-hidden="true"></select>
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-4 col-xl-3"><label for="tipoIncidencia" class="form-label">Tipo</label><select id="tipoIncidencia" class="form-select">
                            <option value="PERDIDA">Pérdida</option>
                            <option value="ROBO">Robo</option>
                        </select></div>
                    <div class="col-12 col-md-5 col-xl-7"><label for="descripcionIncidencia" class="form-label">Descripción</label><input id="descripcionIncidencia" class="form-control" minlength="5" maxlength="3000" required></div>
                    <div class="col-12 col-md-3 col-xl-2"><button class="btn btn-outline-danger w-100" type="submit">Registrar</button></div>
                </form>
            </section>
            @endif
            @if (in_array('corregir', $acciones, true))
            <section class="surface-card p-3 p-md-4">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></span>
                    <div>
                        <h5>Corregir o revertir un movimiento</h5>
                        <p>La corrección se registra como un evento nuevo y conserva el original.</p>
                    </div>
                </div>
                <form id="frmRevertirMovimiento" class="row g-3 align-items-end">
                    <div class="col-12 col-lg-3"><label for="idMovimientoRevertir" class="form-label">ID del evento original</label><input id="idMovimientoRevertir" type="number" class="form-control" min="1" required></div>
                    <div class="col-12 col-lg-6"><label for="motivoRevertirMovimiento" class="form-label">Motivo</label><input id="motivoRevertirMovimiento" class="form-control" minlength="5" maxlength="500" required></div>
                    <div class="col-12 col-lg-3"><button type="submit" class="btn btn-outline-danger w-100">Registrar corrección</button></div>
                </form>
                <small class="form-text text-muted">La corrección se guarda como un evento nuevo. No modifica ni elimina el movimiento original.</small>
            </section>
            @endif
            @if (in_array('cambiar_estado_operativo', $acciones, true))
            <section class="surface-card p-3 p-md-4">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon movimiento-panel__icon--warning"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
                    <div>
                        <h5>Condición operativa</h5>
                        <p>Actualice la condición y deje constancia del motivo.</p>
                    </div>
                </div>
                <form id="frmEstadoOperativoBien" class="row g-3 align-items-end">
                    <div class="col-12">
                        <fieldset class="selector-bienes" data-selector-bienes data-selector-modo="single" data-selector-source="bienEstadoOperativo" data-selector-label="bien para cambiar estado operativo">
                            <legend class="form-label mb-1">Bien</legend><label class="visually-hidden" for="buscarBienEstadoOperativo">Buscar bien para estado operativo</label>
                            <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarBienEstadoOperativo" type="search" class="form-control" data-selector-busqueda placeholder="Buscar bien…" autocomplete="off"></div>
                            <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bien seleccionado para estado operativo"></div>
                            <div class="selector-bienes__resultados" data-selector-resultados role="radiogroup" aria-label="Bienes disponibles para cambio de estado"></div>
                            <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div><select id="bienEstadoOperativo" class="selector-bienes__source" tabindex="-1" aria-hidden="true"></select>
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-4 col-xl-3"><label for="estadoOperativoNuevo" class="form-label">Estado</label><select id="estadoOperativoNuevo" class="form-select">
                            <option value="DISPONIBLE">Disponible</option>
                            <option value="EN_REVISION">En revisión</option>
                            <option value="EN_MANTENIMIENTO">En mantenimiento</option>
                        </select></div>
                    <div class="col-12 col-md-5 col-xl-7"><label for="motivoEstadoOperativo" class="form-label">Motivo</label><input id="motivoEstadoOperativo" class="form-control" minlength="5" maxlength="500" required></div>
                    <div class="col-12 col-md-3 col-xl-2"><button type="submit" class="btn btn-outline-primary w-100">Actualizar</button></div>
                </form>
            </section>
            @endif
            @if (in_array('reactivar', $acciones, true))
            <section class="surface-card p-3 p-md-4">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon movimiento-panel__icon--success"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                    <div>
                        <h5>Reactivar bien revisado</h5>
                        <p>Seleccione un bien en revisión o mantenimiento.</p>
                    </div>
                </div>
                <form id="frmReactivarBien" class="row g-3 align-items-end">
                    <div class="col-12">
                        <fieldset class="selector-bienes" data-selector-bienes data-selector-modo="single" data-selector-source="bienReactivar" data-selector-label="bien para reactivación">
                            <legend class="form-label mb-1">Bien</legend><label class="visually-hidden" for="buscarBienReactivar">Buscar bien para reactivación</label>
                            <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarBienReactivar" type="search" class="form-control" data-selector-busqueda placeholder="Buscar bien en revisión o mantenimiento…" autocomplete="off"></div>
                            <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bien seleccionado para reactivación"></div>
                            <div class="selector-bienes__resultados" data-selector-resultados role="radiogroup" aria-label="Bienes que pueden reactivarse"></div>
                            <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div><select id="bienReactivar" class="selector-bienes__source" tabindex="-1" aria-hidden="true"></select>
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-8 col-xl-10"><label for="motivoReactivar" class="form-label">Motivo de reactivación</label><input id="motivoReactivar" class="form-control" minlength="5" maxlength="500" required></div>
                    <div class="col-12 col-md-4 col-xl-2"><button class="btn btn-outline-success w-100" type="submit">Reactivar</button></div>
                </form>
            </section>
            @endif
        </section>
        <section class="tab-pane fade" id="areaHistorial" role="tabpanel" aria-labelledby="tabHistorial" tabindex="0">

            <section id="panelPrestamosHistorial" class="surface-card p-3 p-md-4" aria-busy="true">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon movimiento-panel__icon--loan"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i></span>
                    <div>
                        <h5>Préstamos e historial</h5>
                        <p>Consulte préstamos vigentes y su estado de devolución.</p>
                    </div>
                </div>
                <div id="estadoCargaPrestamos" class="inventra-table-state inventra-table-state--inline" role="status" aria-live="polite" aria-atomic="true" aria-busy="true"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span data-table-state-message>Cargando préstamos…</span><button type="button" class="btn btn-sm btn-outline-primary" data-table-state-retry="prestamos" hidden>Reintentar</button></div>
                <div class="movimientos-table-shell">
                    <table id="dtPrestamosBien" class="table table-striped table-hover align-middle" aria-label="Préstamos registrados">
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
                <button id="cargarMasPrestamos" type="button" class="btn btn-outline-secondary btn-sm mt-2" hidden><i class="fa-solid fa-chevron-down me-1" aria-hidden="true"></i>Cargar más préstamos</button>
            </section>
            <section id="panelMovimientosHistorial" class="surface-card p-3 p-md-4" aria-busy="true">
                <div class="movimiento-panel__heading"><span class="movimiento-panel__icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
                    <div>
                        <h5>Historial inmutable de movimientos</h5>
                        <p>Filtre y consulte los eventos registrados dentro de su ámbito autorizado.</p>
                    </div>
                </div>
                <div class="movimiento-filtros-heading"><i class="bi bi-funnel" aria-hidden="true"></i><span>Filtrar historial</span></div>
                <form id="frmFiltroMovimientosBien" class="row g-2 mb-3 tabla-filtros tabla-filtros--formulario" role="search" aria-label="Filtros del historial de movimientos">
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoDesde" class="form-label">Desde</label><input id="filtroMovimientoDesde" type="date" class="form-control"></div>
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoHasta" class="form-label">Hasta</label><input id="filtroMovimientoHasta" type="date" class="form-control"></div>
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoTipo" class="form-label">Tipo</label><select id="filtroMovimientoTipo" class="form-select">
                            <option value="">Todos</option>
                            <option>ENTREGA</option>
                            <option>TRASLADO</option>
                            <option>CAMBIO_RESPONSABLE</option>
                            <option>PRESTAMO</option>
                            <option>DEVOLUCION</option>
                            <option>CORRECCION</option>
                        </select></div>
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoDependencia" class="form-label">Dependencia</label><select id="filtroMovimientoDependencia" class="form-select">
                            <option value="">Todas</option>
                        </select></div>
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoSala" class="form-label">Sala</label><select id="filtroMovimientoSala" class="form-select">
                            <option value="">Todas</option>
                        </select></div>
                    <div class="col-12">
                        <fieldset class="selector-bienes selector-bienes--filtro" data-selector-bienes data-selector-modo="single" data-selector-source="filtroMovimientoBien" data-selector-label="filtro por bien">
                            <legend class="form-label mb-1">Bien</legend><label class="visually-hidden" for="buscarFiltroMovimientoBien">Buscar filtro por bien</label>
                            <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span><input id="buscarFiltroMovimientoBien" type="search" class="form-control" data-selector-busqueda placeholder="Todos los bienes" autocomplete="off"></div>
                            <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Bien seleccionado como filtro"></div>
                            <div class="selector-bienes__resultados" data-selector-resultados role="radiogroup" aria-label="Filtrar por bien"></div>
                            <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true"></div><select id="filtroMovimientoBien" class="selector-bienes__source" tabindex="-1" aria-hidden="true">
                                <option value="">Todos</option>
                            </select>
                        </fieldset>
                    </div>
                    <div class="col-12 col-sm-6 col-xl-2"><label for="filtroMovimientoPersonal" class="form-label">Responsable</label><select id="filtroMovimientoPersonal" class="form-select">
                            <option value="">Todos</option>
                        </select></div>
                    <div class="col-12 col-sm-3 col-xl-2 d-flex align-items-end ms-xl-auto"><button class="btn btn-outline-primary w-100" type="submit">Aplicar filtros</button></div>
                    <div class="col-12 col-sm-3 col-xl-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100" id="limpiarFiltrosMovimientos" type="button">Limpiar</button></div>
                </form>
                <div id="estadoCargaMovimientos" class="inventra-table-state inventra-table-state--inline" role="status" aria-live="polite" aria-atomic="true" aria-busy="true"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span data-table-state-message>Cargando movimientos…</span><button type="button" class="btn btn-sm btn-outline-primary" data-table-state-retry="movimientos" hidden>Reintentar</button></div>
                <div class="movimientos-table-shell">
                    <table id="dtMovimientosBien" class="table table-striped table-hover align-middle" aria-label="Historial de movimientos">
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
                <button id="cargarMasMovimientos" type="button" class="btn btn-outline-secondary btn-sm mt-2" hidden><i class="fa-solid fa-chevron-down me-1" aria-hidden="true"></i>Cargar más movimientos</button>
            </section>
        </section>
    </div>
</div>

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
<script src="{{ asset('js/modulos/movimientosBien.js') }}"></script>
<script src="{{ asset('js/modulos/solicitudesBien.js') }}"></script>
@endpush