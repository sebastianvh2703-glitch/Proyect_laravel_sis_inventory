@extends('plantillas.app')

@section('titulo', 'Ámbitos y permisos')
@section('titulo_modulo', 'Ámbitos y permisos funcionales')
@section('seccion', 'Administración')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/modulos/alcanceBienes.css') }}">
@endpush

@section('content')
<main class="surface-card p-3 p-md-4 alcance-page" aria-labelledby="tituloAlcanceBienes">
    <header class="alcance-header">
        <span class="alcance-header__icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
        <div class="alcance-header__copy">
            <h4 id="tituloAlcanceBienes">Ámbitos organizacionales y permisos funcionales</h4>
            <p>Los programas se administran desde Usuarios y asignaciones. Aquí se autoriza el ámbito administrativo y las acciones de bienes.</p>
            <p class="alcance-header__rule mb-0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> El acceso operativo combina el rol vigente, el ámbito organizacional y la acción permitida cuando corresponde.</p>
        </div>
    </header>

    <section class="alcance-user-picker" aria-labelledby="tituloSeleccionUsuario">
        <div class="alcance-section-heading">
            <span class="alcance-section-heading__icon" aria-hidden="true"><i class="fa-solid fa-user-check"></i></span>
            <div>
                <h5 id="tituloSeleccionUsuario">Usuario</h5>
                <p>Seleccione una cuenta para consultar y administrar sus autorizaciones.</p>
            </div>
        </div>
        <label for="usuarioAlcanceBienes" class="form-label">Cuenta institucional</label>
        <select id="usuarioAlcanceBienes" class="form-select" disabled aria-describedby="ayudaUsuarioAlcance">
            <option value="">Seleccione un usuario</option>
        </select>
        <div id="ayudaUsuarioAlcance" class="form-text">El rol y el estado de la cuenta se vuelven a comprobar en el servidor.</div>
        <div id="estadoCargaAlcance" class="alcance-status mt-3" role="status" aria-live="polite" aria-atomic="true" hidden></div>
        <button id="reintentarCargaAlcance" type="button" class="btn btn-outline-primary btn-sm mt-2" hidden>
            <i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i> Reintentar carga
        </button>
    </section>

    <section id="resumenUsuarioAlcance" class="alcance-user-summary" aria-labelledby="tituloResumenUsuario" hidden>
        <div class="alcance-user-summary__identity">
            <span class="alcance-user-summary__avatar" aria-hidden="true"><i class="fa-solid fa-user"></i></span>
            <div class="alcance-user-summary__main">
                <h5 id="tituloResumenUsuario"><span id="resumenNombreAlcance">—</span></h5>
                <div class="alcance-user-summary__badges">
                    <span id="resumenRolAlcance" class="alcance-badge alcance-badge--neutral">Rol no disponible</span>
                    <span id="resumenEstadoCuentaAlcance" class="alcance-badge alcance-badge--neutral">Estado no disponible</span>
                </div>
            </div>
        </div>
        <div id="avisoCuentaInhabilitadaAlcance" class="alert alert-warning mb-0" role="status" hidden>
            <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
            La cuenta está inhabilitada. Sus autorizaciones no habilitan el acceso mientras la cuenta, su Personal o su rol sigan inactivos.
        </div>
        <div class="alcance-metrics" aria-label="Resumen de autorizaciones configuradas">
            <article class="alcance-metric"><span>Programas</span><strong id="cantidadProgramasAlcance">—</strong><small id="tipoProgramasAlcance">asignados en Usuarios</small></article>
            <article class="alcance-metric"><span>Dependencias</span><strong id="cantidadDependenciasAlcance">—</strong><small id="tipoDependenciasAlcance">con ámbito vigente</small></article>
            <article class="alcance-metric"><span>Acciones</span><strong id="cantidadAccionesAlcance">—</strong><small id="tipoAccionesAlcance">funcionales concedidas</small></article>
        </div>
    </section>

    <div id="contenidoAutorizacionesAlcance" class="alcance-content" hidden>
        <section class="alcance-panel" aria-labelledby="tituloAmbitosAlcance">
            <div class="alcance-section-heading">
                <span class="alcance-section-heading__icon" aria-hidden="true"><i class="fa-solid fa-diagram-project"></i></span>
                <div>
                    <h5 id="tituloAmbitosAlcance">Ámbitos organizacionales</h5>
                    <p>Los ámbitos indican dónde puede operar la cuenta. Los programas son de solo lectura en este panel.</p>
                </div>
            </div>

            <div id="avisoRolImplicitoAlcance" class="alcance-role-notice" role="status" hidden></div>

            <div class="alcance-scope-grid">
                <article class="alcance-scope-card" aria-labelledby="tituloProgramasAlcance">
                    <div class="alcance-scope-card__heading">
                        <span class="alcance-scope-card__icon" aria-hidden="true"><i class="fa-solid fa-graduation-cap"></i></span>
                        <div><h6 id="tituloProgramasAlcance">Programas académicos</h6><span class="alcance-badge alcance-badge--readonly">Solo lectura</span></div>
                    </div>
                    <p class="alcance-help">Las asignaciones se administran desde Usuarios y asignaciones.</p>
                    <ul id="listaProgramasAlcance" class="alcance-readonly-list" aria-live="polite"></ul>
                </article>

                <article class="alcance-scope-card" aria-labelledby="tituloDependenciasAlcance">
                    <div class="alcance-scope-card__heading">
                        <span class="alcance-scope-card__icon" aria-hidden="true"><i class="fa-solid fa-building"></i></span>
                        <div><h6 id="tituloDependenciasAlcance">Dependencias administrativas</h6><span class="alcance-badge alcance-badge--editable">Autorización operativa</span></div>
                    </div>
                    <p class="alcance-help">Solo las dependencias activas pueden recibir autorización operativa.</p>
                    <div id="listaDependenciasBienes" class="alcance-choice-list" role="group" aria-labelledby="tituloDependenciasAlcance" aria-busy="false"></div>
                    <div id="listaDependenciasHistoricas" class="alcance-history-list" aria-live="polite" hidden></div>
                </article>
            </div>
        </section>

        <section class="alcance-panel" aria-labelledby="tituloPermisosAlcance">
            <div class="alcance-section-heading">
                <span class="alcance-section-heading__icon" aria-hidden="true"><i class="fa-solid fa-key"></i></span>
                <div>
                    <h5 id="tituloPermisosAlcance">Permisos funcionales</h5>
                    <p>Determinan qué acción puede realizar la cuenta dentro de su ámbito autorizado.</p>
                </div>
            </div>
            <div id="mensajeRolAccionesAlcance" class="alcance-role-notice" role="status" hidden></div>
            <div id="listaAccionesBienes" class="alcance-action-grid" aria-busy="false">
                <fieldset class="alcance-action-group"><legend><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> Bienes y movimientos</legend><div id="accionesGrupoBienes" class="alcance-action-group__items"></div></fieldset>
                <fieldset class="alcance-action-group"><legend><i class="fa-solid fa-handshake" aria-hidden="true"></i> Préstamos</legend><div id="accionesGrupoPrestamos" class="alcance-action-group__items"></div></fieldset>
                <fieldset class="alcance-action-group"><legend><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Incidencias y correcciones</legend><div id="accionesGrupoIncidencias" class="alcance-action-group__items"></div></fieldset>
                <fieldset class="alcance-action-group"><legend><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Inventarios</legend><div id="accionesGrupoInventarios" class="alcance-action-group__items"></div></fieldset>
            </div>
        </section>

        <section class="alcance-save-bar" aria-label="Guardar cambios de autorización">
            <div>
                <strong id="estadoCambiosAlcance">Sin cambios pendientes</strong>
                <span id="detalleCambiosAlcance">Los cambios se aplican únicamente después de confirmarlos.</span>
            </div>
            <button id="guardarAlcanceBienes" class="btn btn-primary" type="button" disabled>
                <i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i> Revisar y guardar
            </button>
        </section>
    </div>
</main>

<div class="modal fade" id="modalConfirmarCambiosAlcance" tabindex="-1" aria-labelledby="tituloConfirmarCambiosAlcance" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloConfirmarCambiosAlcance"><i class="fa-solid fa-shield-halved me-2" aria-hidden="true"></i>Confirmar autorizaciones</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p id="resumenConfirmacionAlcance" class="mb-0" role="status" aria-live="polite"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Seguir revisando</button>
                <button id="confirmarGuardarAlcance" type="button" class="btn btn-primary">Confirmar y guardar</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.alcanceBienesUrls = {
    usuarios: @json(route('alcance-bienes.usuarios')),
    dependencias: @json(route('alcance-bienes.dependencias')),
    obtener: @json(route('alcance-bienes.obtener')),
    guardar: @json(route('alcance-bienes.guardar'))
};
window.accionesBienesDisponibles = @json($acciones);
</script>
<script src="{{ asset('js/modulos/alcanceBienes.js') }}"></script>
@endpush
