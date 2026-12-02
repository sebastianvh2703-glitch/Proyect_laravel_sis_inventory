<div class="modal fade" id="perfilModal" tabindex="-1" aria-labelledby="perfilModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Perfil</p>
                    <h5 class="modal-title" id="perfilModalLabel">Configuración</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="profile-summary">
                    <div class="profile-summary__avatar">
                        {{ strtoupper(substr(session('usuario', 'U'), 0, 1)) }}
                    </div>
                    <div>
                        <strong>{{ session('usuario', 'Usuario') }}</strong>
                        <small>{{ session('nomRol', 'Invitado') }}</small>
                    </div>
                </div>

                <form id="perfilContactoForm" action="{{ route('perfil.contacto.actualizar') }}" data-load-url="{{ route('perfil.contacto') }}" class="mt-3" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label for="perfilEmail" class="form-label">Correo electrónico</label>
                        <input type="email" class="form-control" id="perfilEmail" name="email" maxlength="100" autocomplete="email">
                        <div class="invalid-feedback" id="perfilEmailError"></div>
                    </div>
                    <div class="mb-3">
                        <label for="perfilTelefono" class="form-label">Teléfono</label>
                        <input type="text" class="form-control" id="perfilTelefono" name="telefono" maxlength="20" autocomplete="tel">
                        <div class="invalid-feedback" id="perfilTelefonoError"></div>
                    </div>
                    <div id="perfilContactoMensaje" class="small mb-3" aria-live="polite"></div>
                    <button type="submit" class="btn btn-primary btn-sm" id="guardarPerfilContacto" disabled>
                        <i class="bi bi-check-lg"></i> Guardar contacto
                    </button>
                </form>

                <div class="settings-row">
                    <div>
                        <label class="settings-row__label">Tema oscuro</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="themeToggle">
                    </div>
                </div>

                <div class="settings-row settings-row--danger">
                    <div>
                        <label class="settings-row__label">Cerrar sesión</label>
                    </div>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="logoutBtn">
                        <i class="bi bi-box-arrow-right"></i> Salir
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
