<div class="modal fade" id="agregarInstitucion" tabindex="-1" aria-labelledby="agregarInstitucionLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-bank" aria-hidden="true"></i></span>
                    <div><h2 id="agregarInstitucionLabel">Nueva institución</h2><p id="subtituloInstitucionModal">Registre la identificación y los datos de contacto institucionales.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmInstitucion">
                <input type="hidden" id="idInstitucion" name="idInstitucion">

                <div class="modal-body">
                    <div class="row g-3">
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-bank" aria-hidden="true"></i>Identificación institucional</legend>
                            <div class="row g-3">
                        <div class="col-md-4">
                            <label for="rucInstitucion" class="form-label">RUC</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span><input type="text" id="rucInstitucion" name="ruc" class="form-control" maxlength="11" placeholder="Ingrese el RUC institucional" required></div>
                        </div>
                        <div class="col-md-8">
                            <label for="nombreInstitucion" class="form-label">Nombre</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-bank" aria-hidden="true"></i></span><input type="text" id="nombreInstitucion" name="nombre" class="form-control" maxlength="150" placeholder="Ingrese el nombre oficial" required></div>
                        </div>
                        <div class="col-md-3">
                            <label for="fundadoEnInstitucion" class="form-label">Año fundación</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><input type="number" id="fundadoEnInstitucion" name="fundadoEn" class="form-control" min="1900" max="2100" placeholder="Ej. 1995"></div>
                        </div>
                        <div class="col-md-9">
                            <label for="directorInstitucion" class="form-label">Director</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person-badge" aria-hidden="true"></i></span><input type="text" id="directorInstitucion" name="director" class="form-control" maxlength="150" placeholder="Ingrese el nombre del director"></div>
                        </div>
                            </div>
                        </fieldset>
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-telephone" aria-hidden="true"></i>Contacto institucional</legend>
                            <div class="row g-3">
                        <div class="col-md-6">
                            <label for="telefonoInstitucion" class="form-label">Teléfono</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-telephone" aria-hidden="true"></i></span><input type="text" id="telefonoInstitucion" name="telefono" class="form-control" maxlength="20" placeholder="Ingrese el teléfono institucional"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="emailInstitucion" class="form-label">Email</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-envelope" aria-hidden="true"></i></span><input type="email" id="emailInstitucion" name="email" class="form-control" maxlength="100" placeholder="Ingrese el correo institucional"></div>
                        </div>
                        <div class="col-md-12">
                            <label for="direccionInstitucion" class="form-label">Dirección</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><input type="text" id="direccionInstitucion" name="direccion" class="form-control" maxlength="150" placeholder="Ingrese la dirección institucional"></div>
                        </div>
                        <div class="col-md-12">
                            <label for="sitioWebInstitucion" class="form-label">Sitio web</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-globe2" aria-hidden="true"></i></span><input type="url" id="sitioWebInstitucion" name="sitioWeb" class="form-control" maxlength="150" placeholder="Ingrese la URL institucional"></div>
                        </div>
                            </div>
                        </fieldset>
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-bullseye" aria-hidden="true"></i>Identidad institucional</legend>
                            <div class="row g-3">
                        <div class="col-md-12">
                            <label for="misionInstitucion" class="form-label">Misión</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-bullseye" aria-hidden="true"></i></span><textarea id="misionInstitucion" name="mision" class="form-control" rows="3" placeholder="Describa la misión institucional (opcional)"></textarea></div>
                        </div>
                        <div class="col-md-12">
                            <label for="visionInstitucion" class="form-label">Visión</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-eye" aria-hidden="true"></i></span><textarea id="visionInstitucion" name="vision" class="form-control" rows="3" placeholder="Describa la visión institucional (opcional)"></textarea></div>
                        </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarInstitucion"><i class="bi bi-check2-circle" aria-hidden="true"></i><span data-submit-label>Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
