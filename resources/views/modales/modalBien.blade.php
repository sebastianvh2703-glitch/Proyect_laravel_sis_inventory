<div class="modal fade" id="agregarBien" tabindex="-1" aria-labelledby="agregarBienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Inventario</p>
                    <h5 class="modal-title" id="agregarBienLabel">Bien</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmBien">
                <input type="hidden" id="idBien" name="idBien">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="idSalaBien" class="form-label">Sala</label>
                            <select id="idSalaBien" name="idSala" class="form-select">
                                <option value="">Seleccione una sala</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idGrupoBien" class="form-label">Grupo</label>
                            <select id="idGrupoBien" name="idGrupo" class="form-select">
                                <option value="">Seleccione un grupo</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idTipoBien" class="form-label">Tipo</label>
                            <select id="idTipoBien" name="idTipo" class="form-select" required>
                                <option value="">Seleccione un tipo</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idEstadoBien" class="form-label">Estado</label>
                            <select id="idEstadoBien" name="idEstado" class="form-select" required>
                                <option value="">Seleccione un estado</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idMarcaBien" class="form-label">Marca</label>
                            <select id="idMarcaBien" name="idMarca" class="form-select">
                                <option value="">Seleccione una marca</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="idModeloBien" class="form-label">Modelo</label>
                            <select id="idModeloBien" name="idModelo" class="form-select">
                                <option value="">Seleccione un modelo</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="cbiBien" class="form-label">CBI</label>
                            <input type="text" id="cbiBien" name="cbi" class="form-control" maxlength="20">
                        </div>
                        <div class="col-md-3">
                            <label for="codigoPatrimonialBien" class="form-label">Código patrimonial</label>
                            <input type="text" id="codigoPatrimonialBien" name="codigoPatrimonial" class="form-control" maxlength="30">
                        </div>
                        <div class="col-md-3">
                            <label for="colorBien" class="form-label">Color</label>
                            <input type="text" id="colorBien" name="color" class="form-control" maxlength="60">
                        </div>
                        <div class="col-md-3">
                            <label for="serieMedidaBien" class="form-label">Serie / Medida</label>
                            <input type="text" id="serieMedidaBien" name="serieMedida" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-12">
                            <label for="descripcionBien" class="form-label">Descripción</label>
                            <textarea id="descripcionBien" name="descripcion" class="form-control" rows="3" maxlength="150" required></textarea>
                        </div>
                        <div class="col-md-12">
                            <label for="otrasEspecificacionesBien" class="form-label">Otras especificaciones</label>
                            <textarea id="otrasEspecificacionesBien" name="otrasEspecificaciones" class="form-control" rows="3" maxlength="250"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarBien">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
