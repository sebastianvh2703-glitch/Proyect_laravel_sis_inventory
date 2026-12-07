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
                                <div class="col-md-4">
                                    <label for="tipoDocumentoPersonal" class="form-label">Tipo de documento</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-card-heading" aria-hidden="true"></i></span><select id="tipoDocumentoPersonal" name="idTipoDocumento" class="form-select">
                                        <option value="">Sin documento</option>
                                        @foreach ($tiposDocumento as $tipoDocumento)
                                            <option value="{{ $tipoDocumento->idTipoDocumento }}" data-codigo="{{ $tipoDocumento->codigo }}">{{ $tipoDocumento->nombre }}</option>
                                        @endforeach
                                    </select></div>
                                </div>
                                <div class="col-md-4">
                                    <label for="numeroDocumentoPersonal" class="form-label">Número de documento</label>
                                    <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-hash" aria-hidden="true"></i></span><input type="text" id="numeroDocumentoPersonal" name="numeroDocumento" class="form-control" maxlength="30" autocomplete="off" placeholder="Ingrese el número de documento"></div><div class="form-text">DNI: 8 dígitos.</div>
                                </div>
                                <div class="col-md-4 d-flex align-items-end gap-2 flex-wrap">
                                    @if ($consultaIdentidadDisponible)
                                        <button type="button" class="btn btn-outline-primary" id="btnConsultarIdentidad" hidden>
                                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden></span>
                                            Consultar sugerencia
                                        </button>
                                    @endif
                                    @if ($puedeSincronizarIdentidad)
                                        <button type="button" class="btn btn-outline-primary" id="btnSincronizarIdentidad" hidden>
                                            <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden></span>
                                            Sincronizar API
                                        </button>
                                    @endif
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
                                        <div class="ayuda-breve" id="sugerenciaIdentidad" hidden>
                                            <p class="mb-2"><span id="etiquetaSugerenciaIdentidad"></span><strong id="textoSugerenciaIdentidad"></strong></p>
                                            <button type="button" class="btn btn-sm btn-primary" id="btnAplicarSugerenciaIdentidad">Aplicar nombres</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDescartarSugerenciaIdentidad">Descartar</button>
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
