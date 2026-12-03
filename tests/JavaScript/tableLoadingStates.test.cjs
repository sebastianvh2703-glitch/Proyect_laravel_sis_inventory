const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const read = (path) => fs.readFileSync(path, 'utf8');
const styles = read('public/css/estilo.css');
const inventory = read('public/js/modulos/inventario.js');
const inventoryView = read('resources/views/paginas/Minventario.blade.php');
const report = read('public/js/modulos/reporte.js');
const reportView = read('resources/views/paginas/Mreporte.blade.php');
const movements = read('public/js/modulos/movimientosBien.js');
const movementsView = read('resources/views/paginas/Mmovimientos.blade.php');
const group = read('public/js/modulos/grupo.js');
const room = read('public/js/modulos/sala.js');

test('los estados de tabla comparten una presentación accesible y respetan hidden', () => {
    for (const clase of ['bien-table-status', 'organizacion-table-status', 'estructura-table-status', 'catalogo-table-status', 'catalog-table-status', 'inventario-table-status', 'inventra-table-state']) {
        assert.ok(styles.includes(`body .${clase}`), `falta estilo compartido para ${clase}`);
    }
    assert.match(styles, /body \.inventra-table-state\.is-error/);
    assert.match(styles, /html\.dark body \.inventra-table-state\.is-error/);
    assert.match(styles, /\.dt-container \.dt-scroll-body td\.dt-empty/);
});

test('Inventarios diferencia la petición pendiente, el vacío confirmado, error y búsqueda sin resultados', () => {
    assert.match(inventoryView, /id="inventarioTableStatus"[^>]*role="status"[^>]*aria-busy="true"/);
    assert.match(inventoryView, /data-inventario-table-retry hidden/);
    assert.match(inventory, /emptyTable: ''/);
    assert.match(inventory, /zeroRecords: 'No se encontraron inventarios para los filtros aplicados\.'/);
    assert.match(inventory, /actualizarEstadoTablaInventarios\('loading'/);
    assert.match(inventory, /response\.listar\.length \? 'loaded' : 'empty'/);
    assert.match(inventory, /actualizarEstadoTablaInventarios\('error'/);
    assert.match(inventory, /oLanguage\.sZeroRecords = response\.listar\.length[\s\S]*?No se encontraron inventarios para los filtros aplicados/);
    assert.match(inventory, /\[data-inventario-table-retry\]/);
});

test('Reportes muestra carga, vacío confirmado y error recuperable sin borrar resultados previos', () => {
    assert.match(reportView, /id="reporteTablaEstado"[^>]*role="status"/);
    assert.match(reportView, /data-reporte-table-retry hidden/);
    assert.match(report, /emptyTable: ''/);
    assert.match(report, /zeroRecords: 'No se encontraron resultados\.'/);
    assert.match(report, /actualizarEstadoTablaReporte\('loading'/);
    assert.match(report, /actualizarEstadoTablaReporte\(inventarios\.length \? 'loaded' : 'empty'/);
    assert.match(report, /actualizarEstadoTablaReporte\('error'/);
    assert.match(report, /oLanguage\.sZeroRecords = inventarios\.length \? 'No se encontraron resultados\.' : ''/);
    assert.match(report, /\[data-reporte-table-retry\]/);
    assert.match(report, /table\.clear\(\)\.rows\.add\(inventarios\)/);
});

test('Movimientos expone estados separados para carga, vacío y error con reintento', () => {
    for (const id of ['estadoCargaMovimientos', 'estadoCargaPrestamos']) {
        assert.match(movementsView, new RegExp(`id="${id}"[^>]*role="status"[^>]*aria-busy="true"`));
    }
    assert.match(movements, /emptyTable: ''/);
    assert.match(movements, /function actualizarEstadoTablaMovimiento\(tipo, estado, mensaje = ''\)/);
    assert.match(movements, /actualizarEstadoTablaMovimiento\('movimientos', 'loading'/);
    assert.match(movements, /actualizarEstadoTablaMovimiento\('prestamos', 'loading'/);
    assert.match(movements, /actualizarEstadoTablaMovimiento\('movimientos', 'error'/);
    assert.match(movements, /actualizarEstadoTablaMovimiento\('prestamos', 'error'/);
    assert.match(movements, /oLanguage\.sZeroRecords = filas\.length \? 'No se encontraron movimientos\.' : ''/);
    assert.match(movements, /data-table-state-retry="movimientos"/);
});

test('las tablas de detalle cargadas bajo demanda no confunden una consulta pendiente con una tabla vacía', () => {
    assert.match(group, /language: \{ emptyTable: '' \}/);
    assert.equal((room.match(/language: \{ emptyTable: '' \}/g) || []).length, 2);
    assert.match(inventory, /emptyTable: ''/);
    assert.match(group, /if \(!Array\.isArray\(grupo\.bienes\)\)[\s\S]*estadoDetalleGrupo\('error'/);
    assert.match(room, /if \(!Array\.isArray\(sala\.bienes\) \|\| !Array\.isArray\(sala\.grupos\)\)[\s\S]*estadoDetalleSala\('error'/);
});
