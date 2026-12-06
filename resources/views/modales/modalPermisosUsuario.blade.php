<div class="modal fade" id="modalPermisosUsuario" tabindex="-1" aria-labelledby="permisosUsuarioTitulo" aria-hidden="true"
    data-obtener="{{ route('usuario.accesos') }}" data-guardar="{{ route('usuario.accesos.guardar') }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="permisosUsuarioTitulo">Accesos y permisos</h2>
                        <p id="permisosUsuarioSubtitulo"></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body d-grid gap-3 align-content-start">
                <div class="ayuda-breve"><i class="bi bi-info-circle" aria-hidden="true"></i><span id="permisosUsuarioAyuda">Cargando…</span></div>
                <div id="permisosUsuarioAviso" class="ayuda-breve ayuda-breve--alerta" role="status" hidden><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>La cuenta está inhabilitada (usuario, personal o rol inactivo). Los permisos no tendrán efecto hasta habilitarla.</span></div>

                <ul class="nav accesos-pestanas" role="tablist">
                    <li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="pestanaAmbitos" data-bs-toggle="tab" data-bs-target="#panelAmbitos" role="tab" aria-controls="panelAmbitos" aria-selected="true"><i class="bi bi-diagram-3" aria-hidden="true"></i>Ámbitos <span class="cuenta" data-cuenta="programa,dependencia">0</span></button></li>
                    <li class="nav-item" role="presentation" data-avanzado><button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#panelCatalogos" role="tab" aria-controls="panelCatalogos" aria-selected="false"><i class="bi bi-tags" aria-hidden="true"></i>Catálogos <span class="cuenta" data-cuenta="catalogo">0</span></button></li>
                    <li class="nav-item" role="presentation" data-operaciones><button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#panelOperaciones" role="tab" aria-controls="panelOperaciones" aria-selected="false"><i class="bi bi-list-check" aria-hidden="true"></i>Operaciones <span class="cuenta" data-cuenta="accion">0</span></button></li>
                </ul>

                <div id="bloqueLimiteAltas" class="limite-altas" hidden>
                    <label for="limiteAltas" class="form-label mb-0"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Cuentas que puede crear al mes</label>
                    <input type="number" id="limiteAltas" class="form-control form-control-sm" min="0" max="100">
                    <small id="ayudaLimiteAltas" class="texto-suave"></small>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-end" data-operaciones data-edicion>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnPermisosSugeridos"><i class="bi bi-magic me-1" aria-hidden="true"></i>Marcar sugeridos según rol</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnPermisosLimpiar">Quitar catálogos y operaciones</button>
                </div>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="panelAmbitos" role="tabpanel">
                        <h3 class="h6"><i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Programas de estudio</h3>
                        <div id="permisosUsuarioProgramas" class="row g-2 mb-3"></div>
                        <div>
                            <h3 class="h6"><i class="bi bi-building me-1" aria-hidden="true"></i>Dependencias</h3>
                            <div id="permisosUsuarioDependencias" class="row g-2"></div>
                            <p id="permisosUsuarioHistoricas" class="small texto-suave mb-0 mt-2" hidden></p>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="panelCatalogos" role="tabpanel">
                        <p id="ayudaCatalogos" class="small texto-suave"></p>
                        <div id="permisosUsuarioCatalogos" class="row g-2"></div>
                    </div>
                    <div class="tab-pane fade" id="panelOperaciones" role="tabpanel">
                        <p class="small texto-suave">Qué puede hacer con los bienes dentro de sus ámbitos.</p>
                        <div id="permisosUsuarioAcciones" class="row g-2"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span id="permisosUsuarioContador" class="small texto-suave me-auto" aria-live="polite"></span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarPermisos"><i class="bi bi-save me-1" aria-hidden="true"></i>Guardar accesos</button>
            </div>
        </div>
    </div>
</div>
