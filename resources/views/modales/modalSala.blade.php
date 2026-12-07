<div class="modal fade" id="agregarSala" tabindex="-1" aria-labelledby="agregarSalaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-door-open" aria-hidden="true"></i></span>
                    <div><h2 id="agregarSalaLabel">Nueva sala</h2><p id="subtituloSalaModal">Defina la adscripción y ubicación de la sala.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmSala">
                <input type="hidden" id="idSala" name="idSala">

                <div class="modal-body">
                    <div class="row g-3">
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-diagram-3" aria-hidden="true"></i>Adscripción</legend>
                            <div class="row g-3">
                        <div class="col-md-6">
                            <label for="idProgramaEstudioSala" class="form-label">Programa</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-mortarboard" aria-hidden="true"></i></span>
                                <select id="idProgramaEstudioSala" name="idProgramaEstudio" class="form-select">
                                    <option value="">Seleccione un programa</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="idDependenciaSala" class="form-label">Dependencia administrativa</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-building" aria-hidden="true"></i></span>
                                <select id="idDependenciaSala" name="idDependencia" class="form-select">
                                    <option value="">Sin dependencia</option>
                                </select>
                            </div>
                            <small class="form-text text-muted">Una sala puede tener un programa o una dependencia, nunca ambos.</small>
                        </div>
                            </div>
                        </fieldset>
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-door-open" aria-hidden="true"></i>Identificación y ubicación</legend>
                            <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nombreSala" class="form-label">Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-door-open" aria-hidden="true"></i></span><input type="text" id="nombreSala" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Lab 102, Sala A" required></div>
                        </div>
                        <div class="col-md-12">
                            <label for="ubicacionSala" class="form-label">Ubicación</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><input type="text" id="ubicacionSala" name="ubicacion" class="form-control" maxlength="150" placeholder="Opcional"></div>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionSala" class="form-label">Observación</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-text-left" aria-hidden="true"></i></span><textarea id="observacionSala" name="observacion" class="form-control" rows="3" maxlength="200" placeholder="Opcional"></textarea></div>
                        </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarSala"><i class="bi bi-check2-circle" aria-hidden="true"></i><span data-submit-label>Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="detalleSala" tabindex="-1" aria-labelledby="detalleSalaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                    <div><h2 id="detalleSalaLabel">Detalles de la sala</h2><p>Ubicación, adscripción e inventario relacionado.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="organizacion-detail-grid">
                    <article class="organizacion-detail-item"><span><i class="bi bi-door-open" aria-hidden="true"></i>Sala</span><strong id="detalleSalaNombre">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-mortarboard" aria-hidden="true"></i>Programa</span><strong id="detalleSalaPrograma">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-building" aria-hidden="true"></i>Dependencia</span><strong id="detalleSalaDependencia">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-geo-alt" aria-hidden="true"></i>Ubicación</span><strong id="detalleSalaUbicacion">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span><strong id="detalleSalaEstado"><span class="status-pill status-pill--neutral">Sin estado</span></strong></article>
                </div>
                <article class="organizacion-detail-item mt-3"><span><i class="bi bi-clock-history" aria-hidden="true"></i>Historial de adscripción</span><p id="detalleSalaHistorial" class="mb-0">Sin historial</p></article>
                <article class="organizacion-detail-item mt-3"><span><i class="bi bi-text-left" aria-hidden="true"></i>Observación</span><p id="detalleSalaObservacion" class="mb-0">S/M</p></article>
                <ul class="nav nav-pills sala-detail-views mt-4" id="detalleSalaTabs" role="tablist" aria-label="Vistas del detalle de sala">
                    <li class="nav-item" role="presentation"><button class="nav-link active" id="detalleSalaBienesTab" data-bs-toggle="tab" data-bs-target="#detalleSalaBienesPane" type="button" role="tab" aria-controls="detalleSalaBienesPane" aria-selected="true"><i class="bi bi-boxes me-1" aria-hidden="true"></i>Bienes</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="detalleSalaGruposTab" data-bs-toggle="tab" data-bs-target="#detalleSalaGruposPane" type="button" role="tab" aria-controls="detalleSalaGruposPane" aria-selected="false"><i class="bi bi-layers me-1" aria-hidden="true"></i>Grupos</button></li>
                </ul>
                <div class="tab-content pt-3">
                    <section class="tab-pane fade show active" id="detalleSalaBienesPane" role="tabpanel" aria-labelledby="detalleSalaBienesTab" tabindex="0">
                        <div id="detalleSalaBienesEstado" class="organizacion-table-status" role="status" aria-live="polite" hidden><span class="organizacion-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span data-detail-message></span><button type="button" class="btn btn-sm btn-outline-primary" data-detail-retry hidden>Reintentar</button></div>
                        <div class="organizacion-detail-bienes tabla-estandar"><table id="dtSalaDetalleBienes" class="table tabla-estandar__tabla table-sm table-striped table-hover align-middle w-100"><thead><tr><th scope="col" class="control-columna" aria-label="Detalle"></th><th class="sala-detail-id-cell text-center">ID</th><th>Descripción</th><th>CBI</th><th class="columna-codigo-patrimonial">Código patrimonial</th><th>Marca / modelo</th><th>Estado</th></tr></thead><tbody></tbody></table></div>
                        <div class="sala-detail-table-action"><a id="detalleSalaVerBienes" class="btn btn-primary" href="#"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Ver todos los bienes de esta sala</a></div>
                    </section>
                    <section class="tab-pane fade" id="detalleSalaGruposPane" role="tabpanel" aria-labelledby="detalleSalaGruposTab" tabindex="0">
                        <div id="detalleSalaGruposEstado" class="organizacion-table-status" role="status" aria-live="polite" hidden><span class="organizacion-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span><span data-detail-message></span><button type="button" class="btn btn-sm btn-outline-primary" data-detail-retry hidden>Reintentar</button></div>
                        <div class="organizacion-detail-bienes tabla-estandar"><table id="dtSalaDetalleGrupos" class="table tabla-estandar__tabla table-sm table-striped table-hover align-middle w-100"><thead><tr><th scope="col" class="control-columna" aria-label="Detalle"></th><th>Grupo</th><th>Bienes activos</th><th>Estado</th></tr></thead><tbody></tbody></table></div>
                        <div class="sala-detail-table-action"><a id="detalleSalaVerGrupos" class="btn btn-primary" href="#"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Ver todos los grupos de esta sala</a></div>
                    </section>
                </div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg" aria-hidden="true"></i>Cerrar</button>
            </div>
        </div>
    </div>
</div>
