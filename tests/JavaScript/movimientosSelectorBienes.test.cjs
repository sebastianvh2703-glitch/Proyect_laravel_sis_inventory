const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/modulos/movimientosBien.js'), 'utf8');
const vistaDir = path.join(__dirname, '../../resources/views');
const view = ['paginas/Mmovimientos.blade.php', 'partials/movimientos/modal-operacion.blade.php', 'partials/movimientos/selector-bienes.blade.php', 'partials/solicitudesBienForm.blade.php']
    .map(archivo => fs.readFileSync(path.join(vistaDir, archivo), 'utf8')).join('\n');
const readyHandler = source.indexOf('$(function () {');
const helpers = {};

vm.runInNewContext(`${source.slice(0, readyHandler)}
globalThis.normalizarBusquedaBien = normalizarBusquedaBien;
globalThis.filtrarBienesSelector = filtrarBienesSelector;
globalThis.actualizarSeleccionBien = actualizarSeleccionBien;
globalThis.crearEstadoSeleccionBien = crearEstadoSeleccionBien;
globalThis.estadoResultadosSelectorBien = estadoResultadosSelectorBien;`, helpers);

test('busca por CBI, código patrimonial, descripción, marca y modelo sin distinguir tildes ni mayúsculas', () => {
    const bienes = [
        { idBien: 1, cbi: 'CBI-ÁB12', descripcion: 'Mesa auxiliar' },
        { idBien: 2, codigoPatrimonial: 'PAT-0002', descripcion: 'Silla' },
        { idBien: 3, descripcion: 'Máquina de coser' },
        { idBien: 4, marca: 'Épson', descripcion: 'Impresora' },
        { idBien: 5, modelo: 'L3250', descripcion: 'Multifuncional' },
    ];

    for (const [termino, esperado] of [['ab12', 1], ['pat-0002', 2], ['maquina', 3], ['EPSON', 4], ['l3250', 5]]) {
        assert.deepEqual(
            JSON.parse(JSON.stringify(helpers.filtrarBienesSelector(bienes, termino).map(bien => bien.idBien))),
            [esperado],
            `La búsqueda «${termino}» debe encontrar el bien correcto`
        );
    }
});

test('mantiene la selección múltiple al filtrar, evita duplicados y permite quitar un bien', () => {
    const estado = helpers.crearEstadoSeleccionBien('multiple');
    estado.cambiar('10', true);
    estado.cambiar('20', true);
    estado.cambiar('10', true);

    assert.deepEqual(JSON.parse(JSON.stringify(estado.obtener())), ['10', '20']);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarBienesSelector([
        { idBien: 10, descripcion: 'Mesa' },
        { idBien: 20, descripcion: 'Silla' },
    ], 'silla').map(bien => bien.idBien))), [20]);
    assert.deepEqual(JSON.parse(JSON.stringify(estado.obtener())), ['10', '20']);

    estado.cambiar('10', false);
    assert.deepEqual(JSON.parse(JSON.stringify(estado.obtener())), ['20']);
});

test('respeta el máximo de 100 bienes y conserva la selección cuando se intenta excederlo', () => {
    const ids = Array.from({ length: 100 }, (_, indice) => String(indice + 1));
    const cambio = helpers.actualizarSeleccionBien(ids, '101', true, 'multiple', 100);

    assert.equal(cambio.excedido, true);
    assert.equal(cambio.ids.length, 100);
    assert.deepEqual(JSON.parse(JSON.stringify(cambio.ids)), ids);
    assert.equal(helpers.actualizarSeleccionBien(ids, '1', true, 'multiple', 100).excedido, false);
});

test('cada operación mantiene su propia selección y los selectores individuales conservan selección única', () => {
    const movimiento = helpers.crearEstadoSeleccionBien('multiple');
    const prestamo = helpers.crearEstadoSeleccionBien('multiple');
    const incidencia = helpers.crearEstadoSeleccionBien('single');

    movimiento.cambiar('10', true);
    prestamo.cambiar('20', true);
    incidencia.cambiar('30', true);
    incidencia.cambiar('40', true);

    assert.deepEqual(JSON.parse(JSON.stringify(movimiento.obtener())), ['10']);
    assert.deepEqual(JSON.parse(JSON.stringify(prestamo.obtener())), ['20']);
    assert.deepEqual(JSON.parse(JSON.stringify(incidencia.obtener())), ['40']);
});

test('distingue carga, error, lista vacía, búsqueda sin coincidencias y resultados', () => {
    assert.equal(helpers.estadoResultadosSelectorBien({ cargando: true }), 'Cargando bienes…');
    assert.match(helpers.estadoResultadosSelectorBien({ error: 'fallo' }), /Reintente/);
    assert.match(helpers.estadoResultadosSelectorBien({ total: 0 }), /No hay bienes disponibles/);
    assert.match(helpers.estadoResultadosSelectorBien({ total: 3, encontrados: 0, termino: 'xyz' }), /No se encontraron/);
    assert.equal(helpers.estadoResultadosSelectorBien({ total: 3, encontrados: 2, termino: 'mesa' }), '2 resultados disponibles.');
});

test('la vista crea selectores separados por operación y mantiene fuentes individuales para el payload existente', () => {
    const fuentes = [
        ['bienesMovimiento', 'multiple'],
        ['bienesPrestamo', 'multiple'],
        ['bienIncidencia', 'single'],
        ['bienEstadoOperativo', 'single'],
        ['bienReactivar', 'single'],
        ['filtroMovimientoBien', 'single'],
    ];
    for (const [id, modo] of fuentes) {
        const incluye = new RegExp(`'fuente' => '${id}'(?:(?!'modo' => 'multiple')[^\\n])*${modo === 'multiple' ? "'modo' => 'multiple'" : '\\]\\)'}`);
        assert.match(view, incluye, `${id} debe ser ${modo}`);
    }
    assert.match(view, /data-selector-modo="\{\{ \$modo \}\}"[^>]*data-selector-source="\{\{ \$fuente \}\}"[^>]*data-selector-label/);
    assert.match(view, /id="\{\{ \$fuente \}\}" class="selector-bienes__source"/);
    assert.match(source, /poblarSelectorBienes\('bienReactivar', datosBienes\.filter/);
    assert.match(source, /poblarSelectorBienes\('bienesMovimiento', datosBienes\)/);
    assert.match(source, /poblarSelectorBienes\('bienesPrestamo', datosBienes\)/);
    assert.match(source, /bienes: \$\('#bienesMovimiento'\)\.val\(\) \|\| \[\]/);
    assert.match(source, /bienes: \$\('#bienesPrestamo'\)\.val\(\) \|\| \[\]/);
});

test('la lista muestra estados accesibles y construye textos sin insertar HTML de los bienes', () => {
    assert.match(view, /data-selector-estado role="status" aria-live="polite"/);
    assert.match(view, /data-selector-busqueda placeholder="\{\{ \$placeholder \}\}"/);
    assert.match(view, /Buscar por CBI, código, descripción, marca o modelo/);
    assert.match(source, /encabezado\.textContent = `\$\{etiqueta\.codigo\}/);
    assert.match(source, /texto\.textContent = `\$\{etiqueta\.codigo\}/);
    assert.doesNotMatch(source, /selector-bienes[^\n]*innerHTML/);
});
