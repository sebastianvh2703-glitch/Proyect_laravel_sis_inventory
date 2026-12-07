@extends('plantillas.app')

@section('titulo', 'Importar bienes')
@section('titulo_modulo', 'Importar bienes')
@section('seccion', 'Inventario')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i></span>
                <div>
                    <h4>Importación de bienes</h4>
                    <p>Revise las filas del archivo, corrija los datos y confirme sus destinos antes de iniciar la importación.</p>
                </div>
            </div>
            <div class="modulo-acciones"><a href="{{ route('bien.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Volver a Bienes</a></div>
        </header>

        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if ($resultado)
            <div class="alert {{ ($resultado['creados'] ?? 0) > 0 ? 'alert-success' : 'alert-warning' }}" role="status">
                <strong>{{ $resultado['mensaje'] ?? 'Resumen de importación' }}</strong>
                <div>Programa: <strong>{{ $resultado['programa'] }}</strong>.</div>
                <div class="row row-cols-2 row-cols-md-4 g-2 mt-1">
                    <div>Detectadas: {{ $resultado['detectadas'] ?? 0 }}</div><div>Creados: {{ $resultado['creados'] ?? 0 }}</div>
                    <div>Duplicados omitidos: {{ $resultado['duplicados'] ?? 0 }}</div><div>Excluidas: {{ $resultado['excluidos'] ?? 0 }}</div>
                    <div>Errores: {{ $resultado['errores'] ?? 0 }}</div><div>Observaciones pendientes: {{ $resultado['observaciones'] ?? 0 }}</div>
                    <div>No procesables/no reconocidas: {{ $resultado['noProcesables'] ?? 0 }}</div>
                    <div>Grupos creados: {{ $resultado['gruposCreados'] ?? 0 }}</div><div>Grupos reutilizados: {{ $resultado['gruposReutilizados'] ?? 0 }}</div>
                    <div>Bienes asignados a grupos: {{ $resultado['bienesAsignadosGrupo'] ?? 0 }}</div><div>Asociaciones nuevas: {{ $resultado['asociacionesNuevas'] ?? 0 }}</div>
                    <div>Bienes sin grupo: {{ $resultado['bienesSinGrupo'] ?? 0 }}</div>
                    <div>Grupos pendientes de revisión: {{ $resultado['gruposPendientesRevision'] ?? 0 }}</div>
                    @if (!empty($resultado['conciliacionFilas']))
                        <div>Filas reconocidas: {{ $resultado['conciliacionFilas']['reconocidas'] }}</div>
                        <div>Filas incluidas: {{ $resultado['conciliacionFilas']['incluidas'] }}</div>
                        <div>Apariciones consolidadas: {{ $resultado['conciliacionFilas']['consolidadas'] }}</div>
                        <div>Filas pendientes: {{ $resultado['conciliacionFilas']['pendientes'] }}</div>
                        <div>Filas rechazadas: {{ $resultado['conciliacionFilas']['rechazadas'] }}</div>
                        <div>Ya registradas: {{ $resultado['conciliacionFilas']['yaRegistradas'] }}</div>
                    @endif
                    @if (isset($resultado['bienesUnicosIdentificados']))
                        <div>Bienes únicos identificados: {{ $resultado['bienesUnicosIdentificados'] }}</div>
                    @endif
                </div>
                @if (!empty($resultado['detalle']))
                    <details class="mt-2"><summary>Consultar detalle de filas omitidas</summary>
                        <ul class="mb-0 mt-2">@foreach ($resultado['detalle'] as $item)<li><strong>{{ $item['origen'] }}</strong>: {{ $item['motivo'] }}</li>@endforeach</ul>
                    </details>
                @endif
                @if (!empty($resultado['trazabilidad']))
                    <details class="mt-2">
                        <summary>Ver destino de cada fila reconocida ({{ count($resultado['trazabilidad']) }})</summary>
                        <div class="table-responsive mt-2">
                            <table class="table table-sm mb-0">
                                <thead><tr><th>Origen</th><th>Destino</th><th>Bien</th><th>Motivo</th></tr></thead>
                                <tbody>
                                    @foreach ($resultado['trazabilidad'] as $filaResultado)
                                        <tr>
                                            <td>{{ $filaResultado['origen'] }}</td>
                                            <td>{{ str_replace('_', ' ', $filaResultado['estado']) }}</td>
                                            <td>{{ $filaResultado['idBien'] ?? '—' }}</td>
                                            <td>{{ $filaResultado['motivo'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <strong>No se pudo completar esta solicitud.</strong>
                <ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="border rounded p-3 mb-4" aria-labelledby="import-upload-title">
            <h2 class="h6" id="import-upload-title">1. Cargar archivo y elegir el programa sugerido</h2>
            <p class="small text-muted">El programa es una sugerencia inicial. Podrá cambiarlo por hoja o por fila. Ninguna hoja se importa hasta que la incluya expresamente.</p>
            <form method="POST" action="{{ route('importacion-bienes.previsualizar') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5">
                        <label for="idProgramaEstudioImportacion" class="form-label">Programa sugerido</label>
                        <select class="form-select" id="idProgramaEstudioImportacion" name="idProgramaEstudio" required>
                            <option value="">Seleccione un programa autorizado</option>
                            @foreach ($programas as $programa)
                                <option value="{{ $programa->idProgramaEstudio }}">{{ $programa->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-5">
                        <label for="archivoExcelBienes" class="form-label">Archivo Excel (.xlsx, máximo 20 MB)</label>
                        <input class="form-control" type="file" id="archivoExcelBienes" name="archivo" accept=".xlsx" required>
                    </div>
                    <div class="col-lg-2 d-grid">
                        <button class="btn btn-primary" type="submit"><span class="spinner-border spinner-border-sm d-none me-1" aria-hidden="true"></span><span class="texto-boton">Leer hojas</span></button>
                    </div>
                </div>
                <div class="small text-primary mt-2 d-none" id="estadoCargaExcel" role="status" aria-live="polite"></div>
            </form>
        </section>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const formulario = document.querySelector('form[action="{{ route('importacion-bienes.previsualizar') }}"]');
                if (!formulario) return;
                formulario.addEventListener('submit', function () {
                    const boton = formulario.querySelector('[type="submit"]');
                    if (!boton || boton.disabled) return;
                    boton.disabled = true;
                    boton.querySelector('.spinner-border')?.classList.remove('d-none');
                    const texto = boton.querySelector('.texto-boton');
                    if (texto) texto.textContent = 'Procesando archivo...';
                    const estado = document.getElementById('estadoCargaExcel');
                    if (estado) {
                        estado.textContent = 'Estamos leyendo el archivo y preparando la vista previa.';
                        estado.classList.remove('d-none');
                    }
                });
            });
        </script>

        @if ($preview)
            <section aria-labelledby="preview-title" id="revisionImportacion">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="h5 mb-1" id="preview-title">2. Revise y prepare los registros</h2>
                        <div class="small text-muted">Las hojas se detectan desde el archivo. Las filas inician excluidas hasta que usted las incluya.</div>
                    </div>
                    <form method="POST" action="{{ route('importacion-bienes.cancelar') }}">
                        @csrf
                        <button class="btn btn-outline-danger btn-sm" type="submit">Cancelar vista previa</button>
                    </form>
                </div>

                <div class="ayuda-breve ayuda-breve--contextual mb-3">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <div class="ayuda-breve__contenido">
                        <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Revise el programa y la sala de destino, los datos detectados y las observaciones antes de importar.</p>
                        <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por fila:</span> incluir o excluir con las casillas y <i class="bi bi-pencil" aria-hidden="true"></i> Revisar para corregir los datos; confirme la importación desde el botón final.</p>
                    </div>
                </div>

                <div class="row g-2 mb-3" aria-live="polite">
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Total de filas</small><div class="fs-5 fw-semibold" id="resumenTotal">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Listas para importar</small><div class="fs-5 fw-semibold text-success" id="resumenListas">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Bienes únicos listos</small><div class="fs-5 fw-semibold text-success" id="resumenBienesUnicos">0</div><small class="text-muted">Apariciones consolidadas: <span id="resumenAparicionesConsolidadas">0</span></small></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Con observaciones</small><div class="fs-5 fw-semibold text-warning" id="resumenObservaciones">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Errores</small><div class="fs-5 fw-semibold text-danger" id="resumenErrores">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Excluidas</small><div class="fs-5 fw-semibold" id="resumenExcluidas">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Revisión</small><div class="fs-5 fw-semibold" id="resumenProgreso">0%</div><div class="progress" role="progressbar" aria-label="Progreso de revisión"><div class="progress-bar" id="barraProgreso" style="width:0%"></div></div></div></div>
                </div>

                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                        <h3 class="h6 mb-0">Hojas del archivo y sugerencias de destino</h3>
                        <span class="small text-muted">El nombre de una hoja no determina su sala.</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Hoja de origen</th><th>Filas detectadas</th><th>Encabezado</th><th>Programa sugerido</th><th>Sala sugerida</th><th>Acción</th></tr></thead>
                            <tbody id="resumenHojas"></tbody>
                        </table>
                    </div>
                    <div class="alert alert-warning py-2 mt-2 mb-0 d-none" id="alertaFilasNoLeidas" role="alert"></div>
                </div>

                <div class="border rounded p-3 mb-3">
                    <h3 class="h6">Búsqueda e identificación</h3>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-lg-4"><label class="form-label" for="buscarFilaImportacion">Buscar descripción, CBI o código patrimonial</label><input class="form-control" id="buscarFilaImportacion" type="search" placeholder="Escriba para filtrar"></div>
                        <div class="col-12 col-sm-6 col-lg-4"><label class="form-label" for="filtroHoja">Hoja de origen</label><select class="form-select" id="filtroHoja"><option value="">Todas las hojas</option></select></div>
                        <div class="col-12 col-sm-6 col-lg-4"><label class="form-label" for="filtroRevision">Estado de revisión</label><select class="form-select" id="filtroRevision"><option value="">Todos</option><option value="ready">Listas</option><option value="resolution-review">Resolución agrupada pendiente</option><option value="observation">Con observaciones</option><option value="error">Con errores</option><option value="excluded">Excluidas</option><option value="typePending">Tipo pendiente</option><option value="statePending">Estado pendiente</option><option value="catalogPending">Marca/modelo pendiente</option><option value="duplicate">CBI repetido</option><option value="incomplete">Datos incompletos</option></select></div>
                    </div>
                    <h3 class="h6 mt-3">Ubicación y asignación</h3>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroPrograma">Programa</label><select class="form-select" id="filtroPrograma"><option value="">Todos</option></select></div>
                        <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="filtroSala">Sala</label><select class="form-select" id="filtroSala"><option value="">Todas</option></select></div>
                        <div class="col-12 col-sm-6 col-lg-2"><label class="form-label" for="filtroMarca">Marca</label><select class="form-select" id="filtroMarca"><option value="">Todas</option></select></div>
                        <div class="col-12 col-sm-6 col-lg-2"><label class="form-label" for="filtroModelo">Modelo</label><select class="form-select" id="filtroModelo"><option value="">Todos</option></select></div>
                        <div class="col-12 col-sm-6 col-lg-2"><label class="form-label" for="filtroEstadoExcel">Estado Excel</label><select class="form-select" id="filtroEstadoExcel"><option value="">Todos</option></select></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3"><span class="small text-muted" id="contadorFilas"></span><button class="btn btn-outline-secondary btn-sm" id="limpiarFiltros" type="button" hidden><i class="bi bi-funnel me-1" aria-hidden="true"></i>Limpiar filtros</button></div>
                </div>
                <div class="d-flex gap-2 flex-wrap mb-2">
                    <button class="btn btn-outline-primary btn-sm" id="incluirListas" type="button">Incluir solo filas listas del filtro</button>
                    <button class="btn btn-outline-secondary btn-sm" id="excluirErrores" type="button">Excluir errores del filtro</button>
                    <button class="btn btn-outline-secondary btn-sm" id="excluirObservaciones" type="button">Excluir observaciones del filtro</button>
                    <button class="btn btn-outline-primary btn-sm d-none" id="abrirResolucionConjuntos" type="button">Resolver bienes repetidos <span class="badge text-bg-primary" id="cantidadResoluciones">0</span></button>
                </div>

                <div class="border rounded p-2 mb-2 d-none" id="barraMasiva" aria-live="polite">
                    <div class="d-flex flex-wrap align-items-end gap-2">
                        <strong class="me-2" id="cantidadSeleccionada">0 filas seleccionadas</strong>
                        <label class="small">Aplicar a
                            <select class="form-select form-select-sm" id="destinoMasivo">
                                <option value="selected">Filas seleccionadas</option>
                                <option value="visible">Filas visibles en esta página</option>
                                <option value="filtered">Todos los resultados del filtro</option>
                            </select>
                        </label>
                        <label class="small">Campo
                            <select class="form-select form-select-sm" id="campoMasivo">
                                <option value="">Seleccione un campo</option><option value="programa">Programa</option><option value="sala">Sala</option>
                                <option value="tipo">Tipo</option><option value="estado">Estado</option><option value="marca">Marca</option>
                                <option value="modelo">Modelo</option><option value="grupo">Grupo</option>
                            </select>
                        </label>
                        <label class="small flex-grow-1" id="envolturaValorMasivo">Valor
                            <select class="form-select form-select-sm" id="valorMasivo" disabled><option value="">Seleccione un campo primero</option></select>
                        </label>
                        <button class="btn btn-primary btn-sm" id="aplicarMasivo" type="button" disabled>Aplicar</button>
                        <button class="btn btn-outline-danger btn-sm" id="excluirMasivo" type="button">Excluir</button>
                        <button class="btn btn-outline-secondary btn-sm" id="excluirSeleccionadas" type="button">Excluir seleccionadas</button>
                        <button class="btn btn-outline-secondary btn-sm" id="deshacerMasivo" type="button" disabled>Deshacer última acción</button>
                        <button class="btn btn-link btn-sm" id="limpiarSeleccion" type="button">Quitar selección</button>
                    </div>
                    <div class="small text-muted mt-1" id="mensajeMasivo" aria-live="polite"></div>
                </div>

                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-outline-secondary btn-sm" id="seleccionarFiltradas" type="button">Seleccionar todos los resultados (<span id="cantidadFiltrada">0</span>)</button>
                        <button class="btn btn-outline-secondary btn-sm" id="seleccionarVisibles" type="button">Seleccionar filas visibles</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarTodo" type="button">Exportar vista previa</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarSeleccion" type="button">Exportar seleccionadas</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarPendientes" type="button">Exportar pendientes</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarErrores" type="button">Exportar errores</button>
                    </div>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-sm table-striped align-middle mb-0" id="tablaVistaPreviaImportacion">
                        <thead class="table-light"><tr>
                            <th><input class="form-check-input" type="checkbox" id="seleccionarPagina" aria-label="Seleccionar filas visibles en esta página"></th>
                            <th>Importar</th><th>Origen</th><th>Programa</th><th>Sala</th><th>Grupo</th><th>CBI</th><th>Código patrimonial</th><th>Descripción</th><th>Tipo</th><th>Estado Excel / asignado</th><th>Marca / modelo</th><th>Revisión</th><th>Acción</th>
                        </tr></thead>
                        <tbody id="filasVistaPreviaImportacion"></tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <button class="btn btn-outline-secondary btn-sm" id="paginaAnterior" type="button">Anterior</button>
                    <span class="small" id="paginaActual"></span>
                    <button class="btn btn-outline-secondary btn-sm" id="paginaSiguiente" type="button">Siguiente</button>
                </div>

                <form method="POST" action="{{ route('importacion-bienes.importar') }}" id="frmImportarBienes" class="mt-3">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <input type="hidden" name="filas_json" id="filasImportacionJson">
                    <input type="hidden" name="resoluciones_json" id="resolucionesImportacionJson">
                    <button class="btn btn-success" type="submit" id="confirmarImportacion"><span class="spinner-border spinner-border-sm d-none me-1" aria-hidden="true"></span><span class="texto-boton">Importar filas listas</span></button>
                    <small class="text-muted ms-2">La importación valida nuevamente cada relación y se confirma en una sola transacción.</small>
                    <div class="small text-primary mt-2 d-none" id="estadoCargaImportacion" role="status" aria-live="polite"></div>
                </form>
                <div class="small text-primary mt-2 d-none" id="estadoCargaExportacion" role="status" aria-live="polite"></div>

                <form method="POST" action="{{ route('importacion-bienes.exportar') }}" id="frmExportarBienes" class="d-none">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <input type="hidden" name="filas_json" id="filasExportacionJson">
                    <input type="hidden" name="resoluciones_json" id="resolucionesExportacionJson">
                    <input type="hidden" name="exportar" id="tipoExportacion">
                </form>
            </section>

            @push('scripts')
                <script>
                    window.importacionBienes = {
                        filas: @json($preview['filas']),
                        hojas: @json($preview['resumenHojas']),
                        totalNumeradas: @json($preview['totalNumeradas']),
                        programas: @json($programas),
                        programaSugerido: @json($preview['idProgramaEstudio']),
                        salas: @json($salas), tipos: @json($tipos), estados: @json($estados),
                        marcas: @json($marcas), modelos: @json($modelos), grupos: @json($grupos), gruposParaRevision: @json($gruposParaRevision),
                        puedeCrearCatalogos: @json($puedeCrearCatalogos),
                        urlCrearCatalogo: @json($urlCrearCatalogo),
                        token: @json($preview['token'])
                    };
                </script>
                <script src="{{ asset('js/modulos/importacionBienesOperaciones.js') }}"></script>
                <script src="{{ asset('js/modulos/importacionBienes.js') }}"></script>
            @endpush
        @endif
    </div>

    @if ($preview)
        <div class="modal fade" id="editarFilaImportacion" tabindex="-1" aria-labelledby="editarFilaTitulo" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content modal-panel modal-panel--gestion">
                <div class="modal-header"><div class="modulo-titulo"><span class="modulo-icono"><i class="bi bi-pencil-square" aria-hidden="true"></i></span><div><h2 class="modal-title" id="editarFilaTitulo">Revisar fila</h2><p>Corrija los datos detectados antes de confirmar la importación.</p></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <div class="alert alert-warning d-none" id="alertaEdicionFila" role="status" aria-live="polite"></div>
                    <div class="row g-3" id="camposEdicionFila"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="guardarEdicionFila">Guardar cambios de esta fila</button></div>
            </div></div>
        </div>
        <div class="modal fade" id="resolucionConjuntosImportacion" tabindex="-1" aria-labelledby="tituloResolucionConjuntos" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content modal-panel modal-panel--gestion">
                <div class="modal-header"><div class="modulo-titulo"><span class="modulo-icono"><i class="bi bi-intersect" aria-hidden="true"></i></span><div><h2 class="modal-title" id="tituloResolucionConjuntos">Resolver bienes repetidos</h2><p>Revise cada conjunto y defina sus relaciones antes de continuar.</p></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <p class="text-muted">Cada conjunto representa un bien físico. Elija una sola sala y marque los grupos que deben conservarse. Puede dejarlo sin grupo.</p>
                    <div class="row row-cols-2 row-cols-md-4 g-2 mb-3" id="resumenConjuntosResolucion"></div>
                    <div class="vstack gap-3" id="listaConjuntosResolucion"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button><button type="button" class="btn btn-primary" id="guardarResolucionesConjuntos">Guardar resoluciones</button></div>
            </div></div>
        </div>
    @endif
@endsection
