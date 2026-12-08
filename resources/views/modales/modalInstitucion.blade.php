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
                            <div id="ayudaRucInstitucion" class="ayuda-breve mb-3" role="note">
                                <i class="bi bi-stars" aria-hidden="true"></i>
                                <span id="textoAyudaRucInstitucion">La búsqueda por RUC estará disponible próximamente y completará los datos por usted. Mientras tanto, ingréselos manualmente.</span>
                                <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="btnSincronizarRucInstitucion" hidden disabled title="Próximamente: actualizar los datos desde el RUC"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Sincronizar</button>
                            </div>
                            <div class="row g-3">
                        <div class="col-md-5">
                            <label for="rucInstitucion" class="form-label">RUC</label>
                            <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span><input type="text" id="rucInstitucion" name="ruc" class="form-control consulta-documento-control" maxlength="11" inputmode="numeric" pattern="[0-9]{11}" placeholder="11 dígitos" required aria-describedby="ayudaRucInstitucion">
                                <button type="button" class="btn btn-outline-primary consulta-documento-boton" id="btnBuscarRucInstitucion" disabled><i class="bi bi-search" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">Buscar</span></button>
                            </div>
                            <p id="estadoConsultaRuc" class="small texto-suave mt-2 mb-0" role="status" aria-live="polite"></p>
                        </div>
                        <div class="col-md-7">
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
                            <div id="duplicadoRucInstitucion" class="consulta-documento-alerta mt-3" role="status" aria-live="polite" hidden>
                                <div><strong>Institución ya registrada</strong><p id="mensajeDuplicadoRucInstitucion" class="mb-0"></p></div>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="abrirInstitucionDuplicada" hidden>
                                    <i class="bi bi-pencil-square" aria-hidden="true"></i><span class="ms-1">Abrir para sincronizar</span>
                                </button>
                            </div>
                            <div id="vistaPreviaRuc" class="ruc-preview mt-3" hidden>
                                <div class="ruc-preview__header">
                                    <i class="bi bi-file-earmark-check" aria-hidden="true"></i>
                                    <div>
                                        <h3>Resultado de la consulta</h3>
                                        <p>Revise la información disponible antes de aplicarla al formulario.</p>
                                    </div>
                                </div>
                                <div class="ruc-preview__sections">
                                    <section class="ruc-preview__section" aria-labelledby="rucIdentificacionTitulo">
                                        <h4 id="rucIdentificacionTitulo">Identificación tributaria</h4>
                                        <div class="ruc-preview__items">
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>RUC</span><strong id="datoRucConsultado"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Razón social</span><strong id="datoRazonSocialRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Tipo de contribuyente</span><strong id="datoTipoRuc"></strong></div>
                                        </div>
                                    </section>
                                    <section class="ruc-preview__section" aria-labelledby="rucSituacionTitulo">
                                        <h4 id="rucSituacionTitulo">Situación tributaria</h4>
                                        <div class="ruc-preview__items">
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Estado SUNAT</span><strong id="datoEstadoRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Condición</span><strong id="datoCondicionRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Agente de retención</span><strong id="datoAgenteRetencionRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Buen contribuyente</span><strong id="datoBuenContribuyenteRuc"></strong></div>
                                        </div>
                                    </section>
                                    <section class="ruc-preview__section" aria-labelledby="rucUbicacionTitulo">
                                        <h4 id="rucUbicacionTitulo">Ubicación y domicilio fiscal</h4>
                                        <div class="ruc-preview__items">
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Dirección</span><strong id="datoDireccionRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Distrito, provincia y departamento</span><strong id="datoUbicacionRuc"></strong></div>
                                        </div>
                                        <details id="detalleDireccionDesglosadaRuc" class="ruc-preview__details" hidden>
                                            <summary>Ver componentes adicionales del domicilio</summary>
                                            <div class="ruc-preview__items ruc-preview__items--details">
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Ubigeo</span><strong id="datoUbigeoRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Tipo de vía</span><strong id="datoViaTipoRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Nombre de vía</span><strong id="datoViaNombreRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Código de zona</span><strong id="datoZonaCodigoRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Zona</span><strong id="datoZonaTipoRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Número</span><strong id="datoNumeroRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Interior</span><strong id="datoInteriorRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Lote</span><strong id="datoLoteRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Departamento / piso</span><strong id="datoDptoRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Manzana</span><strong id="datoManzanaRuc"></strong></div>
                                                <div class="ruc-preview__item" data-ruc-field hidden><span>Kilómetro</span><strong id="datoKilometroRuc"></strong></div>
                                            </div>
                                        </details>
                                    </section>
                                    <section class="ruc-preview__section" aria-labelledby="rucInformacionAdicionalTitulo">
                                        <h4 id="rucInformacionAdicionalTitulo">Información adicional</h4>
                                        <div class="ruc-preview__items">
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Actividad económica</span><strong id="datoActividadEconomicaRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Número de trabajadores</span><strong id="datoNumeroTrabajadoresRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Tipo de facturación</span><strong id="datoTipoFacturacionRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Tipo de contabilidad</span><strong id="datoTipoContabilidadRuc"></strong></div>
                                            <div class="ruc-preview__item" data-ruc-field hidden><span>Comercio exterior</span><strong id="datoComercioExteriorRuc"></strong></div>
                                        </div>
                                        <details id="detalleLocalesAnexosRuc" class="ruc-preview__details" hidden>
                                            <summary id="resumenLocalesAnexosRuc">Locales anexos</summary>
                                            <pre id="datosLocalesAnexosRuc" class="ruc-preview__json mb-0 mt-2"></pre>
                                        </details>
                                    </section>
                                </div>
                                <div class="ruc-preview__footer">
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnAplicarDatosRuc" hidden>
                                        <i class="bi bi-arrow-down-circle me-1" aria-hidden="true"></i>Aplicar nombre y dirección
                                    </button>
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
