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
                        <div class="col-md-6">
                            <label for="idInstitucionProgramaEstudio" class="form-label">Institución</label>
                            <select id="idInstitucionProgramaEstudio" name="idInstitucion" class="form-select" required>
                                <option value="">Seleccione una institución</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreProgramaEstudio" class="form-label">Nombre</label>
                            <input type="text" id="nombreProgramaEstudio" name="nombre" class="form-control" maxlength="150" placeholder="Ej. Ingeniería de Sistemas" required>
                        </div>
                        <div class="col-md-12">
                            <label for="descripcionProgramaEstudio" class="form-label">Descripción</label>
                            <textarea id="descripcionProgramaEstudio" name="descripcion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionProgramaEstudio" class="form-label">Observación</label>
                            <textarea id="observacionProgramaEstudio" name="observacion" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label for="idCoordinadorArea" class="form-label">Coordinador</label>
                            <select id="idCoordinadorArea" name="idCoordinadorArea" class="form-select">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT1" class="form-label">Asistente T1</label>
                            <select id="idAsistenteAreaT1" name="idAsistenteAreaT1" class="form-select">
                                <option value="">Seleccione</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="idAsistenteAreaT2" class="form-label">Asistente T2</label>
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
