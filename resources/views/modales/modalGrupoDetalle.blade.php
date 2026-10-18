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
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Sala</label>
                        <div id="detalleGrupoSala" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nombre</label>
                        <div id="detalleGrupoNombre" class="form-control-plaintext">S/M</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Observación</label>
                    <div id="detalleGrupoObservacion" class="form-control-plaintext">S/M</div>
                </div>

                <div>
                    <label class="form-label fw-semibold">Bienes asociados</label>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Descripción</th>
                                    <th>CBI</th>
                                    <th>Marca</th>
                                    <th>Modelo</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody id="detalleGrupoBienes"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
