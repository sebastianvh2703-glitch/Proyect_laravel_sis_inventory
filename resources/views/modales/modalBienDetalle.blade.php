<div class="modal fade" id="detalleBien" tabindex="-1" aria-labelledby="detalleBienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                    <div><h2 id="detalleBienLabel">Detalle del bien</h2><p>Identificación, ubicación, condición y trazabilidad.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <div class="organizacion-detail-grid">
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-hash me-1" aria-hidden="true"></i>ID</label>
                        <div id="detalleBienId" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-door-open me-1" aria-hidden="true"></i>Sala</label>
                        <div id="detalleBienSala" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-building me-1" aria-hidden="true"></i>Unidad organizacional</label>
                        <div id="detalleBienUnidad" class="form-control-plaintext">Pendiente de clasificación</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-person-badge me-1" aria-hidden="true"></i>Responsable vigente</label>
                        <div id="detalleBienCustodio" class="form-control-plaintext">Sin responsable</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-layers me-1" aria-hidden="true"></i>Grupo</label>
                        <div id="detalleBienGrupo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-grid-3x3-gap me-1" aria-hidden="true"></i>Tipo</label>
                        <div id="detalleBienTipo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Estado</label>
                        <div id="detalleBienEstado" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Condición física</label>
                        <div id="detalleBienCondicionFisica" class="form-control-plaintext">Pendiente de clasificación</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-gear me-1" aria-hidden="true"></i>Estado operativo</label>
                        <div id="detalleBienEstadoOperativo" class="form-control-plaintext">Pendiente de clasificación</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>CBI</label>
                        <div id="detalleBienCbi" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>Código patrimonial</label>
                        <div id="detalleBienCodigoPatrimonial" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-palette me-1" aria-hidden="true"></i>Color</label>
                        <div id="detalleBienColor" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-tag me-1" aria-hidden="true"></i>Marca</label>
                        <div id="detalleBienMarca" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-box me-1" aria-hidden="true"></i>Modelo</label>
                        <div id="detalleBienModelo" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item">
                        <label class="form-label fw-semibold"><i class="bi bi-fingerprint me-1" aria-hidden="true"></i>Serie / Medida</label>
                        <div id="detalleBienSerie" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item organizacion-detail-item--wide">
                        <label class="form-label fw-semibold"><i class="bi bi-text-left me-1" aria-hidden="true"></i>Descripción</label>
                        <div id="detalleBienDescripcion" class="form-control-plaintext">S/M</div>
                    </div>
                    <div class="organizacion-detail-item organizacion-detail-item--full">
                        <label class="form-label fw-semibold"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>Otras Especificaciones</label>
                        <div id="detalleBienEspecificaciones" class="form-control-plaintext">S/M</div>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-end gap-2 mt-3" id="accionesBienMovimientos" aria-label="Acciones sobre este bien en Movimientos">
                    <a data-operacion-bien="traslado" class="btn btn-outline-secondary" href="#" title="La sala de un bien solo cambia con un traslado"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Trasladar</a>
                    <a data-operacion-bien="prestamo" class="btn btn-outline-secondary" href="#"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Prestar</a>
                    <a data-operacion-bien="pedir" class="btn btn-outline-secondary" href="#"><i class="bi bi-send me-1" aria-hidden="true"></i>Pedir a su sala</a>
                    <a id="detalleBienMovimientos" class="btn btn-outline-primary" href="#"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Ver movimientos y custodia</a>
                </div>

                <hr class="my-4">
                <h6 class="mb-3"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Referencias históricas</h6>
                <div class="organizacion-detail-bienes tabla-estandar bien-referencias-table-shell mb-3">
                    <table id="dtBienReferenciasHistoricas" class="table tabla-estandar__tabla table-sm table-striped table-hover align-middle w-100">
                        <thead><tr><th scope="col" class="control-columna" aria-label="Detalle"></th><th scope="col">Año</th><th scope="col">Valor original</th><th scope="col">Hoja origen</th><th scope="col">Fila origen</th></tr></thead>
                        <tbody id="referenciasHistoricasBien"></tbody>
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
