<div class="modal fade" id="agregarProgramaEstudio" tabindex="-1" aria-labelledby="agregarProgramaEstudioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarProgramaEstudioLabel">Programa de estudio</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmProgramaEstudio">
                <input type="hidden" id="idProgramaEstudio" name="idProgramaEstudio">

                <div class="modal-body">
                    <div class="row g-3">
                        <h6 class="col-12 form-section-title"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i>Identificación del programa</h6>
                        <div class="col-md-6">
                            <label for="idInstitucionProgramaEstudio" class="form-label"><i class="fa-solid fa-building-columns me-1" aria-hidden="true"></i>Institución <span class="text-danger" aria-hidden="true">*</span></label>
                            <select id="idInstitucionProgramaEstudio" name="idInstitucion" class="form-select" required>
                                <option value="">Seleccione una institución</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreProgramaEstudio" class="form-label"><i class="fa-solid fa-tag me-1" aria-hidden="true"></i>Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                            <input type="text" id="nombreProgramaEstudio" name="nombre" class="form-control" maxlength="150" placeholder="Ej. Ingeniería de Sistemas" required>
                        </div>
                        <div class="col-md-12">
                            <label for="descripcionProgramaEstudio" class="form-label"><i class="fa-solid fa-align-left me-1" aria-hidden="true"></i>Descripción</label>
                            <textarea id="descripcionProgramaEstudio" name="descripcion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionProgramaEstudio" class="form-label"><i class="fa-solid fa-note-sticky me-1" aria-hidden="true"></i>Observación</label>
                            <textarea id="observacionProgramaEstudio" name="observacion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea>
                        </div>
                        <h6 class="col-12 form-section-title mt-2"><i class="fa-solid fa-users" aria-hidden="true"></i>Responsables asignados</h6>
                        <div class="col-md-4">
                            <label for="idCoordinadorArea" class="form-label"><i class="fa-solid fa-user-tie me-1" aria-hidden="true"></i>Coordinador</label>
                            <select id="idCoordinadorArea" name="idCoordinadorArea" class="form-select">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT1" class="form-label"><i class="fa-solid fa-user me-1" aria-hidden="true"></i>Asistente T1</label>
                            <select id="idAsistenteAreaT1" name="idAsistenteAreaT1" class="form-select">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT2" class="form-label"><i class="fa-solid fa-user me-1" aria-hidden="true"></i>Asistente T2</label>
                            <select id="idAsistenteAreaT2" name="idAsistenteAreaT2" class="form-select">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarProgramaEstudio">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
