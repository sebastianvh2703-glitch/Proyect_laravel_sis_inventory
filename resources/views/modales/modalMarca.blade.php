<div class="modal fade" id="agregarMarca" tabindex="-1" aria-labelledby="agregarMarcaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarMarcaLabel">Marca</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmMarca">
                <input type="hidden" id="idMarca" name="idMarca">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreMarca" class="form-label">Nombre</label>
                            <input type="text" id="nombreMarca" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Dell, HP, Lenovo" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarMarca">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
