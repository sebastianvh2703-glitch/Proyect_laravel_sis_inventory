@php
    $pasos = fn (array $nombres) => collect($nombres)->map(fn ($n, $i) => '<li data-paso-indicador="' . ($i + 1) . '"' . ($i === 0 ? ' class="is-activo" aria-current="step"' : '') . '><span class="pasos__numero">' . ($i + 1) . '</span><span class="pasos__nombre">' . $n . '</span></li>')->implode('');
    $pie = fn (string $enviar, string $icono = 'check2-circle') => '<div class="modal-footer border-0 pt-2"><button type="button" class="btn btn-outline-secondary me-auto" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelar</button><button type="button" class="btn btn-outline-secondary" data-paso-atras hidden><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Atrás</button><button type="button" class="btn btn-primary" data-paso-siguiente>Siguiente<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button><button type="submit" class="btn btn-primary" data-paso-enviar hidden><i class="bi bi-' . $icono . ' me-1" aria-hidden="true"></i><span data-submit-label>' . $enviar . '</span></button></div>';
    $pieSimple = fn (string $enviar, string $clase = 'btn-primary', string $icono = 'check2-circle') => '<div class="modal-footer border-0 pt-2"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelar</button><button type="submit" class="btn ' . $clase . '"><i class="bi bi-' . $icono . ' me-1" aria-hidden="true"></i>' . $enviar . '</button></div>';
@endphp
<div class="modal fade" id="modalOperacion" tabindex="-1" aria-labelledby="modalOperacionTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion movimientos-page">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i id="modalOperacionIcono" class="bi bi-arrow-left-right" aria-hidden="true"></i></span>
                    <div><h2 id="modalOperacionTitulo">Operación</h2><p id="modalOperacionSubtitulo"></p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            @if ($puede('trasladar') || $puede('entregar') || $puede('asignar_responsable'))
            <form id="frmMovimientoBien" data-operacion-panel="movimiento" data-pasos-total="3" hidden aria-busy="true">
                <div class="modal-body d-grid gap-3">
                    <ol class="pasos" data-pasos aria-label="Pasos de la operación">{!! $pasos(['Bienes', 'Destino', 'Confirmar']) !!}</ol>
                    <div class="visually-hidden"><label for="tipoMovimientoBien">Movimiento</label><select id="tipoMovimientoBien" required>
                        @if ($puede('trasladar')) <option value="TRASLADO">Traslado</option> @endif
                        @if ($puede('entregar')) <option value="ENTREGA">Entrega</option> @endif
                        @if ($puede('asignar_responsable')) <option value="CAMBIO_RESPONSABLE">Cambio de responsable</option> @endif
                    </select></div>

                    <div data-paso="1" class="d-grid gap-2">
                        <div class="ayuda-breve" data-ayuda-operacion><i class="bi bi-info-circle" aria-hidden="true"></i><span data-ayuda-texto></span></div>
                        @include('partials.movimientos.selector-bienes', ['fuente' => 'bienesMovimiento', 'buscar' => 'buscarBienesMovimiento', 'modo' => 'multiple', 'etiqueta' => 'bienes para la operación', 'leyenda' => 'Bienes', 'ayuda' => 'Puede elegir hasta 100 bienes. La selección se conserva al buscar.'])
                    </div>

                    <div data-paso="2" class="d-grid gap-3" hidden>
                        <div class="row g-3">
                            <div class="col-md-6 campo-sala-destino"><label for="salaDestinoMovimiento" class="form-label">Sala de destino</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-door-open" aria-hidden="true"></i></span><select id="salaDestinoMovimiento" class="form-select"><option value="">Seleccione sala</option></select></div></div>
                            <div class="col-md-6 campo-personal-destino"><label for="personalDestinoMovimiento" class="form-label" id="etiquetaPersonalDestino">Responsable</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span><select id="personalDestinoMovimiento" class="form-select"><option value="">Seleccione Personal</option></select></div></div>
                        </div>
                        <section id="panelGruposTraslado" class="seccion-formulario campo-grupos-destino" hidden aria-labelledby="tituloGruposTraslado" aria-busy="false">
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
                                        <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="bi bi-search"></i></span><input id="buscarGruposDestino" type="search" class="form-control" placeholder="Buscar por nombre o identificador" autocomplete="off" aria-controls="resultadosGruposDestino"></div>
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
                            <button id="reintentarGruposDestino" class="btn btn-outline-primary btn-sm mt-2" type="button" hidden><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Reintentar carga de grupos</button>
                        </section>
                    </div>

                    <div data-paso="3" class="d-grid gap-3" hidden>
                        <div id="resumenOperacionMovimiento" class="resumen-operacion" aria-live="polite"></div>
                        <div><label for="referenciaMovimiento" class="form-label">Referencia documental <span class="text-muted fw-normal">(opcional)</span></label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><input id="referenciaMovimiento" class="form-control" maxlength="120" placeholder="Ej. Acta N.º 012-2026"></div></div>
                        <div><label for="observacionesMovimiento" class="form-label">Observaciones <span class="text-muted fw-normal">(opcional)</span></label><textarea id="observacionesMovimiento" class="form-control" rows="2" maxlength="1000"></textarea></div>
                    </div>
                </div>
                {!! $pie('Registrar') !!}
            </form>
            @endif

            @if ($puede('prestar'))
            <form id="frmPrestamoBien" data-operacion-panel="prestamo" data-pasos-total="3" hidden aria-busy="true">
                <div class="modal-body d-grid gap-3">
                    <ol class="pasos" data-pasos aria-label="Pasos del préstamo">{!! $pasos(['Bienes', 'Destinatario y plazo', 'Confirmar']) !!}</ol>
                    <div data-paso="1" class="d-grid gap-2">
                        <div class="ayuda-breve"><i class="bi bi-info-circle" aria-hidden="true"></i><span>El bien sigue en su sala y debe volver en la fecha indicada. Solo pueden prestarse bienes disponibles o asignados y sin otro préstamo vigente.</span></div>
                        @include('partials.movimientos.selector-bienes', ['fuente' => 'bienesPrestamo', 'buscar' => 'buscarBienesPrestamo', 'modo' => 'multiple', 'etiqueta' => 'bienes para préstamo', 'leyenda' => 'Bienes', 'ayuda' => 'Puede elegir hasta 100 bienes. La selección se conserva al buscar.'])
                    </div>
                    <div data-paso="2" class="d-grid gap-3" hidden>
                        <div><label for="tipoDestinatarioPrestamo" class="form-label">¿A quién se presta?</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-people" aria-hidden="true"></i></span><select id="tipoDestinatarioPrestamo" class="form-select"><option value="INTERNO">Personal de la institución</option><option value="EXTERNO">Persona o entidad externa</option></select></div></div>
                        <div class="campo-personal-prestamo"><label for="personalPrestamo" class="form-label">Personal destinatario</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span><select id="personalPrestamo" class="form-select"><option value="">Seleccione Personal</option></select></div></div>
                        <div class="row g-3 campo-externo-prestamo" hidden>
                            <div class="col-md-6"><label for="nombreExternoPrestamo" class="form-label">Nombre del destinatario</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span><input id="nombreExternoPrestamo" class="form-control" maxlength="120"></div></div>
                            <div class="col-md-6"><label for="entidadExternaPrestamo" class="form-label">Entidad</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-building" aria-hidden="true"></i></span><input id="entidadExternaPrestamo" class="form-control" maxlength="120"></div></div>
                        </div>
                        <div><label for="fechaRetornoPrestamo" class="form-label">Fecha prevista de retorno</label><div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><input id="fechaRetornoPrestamo" class="form-control" type="date" min="{{ now()->addDay()->toDateString() }}" required></div></div>
                    </div>
                    <div data-paso="3" class="d-grid gap-3" hidden>
                        <div id="resumenOperacionPrestamo" class="resumen-operacion" aria-live="polite"></div>
                        <div><label for="observacionesPrestamo" class="form-label">Observaciones <span class="text-muted fw-normal">(opcional)</span></label><textarea id="observacionesPrestamo" class="form-control" rows="2" maxlength="1000"></textarea></div>
                    </div>
                </div>
                {!! $pie('Crear préstamo') !!}
            </form>
            @endif

            @if ($puedePedir)
            @include('partials.solicitudesBienForm')
            @endif

            @if ($puede('registrar_incidencia'))
            <form id="frmIncidenciaBien" data-operacion-panel="incidencia" hidden>
                <div class="modal-body d-grid gap-3">
                    <div class="ayuda-breve ayuda-breve--peligro"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>El bien pasa a <strong>En investigación</strong> y no podrá moverse hasta resolverla desde Seguimiento (confirmar o descartar).</span></div>
                    @include('partials.movimientos.selector-bienes', ['fuente' => 'bienIncidencia', 'buscar' => 'buscarBienIncidencia', 'etiqueta' => 'bien para incidencia', 'placeholder' => 'Buscar el bien…'])
                    <div class="row g-3">
                        <div class="col-md-4"><label for="tipoIncidencia" class="form-label">Tipo</label><select id="tipoIncidencia" class="form-select"><option value="PERDIDA">Pérdida</option><option value="ROBO">Robo</option></select></div>
                        <div class="col-md-8"><label for="descripcionIncidencia" class="form-label">¿Qué ocurrió?</label><input id="descripcionIncidencia" class="form-control" minlength="5" maxlength="3000" required placeholder="Describa lo sucedido"></div>
                    </div>
                </div>
                {!! $pieSimple('Registrar incidencia', 'btn-danger', 'exclamation-triangle') !!}
            </form>
            @endif

            @if ($puede('cambiar_estado_operativo'))
            <form id="frmEstadoOperativoBien" data-operacion-panel="estado" hidden>
                <div class="modal-body d-grid gap-3">
                    <div class="ayuda-breve"><i class="bi bi-tools" aria-hidden="true"></i><span>Un bien en revisión o mantenimiento sale de circulación. Para devolverlo al uso use <strong>Reactivar un bien</strong>.</span></div>
                    @include('partials.movimientos.selector-bienes', ['fuente' => 'bienEstadoOperativo', 'buscar' => 'buscarBienEstadoOperativo', 'etiqueta' => 'bien para cambiar su condición', 'placeholder' => 'Buscar el bien…'])
                    <div class="row g-3">
                        <div class="col-md-5"><label for="estadoOperativoNuevo" class="form-label">Nueva condición</label><select id="estadoOperativoNuevo" class="form-select"><option value="EN_REVISION">En revisión</option><option value="EN_MANTENIMIENTO">En mantenimiento</option><option value="DISPONIBLE">Disponible</option></select></div>
                        <div class="col-md-7"><label for="motivoEstadoOperativo" class="form-label">Motivo</label><input id="motivoEstadoOperativo" class="form-control" minlength="5" maxlength="500" required placeholder="Ej. Falla de la fuente de poder"></div>
                    </div>
                </div>
                {!! $pieSimple('Actualizar condición', 'btn-primary', 'tools') !!}
            </form>
            @endif

            @if ($puede('reactivar'))
            <form id="frmReactivarBien" data-operacion-panel="reactivar" hidden>
                <div class="modal-body d-grid gap-3">
                    <div class="ayuda-breve"><i class="bi bi-check-circle" aria-hidden="true"></i><span>Solo aparecen los bienes en revisión o mantenimiento. Al reactivarlos vuelven a estar disponibles (o asignados, si tienen responsable).</span></div>
                    @include('partials.movimientos.selector-bienes', ['fuente' => 'bienReactivar', 'buscar' => 'buscarBienReactivar', 'etiqueta' => 'bien para reactivación', 'placeholder' => 'Buscar bien en revisión o mantenimiento…'])
                    <div><label for="motivoReactivar" class="form-label">Motivo de reactivación</label><input id="motivoReactivar" class="form-control" minlength="5" maxlength="500" required placeholder="Ej. Reparación terminada y probada"></div>
                </div>
                {!! $pieSimple('Reactivar', 'btn-success', 'check-circle') !!}
            </form>
            @endif
        </div>
    </div>
</div>

@if ($puede('corregir'))
<div class="modal fade" id="modalCorregir" tabindex="-1" aria-labelledby="modalCorregirTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="frmRevertirMovimiento" class="modal-content modal-panel modal-panel--gestion movimientos-page">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo"><span class="modulo-icono"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span><div><h2 id="modalCorregirTitulo">Corregir movimiento</h2><p>Se registra como un evento nuevo; el original se conserva.</p></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body d-grid gap-3">
                <div class="ayuda-breve ayuda-breve--peligro"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>La corrección solo se aplica si el bien no cambió desde entonces ni tiene un préstamo vigente. Si algo cambió, se le explicará por qué.</span></div>
                <div><label for="idMovimientoRevertir" class="form-label">Movimiento a corregir</label><input id="idMovimientoRevertir" type="number" class="form-control" min="1" required readonly></div>
                <div><label for="motivoRevertirMovimiento" class="form-label">Motivo de la corrección</label><textarea id="motivoRevertirMovimiento" class="form-control" rows="2" minlength="5" maxlength="500" required placeholder="Ej. Se trasladó a la sala equivocada"></textarea></div>
            </div>
            <div class="modal-footer border-0 pt-2"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelar</button><button type="submit" class="btn btn-danger"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Registrar corrección</button></div>
        </form>
    </div>
</div>
@endif
