<div class="modal fade" id="agregarInventario" tabindex="-1" aria-labelledby="agregarInventarioLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Inventario</p>
                    <h5 class="modal-title" id="agregarInventarioLabel">Inventario</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmInventario">
                <input type="hidden" id="idInventario" name="idInventario">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="idProgramaEstudioInventario" class="form-label">Programa</label>
                            <select id="idProgramaEstudioInventario" name="idProgramaEstudio" class="form-select" required>
                                <option value="">Seleccione un programa</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idSalaInventario" class="form-label">Sala</label>
                            <select id="idSalaInventario" name="idSala" class="form-select" required>
                                <option value="">Seleccione una sala</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="serieInventario" class="form-label">Serie</label>
                            <input type="text" id="serieInventario" name="serie" class="form-control" maxlength="8" placeholder="2026-II" required>
                        </div>
                        <div class="col-md-2">
                            <label for="numeroInventario" class="form-label">Número</label>
                            <input type="text" id="numeroInventario" name="numero" class="form-control" maxlength="8" required>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <div class="form-check form-switch mt-4">
                                <input class="form-check-input" type="checkbox" id="inventarioDRELM" name="inventarioDRELM" value="1">
                                <label class="form-check-label" for="inventarioDRELM">DRELM</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label for="idCoordinadorAreaInventario" class="form-label">Coordinador</label>
                            <select id="idCoordinadorAreaInventario" name="idCoordinadorArea" class="form-select" required>
                                <option value="">Seleccione un coordinador</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idAsistenteAreaT1Inventario" class="form-label">Asistente T1</label>
                            <select id="idAsistenteAreaT1Inventario" name="idAsistenteAreaT1" class="form-select" required>
                                <option value="">Seleccione un asistente</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idAsistenteAreaT2Inventario" class="form-label">Asistente T2</label>
                            <select id="idAsistenteAreaT2Inventario" name="idAsistenteAreaT2" class="form-select">
                                <option value="">Seleccione un asistente</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="fechaEntregaInventario" class="form-label">Fecha entrega</label>
                            <input type="date" id="fechaEntregaInventario" name="fechaEntrega" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label for="stInventario" class="form-label">Estado del inventario</label>
                            <select id="stInventario" name="st_inventario" class="form-select" required>
                                <option value="ABIERTO">ABIERTO</option>
                                <option value="CERRADO">CERRADO</option>
                                <option value="ANULADO">ANULADO</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label for="observacionInventario" class="form-label">Observación</label>
                            <textarea id="observacionInventario" name="observacion" class="form-control" rows="3" maxlength="500"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarInventario">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
