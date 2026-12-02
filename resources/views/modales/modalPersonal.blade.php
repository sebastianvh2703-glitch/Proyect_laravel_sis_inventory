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
                        <fieldset class="col-12 border rounded p-3">
                            <legend class="float-none w-auto px-2 fs-6 fw-semibold mb-0">Identidad</legend>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="tipoDocumentoPersonal" class="form-label">Tipo de documento</label>
                                    <select id="tipoDocumentoPersonal" name="idTipoDocumento" class="form-select">
                                        <option value="">Sin documento</option>
                                        @foreach ($tiposDocumento as $tipoDocumento)
                                            <option value="{{ $tipoDocumento->idTipoDocumento }}" data-codigo="{{ $tipoDocumento->codigo }}">{{ $tipoDocumento->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="numeroDocumentoPersonal" class="form-label">Número de documento</label>
                                    <input type="text" id="numeroDocumentoPersonal" name="numeroDocumento" class="form-control" maxlength="30" autocomplete="off">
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
                                    <input type="text" id="apellidoPersonal" name="apellido" class="form-control" maxlength="60" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="nombrePersonal" class="form-label">Nombres</label>
                                    <input type="text" id="nombrePersonal" name="nombre" class="form-control" maxlength="60" required>
                                </div>
                                <div class="col-12 d-flex align-items-center gap-2 flex-wrap">
                                    <span id="badgeDatosConsultados" class="badge text-bg-info" hidden>Datos consultados</span>
                                    @if ($puedeCrearPersonal || $puedeEditarIdentidad)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnEditarIdentidad" hidden>Editar identidad</button>
                                    @endif
                                    <span id="estadoProteccionIdentidad" class="small text-muted" role="status" aria-live="polite"></span>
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
                                        <p class="small text-muted mb-1" id="estadoConsultaIdentidad" role="status" aria-live="polite"></p>
                                        <div class="alert alert-warning py-2" id="avisoSimulacionIdentidad" role="note" hidden>
                                            Simulación local: las sugerencias son ficticias y no verifican identidades.
                                        </div>
                                        <div class="border rounded p-2" id="sugerenciaIdentidad" hidden>
                                            <p class="mb-2"><span id="etiquetaSugerenciaIdentidad"></span><strong id="textoSugerenciaIdentidad"></strong></p>
                                            <button type="button" class="btn btn-sm btn-primary" id="btnAplicarSugerenciaIdentidad">Aplicar nombres</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDescartarSugerenciaIdentidad">Descartar</button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </fieldset>

                        <fieldset class="col-12 border rounded p-3">
                            <legend class="float-none w-auto px-2 fs-6 fw-semibold mb-0">Contacto</legend>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="emailPersonal" class="form-label">Correo electrónico</label>
                                    <input type="email" id="emailPersonal" name="email" class="form-control" maxlength="100">
                                </div>
                                <div class="col-md-4">
                                    <label for="telefonoPersonal" class="form-label">Teléfono</label>
                                    <input type="text" id="telefonoPersonal" name="telefono" class="form-control" maxlength="20">
                                </div>
                                <div class="col-md-4">
                                    <label for="direccionPersonal" class="form-label">Dirección</label>
                                    <input type="text" id="direccionPersonal" name="direccion" class="form-control" maxlength="100">
                                </div>
                            </div>
                        </fieldset>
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
