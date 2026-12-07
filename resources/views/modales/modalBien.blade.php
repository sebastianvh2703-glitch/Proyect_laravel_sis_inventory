<div class="modal fade" id="agregarBien" tabindex="-1" aria-labelledby="agregarBienLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header border-0 pb-2">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
                    <div><h2 id="agregarBienLabel">Nuevo bien</h2><p id="subtituloBienModal">Complete la ubicación, identificación y características del bien.</p></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmBien">
                <input type="hidden" id="idBien" name="idBien">

                <div class="modal-body">
                    <div class="row g-3">
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-geo-alt" aria-hidden="true"></i>Ubicación y organización</legend>
                            <div class="row g-3">
                        <div class="col-md-3">
                            <label for="idSalaBien" class="form-label">Sala</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-door-open" aria-hidden="true"></i></span><select id="idSalaBien" name="idSala" class="form-select">
                                <option value="">Seleccione una sala</option>
                            </select></div>
                        </div>
                        <div class="col-12" id="bienSalaTraslado" hidden>
                            <div class="ayuda-breve ayuda-breve--accion" role="note">
                                <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                                <span><strong>La sala no se cambia desde aquí.</strong> Para mover este bien use <a id="enlaceTrasladarBien" href="#" class="fw-semibold">Trasladar</a>: así queda el historial, el responsable y los grupos de la sala de destino.</span>
                            </div>
                        </div>
                        <div class="col-12">
                            <div id="bienAmbitoRegistroInfo" class="bien-ambito-info" data-es-administrador="@json(\App\Helpers\Permisos::esAdmin())" role="note" aria-live="polite">
                                <i class="bi bi-info-circle" aria-hidden="true"></i>
                                <div class="min-w-0">
                                    <strong>Ámbito de registro permitido</strong>
                                    @if (\App\Helpers\Permisos::esAdmin())
                                        <p class="mb-0">Puedes registrar bienes en salas de los distintos ámbitos institucionales.</p>
                                    @else
                                        <p id="bienAmbitoRegistroMensaje" class="mb-1">Las salas disponibles corresponden a tus ámbitos autorizados.</p>
                                        <div id="bienAmbitoRegistroDetalle" class="bien-ambito-info__detalle" hidden></div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label for="buscarGruposBien" class="form-label">Grupos</label>
                            <div class="bien-grupos-selector">
                                <div class="input-group campo-icono">
                                    <span class="input-group-text"><i class="bi bi-collection" aria-hidden="true"></i></span>
                                    <input type="search" id="buscarGruposBien" class="form-control" placeholder="Buscar grupos de la sala" autocomplete="off" aria-controls="opcionesGruposBien" aria-expanded="false">
                                    <button type="button" id="alternarGruposBien" class="btn btn-outline-secondary" aria-label="Mostrar grupos disponibles" aria-expanded="false" aria-controls="opcionesGruposBien"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                                </div>
                                <div id="menuGruposBien" class="bien-grupos-selector__menu" hidden>
                                    <div id="opcionesGruposBien" class="bien-grupos-selector__opciones" role="group" aria-label="Grupos disponibles"></div>
                                </div>
                                <div id="gruposBienSeleccionados" class="bien-grupos-selector__seleccionados" aria-live="polite"></div>
                                <select id="idGruposBien" name="idGrupos[]" class="visually-hidden" multiple tabindex="-1" aria-hidden="true"></select>
                            </div>
                            <div id="estadoGruposBien" class="form-text" role="status" aria-live="polite">Seleccione una sala para consultar sus grupos.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="idTipoBien" class="form-label">Tipo <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i></span><select id="idTipoBien" name="idTipo" class="form-select" required>
                                <option value="">Seleccione un tipo</option>
                            </select></div>
                        </div>
                        <div class="col-md-3">
                            <label for="idEstadoBien" class="form-label">Estado físico <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-check-circle" aria-hidden="true"></i></span><select id="idEstadoBien" name="idEstado" class="form-select" required>
                                <option value="">Seleccione un estado</option>
                            </select></div>
                        </div>
                            </div>
                        </fieldset>
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-upc-scan" aria-hidden="true"></i>Identificación y características</legend>
                            <div class="row g-3">
                        <div class="col-md-3">
                            <label for="idMarcaBien" class="form-label">Marca</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-bookmark" aria-hidden="true"></i></span><select id="idMarcaBien" name="idMarca" class="form-select">
                                <option value="">Seleccione una marca</option>
                            </select></div>
                        </div>
                        <div class="col-md-3">
                            <label for="idModeloBien" class="form-label">Modelo</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-box" aria-hidden="true"></i></span><select id="idModeloBien" name="idModelo" class="form-select">
                                <option value="">Seleccione un modelo</option>
                            </select></div>
                        </div>
                        <div class="col-md-3">
                            <label for="cbiBien" class="form-label">CBI</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-upc-scan" aria-hidden="true"></i></span><input type="text" id="cbiBien" name="cbi" class="form-control" maxlength="20" placeholder="Ingrese el CBI"></div>
                            <div class="form-text">Si el bien no tiene CBI, deje este campo vacío. Se mostrará como S/N</div>
                        </div>
                        <div class="col-md-3">
                            <label for="codigoPatrimonialBien" class="form-label">Código patrimonial</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-upc" aria-hidden="true"></i></span><input type="text" id="codigoPatrimonialBien" name="codigoPatrimonial" class="form-control" maxlength="30" placeholder="Ingrese el código patrimonial"></div>
                            <div class="form-text">Deje vacío si no tiene código patrimonial; se mostrará como S/N.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="colorBien" class="form-label">Color</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-palette" aria-hidden="true"></i></span><input type="text" id="colorBien" name="color" class="form-control" maxlength="60" placeholder="Ingrese el color"></div>
                        </div>
                        <div class="col-md-3">
                            <label for="serieMedidaBien" class="form-label">Serie / Medida</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-rulers" aria-hidden="true"></i></span><input type="text" id="serieMedidaBien" name="serieMedida" class="form-control" maxlength="100" placeholder="Ingrese la serie o medida"></div>
                        </div>
                        <div class="col-md-12">
                            <label for="descripcionBien" class="form-label">Descripción <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span><textarea id="descripcionBien" name="descripcion" class="form-control" rows="3" maxlength="150" placeholder="Describa el bien" required></textarea></div>
                        </div>
                        <div class="col-md-12">
                            <label for="otrasEspecificacionesBien" class="form-label">Otras especificaciones</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-list-ul" aria-hidden="true"></i></span><textarea id="otrasEspecificacionesBien" name="otrasEspecificaciones" class="form-control" rows="3" maxlength="250" placeholder="Ingrese otras especificaciones (opcional)"></textarea></div>
                        </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-2">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle" aria-hidden="true"></i>Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarBien"><i class="bi bi-check2-circle" aria-hidden="true"></i><span data-submit-label>Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
