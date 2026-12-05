<div class="modal fade" id="modalPermisosUsuario" tabindex="-1" aria-labelledby="permisosUsuarioTitulo" aria-hidden="true"
    data-obtener="{{ route('alcance-bienes.obtener') }}" data-guardar="{{ route('alcance-bienes.guardar') }}" data-dependencias="{{ route('alcance-bienes.dependencias') }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="permisosUsuarioTitulo">Permisos de bienes</h2>
                        <p id="permisosUsuarioSubtitulo"></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body d-grid gap-3">
                <div class="ayuda-breve"><i class="bi bi-info-circle" aria-hidden="true"></i><span id="permisosUsuarioAyuda">Cargando…</span></div>
                <section>
                    <h3 class="h6"><i class="bi bi-building me-1" aria-hidden="true"></i>¿Dónde puede trabajar?</h3>
                    <p class="small texto-suave mb-2">Los programas se asignan al editar el usuario. Aquí se autorizan las dependencias.</p>
                    <div id="permisosUsuarioDependencias" class="row g-2"></div>
                </section>
                <section>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h3 class="h6 mb-0"><i class="bi bi-list-check me-1" aria-hidden="true"></i>¿Qué puede hacer?</h3>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnPermisosSugeridos"><i class="bi bi-magic me-1" aria-hidden="true"></i>Marcar sugeridos</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnPermisosLimpiar">Quitar todos</button>
                        </div>
                    </div>
                    <div id="permisosUsuarioAcciones" class="row g-2"></div>
                </section>
            </div>
            <div class="modal-footer">
                <span id="permisosUsuarioContador" class="small texto-suave me-auto" aria-live="polite"></span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarPermisos"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar permisos</button>
            </div>
        </div>
    </div>
</div>
