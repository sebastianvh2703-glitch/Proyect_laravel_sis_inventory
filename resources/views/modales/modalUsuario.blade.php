<div class="modal fade" id="agregarUsuario" tabindex="-1" aria-labelledby="agregarUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Seguridad</p>
                    <h5 class="modal-title" id="agregarUsuarioLabel">Usuario</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmUsuario">
                <input type="hidden" id="idUsuario" name="idUsuario">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nicknameUsuario" class="form-label">Usuario</label>
                            <input type="text" id="nicknameUsuario" name="nickname" class="form-control" maxlength="20" required>
                        </div>
                        <div class="col-md-6">
                            <label for="rolUsuario" class="form-label">Rol</label>
                            <select id="rolUsuario" name="idRol" class="form-select" required>
                                <option value="">Seleccione un rol</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="personalUsuario" class="form-label">Personal</label>
                            <select id="personalUsuario" name="idPersonal" class="form-select" required>
                                <option value="">Seleccione un personal</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="passwordUsuario" class="form-label">Contraseña</label>
                            <input type="password" id="passwordUsuario" name="password" class="form-control" minlength="6" placeholder="Requerida al crear">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Programas de estudio <span class="text-danger">*</span></label>
                            <div id="programasUsuario" class="programas-usuario-list" aria-label="Programas de estudio"></div>
                            <div class="form-text">Selecciona al menos un programa para que el usuario pueda acceder al sistema.</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarUsuario">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
