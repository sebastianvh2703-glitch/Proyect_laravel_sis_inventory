<div class="modal fade" id="detalleGrupo" tabindex="-1" aria-labelledby="detalleGrupoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                    <div><h2 id="detalleGrupoLabel">Detalle del grupo</h2><p>Datos generales y bienes asociados.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="organizacion-detail-grid mb-3">
                    <article class="organizacion-detail-item"><span><i class="bi bi-layers" aria-hidden="true"></i>Grupo</span><strong id="detalleGrupoNombre">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-door-open" aria-hidden="true"></i>Sala</span><strong id="detalleGrupoSala">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span><strong id="detalleGrupoEstado"><span class="status-pill status-pill--neutral">Sin estado</span></strong></article>
                </div>
                <article class="organizacion-detail-item mb-3"><span><i class="bi bi-text-left" aria-hidden="true"></i>Observación</span><p id="detalleGrupoObservacion" class="mb-0">S/M</p></article>

                <div>
                    <label class="form-label fw-semibold">Bienes asociados</label>
                    <div id="detalleGrupoBienesEstado" class="organizacion-table-status" role="status" aria-live="polite" hidden>
                        <span class="organizacion-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                        <span data-detail-message></span>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-detail-retry hidden>Reintentar</button>
                    </div>
                    <div class="organizacion-detail-bienes tabla-estandar">
                        <table id="dtGrupoDetalleBienes" class="table tabla-estandar__tabla table-sm table-striped table-hover align-middle w-100">
                            <thead><tr><th scope="col" class="control-columna" aria-label="Detalle"></th><th class="grupo-detail-id-cell text-center">ID</th><th>Descripción</th><th>CBI</th><th class="columna-codigo-patrimonial">Código patrimonial</th><th>Marca / modelo</th><th>Estado</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg" aria-hidden="true"></i>Cerrar</button>
            </div>
        </div>
    </div>
</div>
