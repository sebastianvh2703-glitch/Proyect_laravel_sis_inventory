<div class="modal fade" id="agregarInventario" tabindex="-1" aria-labelledby="agregarInventarioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content modal-panel inventario-form-modal">
            <div class="modal-header inventario-form-modal__header">
                <span class="inventario-form-modal__title-icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></span>
                <div class="min-w-0">
                    <p class="modal-kicker">Inventarios</p>
                    <h5 class="modal-title" id="agregarInventarioLabel">Nuevo inventario</h5>
                    <p class="inventario-form-modal__subtitle">Define el ámbito, responsables y datos de registro.</p>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmInventario">
                <input type="hidden" id="idInventario" name="idInventario">

                <div class="modal-body inventario-form-modal__body">
                    <fieldset class="inventario-tipo-selector mb-4">
                        <legend class="form-label">Tipo de inventario</legend>
                        <p class="form-text">Selecciona la modalidad correspondiente al registro.</p>
                        <div class="inventario-tipo-selector__options" role="radiogroup" aria-label="Tipo de inventario">
                            <input class="btn-check" type="radio" id="inventarioDRELM" name="inventarioDRELM" value="1" autocomplete="off">
                            <label class="inventario-tipo-option" for="inventarioDRELM">
                                <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                                <span><strong>DRELM</strong><small>Inventario de la DRELM</small></span>
                            </label>
                            <input class="btn-check" type="radio" id="inventarioInterno" name="inventarioDRELM" value="0" autocomplete="off" checked>
                            <label class="inventario-tipo-option" for="inventarioInterno">
                                <i class="fa-solid fa-building" aria-hidden="true"></i>
                                <span><strong>Interno</strong><small>Inventario institucional</small></span>
                            </label>
                        </div>
                    </fieldset>

                    <section class="inventario-form-section" aria-labelledby="inventarioAmbitoTitulo">
                        <h6 class="form-section-title" id="inventarioAmbitoTitulo"><i class="fa-solid fa-sitemap" aria-hidden="true"></i>Unidad y ubicación</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="tipoUnidadInventario" class="form-label">Tipo de unidad</label>
                                <select id="tipoUnidadInventario" class="form-select">
                                    <option value="PROGRAMA">Programa académico</option>
                                    <option value="DEPENDENCIA">Dependencia administrativa</option>
                                </select>
                            </div>
                            <div class="col-md-4 campo-programa-inventario">
                                <label for="idProgramaEstudioInventario" class="form-label">Programa</label>
                                <select id="idProgramaEstudioInventario" name="idProgramaEstudio" class="form-select" required>
                                    <option value="">Seleccione un programa</option>
                                </select>
                            </div>
                            <div class="col-md-4 campo-dependencia-inventario" hidden>
                                <label for="idDependenciaInventario" class="form-label">Dependencia</label>
                                <select id="idDependenciaInventario" class="form-select"><option value="">Seleccione una dependencia</option></select>
                            </div>
                            <div class="col-md-4">
                                <label for="idSalaInventario" class="form-label">Sala</label>
                                <select id="idSalaInventario" name="idSala" class="form-select" required>
                                    <option value="">Seleccione una sala</option>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section class="inventario-form-section" aria-labelledby="inventarioReferenciaTitulo">
                        <h6 class="form-section-title" id="inventarioReferenciaTitulo"><i class="fa-solid fa-hashtag" aria-hidden="true"></i>Referencia y fecha</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="serieInventario" class="form-label">Serie</label>
                                <input type="text" id="serieInventario" name="serie" class="form-control" maxlength="8" placeholder="Se genera automáticamente" readonly required aria-describedby="ayudaCorrelativoInventario">
                            </div>
                            <div class="col-md-4">
                                <label for="numeroInventario" class="form-label">Número correlativo</label>
                                <input type="text" id="numeroInventario" name="numero" class="form-control" maxlength="8" placeholder="Se genera automáticamente" readonly required aria-describedby="ayudaCorrelativoInventario">
                            </div>
                            <div class="col-md-4">
                                <label for="fechaEntregaInventario" class="form-label">Fecha de entrega</label>
                                <input type="date" id="fechaEntregaInventario" name="fechaEntrega" class="form-control">
                                <div class="form-text">Opcional; si se omite, se usa la fecha actual.</div>
                            </div>
                            <div class="col-12">
                                <div id="ayudaCorrelativoInventario" class="form-text inventario-form-hint"><i class="fa-solid fa-lock" aria-hidden="true"></i> La serie y el correlativo se asignan en el servidor al guardar; esta vista muestra una referencia preliminar.</div>
                            </div>
                        </div>
                    </section>

                    <section class="inventario-form-section" aria-labelledby="inventarioResponsablesTitulo">
                        <h6 class="form-section-title" id="inventarioResponsablesTitulo"><i class="fa-solid fa-users" aria-hidden="true"></i>Responsables</h6>
                        <p class="form-text">Selecciona al menos una persona. Las opciones dependen de la unidad y sala.</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="idCoordinadorAreaInventario" class="form-label">Coordinador</label>
                                <select id="idCoordinadorAreaInventario" name="idCoordinadorArea" class="form-select">
                                    <option value="">Seleccione un coordinador</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="idAsistenteAreaT1Inventario" class="form-label">Asistente T1</label>
                                <select id="idAsistenteAreaT1Inventario" name="idAsistenteAreaT1" class="form-select">
                                    <option value="">Seleccione un asistente T1</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="idAsistenteAreaT2Inventario" class="form-label">Asistente T2</label>
                                <select id="idAsistenteAreaT2Inventario" name="idAsistenteAreaT2" class="form-select">
                                    <option value="">Seleccione un asistente T2</option>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section class="inventario-form-section mb-0" aria-labelledby="inventarioNotasTitulo">
                        <h6 class="form-section-title" id="inventarioNotasTitulo"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>Estado y observaciones</h6>
                        <div class="row g-3 align-items-start">
                            <div class="col-md-4">
                                <span class="form-label d-block">Estado del inventario</span>
                                <input type="hidden" id="stInventario" name="st_inventario" value="ABIERTO">
                                <div id="estadoInventarioDisplay" class="inventario-estado-inicial" role="status">
                                    <span class="inventario-estado-inicial__badge"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span id="estadoInventarioTexto">Abierto</span></span>
                                </div>
                                <div class="form-text">Los cambios de estado se realizan desde las acciones del listado.</div>
                            </div>
                            <div class="col-md-8">
                                <label for="observacionInventario" class="form-label">Observación <span class="text-muted fw-normal">(opcional)</span></label>
                                <textarea id="observacionInventario" name="observacion" class="form-control" rows="3" maxlength="500" placeholder="Añade una nota útil para el registro"></textarea>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="modal-footer inventario-form-modal__footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarInventario"><i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>Guardar inventario</button>
                </div>
            </form>
        </div>
    </div>
</div>
