<div class="modal fade" id="agregarRol" tabindex="-1" aria-labelledby="agregarRolLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarRolLabel">Rol</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmRol">
                <input type="hidden" id="idRol" name="idRol">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreRol" class="form-label">Nombre</label>
                            <input type="text" id="nombreRol" name="nombreRol" class="form-control" maxlength="30" placeholder="Ej. Administrador, Docente" required>
                        </div>
                        <div class="col-12">
                            <label for="descripcionRol" class="form-label">Descripción</label>
                            <textarea id="descripcionRol" name="descripcion" class="form-control" rows="3" maxlength="100" placeholder="Opcional"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarRol">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
