<div class="modal fade" id="detalleInventario" tabindex="-1" aria-labelledby="detalleInventarioLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Inventario</p>
                    <h5 class="modal-title" id="detalleInventarioLabel">Detalle de inventario</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="mb-4">
                    <h5 id="detalleInventarioTitulo" class="mb-1">Acta</h5>
                    <div id="detalleInventarioSala" class="fs-6 text-secondary">Sala</div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="text-muted small">Programa de estudios</div>
                        <div id="detalleInventarioPrograma" class="fw-semibold">—</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Coordinador</div>
                        <div id="detalleInventarioCoordinador" class="fw-semibold">—</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Asistentes</div>
                        <div id="detalleInventarioAsistentes" class="fw-semibold">—</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Fecha de entrega</div>
                        <div id="detalleInventarioFechaEntrega" class="fw-semibold">—</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Fecha de cierre</div>
                        <div id="detalleInventarioFechaCierre" class="fw-semibold">No registrada</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Fecha de anulación</div>
                        <div id="detalleInventarioFechaAnulacion" class="fw-semibold">No registrada</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Estado</div>
                        <div id="detalleInventarioEstado" class="fw-semibold">—</div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted small">Observación</div>
                        <div id="detalleInventarioObservacion" class="fw-semibold">—</div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Bienes incluidos en este inventario</h6>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>CBI</th>
                                <th>Bien</th>
                                <th>Marca / Modelo</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody id="tablaDetalleInventario"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
