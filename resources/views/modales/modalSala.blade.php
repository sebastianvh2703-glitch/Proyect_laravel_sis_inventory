<div class="modal fade" id="agregarSala" tabindex="-1" aria-labelledby="agregarSalaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarSalaLabel">Sala</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmSala">
                <input type="hidden" id="idSala" name="idSala">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="idProgramaEstudioSala" class="form-label">Programa</label>
                            <select id="idProgramaEstudioSala" name="idProgramaEstudio" class="form-select">
                                <option value="">Seleccione un programa</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="nombreSala" class="form-label">Nombre</label>
                            <input type="text" id="nombreSala" name="nombre" class="form-control" maxlength="60" placeholder="Ej. Lab 102, Sala A" required>
                        </div>
                        <div class="col-md-12">
                            <label for="ubicacionSala" class="form-label">Ubicación</label>
                            <input type="text" id="ubicacionSala" name="ubicacion" class="form-control" maxlength="150" placeholder="Opcional">
                        </div>
                        <div class="col-md-12">
                            <label for="observacionSala" class="form-label">Observación</label>
                            <textarea id="observacionSala" name="observacion" class="form-control" rows="3" maxlength="200" placeholder="Opcional"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarSala">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="detalleSala" tabindex="-1" aria-labelledby="detalleSalaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Consulta</p>
                    <h5 class="modal-title" id="detalleSalaLabel">Detalles de la sala</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Programa</dt>
                    <dd class="col-sm-8" id="detalleSalaPrograma">S/M</dd>
                    <dt class="col-sm-4">Nombre</dt>
                    <dd class="col-sm-8" id="detalleSalaNombre">S/M</dd>
                    <dt class="col-sm-4">Ubicación</dt>
                    <dd class="col-sm-8" id="detalleSalaUbicacion">S/M</dd>
                    <dt class="col-sm-4">Observación</dt>
                    <dd class="col-sm-8" id="detalleSalaObservacion">S/M</dd>
                    <dt class="col-sm-4">Estado</dt>
                    <dd class="col-sm-8" id="detalleSalaEstado">S/M</dd>
                </dl>
            </div>
            <div class="modal-footer border-0 pt-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
