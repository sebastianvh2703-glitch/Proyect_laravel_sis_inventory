const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const inventario = fs.readFileSync('public/js/modulos/inventario.js', 'utf8');
const vista = fs.readFileSync('resources/views/paginas/Minventario.blade.php', 'utf8');
const modalInventario = fs.readFileSync('resources/views/modales/modalInventario.blade.php', 'utf8');
const modalDetalle = fs.readFileSync('resources/views/modales/modalDetalleInventario.blade.php', 'utf8');
const estilos = fs.readFileSync('public/css/modulos/inventario.css', 'utf8');
const estilosGlobales = fs.readFileSync('public/css/estilo.css', 'utf8');
const estilosTabla = fs.readFileSync('public/css/tabla-estandar.css', 'utf8');
const controladorInventario = fs.readFileSync('app/Http/Controllers/InventarioController.php', 'utf8');
const storeInventarioRequest = fs.readFileSync('app/Http/Requests/Inventario/StoreInventarioRequest.php', 'utf8');

function renderizarResponsables(registro) {
    const inicio = inventario.indexOf('function escaparHtml(');
    const fin = inventario.indexOf('function parsearFecha(', inicio);
    const helpers = inventario.slice(inicio, fin);
    return vm.runInNewContext(`${helpers}\nceldaResponsablesInventario(registro)`, { registro });
}

function renderizarEstado(estado, registroActivo = true) {
    const inicio = inventario.indexOf('function escaparHtml(');
    const fin = inventario.indexOf('function nombreResponsableSnapshot(', inicio);
    const helpers = inventario.slice(inicio, fin);
    return vm.runInNewContext(`${helpers}\nestadoBadge(estado, registroActivo)`, { estado, registroActivo });
}

test('el selector de bienes presenta S/N cuando el bien no tiene CBI', () => {
    assert.match(inventario, /const label = `\$\{bien\.descripcion \|\| '[^']+'\} \| \$\{bien\.cbi \|\| 'S\/N'\}/);
    assert.match(inventario, /select\.append\(\$\('<option>', \{ value: bien\.idBien, text: label \}\)\)/);
});

test('el inventario contextual abre el ID exacto una vez y libera los filtros tras abrir detalle', () => {
    assert.match(inventario, /if \(window\.idInventarioContextual\) filtros\.id_inventario = window\.idInventarioContextual/);
    assert.match(inventario, /listarDetallesInventario\(contextual\);\s*modalDetalleInventario\.show\(\);[\s\S]{0,350}window\.idInventarioContextual = null/);
    assert.match(vista, /window\.idInventarioContextual = @json\(\$idInventarioContextual \?\? null\)/);
});

test('la interfaz de escritura requiere la capacidad de inventariar publicada por el servidor', () => {
    assert.match(vista, /window\.puedeInventariar = @json\(\(bool\) \(\$puedeInventariar \?\? false\)\)/);
    assert.match(inventario, /const puedeEditar = !!window\.puedeEditar && !!window\.puedeInventariar/);
    assert.match(vista, /El permiso funcional «inventariar» es necesario para crear o modificar inventarios/);
});

test('solo Admin ve la reapertura excepcional de inventarios cerrados en salas inactivas', () => {
    assert.match(vista, /window\.esAdministradorInventarios = @json\(\(bool\) \(\$esAdministradorInventarios \?\? false\)\)/);
    assert.match(inventario, /const salaInactiva = row\.sala\?\.st_registro === false/);
    assert.match(inventario, /const puedeReabrir = puedeEditar && !!row\.sala && \(!salaInactiva \|\| !!window\.esAdministradorInventarios\)/);
    assert.match(inventario, /row\.st_inventario === 'CERRADO' && puedeReabrir/);
});

test('la estructura real del encabezado coincide con sus once columnas configuradas', () => {
    const encabezados = [...vista.matchAll(/<th\b/g)];
    const inicioColumnas = inventario.indexOf('columns: [');
    const finColumnas = inventario.indexOf('\n        ]', inicioColumnas);
    const bloqueColumnas = inventario.slice(inicioColumnas, finColumnas);
    const columnas = [...bloqueColumnas.matchAll(/^\s{12}\{ data:/gm)];

    assert.equal(encabezados.length, 11);
    assert.equal(columnas.length, 11);
    assert.match(vista, /inventario-col-orden-interno[^>]*aria-hidden="true"/);
    assert.match(vista, /<th class="text-center">ACCIONES<\/th>/);
    assert.match(inventario, /order: \[\[9, 'asc'\], \[0, 'desc'\]\]/);
    assert.match(inventario, /\{ data: 'idInventario', className: 'inventario-col-acciones col-acciones', orderable: false/);
});

test('las columnas de Inventarios usan clases semánticas y anchos adaptables al contenido', () => {
    assert.match(inventario, /data: 'idInventario', className: 'inventario-col-id col-id'/);
    assert.match(inventario, /className: 'inventario-col-unidad col-principal'/);
    assert.match(inventario, /className: 'inventario-col-sala'/);
    assert.match(inventario, /className: 'inventario-col-correlativo'/);
    assert.match(inventario, /className: 'inventario-col-responsables'/);
    assert.match(inventario, /className: 'inventario-col-fecha'/);
    assert.match(inventario, /className: 'inventario-col-acciones col-acciones'/);
    assert.doesNotMatch(inventario, /width: '\d+(?:\.\d+)?rem', className: 'inventario-col-/);
    assert.doesNotMatch(estilos, /min-width:\s*(?:68|90\.5)rem/);
    assert.match(inventario, /order: \[\[9, 'asc'\], \[0, 'desc'\]\]/);
    assert.match(inventario, /visible: false, searchable: false, orderable: true/);
});

test('las celdas jerarquizan solo datos existentes y preservan valores de búsqueda y orden', () => {
    assert.match(inventario, /function celdaResumenInventario\(principal, secundario = '', etiqueta = ''\)/);
    assert.match(inventario, /row\.tipoUnidadSnapshot === 'DEPENDENCIA'/);
    assert.match(inventario, /nombreResponsableSnapshot\(row, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1'\)[\s\S]*nombreResponsableSnapshot\(row, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2'\)/);
    assert.match(inventario, /type === 'sort' \|\| type === 'type'\) return coordinador/);
    assert.match(inventario, /type === 'sort' \|\| type === 'type'\) return data \|\| ''/);
    assert.match(inventario, /if \(type === 'sort' \|\| type === 'type' \|\| type === 'filter'\) return texto/);
    assert.match(inventario, /escaparHtml\(principal\)[\s\S]*escaparHtml\(secundario\)/);
});

test('Responsables distingue coordinador, asistente T1 y asistente T2 sin elevar asistentes a coordinador', () => {
    assert.match(vista, /<th>RESPONSABLES<\/th>/);
    assert.doesNotMatch(vista, /<th>Coordinador<\/th>/);
    assert.match(inventario, /nombreResponsableSnapshot\(row, 'nombreCoordinadorArea', 'idCoordinadorArea'\) \|\| 'No asignado'/);
    assert.match(inventario, /nombreResponsableSnapshot\(row, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1'\) \|\| 'No asignado'/);
    assert.match(inventario, /nombreResponsableSnapshot\(row, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2'\) \|\| 'No asignado'/);
    assert.match(inventario, /inventario-cell-summary__label/);
});

test('Responsables renderiza coordinador y asistentes asignados en su rol y orden correctos', () => {
    const html = renderizarResponsables({
        nombreCoordinadorArea: 'Pedro Bravo',
        nombreAsistenteAreaT1: 'María Torres',
        nombreAsistenteAreaT2: 'Carlos Pérez'
    });

    assert.match(html, /<strong[^>]*>Pedro Bravo<\/strong>/);
    assert.match(html, /Asistente T1 · <\/span>María Torres/);
    assert.match(html, /Asistente T2 · <\/span>Carlos Pérez/);
    assert.ok(html.indexOf('Pedro Bravo') < html.indexOf('Asistente T1'));
    assert.ok(html.indexOf('Asistente T1') < html.indexOf('Asistente T2'));
});

test('Responsables presenta No asignado para cada relación ausente sin intercambiar roles', () => {
    const casos = [
        { nombreCoordinadorArea: '', idCoordinadorArea: null, nombreAsistenteAreaT1: 'María Torres', idAsistenteAreaT1: 11 },
        { nombreCoordinadorArea: 'Pedro Bravo', idCoordinadorArea: 10, nombreAsistenteAreaT2: 'Carlos Pérez', idAsistenteAreaT2: 12 },
        { nombreCoordinadorArea: 'Pedro Bravo', idCoordinadorArea: 10, nombreAsistenteAreaT1: 'María Torres', idAsistenteAreaT1: 11 },
        {}
    ];
    const resultados = casos.map(renderizarResponsables);

    assert.match(resultados[0], /<strong[^>]*>No asignado<\/strong>/);
    assert.match(resultados[0], /Asistente T1 · <\/span>María Torres/);
    assert.match(resultados[0], /Asistente T2 · <\/span>No asignado/);
    assert.match(resultados[1], /Asistente T1 · <\/span>No asignado/);
    assert.match(resultados[1], /Asistente T2 · <\/span>Carlos Pérez/);
    assert.match(resultados[2], /Asistente T1 · <\/span>María Torres/);
    assert.match(resultados[2], /Asistente T2 · <\/span>No asignado/);
    assert.match(resultados[3], /<strong[^>]*>No asignado<\/strong>/);
    assert.match(resultados[3], /title="Coordinador: No asignado · Asistente T1: No asignado · Asistente T2: No asignado"/);
    assert.equal((resultados[3].match(/class="inventario-cell-summary__secondary"/g) || []).length, 2);
});

test('el texto de responsables se escapa antes de insertarse en el DOM', () => {
    const html = renderizarResponsables({
        nombreCoordinadorArea: '<img src=x onerror=alert(1)>',
        nombreAsistenteAreaT1: 'A & B',
        nombreAsistenteAreaT2: '"<script>"'
    });

    assert.match(html, /&lt;img src=x onerror=alert\(1\)&gt;/);
    assert.match(html, /A &amp; B/);
    assert.doesNotMatch(html, /<img|<script>/);
});

test('el ID usa un badge neutro equivalente al de Historial, sin badges para todos los datos', () => {
    assert.match(inventario, /class="tabla-id">#\$\{escaparHtml\(id\)\}/);
    assert.doesNotMatch(estilos, /\.inventario-id\s*\{/);
    assert.match(inventario, /return estadoBadge\(estado, !!row\.st_registro\)/);
    assert.doesNotMatch(inventario, /inventario-cell-summary__primary[^\n]*badge/);
});

test('los estados reales usan badge con iconografía semántica y los desconocidos quedan neutrales', () => {
    const abierto = renderizarEstado('ABIERTO');
    const cerrado = renderizarEstado('CERRADO');
    const anulado = renderizarEstado('ANULADO');
    const desconocido = renderizarEstado('EN_REVISION');
    const inactivo = renderizarEstado('CERRADO', false);

    assert.match(abierto, /status-pill--success inventario-status-badge[\s\S]*bi bi-clock[\s\S]*>ABIERTO</);
    assert.match(cerrado, /status-pill--neutral inventario-status-badge[\s\S]*bi bi-check-circle[\s\S]*>CERRADO</);
    assert.match(anulado, /status-pill--danger inventario-status-badge[\s\S]*bi bi-x-circle[\s\S]*>ANULADO</);
    assert.match(desconocido, /status-pill--neutral inventario-status-badge[\s\S]*bi bi-info-circle[\s\S]*>EN_REVISION</);
    assert.match(inactivo, /status-pill--neutral inventario-status-badge[\s\S]*bi bi-dash-circle[\s\S]*>Desactivado · CERRADO</);
    assert.match(renderizarEstado('<svg onload=alert(1)>'), /&lt;svg onload=alert\(1\)&gt;/);
});

test('el buscador coloca el icono dentro del campo siguiendo el patrón de Historial', () => {
    assert.match(estilos, /#dtInventario_wrapper \.dt-search,\s*#dtInventario_wrapper \.dataTables_filter\s*\{[^}]*position: relative/s);
    assert.match(estilos, /#dtInventario_wrapper \.dt-search label,[\s\S]*?position: absolute[\s\S]*?top: 50%[\s\S]*?transform: translateY\(-50%\)/);
    assert.match(estilos, /#dtInventario_wrapper \.dt-search input,[\s\S]*?padding: 0\.45rem 0\.75rem 0\.45rem 2\.25rem/);
    assert.match(inventario, /searchPlaceholder: 'Buscar inventarios'/);
    assert.match(inventario, /querySelector\('\.dt-search input, \.dataTables_filter input'\)[\s\S]{0,100}setAttribute\('aria-label', 'Buscar inventarios'\)/);
});

test('la tabla adopta tipografía, espaciado, temas y jerarquía de Movimientos Historial', () => {
    assert.match(vista, /class="table table-hover align-middle tabla-estandar__tabla"/);
    assert.match(estilos, /Los encabezados y filas toman el estándar global/);
    assert.match(estilos, /table#dtInventario > tbody > tr > td[\s\S]*padding: 0\.75rem 0\.8rem[\s\S]*font-size: 0\.9rem[\s\S]*font-weight: 400/);
    assert.match(estilos, /inventario-cell-summary__primary[\s\S]*font-weight: 700/);
    assert.match(estilos, /inventario-cell-summary__secondary[\s\S]*var\(--muted-foreground[\s\S]*font-weight: 400/);
    assert.match(estilos, /var\(--foreground/);
});

test('la tabla de inventarios pliega los campos secundarios en una fila de detalle vertical', () => {
    assert.match(vista, /class="surface-card p-3 p-md-4 inventario-page tabla-estandar"/);
    assert.match(vista, /css\/tabla-estandar\.css/);
    assert.match(vista, /class="inventario-table-shell"[\s\S]*?<table id="dtInventario"/);
    assert.doesNotMatch(vista, /table-responsive[\s\S]*?<table id="dtInventario"/);
    assert.doesNotMatch(inventario, /scrollX:\s*true|scrollY:\s*'min\(62vh, 42rem\)'|scrollCollapse:\s*true/);
    assert.match(inventario, /autoWidth: false/);
    assert.match(vista, /js\/tabla-estandar\.js/);
    assert.match(inventario, /TablaEstandar\.plegable\(table, contenedorTablaInventario/);
    assert.match(inventario, /inventario-unidad-celda[\s\S]*?TablaEstandar\.flecha\(\)/);
    assert.match(inventario, /\[7, 112, 'Fecha de anulación'\][\s\S]*?\[4, 176, 'Responsables'\][\s\S]*?\[2, 104, 'Sala'\][\s\S]*?\[8, 84, 'Estado'\][\s\S]*?\[0, 64, 'ID'\]/);
    assert.match(inventario, /anchosMinimos: \{ 0: 64, 1: 132, 2: 104, 3: 96, 4: 176, 5: 100, 6: 112, 7: 112, 8: 84, 9: 1, 10: 96 \}/);
    assert.match(estilos, /inventario-col-unidad \.dt-column-title[\s\S]*max-width: 8\.75rem/);
    assert.doesNotMatch(estilos, /dt-scroll-head|dt-scroll-body|\.dt-scroll\s*\{/);
    assert.match(estilos, /table#dtInventario > thead > tr > th[\s\S]*?white-space: normal[\s\S]*?overflow-wrap: anywhere/);
    assert.match(estilos, /inventario-col-acciones \.acciones-fila\s*\{[^}]*grid-template-columns: repeat\(2/s);
    assert.match(estilosTabla, /\.tabla-estandar div\.dt-container > \.dt-layout-table > div[\s\S]*border: 1px solid var\(--border\)/);
    assert.match(vista, /dataTables\.bootstrap5\.min\.css/);
    assert.match(vista, /id="btnLimpiarFiltrosInventario"[^>]*class="btn btn-sm btn-link"[^>]*><i class="bi bi-x-circle/);
    assert.match(estilosTabla, /\.tabla-estandar table\.tabla-estandar__tabla > thead > tr > th[\s\S]*?background: color-mix\(in oklab, var\(--primary\) 9%, var\(--card\)\)/);
});

test('DataTables recalcula una vez por cambio real del contenedor sin reinicializar', () => {
    assert.equal((inventario.match(/#dtInventario'\)\.DataTable\(\{/g) || []).length, 1);
    assert.match(inventario, /new ResizeObserver\(function \(entradas\)/);
    assert.match(inventario, /Math\.abs\(nuevoAncho - anchoContenedorTabla\) < 1/);
    assert.match(inventario, /window\.requestAnimationFrame\(function \(\)/);
    assert.match(inventario, /table\.columns\.adjust\(\);/);
    assert.doesNotMatch(inventario, /table\.columns\.adjust\(\)\.draw\(false\)/);
    assert.match(inventario, /observerContenedorTabla\?\.disconnect\(\)/);
    assert.match(inventario, /pageshow',[\s\S]{0,180}observerContenedorTabla\?\.observe\(contenedorTablaInventario\)/);
    assert.match(inventario, /responsive: false/);
    assert.doesNotMatch(inventario, /\.destroy\(\)/);
    assert.match(estilos, /\.inventario-col-acciones \.acciones-fila\s*\{[^}]*flex-wrap: wrap/s);
});

test('los filtros avanzados mantienen etiquetas y presentan placeholders breves', () => {
    assert.match(vista, /<label for="filtroSerieInventario"[^>]*>Serie<\/label>[\s\S]*?placeholder="Buscar serie"/);
    assert.match(vista, /<label for="filtroNumeroInventario"[^>]*>[^<]*<\/label>[\s\S]*?placeholder="N\.º de inventario"/);
    assert.match(inventario, /serie: filterSerie\.val\(\)\.trim\(\) \|\| undefined/);
    assert.match(inventario, /numero: filterNumero\.val\(\)\.trim\(\) \|\| undefined/);
});

test('inventarios muestra filtros principales primero y filtros secundarios bajo demanda', () => {
    assert.match(vista, /id="filtroProgramaInventario"/);
    assert.match(vista, /id="filtroDependenciaInventario"/);
    assert.match(vista, /id="filtroSalaInventario"/);
    assert.match(vista, /id="filtroEstadoInventario"/);
    assert.match(vista, /<details[^>]*class="[^"]*inventario-filtros-avanzados[^"]*"[\s\S]*id="filtroTipoInventario"/);
    assert.match(vista, /id="btnLimpiarFiltrosInventario"/);
});

test('la carga de opciones no impide listar inventarios y el detalle descarta respuestas atrasadas', () => {
    assert.match(inventario, /llenarSelectProgramas\(\);\s*llenarSelectDependencias\(\);\s*llenarSelectSalas\(\);\s*llenarSelectPersonales\(\);\s*llenarFiltroSalas\(\);\s*listarInventarios\(\);/);
    assert.match(inventario, /function llenarSelectDependencias\(\)/);
    assert.match(inventario, /function llenarSelectProgramas\(\)/);
    assert.match(inventario, /solicitudActual !== solicitudPersonales/);
    assert.match(inventario, /solicitudActual !== solicitudSalasFormulario/);
    assert.match(inventario, /solicitudDetalleInventario/);
    assert.match(inventario, /solicitudActual !== solicitudDetalleInventario/);
});

test('el formulario de inventario evita envíos simultáneos y expone estado accesible', () => {
    assert.match(inventario, /if \(guardandoInventario\) return/);
    assert.match(inventario, /prop\('disabled', true\)\.attr\('aria-busy', 'true'\)/);
    assert.match(inventario, /\.always\(function \(\) \{\s*guardandoInventario = false;/);
    assert.doesNotMatch(inventario, /console\.error\('Inventario save failed:/);
});

test('la tabla muestra carga, vacío confirmado y error con reintento sin borrar resultados previos', () => {
    assert.match(inventario, /emptyTable: ''/);
    assert.match(inventario, /zeroRecords: 'No se encontraron inventarios para los filtros aplicados\.'/);
    assert.match(inventario, /function actualizarEstadoTablaInventarios\(estado, mensaje = ''\)/);
    assert.match(inventario, /actualizarEstadoTablaInventarios\('loading'/);
    assert.match(inventario, /actualizarEstadoTablaInventarios\(response\.listar\.length \? 'loaded' : 'empty'/);
    assert.match(inventario, /actualizarEstadoTablaInventarios\('error'/);
    assert.match(inventario, /table\.clear\(\)\.rows\.add\(response\.listar\)/);
    assert.match(inventario, /\[data-inventario-table-retry\]'\)\.on\('click', listarInventarios\)/);
    assert.match(vista, /id="inventarioTableStatus"[^>]*aria-busy="true"/);
    assert.match(vista, /data-inventario-table-retry hidden/);
    assert.match(estilos, /\.inventario-table-status\s*\{[^}]*min-height: 2\.75rem/s);
});

test('el modal conserva sus campos y presenta modalidad, valores automáticos y estado inicial de solo lectura', () => {
    assert.match(modalInventario, /modal-dialog-centered modal-dialog-scrollable modal-xl/);
    assert.match(modalInventario, /id="inventarioDRELM" name="inventarioDRELM" value="1"/);
    assert.match(modalInventario, /id="inventarioInterno" name="inventarioDRELM" value="0"[^>]*checked/);
    assert.match(modalInventario, /id="tipoUnidadInventario"/);
    assert.match(modalInventario, /id="idProgramaEstudioInventario" name="idProgramaEstudio"/);
    assert.match(modalInventario, /id="idDependenciaInventario"/);
    assert.match(modalInventario, /id="idSalaInventario" name="idSala"/);
    assert.match(modalInventario, /id="serieInventario" name="serie"[^>]*readonly required/);
    assert.match(modalInventario, /id="numeroInventario" name="numero"[^>]*readonly required/);
    assert.match(modalInventario, /id="stInventario" name="st_inventario" value="ABIERTO"/);
    assert.match(modalInventario, /id="estadoInventarioTexto">Abierto</);
    assert.match(modalInventario, /id="fechaEntregaInventario" name="fechaEntrega"/);
    assert.match(modalInventario, /id="idCoordinadorAreaInventario" name="idCoordinadorArea"/);
    assert.match(modalInventario, /id="idAsistenteAreaT1Inventario" name="idAsistenteAreaT1"/);
    assert.match(modalInventario, /id="idAsistenteAreaT2Inventario" name="idAsistenteAreaT2"/);
    assert.match(modalInventario, /id="observacionInventario" name="observacion"/);
    assert.match(controladorInventario, /'st_inventario' => 'ABIERTO'/);
    assert.match(controladorInventario, /'serie' => \$serieActual[\s\S]*?'numero' => \$numeroActual/);
    assert.match(controladorInventario, /private function obtenerSerieActual\(\)/);
    assert.match(storeInventarioRequest, /'st_inventario' => \['sometimes', 'string', 'in:ABIERTO'\]/);
    assert.ok(inventario.includes("$('#inventarioInterno').prop('checked', true)"));
    assert.ok(inventario.includes("$('#inventarioInterno').prop('checked', !inventario.inventarioDRELM)"));
});

test('el modal limita su altura al viewport y desplaza solo el formulario entre encabezado y pie fijos', () => {
    const indiceEncabezado = modalInventario.indexOf('inventario-form-modal__header');
    const indiceFormulario = modalInventario.indexOf('<form id="frmInventario">');
    const indiceCuerpo = modalInventario.indexOf('inventario-form-modal__body');
    const indicePie = modalInventario.indexOf('inventario-form-modal__footer');
    const indiceCierreFormulario = modalInventario.indexOf('</form>', indicePie);

    assert.ok(indiceEncabezado >= 0 && indiceEncabezado < indiceFormulario);
    assert.ok(indiceFormulario < indiceCuerpo && indiceCuerpo < indicePie && indicePie < indiceCierreFormulario);
    assert.match(estilos, /#agregarInventario \.inventario-form-modal\s*\{[^}]*max-height: calc\(100vh - 2rem\)[^}]*max-height: calc\(100dvh - 2rem\)[^}]*overflow: hidden/s);
    assert.match(estilos, /#agregarInventario #frmInventario\s*\{[^}]*min-height: 0[^}]*flex: 1 1 auto[^}]*overflow: hidden/s);
    assert.match(estilos, /#agregarInventario \.inventario-form-modal__body\s*\{[^}]*min-height: 0[^}]*flex: 1 1 auto[^}]*overflow-y: auto[^}]*overscroll-behavior-y: contain/s);
    assert.match(estilos, /#agregarInventario \.inventario-form-modal__header\s*\{[^}]*flex: 0 0 auto/s);
    assert.match(estilos, /#agregarInventario \.inventario-form-modal__footer\s*\{[^}]*flex: 0 0 auto/s);
    assert.match(estilos, /@media \(max-width: 575\.98px\)\s*\{[^}]*max-height: calc\(100vh - 1rem\)[^}]*max-height: calc\(100dvh - 1rem\)/s);
});

test('el selector de unidad ajusta la obligatoriedad sin cambiar validaciones de backend', () => {
    assert.match(inventario, /const administrativo = \$\(this\)\.val\(\) === 'DEPENDENCIA'[\s\S]*?#idProgramaEstudioInventario'\)\.prop\('required', !administrativo\)/);
    assert.match(inventario, /#idDependenciaInventario'\)\.prop\('required', administrativo\)/);
    assert.match(modalInventario, /id="idProgramaEstudioInventario"[^>]*required/);
    assert.match(modalInventario, /id="idDependenciaInventario"/);
    assert.match(estilos, /form-section-title/);
    assert.match(inventario, /function mostrarErroresInventario\(errores\)/);
    assert.match(inventario, /field-validation-error/);
    assert.match(inventario, /#agregarInventarioLabel'\)\.text\('Editar inventario'\)/);
});

test('el detalle identifica el inventario, sus datos y roles de responsables sin exponer IDs personales', () => {
    assert.match(inventario, /#detalleInventarioId'\)\.text\('ID ' \+ inventario\.idInventario\)/);
    assert.match(inventario, /#detalleInventarioTitulo'\)\.text\('Acta ' \+ correlativo\)/);
    assert.match(inventario, /#detalleInventarioTipo'\)\.text\(esDrelm \? 'DRELM' : 'Interno'\)/);
    assert.match(inventario, /#detalleInventarioUnidadLabel'\)\.text\(inventario\.idDependencia \? 'Dependencia' : 'Programa de estudios'\)/);
    assert.match(inventario, /#detalleInventarioAsistenteT1'\)\.text\(asistenteT1 \|\| 'No asignado'\)/);
    assert.match(inventario, /#detalleInventarioAsistenteT2'\)\.text\(asistenteT2 \|\| 'No asignado'\)/);
    assert.match(inventario, /#detalleInventarioFechaCreacion'\)\.text\(formatearFechaHoraLista\(inventario\.fechaCrea\)\)/);
    assert.match(inventario, /Number\(inventario\.idInventario\) !== Number\(idInventario\)/);
    assert.match(inventario, /#inventarioContextualStatus'\)\.prop\('hidden', false\)/);
    assert.match(vista, /id="inventarioContextualStatus"[^>]*role="status"/);
    assert.match(modalDetalle, /id="detalleInventarioContexto"[^>]*role="status"/);
    assert.match(modalDetalle, /id="btnVolverListadoInventarios"/);
    assert.doesNotMatch(modalDetalle, /detalleInventarioIdPersonal|idAsistenteAreaT[12]"/);
    assert.match(inventario, /function volverAlListadoCompleto\(\)/);
});

test('el modal no muestra datos anteriores mientras carga y descarta respuestas atrasadas', () => {
    assert.match(modalDetalle, /id="detalleInventarioCargando"[^>]*role="status"[^>]*aria-live="polite"/);
    assert.match(modalDetalle, /id="detalleInventarioError"[^>]*role="alert"[^>]*hidden/);
    assert.match(modalDetalle, /id="detalleInventarioContenido"[^>]*hidden/);
    assert.match(inventario, /limpiarDetalleInventario\(\);\s*modal\.attr\('aria-busy', 'true'\);\s*\$\('#detalleInventarioCargando'\)\.prop\('hidden', false\);\s*\$\('#detalleInventarioError'\)\.prop\('hidden', true\);\s*\$\('#detalleInventarioContenido'\)\.prop\('hidden', true\)/);
    assert.match(inventario, /if \(solicitudActual !== solicitudDetalleInventario\) return/);
    assert.match(inventario, /hidden\.bs\.modal'[\s\S]*?solicitudDetalleInventario\+\+[\s\S]*?limpiarDetalleInventario\(\)/);
    assert.match(inventario, /\.text\(observacion\.trim\(\) \? observacion : 'Sin observaciones'\)/);
});

test('el detalle conserva una sola zona de desplazamiento y adapta sus secciones por viewport', () => {
    assert.match(modalDetalle, /class="modal-header detalle-inventario-header"/);
    assert.match(modalDetalle, /class="modal-body detalle-inventario-body"/);
    assert.match(estilos, /#detalleInventario \.modal-content\s*\{[^}]*max-height: calc\(100vh - 2rem\)[^}]*max-height: calc\(100dvh - 2rem\)[^}]*overflow: hidden/s);
    assert.match(estilos, /#detalleInventario \.modal-header\s*\{[^}]*flex: 0 0 auto/s);
    assert.match(estilos, /#detalleInventario \.modal-body\s*\{[^}]*min-height: 0[^}]*flex: 1 1 auto[^}]*overflow-y: auto/s);
    assert.match(estilos, /@media \(max-width: 991\.98px\)[\s\S]*?grid-template-columns: repeat\(2, minmax\(0, 1fr\)\)/);
    assert.match(estilos, /@media \(max-width: 575\.98px\)[\s\S]*?grid-template-columns: minmax\(0, 1fr\)/);
    assert.match(estilos, /@media \(max-height: 600px\)[\s\S]*?max-height: calc\(100dvh - 1rem\)/);
});

test('las acciones de icono de Inventarios tienen nombre accesible', () => {
    for (const accion of ['Ver detalle del inventario', 'Editar inventario', 'Reabrir inventario', 'Cerrar inventario', 'Anular inventario', 'Desactivar inventario']) {
        assert.ok(inventario.includes(`texto: \`${accion} \$\{idSeguro\}\``), `falta etiqueta accesible para ${accion}`);
    }
    assert.match(fs.readFileSync('public/js/tabla-estandar.js', 'utf8'), /aria-label="' \+ texto \+/);
});

test('modal y tarjetas de inventario usan colores compatibles con el tema del sistema', () => {
    assert.match(estilos, /background:\s*var\(--color-fondo-superficie(?:,\s*#[0-9a-f]{3,6})?\)/i);
    assert.match(estilos, /color:\s*var\(--color-texto-principal(?:,\s*#[0-9a-f]{3,6})?\)/i);
    assert.doesNotMatch(estilos, /#detalleInventario \.modal-content\s*\{[^}]*background:\s*#[0-9a-f]{3,6}/i);
});

function textoBusquedaBien(detalle) {
    const inicio = inventario.indexOf('function valorDetalleBien(');
    const fin = inventario.indexOf('function inicializarTablaDetalleBienes(', inicio);
    const funciones = inventario.slice(inicio, fin);
    return vm.runInNewContext(`${funciones}\ntextoBusquedaDetalleBien(detalle)`, { detalle });
}

test('la tabla de bienes usa DataTables una sola vez con selector, búsqueda propia, rango y paginación en español', () => {
    assert.match(modalDetalle, /id="dtDetalleInventario"/);
    assert.match(modalDetalle, /id="buscarBienesDetalle"[^>]*type="search"[^>]*placeholder="Buscar bienes/);
    assert.match(modalDetalle, /id="limpiarBusquedaBienesDetalle"[^>]*aria-label="Limpiar búsqueda de bienes"/);
    assert.match(inventario, /function inicializarTablaDetalleBienes\(\)\s*\{\s*if \(tablaDetalleBienes\) return tablaDetalleBienes;/);
    assert.match(inventario, /crearDataTable\('#dtDetalleInventario'/);
    assert.equal([...inventario.matchAll(/crearDataTable\('#dtDetalleInventario'/g)].length, 1);
    assert.match(inventario, /pageLength: 10/);
    assert.match(inventario, /lengthMenu: \[\[10, 25, 50\], \[10, 25, 50\]\]/);
    assert.match(inventario, /layout:\s*\{\s*topStart: 'pageLength',[\s\S]*?bottomStart: 'info',[\s\S]*?bottomEnd: 'paging'/);
    assert.match(inventario, /info: 'Mostrando _START_ a _END_ de _TOTAL_ bienes'/);
    assert.match(inventario, /zeroRecords: '<span[^']*role="status"[^']*>No se encontraron bienes/);
    assert.match(inventario, /tablaDetalleBienes\.search\(termino\)\.draw\(\)/);
    assert.match(inventario, /tablaDetalleBienes\.search\(''\)\.order\(\[\]\)\.clear\(\)\.draw\(\)/);
});

test('la tabla conserva todas las columnas de bienes y pliega datos con el helper compartido', () => {
    const bloqueTabla = modalDetalle.match(/<table id="dtDetalleInventario"[\s\S]*?<\/table>/)?.[0] || '';
    const encabezados = [...bloqueTabla.matchAll(/<th\b/g)];
    assert.equal(encabezados.length, 17);
    assert.match(bloqueTabla, /class="inventario-detail-expand-heading control-columna" aria-label="Detalle"/);
    const ordenEncabezados = [...bloqueTabla.matchAll(/<th\b[^>]*>([^<]*)<\/th>/g)].map(([, texto]) => texto.trim());
    assert.deepEqual(ordenEncabezados, ['', 'ID', 'Bien', 'CBI', 'Código patrimonial', 'Tipo', 'Marca / Modelo', 'Estado', 'N.º DRELM', 'Serie / Medida', 'Color', 'Unidad', 'Sala', 'Grupo(s)', 'Estado operativo', 'Custodio', 'Especificaciones']);
    assert.match(bloqueTabla, /class="inventario-detail-id-cell text-center">ID<\/th>/);
    assert.match(bloqueTabla, /<th scope="col">CBI<\/th>/);
    assert.match(bloqueTabla, /<th scope="col">Bien<\/th>/);
    assert.match(bloqueTabla, /<th scope="col">Marca \/ Modelo<\/th>/);
    assert.match(bloqueTabla, /<th scope="col">Estado<\/th>/);
    assert.match(inventario, /data: 'idBien',[\s\S]*?className: 'inventario-detail-id-cell text-center',[\s\S]*?class="tabla-id"/);
    assert.match(inventario, /columnaDetalleBien\('codigoPatrimonial', 'No registrado', 'columna-codigo-patrimonial'\)/);
    assert.match(inventario, /\[16, 140, 'Especificaciones'\][\s\S]*?\[4, 108, 'Código patrimonial'\][\s\S]*?\[3, 76, 'CBI'\]/);
    assert.match(inventario, /anchosMinimos: \{ 0: 44, 1: 64, 2: 136, 3: 76, 4: 108/);
    for (const campo of ['codigoPatrimonial', 'nroDRELM', 'nombreTipo', 'serieMedida', 'color', 'nombreUnidadSnapshot', 'nombreSalaSnapshot', 'nombreEstadoOperativoSnapshot', 'nombreCustodioSnapshot', 'otrasEspecificaciones']) {
        assert.match(inventario, new RegExp(`columnaDetalleBien\\('${campo}'`));
    }
    assert.match(inventario, /TablaEstandar\.plegable\(tablaDetalleBienes, tablaDetalleBienes\.table\(\)\.container\(\)/);
    assert.match(inventario, /columnaControl: 0/);
    assert.doesNotMatch(inventario, /fichaExpandidaBien|on\('click',\s*'\.inventario-detail-expand'/);
});

test('el buscador contempla identificadores, relaciones, ubicación, custodio, grupos y especificaciones', () => {
    const registro = {
        idBien: 76,
        codigoPatrimonial: 'CP-76',
        nroDRELM: 'D-76',
        descripcion: 'Proyector',
        nombreTipo: 'Equipo',
        nombreMarca: 'Marca X',
        nombreModelo: 'Modelo Y',
        serieMedida: 'SER-76',
        color: 'Gris',
        nombreEstado: 'Bueno',
        condicionFisicaSnapshot: 'Bueno',
        nombreSalaSnapshot: 'Sala 1',
        nombreUnidadSnapshot: 'Programa A',
        nombreCustodioSnapshot: 'Persona de prueba',
        nombreEstadoOperativoSnapshot: 'Disponible',
        grupos_snapshot: [{ nombreGrupo: 'Grupo Norte' }],
        otrasEspecificaciones: 'Lente nuevo'
    };
    const texto = textoBusquedaBien(registro);
    for (const valor of ['76', 'CP-76', 'D-76', 'Proyector', 'Marca X', 'Modelo Y', 'SER-76', 'Sala 1', 'Programa A', 'Persona de prueba', 'Grupo Norte', 'Lente nuevo']) {
        assert.ok(texto.includes(valor), `la búsqueda debe incluir ${valor}`);
    }
});

test('los estados de carga, vacío y error de bienes se anuncian sin dejar resultados anteriores', () => {
    assert.match(modalDetalle, /id="detalleInventarioBienesEstado"[^>]*role="status"[^>]*aria-live="polite"/);
    assert.match(inventario, /mostrarEstadoBienesDetalle\('Cargando bienes del inventario\.\.\.', 'loading'\)/);
    assert.match(inventario, /mostrarEstadoBienesDetalle\('Este inventario no tiene bienes asociados\.', 'empty'\)/);
    assert.match(inventario, /mostrarEstadoBienesDetalle\(mensaje, 'error'\)/);
    assert.match(inventario, /tabla\.search\(''\)\.order\(\[\]\)\.clear\(\)\.rows\.add\(detalles\)\.draw\(\)/);
    assert.match(inventario, /hidden\.bs\.modal'[\s\S]*?limpiarDetalleInventario\(\)/);
    assert.equal([...inventario.matchAll(/\$\.get\(window\.urlListarDetallesInventario/g)].length, 1);
});

test('los estilos de la tabla eliminan el ancho forzado y conservan el detalle plegable', () => {
    assert.match(estilos, /#dtDetalleInventario_wrapper \.dt-layout-table\s*\{[^}]*overflow: visible/s);
    assert.match(estilos, /#dtDetalleInventario\s*\{[^}]*min-width: 0/s);
    assert.match(estilos, /#dtDetalleInventario tbody td\s*\{[^}]*color: var\(--color-texto-principal/);
    assert.match(estilosTabla, /\.tiene-ocultas \.fila-detalle \{\s*display: inline-grid/s);
    assert.match(modalDetalle, /class="table tabla-estandar__tabla/);
    assert.match(estilos, /#dtDetalleInventario th\.columna-codigo-patrimonial \.dt-column-title[\s\S]*max-width: 6\.75rem/);
    assert.match(estilos, /#dtDetalleInventario thead th\.inventario-detail-id-cell[\s\S]*text-align: center/);
});

test('el buscador del detalle comparte la barra de controles con el selector de página', () => {
    assert.match(inventario, /const barra = contenedor\.querySelector\(':scope > \.row:first-child'\)[\s\S]*?const toolbar = document\.querySelector\('#detalleInventarioTablaPanel \.detalle-inventario-table-toolbar'\)[\s\S]*?celdaFin\.append\(toolbar\)/);
    assert.match(estilos, /#dtDetalleInventario_wrapper > \.row:first-child\s*\{[^}]*flex-wrap: wrap;[^}]*align-items: center;[^}]*justify-content: space-between/s);
    assert.match(estilos, /#dtDetalleInventario_wrapper > \.row:first-child > \.dt-layout-start\s*\{[^}]*flex: 0 0 auto/s);
    assert.match(estilos, /#dtDetalleInventario_wrapper > \.row:first-child > \.dt-layout-end\s*\{[^}]*flex: 0 1 23rem;[^}]*min-width: 0/s);
    assert.match(estilos, /#dtDetalleInventario_wrapper \.dt-layout-end\s*\{[^}]*justify-content: flex-end/s);
    assert.match(estilos, /@media \(max-width: 767\.98px\)[\s\S]*?#dtDetalleInventario_wrapper > \.row:first-child > \.dt-layout-start,[\s\S]*?flex: 0 1 auto;[\s\S]*?min-width: 0/s);
    assert.doesNotMatch(inventario, /querySelector\('\.dt-layout-row:first-child'\)/);
});

test('las cabeceras de Inventarios conservan color uniforme al pasar el cursor y ordenar', () => {
    assert.match(estilos, /#dtInventario thead th\.dt-orderable-asc:hover,[\s\S]*?#dtInventario thead th\.dt-ordering-desc\s*\{\s*color: var\(--foreground, #212529\)/);
    assert.match(estilos, /#dtInventario thead th \.dt-column-order\s*\{[^}]*color: inherit/s);
    assert.doesNotMatch(estilos, /#dtInventario thead th\.dt-ordering-asc,\s*#dtInventario thead th\.dt-ordering-desc\s*\{\s*color: var\(--primary-blue/);
});
