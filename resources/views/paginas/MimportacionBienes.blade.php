@extends('plantillas.app')

@section('titulo', 'Importar bienes')
@section('titulo_modulo', 'Importar bienes')
@section('seccion', 'Inventario')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
            <div>
                <h1 class="h4 mb-1">Importación revisada de bienes</h1>
                <p class="text-muted mb-0">Cargue un Excel, revise sus hojas y asigne las relaciones antes de importar.</p>
            </div>
            <a href="{{ route('bien.index') }}" class="btn btn-outline-secondary">Volver a Bienes</a>
        </div>

        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if ($resultado)
            <div class="alert alert-success" role="status">
                Importación completada para <strong>{{ $resultado['programa'] }}</strong>:
                {{ $resultado['creados'] }} creados, {{ $resultado['omitidos'] }} excluidos y {{ $resultado['errores'] }} errores.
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
                        <button class="btn btn-primary" type="submit">Leer hojas</button>
                    </div>
                </div>
            </form>
        </section>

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

                <div class="row g-2 mb-3" aria-live="polite">
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Total de filas</small><div class="fs-5 fw-semibold" id="resumenTotal">0</div></div></div>
                    <div class="col-6 col-md-4 col-xl-2"><div class="border rounded p-2 h-100"><small class="text-muted">Listas para importar</small><div class="fs-5 fw-semibold text-success" id="resumenListas">0</div></div></div>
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

                <div class="d-flex gap-2 flex-wrap mb-2">
                    <label class="visually-hidden" for="buscarFilaImportacion">Buscar filas</label>
                    <input class="form-control" style="max-width:340px" id="buscarFilaImportacion" type="search" placeholder="Buscar descripción, CBI o código patrimonial">
                    <label class="visually-hidden" for="filtroHoja">Filtrar por hoja</label>
                    <select class="form-select" style="max-width:220px" id="filtroHoja"><option value="">Todas las hojas</option></select>
                    <label class="visually-hidden" for="filtroPrograma">Filtrar por programa</label>
                    <select class="form-select" style="max-width:220px" id="filtroPrograma"><option value="">Todos los programas</option></select>
                    <label class="visually-hidden" for="filtroSala">Filtrar por sala</label>
                    <select class="form-select" style="max-width:220px" id="filtroSala"><option value="">Todas las salas</option></select>
                    <label class="visually-hidden" for="filtroMarca">Filtrar por marca</label>
                    <select class="form-select" style="max-width:220px" id="filtroMarca"><option value="">Todas las marcas</option></select>
                    <label class="visually-hidden" for="filtroModelo">Filtrar por modelo</label>
                    <select class="form-select" style="max-width:220px" id="filtroModelo"><option value="">Todos los modelos</option></select>
                    <label class="visually-hidden" for="filtroEstadoExcel">Filtrar por código de estado original</label>
                    <select class="form-select" style="max-width:220px" id="filtroEstadoExcel"><option value="">Todos los estados originales</option></select>
                    <label class="visually-hidden" for="filtroRevision">Filtrar revisión</label>
                    <select class="form-select" style="max-width:240px" id="filtroRevision">
                        <option value="">Todos los estados de revisión</option>
                        <option value="ready">Listas</option><option value="observation">Con observaciones</option>
                        <option value="error">Con errores</option><option value="excluded">Excluidas</option>
                        <option value="typePending">Tipo pendiente</option><option value="statePending">Estado pendiente</option>
                        <option value="catalogPending">Marca/modelo pendiente</option><option value="duplicate">CBI repetido</option>
                        <option value="incomplete">Datos incompletos</option>
                    </select>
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
                        <button class="btn btn-outline-secondary btn-sm" id="deshacerMasivo" type="button" disabled>Deshacer última acción</button>
                        <button class="btn btn-link btn-sm" id="limpiarSeleccion" type="button">Quitar selección</button>
                    </div>
                    <div class="small text-muted mt-1" id="mensajeMasivo" aria-live="polite"></div>
                </div>

                <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-outline-secondary btn-sm" id="seleccionarFiltradas" type="button">Seleccionar todos los resultados (<span id="cantidadFiltrada">0</span>)</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarTodo" type="button">Exportar vista previa</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarSeleccion" type="button">Exportar seleccionadas</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarPendientes" type="button">Exportar pendientes</button>
                        <button class="btn btn-outline-secondary btn-sm" id="exportarErrores" type="button">Exportar errores</button>
                    </div>
                    <div class="small text-muted" id="contadorFilas"></div>
                </div>

                <div class="table-responsive border rounded">
                    <table class="table table-sm table-striped align-middle mb-0" id="tablaVistaPreviaImportacion">
                        <thead class="table-light"><tr>
                            <th><input class="form-check-input" type="checkbox" id="seleccionarPagina" aria-label="Seleccionar filas visibles en esta página"></th>
                            <th>Importar</th><th>Origen</th><th>Programa</th><th>Sala</th><th>CBI</th><th>Código patrimonial</th><th>Descripción</th><th>Tipo</th><th>Estado Excel / asignado</th><th>Marca / modelo</th><th>Revisión</th><th>Acción</th>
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
                    <button class="btn btn-success" type="submit" id="confirmarImportacion">Importar filas listas</button>
                    <small class="text-muted ms-2">La importación valida nuevamente cada relación y se confirma en una sola transacción.</small>
                </form>

                <form method="POST" action="{{ route('importacion-bienes.exportar') }}" id="frmExportarBienes" class="d-none">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <input type="hidden" name="filas_json" id="filasExportacionJson">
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
                        marcas: @json($marcas), modelos: @json($modelos), grupos: @json($grupos),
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
            <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
                <div class="modal-header"><h2 class="modal-title fs-5" id="editarFilaTitulo">Revisar fila</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    <div class="alert alert-warning d-none" id="alertaEdicionFila" role="status" aria-live="polite"></div>
                    <div class="row g-3" id="camposEdicionFila"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="guardarEdicionFila">Guardar cambios de esta fila</button></div>
            </div></div>
        </div>
    @endif
@endsection
