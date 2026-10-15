<div class="modal fade" id="agregarTipo" tabindex="-1" aria-labelledby="agregarTipoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarTipoLabel">Tipo de bien</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmTipo">
                <input type="hidden" id="idTipo" name="idTipo">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreTipo" class="form-label">Nombre</label>
                            <input type="text" id="nombreTipo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. PC, Silla, Herramienta" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarTipo">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
