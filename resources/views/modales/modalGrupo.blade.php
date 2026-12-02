<div class="modal fade" id="agregarGrupo" tabindex="-1" aria-labelledby="agregarGrupoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarGrupoLabel">Grupo</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmGrupo">
                <input type="hidden" id="idGrupo" name="idGrupo">

                <div class="modal-body">
                    <div class="row g-3">
                        <h6 class="col-12 form-section-title"><i class="fa-solid fa-layer-group" aria-hidden="true"></i>Datos del grupo</h6>
                        <div class="col-md-6">
                            <label for="idSalaGrupo" class="form-label"><i class="fa-solid fa-door-open me-1" aria-hidden="true"></i>Sala</label>
                            <select id="idSalaGrupo" name="idSala" class="form-select">
                                <option value="">Seleccione una sala</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreGrupo" class="form-label"><i class="fa-solid fa-tag me-1" aria-hidden="true"></i>Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                            <input type="text" id="nombreGrupo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Grupo A, Lab 1" required>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionGrupo" class="form-label"><i class="fa-solid fa-align-left me-1" aria-hidden="true"></i>Observación</label>
                            <textarea id="observacionGrupo" name="observacion" class="form-control" rows="3" maxlength="200" placeholder="Opcional"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarGrupo">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
