<div class="modal fade" id="agregarProgramaEstudio" tabindex="-1" aria-labelledby="agregarProgramaEstudioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-mortarboard" aria-hidden="true"></i></span>
                    <div><h2 id="agregarProgramaEstudioLabel">Nuevo programa</h2><p id="subtituloProgramaEstudioModal">Registre la institución, descripción y responsables del programa.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmProgramaEstudio">
                <input type="hidden" id="idProgramaEstudio" name="idProgramaEstudio">

                <div class="modal-body">
                    <div class="row g-3">
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-mortarboard" aria-hidden="true"></i>Identificación del programa</legend>
                            <div class="row g-3">
                        <div class="col-md-6">
                            <label for="idInstitucionProgramaEstudio" class="form-label">Institución <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-bank" aria-hidden="true"></i></span>
                                <select id="idInstitucionProgramaEstudio" name="idInstitucion" class="form-select" required>
                                    <option value="">Seleccione una institución</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreProgramaEstudio" class="form-label">Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-mortarboard" aria-hidden="true"></i></span><input type="text" id="nombreProgramaEstudio" name="nombre" class="form-control" maxlength="150" placeholder="Ej. Ingeniería de Sistemas" required></div>
                        </div>
                        <div class="col-md-12">
                            <label for="descripcionProgramaEstudio" class="form-label">Descripción</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span><textarea id="descripcionProgramaEstudio" name="descripcion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea></div>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionProgramaEstudio" class="form-label">Observación</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-sticky" aria-hidden="true"></i></span><textarea id="observacionProgramaEstudio" name="observacion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea></div>
                        </div>
                            </div>
                        </fieldset>
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-people" aria-hidden="true"></i>Responsables asignados</legend>
                            <div class="row g-3">
                        <div class="col-md-4">
                            <label for="idCoordinadorArea" class="form-label">Coordinador</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                                <select id="idCoordinadorArea" name="idCoordinadorArea" class="form-select">
                                    <option value="">Seleccione</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT1" class="form-label">Asistente T1</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
                                <select id="idAsistenteAreaT1" name="idAsistenteAreaT1" class="form-select">
                                    <option value="">Seleccione</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT2" class="form-label">Asistente T2</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
                                <select id="idAsistenteAreaT2" name="idAsistenteAreaT2" class="form-select">
                                    <option value="">Seleccione</option>
                                </select>
                            </div>
                        </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarProgramaEstudio"><i class="bi bi-check2-circle" aria-hidden="true"></i><span data-submit-label>Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
