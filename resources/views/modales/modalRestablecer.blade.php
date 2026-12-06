<div class="modal fade" id="modalRestablecer" tabindex="-1" aria-labelledby="restablecerTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-key" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="restablecerTitulo">Restablecer contraseña</h2>
                        <p id="restablecerSubtitulo"></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body d-grid gap-3">
                <div class="ayuda-breve ayuda-breve--alerta">
                    <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                    <span>Cualquiera puede pedirlo desde la pantalla de acceso. Confirme con la persona que fue ella antes de continuar.</span>
                </div>
                <div>
                    <label for="claveTemporal" class="form-label">Contraseña temporal</label>
                    <div class="input-group campo-icono">
                        <span class="input-group-text"><i class="bi bi-key" aria-hidden="true"></i></span>
                        <input type="text" id="claveTemporal" class="form-control" maxlength="255" autocomplete="off">
                        <button type="button" class="btn btn-outline-secondary" id="btnOtraClave" aria-label="Generar otra contraseña" title="Generar otra"><i class="bi bi-magic" aria-hidden="true"></i></button>
                    </div>
                    <div class="form-text">Se le pedirá cambiarla al ingresar.</div>
                </div>
                <label class="envio-correo form-switch" for="enviarClaveTemporal">
                    <input type="checkbox" class="form-check-input" role="switch" id="enviarClaveTemporal" checked>
                    <span>
                        <strong><i class="bi bi-envelope me-1" aria-hidden="true"></i>Enviar por correo</strong>
                        <small>Al correo registrado en su ficha de personal.</small>
                    </span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger me-auto" id="btnDescartarPedido">Descartar pedido</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnRestablecer"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Restablecer</button>
            </div>
        </div>
    </div>
</div>
