<div class="modal fade" id="agregarGrupo" tabindex="-1" aria-labelledby="agregarGrupoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-collection" aria-hidden="true"></i></span>
                    <div><h2 id="agregarGrupoLabel">Nuevo grupo</h2><p id="subtituloGrupoModal">Asocie el grupo a una sala y defina su nombre.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmGrupo">
                <input type="hidden" id="idGrupo" name="idGrupo">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="idSalaGrupo" class="form-label">Sala</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-door-open" aria-hidden="true"></i></span>
                                <select id="idSalaGrupo" name="idSala" class="form-select">
                                    <option value="">Seleccione una sala</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreGrupo" class="form-label">Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-tag" aria-hidden="true"></i></span><input type="text" id="nombreGrupo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Grupo A, Lab 1" required></div>
                        </div>
                        <div class="col-md-12">
                            <label for="observacionGrupo" class="form-label">Observación</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-text-left" aria-hidden="true"></i></span><textarea id="observacionGrupo" name="observacion" class="form-control" rows="3" maxlength="200" placeholder="Opcional"></textarea></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarGrupo"><i class="bi bi-check2-circle" aria-hidden="true"></i><span data-submit-label>Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
