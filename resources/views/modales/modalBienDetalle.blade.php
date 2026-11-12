<div class="modal fade" id="detalleBien" tabindex="-1" aria-labelledby="detalleBienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Detalle</p>
                    <h5 class="modal-title" id="detalleBienLabel">Detalle del bien</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">ID</label>
                        <div id="detalleBienId" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Sala</label>
                        <div id="detalleBienSala" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Grupo</label>
                        <div id="detalleBienGrupo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Tipo</label>
                        <div id="detalleBienTipo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Estado</label>
                        <div id="detalleBienEstado" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">CBI</label>
                        <div id="detalleBienCbi" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Código patrimonial</label>
                        <div id="detalleBienCodigoPatrimonial" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Color</label>
                        <div id="detalleBienColor" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Marca</label>
                        <div id="detalleBienMarca" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Modelo</label>
                        <div id="detalleBienModelo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Serie / Medida</label>
                        <div id="detalleBienSerie" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Descripción</label>
                        <div id="detalleBienDescripcion" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Otras Especificaciones</label>
                        <div id="detalleBienEspecificaciones" class="form-control-plaintext">S/M</div>
                    </div>
                </div>

                <hr class="my-4">
                <h6 class="mb-3">Referencias históricas</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Año</th>
                                <th>Valor original</th>
                                <th>Hoja origen</th>
                                <th>Fila origen</th>
                            </tr>
                        </thead>
                        <tbody id="referenciasHistoricasBien">
                            <tr><td colspan="4" class="text-muted">No hay referencias registradas.</td></tr>
                        </tbody>
                    </table>
                </div>
                <form id="frmReferenciaHistoricaBien" style="display: none;">
                    <input type="hidden" id="referenciaHistoricaIdBien" name="idBien">
                    <div class="row g-2 align-items-end">
                        <div class="col-sm-2">
                            <label for="referenciaHistoricaAnio" class="form-label">Año</label>
                            <input type="number" id="referenciaHistoricaAnio" name="anioReferencia" class="form-control" min="1" max="65535" required>
                        </div>
                        <div class="col-sm-4">
                            <label for="referenciaHistoricaValor" class="form-label">Valor original</label>
                            <input type="text" id="referenciaHistoricaValor" name="valorOriginal" class="form-control" maxlength="255" required>
                        </div>
                        <div class="col-sm-3">
                            <label for="referenciaHistoricaHoja" class="form-label">Hoja origen</label>
                            <input type="text" id="referenciaHistoricaHoja" name="hojaOrigen" class="form-control" maxlength="100">
                        </div>
                        <div class="col-sm-2">
                            <label for="referenciaHistoricaFila" class="form-label">Fila origen</label>
                            <input type="number" id="referenciaHistoricaFila" name="filaOrigen" class="form-control" min="1">
                        </div>
                        <div class="col-sm-1 d-grid">
                            <button type="submit" class="btn btn-primary" title="Registrar referencia"><i class="bi bi-plus-lg"></i></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
