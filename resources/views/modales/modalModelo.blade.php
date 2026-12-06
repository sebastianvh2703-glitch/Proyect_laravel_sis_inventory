<div class="modal fade" id="agregarModelo" tabindex="-1" aria-labelledby="agregarModeloLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-cpu" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarModeloLabel">Modelo</h2>
                        <p class="subtitulo-modal">Complete los datos y guarde.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmModelo">
                <input type="hidden" id="idModelo" name="idModelo">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="idMarcaModelo" class="form-label">Marca</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-bookmark-star" aria-hidden="true"></i></span>
                                <select id="idMarcaModelo" name="idMarca" class="form-select" required>
                                <option value="">Seleccione una marca</option>
                            </select>
                            </div>
                            <div class="form-text">El modelo queda asociado a esta marca.</div>
                        </div>
                        <div class="col-12">
                            <label for="nombreModelo" class="form-label">Nombre</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-cpu" aria-hidden="true"></i></span>
                                <input type="text" id="nombreModelo" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Latitude 5400, ProBook 430" required>
                            </div>
                            <div class="form-text">Nombre comercial del modelo.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarModelo"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
