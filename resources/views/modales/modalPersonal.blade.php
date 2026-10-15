<div class="modal fade" id="agregarPersonal" tabindex="-1" aria-labelledby="agregarPersonalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header border-0 pb-2">
                <div>
                    <p class="modal-kicker">Catálogo</p>
                    <h5 class="modal-title" id="agregarPersonalLabel">Personal</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmPersonal">
                <input type="hidden" id="idPersonal" name="idPersonal">

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="apellidoPersonal" class="form-label">Apellido</label>
                            <input type="text" id="apellidoPersonal" name="apellido" class="form-control" maxlength="60" required>
                        </div>
                        <div class="col-md-6">
                            <label for="nombrePersonal" class="form-label">Nombre</label>
                            <input type="text" id="nombrePersonal" name="nombre" class="form-control" maxlength="60" required>
                        </div>
                        <div class="col-md-4">
                            <label for="dniPersonal" class="form-label">DNI</label>
                            <input type="text" id="dniPersonal" name="dni" class="form-control" maxlength="8" required>
                        </div>
                        <div class="col-md-4">
                            <label for="telefonoPersonal" class="form-label">Teléfono</label>
                            <input type="text" id="telefonoPersonal" name="telefono" class="form-control" maxlength="20">
                        </div>
                        <div class="col-md-4">
                            <label for="emailPersonal" class="form-label">Email</label>
                            <input type="email" id="emailPersonal" name="email" class="form-control" maxlength="100">
                        </div>
                        <div class="col-md-12">
                            <label for="direccionPersonal" class="form-label">Dirección</label>
                            <input type="text" id="direccionPersonal" name="direccion" class="form-control" maxlength="100">
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarPersonal">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
