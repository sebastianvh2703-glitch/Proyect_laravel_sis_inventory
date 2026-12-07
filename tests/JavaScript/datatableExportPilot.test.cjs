const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const scriptsCompartidos = fs.readFileSync('resources/views/partials/scripts.blade.php', 'utf8');
const layout = fs.readFileSync('resources/views/plantillas/app.blade.php', 'utf8');
const vistaBienes = fs.readFileSync('resources/views/paginas/Mbien.blade.php', 'utf8');
const javascriptBienes = fs.readFileSync('public/js/modulos/bien.js', 'utf8');
const javascriptUsuario = fs.readFileSync('public/js/modulos/usuario.js', 'utf8');
const javascriptPersonal = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
const javascriptDataTable = fs.readFileSync('public/js/datatable.js', 'utf8');

function cargarControladoresDataTable() {
    const contexto = {
        $: { extend: function () {}, fn: { dataTable: { defaults: {} } } },
        window: {}
    };
    vm.runInNewContext(javascriptDataTable, contexto);
    return contexto;
}

test('las extensiones HTML5 se cargan únicamente en las vistas con exportación explícita después de sus dependencias', () => {
    assert.doesNotMatch(scriptsCompartidos, /buttons\.html5\.min\.js/);
    assert.match(scriptsCompartidos, /vendor\/jszip\/jszip\.min\.js/);
    assert.match(scriptsCompartidos, /vendor\/pdfmake\/pdfmake\.min\.js/);
    assert.match(scriptsCompartidos, /vendor\/datatables\/buttons\.bootstrap5\.min\.js/);
    assert.match(vistaBienes, /vendor\/datatables\/dataTables\.bootstrap5\.min\.css/);
    assert.match(vistaBienes, /vendor\/datatables\/buttons\.bootstrap5\.min\.css/);
    assert.ok(vistaBienes.indexOf('vendor/datatables/dataTables.bootstrap5.min.css') < vistaBienes.indexOf('vendor/datatables/buttons.bootstrap5.min.css'));
    assert.ok(vistaBienes.indexOf('buttons.html5.min.js') < vistaBienes.indexOf('js/modulos/bien.js'));
    assert.ok(layout.indexOf("@include('partials.scripts')") < layout.indexOf("@stack('scripts')"));
});

test('Bienes conserva su piloto y Usuarios y Personal exportan columnas autorizadas mediante el helper', () => {
    assert.match(javascriptBienes, /extend: 'copyHtml5'/);
    assert.match(javascriptBienes, /extend: 'excelHtml5'/);
    assert.match(javascriptBienes, /extend: 'pdfHtml5'/);
    assert.match(javascriptBienes, /columns: \[0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10\]/);
    assert.match(javascriptBienes, /buttons: exportacionHTML5Disponible \?/);
    for (const [javascript, vista] of [
        [javascriptUsuario, fs.readFileSync('resources/views/paginas/Musuario.blade.php', 'utf8')],
        [javascriptPersonal, fs.readFileSync('resources/views/paginas/Mpersonal.blade.php', 'utf8')]
    ]) {
        assert.match(javascript, /crearDataTable\('#dt(?:Usuario|Personal)'/);
        assert.match(javascript, /formatos: \['copyHtml5', 'excelHtml5', 'pdfHtml5'\]/);
        assert.match(javascript, /columnas: \[0, 1, 2, 3, 4\]/);
        assert.doesNotMatch(javascript, /buttons:\s*\[/);
        assert.match(vista, /buttons\.html5\.min\.js/);
        assert.match(vista, /vendor\/datatables\/buttons\.bootstrap5\.min\.css/);
    }
});

test('la vista de Bienes separa controles y estados y pliega columnas para móvil', () => {
    assert.doesNotMatch(javascriptBienes, /scrollX:\s*true/);
    assert.doesNotMatch(javascriptBienes, /scrollY:/);
    assert.match(javascriptBienes, /autoWidth:\s*false/);
    assert.match(javascriptBienes, /TablaEstandar\.plegable\(table, \$contenedorBienes\[0\]/);
    assert.match(javascriptBienes, /topStart: \['pageLength', 'buttons'\]/);
    assert.match(javascriptBienes, /topEnd: 'search'/);
    assert.match(javascriptBienes, /bottomStart: 'info'/);
    assert.match(javascriptBienes, /bottomEnd: 'paging'/);
    assert.match(vistaBienes, /id="bienDataTableShell" class="bien-datatable-shell"/);
    assert.match(vistaBienes, /js\/tabla-estandar\.js/);
    assert.match(vistaBienes, /id="estadoTablaBienes"[^>]*aria-live="polite"/);
    assert.match(vistaBienes, /id="reintentarTablaBienes"/);
    assert.doesNotMatch(vistaBienes, /<div class="table-responsive">\s*<table id="dtBien"/);
    assert.match(fs.readFileSync('public/css/estilo.css', 'utf8'), /\.bien-datatable-shell \.dataTables_wrapper\s*\{[^}]*overflow: visible/s);
});

test('el encabezado de medición de scrollX se colapsa sin ocultar el encabezado visible', () => {
    const css = fs.readFileSync('public/css/estilo.css', 'utf8');
    assert.equal((vistaBienes.match(/<thead>/g) || []).length, 1);
    assert.match(vistaBienes, /vendor\/datatables\/dataTables\.bootstrap5\.min\.css/);
    assert.doesNotMatch(css, /\.dt-scroll-sizing\s*\{/);
    assert.doesNotMatch(css, /\.bien-datatable-shell\s+\.dt-scroll-body\s+thead\s*\{[^}]*display:\s*none/s);
});

test('la tabla usa el ancho disponible y recalcula columnas tras insertar filas', () => {
    const css = fs.readFileSync('public/css/estilo.css', 'utf8');
    assert.match(vistaBienes, /id="dtBien"[^>]*style="width: 100%"/);
    assert.match(javascriptBienes, /autoWidth: false/);
    assert.doesNotMatch(javascriptBienes, /scrollX:\s*true/);
    assert.match(javascriptBienes, /TablaEstandar\.plegable\(table, \$contenedorBienes\[0\]/);
    assert.match(css, /\.bien-datatable-shell\s*\{[^}]*width:\s*100%/s);
    assert.match(css, /\.bien-datatable-shell \.dataTables_wrapper\s*\{[^}]*width:\s*100%/s);
    assert.match(css, /\.bien-datatable-shell \.dt-layout-row\.dt-layout-table,[\s\r\n]*\.bien-datatable-shell \.dt-layout-row\.dt-layout-table > \.dt-layout-cell\s*\{[^}]*width:\s*100%/s);
    assert.match(fs.readFileSync('public/css/tabla-estandar.css', 'utf8'), /table\.tabla-estandar__tabla\s*\{[^}]*width:\s*100%\s*!important/s);
    assert.match(javascriptBienes, /table\.clear\(\)\.rows\.add\(filas\)\.draw\(false\);[\s\S]*?window\.requestAnimationFrame\(function \(\) \{\s*table\.columns\.adjust\(\)\.draw\(false\);/);
    assert.doesNotMatch(css, /\.bien-datatable-shell[^}]*width:\s*\d+px/s);
    assert.match(javascriptBienes, /width: '7\.75rem', className: 'col-centro col-acciones bien-col-acciones'/);
    assert.match(javascriptBienes, /anchosMinimos: \{ 0: 72, 1: 112, 2: 112, 3: 96, 4: 104, 5: 104, 6: 128, 7: 88, 8: 168, 9: 132, 10: 92, 11: 124 \}/);
    assert.match(css, /\.bien-datatable-shell #dtBien\s*\{[^}]*table-layout:\s*fixed/s);
    assert.match(css, /\.bien-datatable-shell #dtBien \.bien-col-acciones \{ width: 7\.75rem !important; white-space: nowrap; \}/);
    assert.match(css, /\.bien-datatable-shell #dtBien \.acciones-fila\s*\{[^}]*flex-wrap:\s*nowrap/s);
});

test('el detalle desplegable conserva los campos secundarios y permite envolver la descripción', () => {
    const css = fs.readFileSync('public/css/tabla-estandar.css', 'utf8');
    assert.match(css, /\.tabla-estandar__tabla td\.col-principal \.tabla-texto\s*\{[^}]*overflow-wrap:\s*break-word/s);
    assert.match(javascriptBienes, /\[7, 70, 'Color'\][\s\S]*\[6, 120, 'Código patrimonial'\][\s\S]*\[10, 80, 'Estado'\][\s\S]*\[0, 64, 'ID'\]/);
    assert.match(javascriptBienes, /anchosMinimos: \{ 0: 72,[\s\S]*8: 168, 9: 132, 10: 92, 11: 124 \}/);
    assert.match(javascriptBienes, /TablaEstandar\.flecha\(\)/);
    assert.match(css, /\.fila-datos\s*\{[^}]*grid-template-columns:\s*repeat\(auto-fit/s);
});

test('la carga anuncia espera, respuesta vacía y fallo sin mostrar vacío antes de la respuesta', () => {
    assert.match(javascriptBienes, /language:\s*\{\s*emptyTable: ''/);
    assert.match(javascriptBienes, /controladorCarga\.iniciar\(/);
    assert.match(javascriptBienes, /if \(!Array\.isArray\(response\?\.listar\)\)/);
    assert.match(javascriptBienes, /Cargando bienes…/);
    assert.match(javascriptBienes, /No hay bienes disponibles\./);
    assert.match(javascriptBienes, /No se pudieron cargar los bienes/);
    assert.match(javascriptBienes, /controladorCarga\.fallar\(/);
    assert.match(javascriptBienes, /\.fail\(function/);
    assert.match(javascriptBienes, /\$reintentarLista\.on\('click', listarBienes\)/);
    assert.ok(javascriptBienes.indexOf('if (!controladorCarga.completar(idSolicitud, filas.length > 0)) return;') < javascriptBienes.indexOf('table.clear().rows.add(filas).draw(false);'));

    const estados = [];
    const { crearControladorCargaDataTable } = cargarControladoresDataTable();
    const controlador = crearControladorCargaDataTable((estado, contexto) => estados.push([estado, contexto]));
    const solicitud = controlador.iniciar({ tieneFilas: false });
    assert.deepEqual(estados.map(([estado]) => estado), ['loading']);
    assert.equal(controlador.completar(solicitud, false), true);
    assert.deepEqual(estados.map(([estado]) => estado), ['loading', 'empty']);
});

test('la carga conserva las filas anteriores y descarta respuestas fuera de orden', () => {
    const estados = [];
    const { crearControladorCargaDataTable } = cargarControladoresDataTable();
    const controlador = crearControladorCargaDataTable((estado, contexto) => estados.push([estado, contexto]));
    const primera = controlador.iniciar({ tieneFilas: true });
    const segunda = controlador.iniciar({ tieneFilas: true });

    assert.equal(controlador.completar(primera, true), false);
    assert.equal(controlador.fallar(segunda, { tieneFilas: true }), true);
    assert.deepEqual(estados.map(([estado]) => estado), ['loading', 'loading', 'error']);
    assert.equal(estados.at(-1)[1].tieneFilas, true);

    const reintento = controlador.iniciar({ tieneFilas: true });
    assert.equal(controlador.completar(reintento, true), true);
    assert.deepEqual(estados.map(([estado]) => estado), ['loading', 'loading', 'error', 'loading', 'loaded']);
});

test('Buttons informa procesamiento, desactiva exportaciones y evita estados duplicados', () => {
    assert.match(javascriptBienes, /buttons-processing\.dt/);
    assert.match(javascriptBienes, /this\.disabled = true/);
    assert.match(javascriptBienes, /this\.disabled = estadoAnterior\.disabled/);
    assert.match(javascriptBienes, /aria-disabled/);
    assert.match(vistaBienes, /id="estadoExportacionBienes"[^>]*aria-live="polite"/);

    const cambios = [];
    const { crearControladorExportacionDataTable } = cargarControladoresDataTable();
    const controlador = crearControladorExportacionDataTable((procesando, tipo) => cambios.push([procesando, tipo]));
    assert.equal(controlador.actualizar(true, 'excelHtml5'), true);
    assert.equal(controlador.actualizar(true, 'excelHtml5'), false);
    assert.equal(controlador.estaProcesando(), true);
    assert.equal(controlador.actualizar(false, 'excelHtml5'), true);
    assert.equal(controlador.actualizar(false, 'excelHtml5'), false);
    assert.deepEqual(cambios, [[true, 'excelHtml5'], [false, 'excelHtml5']]);
});
