<div class="modal fade" id="agregarEstado" tabindex="-1" aria-labelledby="agregarEstadoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-activity" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarEstadoLabel">Estado</h2>
                        <p>Complete los datos y guarde.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmEstado">
                <input type="hidden" id="idEstado" name="idEstado">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreEstado" class="form-label">Nombre</label>
                            <input type="text" id="nombreEstado" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Disponible, En revisión" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarEstado"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
