<div class="modal fade" id="agregarInstitucion" tabindex="-1" aria-labelledby="agregarInstitucionLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarInstitucionLabel">Institución</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmInstitucion">
                <input type="hidden" id="idInstitucion" name="idInstitucion">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="rucInstitucion" class="form-label">RUC</label>
                            <input type="text" id="rucInstitucion" name="ruc" class="form-control" maxlength="11" required>
                        </div>
                        <div class="col-md-8">
                            <label for="nombreInstitucion" class="form-label">Nombre</label>
                            <input type="text" id="nombreInstitucion" name="nombre" class="form-control" maxlength="150" required>
                        </div>
                        <div class="col-md-3">
                            <label for="fundadoEnInstitucion" class="form-label">Año fundación</label>
                            <input type="number" id="fundadoEnInstitucion" name="fundadoEn" class="form-control" min="1900" max="2100">
                        </div>
                        <div class="col-md-9">
                            <label for="directorInstitucion" class="form-label">Director</label>
                            <input type="text" id="directorInstitucion" name="director" class="form-control" maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label for="telefonoInstitucion" class="form-label">Teléfono</label>
                            <input type="text" id="telefonoInstitucion" name="telefono" class="form-control" maxlength="20">
                        </div>
                        <div class="col-md-6">
                            <label for="emailInstitucion" class="form-label">Email</label>
                            <input type="email" id="emailInstitucion" name="email" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-12">
                            <label for="direccionInstitucion" class="form-label">Dirección</label>
                            <input type="text" id="direccionInstitucion" name="direccion" class="form-control" maxlength="150">
                        </div>
                        <div class="col-md-12">
                            <label for="sitioWebInstitucion" class="form-label">Sitio web</label>
                            <input type="url" id="sitioWebInstitucion" name="sitioWeb" class="form-control" maxlength="150">
                        </div>
                        <div class="col-md-12">
                            <label for="misionInstitucion" class="form-label">Misión</label>
                            <textarea id="misionInstitucion" name="mision" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-12">
                            <label for="visionInstitucion" class="form-label">Visión</label>
                            <textarea id="visionInstitucion" name="vision" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarInstitucion">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
