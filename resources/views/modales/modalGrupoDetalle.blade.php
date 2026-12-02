<div class="modal fade" id="detalleGrupo" tabindex="-1" aria-labelledby="detalleGrupoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Detalle</p>
                    <h5 class="modal-title" id="detalleGrupoLabel">Detalle del grupo</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="organizacion-detail-grid mb-3">
                    <article class="organizacion-detail-item"><span><i class="fa-solid fa-layer-group" aria-hidden="true"></i>Grupo</span><strong id="detalleGrupoNombre">S/M</strong></article>
                    <article class="organizacion-detail-item"><span><i class="fa-solid fa-door-open" aria-hidden="true"></i>Sala</span><strong id="detalleGrupoSala">S/M</strong></article>
                </div>
                <article class="organizacion-detail-item mb-3"><span><i class="fa-solid fa-align-left" aria-hidden="true"></i>Observación</span><p id="detalleGrupoObservacion" class="mb-0">S/M</p></article>

                <div>
                    <label class="form-label fw-semibold">Bienes asociados</label>
                    <div id="detalleGrupoBienesEstado" class="organizacion-table-status" role="status" aria-live="polite" hidden>
                        <span class="organizacion-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true" hidden></span>
                        <span data-detail-message></span>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-detail-retry hidden>Reintentar</button>
                    </div>
                    <div class="table-responsive organizacion-detail-bienes">
                        <table id="dtGrupoDetalleBienes" class="table table-sm table-striped table-hover align-middle w-100">
                            <thead><tr><th>ID</th><th>Descripción</th><th>CBI</th><th>Código patrimonial</th><th>Marca / modelo</th><th>Estado</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
