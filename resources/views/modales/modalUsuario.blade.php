<div class="modal fade" id="agregarUsuario" tabindex="-1" aria-labelledby="agregarUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i id="iconoModalUsuario" class="bi bi-person-plus" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarUsuarioLabel">Nuevo usuario</h2>
                        <p id="subtituloUsuario">Primero la cuenta; después sus accesos.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmUsuario" class="d-flex flex-column overflow-hidden" novalidate>
                <input type="hidden" id="idUsuario" name="idUsuario">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="nicknameUsuario" class="form-label">Usuario <span class="text-danger">*</span></label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
                                <input type="text" id="nicknameUsuario" name="nickname" class="form-control" maxlength="20" autocomplete="off" placeholder="Ej. mperez" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="rolUsuario" class="form-label">Rol <span class="text-danger">*</span></label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                                <select id="rolUsuario" name="idRol" class="form-select" required>
                                    <option value="">Seleccione un rol</option>
                                </select>
                            </div>
                            <div id="ayudaRolUsuario" class="form-text"></div>
                            <div id="avisoRolPropio" class="form-text" hidden><i class="bi bi-lock me-1" aria-hidden="true"></i>No puede cambiar su propio rol.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="personalUsuario" class="form-label">Personal <span class="text-danger">*</span></label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
                                <select id="personalUsuario" name="idPersonal" class="form-select" required>
                                    <option value="">Seleccione un personal</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="passwordUsuario" class="form-label">Contraseña</label>
                            <div class="input-group campo-icono">
                                <span class="input-group-text"><i class="bi bi-key" aria-hidden="true"></i></span>
                                <input type="password" id="passwordUsuario" name="password" class="form-control" minlength="6" autocomplete="new-password" placeholder="Ingrese una contraseña">
                                <button type="button" class="btn btn-outline-secondary" id="btnVerClave" aria-label="Mostrar contraseña" aria-pressed="false" title="Mostrar u ocultar"><i class="bi bi-eye" aria-hidden="true"></i></button>
                                <button type="button" class="btn btn-outline-secondary" id="btnGenerarClave" aria-label="Generar contraseña segura" title="Generar contraseña segura"><i class="bi bi-magic" aria-hidden="true"></i></button>
                            </div>
                        </div>
                        @unless ($puedeAsignarRolesPrivilegiados)
                            <div class="col-12" id="bloqueAmbitoInicial">
                                <label for="ambitoInicialUsuario" class="form-label">Ámbito inicial <span class="text-danger">*</span></label>
                                <div class="input-group campo-icono">
                                    <span class="input-group-text"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
                                    <select id="ambitoInicialUsuario" class="form-select">
                                        <option value="">Seleccione un ámbito</option>
                                    </select>
                                </div>
                                <div class="form-text">Un programa o dependencia a su cargo. Puede añadir más desde la tuerca.</div>
                            </div>
                        @endunless
                        <div class="col-12">
                            <label class="envio-correo form-switch" for="enviarCredenciales">
                                <input type="checkbox" class="form-check-input" role="switch" id="enviarCredenciales" disabled>
                                <span>
                                    <strong><i class="bi bi-envelope me-1" aria-hidden="true"></i>Enviar credenciales por correo</strong>
                                    <small id="ayudaEnvioCorreo" aria-live="polite">Seleccione el personal para ver su correo.</small>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarUsuario"><i class="bi bi-save me-1" aria-hidden="true"></i><span id="textoGuardarUsuario">Crear usuario</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
