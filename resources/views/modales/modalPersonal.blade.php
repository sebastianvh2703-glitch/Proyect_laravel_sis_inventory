<div class="modal fade" id="agregarPersonal" tabindex="-1" aria-labelledby="agregarPersonalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i id="iconoModalPersonal" class="bi bi-person-plus" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="agregarPersonalLabel">Personal</h2>
                        <p id="subtituloPersonal">Identidad y contacto de la persona.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form id="frmPersonal">
                <input type="hidden" id="idPersonal" name="idPersonal">

                <div class="modal-body">
                    <div class="row g-3">
                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-person-vcard" aria-hidden="true"></i>Identidad</legend>
                            <div class="row g-3">
                                <div class="col-lg-3">
                                    <label for="tipoDocumentoPersonal" class="form-label">Tipo de documento</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-heading" aria-hidden="true"></i></span><select id="tipoDocumentoPersonal" name="idTipoDocumento" class="form-select">
                                        <option value="">Sin documento</option>
                                        @foreach ($tiposDocumento as $tipoDocumento)
                                            <option value="{{ $tipoDocumento->idTipoDocumento }}" data-codigo="{{ $tipoDocumento->codigo }}">{{ $tipoDocumento->nombre }}</option>
                                        @endforeach
                                    </select></div>
                                </div>
                                <div class="col-lg-5">
                                    <label for="numeroDocumentoPersonal" class="form-label">Número de documento</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-hash" aria-hidden="true"></i></span><input type="text" id="numeroDocumentoPersonal" name="numeroDocumento" class="form-control consulta-documento-control" maxlength="30" autocomplete="off" placeholder="Documento">
                                    @if ($consultaIdentidadDisponible)
                                        <button type="button" class="btn btn-outline-primary consulta-documento-boton" id="btnConsultarIdentidad" hidden aria-label="Consultar documento">
                                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden></span>
                                            <i class="bi bi-search" aria-hidden="true" data-consulta-icon></i>
                                            <span class="d-none d-sm-inline ms-1" data-consulta-label>Buscar</span>
                                        </button>
                                    @endif
                                    @if ($puedeSincronizarIdentidad)
                                        <button type="button" class="btn btn-outline-primary consulta-documento-boton" id="btnSincronizarIdentidad" hidden aria-label="Sincronizar identidad">
                                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden></span>
                                            <i class="bi bi-arrow-repeat" aria-hidden="true" data-consulta-icon></i>
                                            <span class="d-none d-sm-inline ms-1" data-consulta-label>Sincronizar</span>
                                        </button>
                                    @endif
                                    </div>
                                    <div id="ayudaFormatoDocumentoPersonal" class="form-text" aria-live="polite">Seleccione un tipo de documento para ver el formato admitido.</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="apellidoPersonal" class="form-label">Apellidos</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span><input type="text" id="apellidoPersonal" name="apellido" class="form-control" maxlength="60" placeholder="Ingrese los apellidos" required></div>
                                </div>
                                <div class="col-md-6">
                                    <label for="nombrePersonal" class="form-label">Nombres</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span><input type="text" id="nombrePersonal" name="nombre" class="form-control" maxlength="60" placeholder="Ingrese los nombres" required></div>
                                </div>
                                <div class="col-12 d-flex align-items-center gap-2 flex-wrap">
                                    <span id="badgeDatosConsultados" class="badge rounded-pill badge-suave-azul" hidden>Datos consultados</span>
                                    @if ($puedeCrearPersonal || $puedeEditarIdentidad)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnEditarIdentidad" hidden>Editar identidad</button>
                                    @endif
                                    <span id="estadoProteccionIdentidad" class="small texto-suave" role="status" aria-live="polite"></span>
                                </div>
                                <div class="col-12">
                                    <div id="avisoDocumentoManual" class="ayuda-breve" role="note" hidden></div>
                                    <p id="estadoConsumoConsulta" class="small texto-suave mb-0" role="status" aria-live="polite"></p>
                                </div>
                                <div class="col-12">
                                    <div id="duplicadoDocumentoPersonal" class="consulta-documento-alerta" role="status" aria-live="polite" hidden>
                                        <div><strong id="tituloDuplicadoDocumentoPersonal">Documento ya registrado</strong><p id="mensajeDuplicadoDocumentoPersonal" class="mb-0"></p></div>
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="abrirRegistroDuplicadoPersonal" hidden>
                                            <i class="bi bi-pencil-square" aria-hidden="true"></i><span class="ms-1">Abrir para sincronizar</span>
                                        </button>
                                    </div>
                                </div>
                                @if ($consultaIdentidadDisponible)
                                    <div class="col-12" id="consultaIdentidadPanel">
                                        @if ($esCoordinador && $programasConsultaIdentidad->count() > 1)
                                            <label for="programaConsultaIdentidad" class="form-label">Programa para el contexto de consulta</label>
                                            <select id="programaConsultaIdentidad" class="form-select mb-2">
                                                <option value="">Seleccione un programa autorizado</option>
                                                @foreach ($programasConsultaIdentidad as $programa)
                                                    <option value="{{ $programa->idProgramaEstudio }}">{{ $programa->nombre }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <p class="small texto-suave mb-1" id="estadoConsultaIdentidad" role="status" aria-live="polite"></p>
                                        <div class="ayuda-breve ayuda-breve--alerta" id="avisoSimulacionIdentidad" role="note" hidden>
                                            Simulación local: las sugerencias son ficticias y no verifican identidades.
                                        </div>
                                        <div class="consulta-documento-preview" id="sugerenciaIdentidad" hidden>
                                            <div class="consulta-documento-preview__header"><i class="bi bi-person-vcard" aria-hidden="true"></i><div><strong>Identidad consultada</strong><p class="mb-0">Revise la sugerencia antes de aplicarla al formulario.</p></div></div>
                                            <div class="consulta-documento-preview__datos">
                                                <div><span>Documento</span><strong id="documentoSugeridoIdentidad"></strong></div>
                                                <div><span>Nombres</span><strong id="textoSugerenciaIdentidad"></strong></div>
                                                <div><span>Apellidos</span><strong id="apellidosSugeridosIdentidad"></strong></div>
                                            </div>
                                            <span id="etiquetaSugerenciaIdentidad" class="visually-hidden"></span>
                                            <div class="consulta-documento-preview__acciones">
                                                <button type="button" class="btn btn-sm btn-primary" id="btnAplicarSugerenciaIdentidad">Aplicar sugerencia</button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDescartarSugerenciaIdentidad">Descartar</button>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </fieldset>

                        <fieldset class="col-12 seccion-formulario">
                            <legend><i class="bi bi-telephone" aria-hidden="true"></i>Contacto</legend>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="emailPersonal" class="form-label">Correo electrónico</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-envelope" aria-hidden="true"></i></span><input type="email" id="emailPersonal" name="email" class="form-control" maxlength="100" placeholder="Ingrese el correo electrónico"></div><div class="form-text">Se usa para enviar credenciales de acceso.</div>
                                </div>
                                <div class="col-md-4">
                                    <label for="telefonoPersonal" class="form-label">Teléfono</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-telephone" aria-hidden="true"></i></span><input type="text" id="telefonoPersonal" name="telefono" class="form-control" maxlength="20" placeholder="Ingrese el teléfono"></div>
                                </div>
                                <div class="col-md-4">
                                    <label for="direccionPersonal" class="form-label">Dirección</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><input type="text" id="direccionPersonal" name="direccion" class="form-control" maxlength="100" placeholder="Ingrese la dirección"></div>
                                </div>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardarPersonal"><i class="bi bi-save me-1" aria-hidden="true"></i><span id="textoGuardarPersonal">Guardar</span></button>
                </div>
            </form>
        </div>
    </div>
</div>
