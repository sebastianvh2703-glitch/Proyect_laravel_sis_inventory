<div class="modal fade" id="agregarRol" tabindex="-1" aria-labelledby="agregarRolLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarRolLabel">Rol</h2>
                        <p class="subtitulo-modal">Complete los datos y guarde.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmRol">
                <input type="hidden" id="idRol" name="idRol">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="nombreRol" class="form-label">Nombre</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                                <input type="text" id="nombreRol" name="nombreRol" class="form-control" maxlength="30" placeholder="Ej. Administrador, Docente" required>
                            </div>
                            <div class="form-text">Se muestra al asignar el rol a un usuario.</div>
                        </div>
                        <div class="col-12">
                            <label for="descripcionRol" class="form-label">Descripción</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span>
                                <textarea id="descripcionRol" name="descripcion" class="form-control" rows="3" maxlength="100" placeholder="Opcional"></textarea>
                            </div>
                            <div class="form-text">Opcional. Explica para qué sirve el rol.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarRol"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
