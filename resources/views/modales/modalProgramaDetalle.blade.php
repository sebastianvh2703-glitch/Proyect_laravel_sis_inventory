<div class="modal fade" id="detallePrograma" tabindex="-1" aria-labelledby="detalleProgramaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo"><span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span><div><h2 id="detalleProgramaTitulo">Detalle del programa</h2><p>Institución, responsables y recursos asociados.</p></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="organizacion-detail-grid">
                    <article class="organizacion-detail-item"><span><i class="bi bi-mortarboard" aria-hidden="true"></i>Programa</span><strong id="detalleProgramaNombre">—</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-bank" aria-hidden="true"></i>Institución</span><strong id="detalleProgramaInstitucion">—</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span><strong id="detalleProgramaEstado"><span class="status-pill status-pill--neutral">Sin estado</span></strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-door-open" aria-hidden="true"></i>Salas activas</span><strong id="detalleProgramaSalas">0</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-boxes" aria-hidden="true"></i>Bienes activos</span><strong id="detalleProgramaBienes">0</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-person-badge" aria-hidden="true"></i>Coordinador</span><strong id="detalleProgramaCoordinador">Sin asignar</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-person" aria-hidden="true"></i>Asistente T1</span><strong id="detalleProgramaAsistenteT1">Sin asignar</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-person" aria-hidden="true"></i>Asistente T2</span><strong id="detalleProgramaAsistenteT2">Sin asignar</strong></article>
                </div>
                <div class="organizacion-detail-item mt-3"><span><i class="bi bi-text-left" aria-hidden="true"></i>Descripción</span><p id="detalleProgramaDescripcion" class="mb-0">Sin descripción</p></div>
                <div id="detalleProgramaEstadoCarga" class="organizacion-table-status mt-3" role="status" aria-live="polite" hidden><span data-detail-message></span><button type="button" class="btn btn-sm btn-outline-primary" data-detail-retry hidden>Reintentar</button></div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <a id="detalleProgramaVerSalas" href="#" class="btn btn-primary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Ver salas de este programa</a>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg" aria-hidden="true"></i>Cerrar</button>
            </div>
        </div>
    </div>
</div>
