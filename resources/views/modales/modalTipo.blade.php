<div class="modal fade" id="agregarTipo" tabindex="-1" aria-labelledby="agregarTipoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-tags" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarTipoLabel">Tipo de bien</h2>
                        <p class="subtitulo-modal">Complete los datos y guarde.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmTipo">
                <input type="hidden" id="idTipo" name="idTipo">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreTipo" class="form-label">Nombre</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-tags" aria-hidden="true"></i></span>
                                <input type="text" id="nombreTipo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. PC, Silla, Herramienta" required>
                            </div>
                            <div class="form-text">Nombre corto del tipo de bien.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarTipo"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
