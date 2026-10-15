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
                <form id="frmDetalleInventario">
                    <input type="hidden" id="idInventarioDetalleCabecera" name="idInventario">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label for="idBienDetalleInventario" class="form-label">Bien</label>
                            <select id="idBienDetalleInventario" name="idBien" class="form-select" required>
                                <option value="">Seleccione un bien</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label for="nroDRELMDetalleInventario" class="form-label">N° DRELM</label>
                            <input type="text" id="nroDRELMDetalleInventario" name="nroDRELM" class="form-control" maxlength="20">
                        </div>

                        <div class="col-md-4">
                            <label for="otrasEspecificacionesDetalleInventario" class="form-label">Especificaciones</label>
                            <input type="text" id="otrasEspecificacionesDetalleInventario" name="otrasEspecificaciones" class="form-control" maxlength="250">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" class="btn btn-primary" id="btnGuardarDetalleInventario">Agregar al inventario</button>
                    </div>
                </form>

                <hr class="my-4">

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Bienes asignados</h6>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Descripción</th>
                                <th>Tipo</th>
                                <th>CBI</th>
                                <th>Estado</th>
                                <th>N° DRELM</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaDetalleInventario"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
