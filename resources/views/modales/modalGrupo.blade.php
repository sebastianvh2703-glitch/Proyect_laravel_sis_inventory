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
                        <div class="col-md-6">
                            <label for="idSalaGrupo" class="form-label">Sala</label>
                            <select id="idSalaGrupo" name="idSala" class="form-select">
                                <option value="">Seleccione una sala</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreGrupo" class="form-label">Nombre</label>
                            <input type="text" id="nombreGrupo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Grupo A, Lab 1" required>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionGrupo" class="form-label">Observación</label>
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
