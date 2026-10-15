<div class="modal fade" id="agregarModelo" tabindex="-1" aria-labelledby="agregarModeloLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarModeloLabel">Modelo</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmModelo">
                <input type="hidden" id="idModelo" name="idModelo">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="idMarcaModelo" class="form-label">Marca</label>
                            <select id="idMarcaModelo" name="idMarca" class="form-select" required>
                                <option value="">Seleccione una marca</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="nombreModelo" class="form-label">Nombre</label>
                            <input type="text" id="nombreModelo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Latitude 5400, ProBook 430" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarModelo">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
