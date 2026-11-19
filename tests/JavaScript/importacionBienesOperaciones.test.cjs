const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const contexto = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync('public/js/modulos/importacionBienesOperaciones.js', 'utf8'), contexto);
const operaciones = contexto.module.exports;
const interfaz = fs.readFileSync('public/js/modulos/importacionBienes.js', 'utf8');

test('cambiar el valor masivo conserva la selección y habilita Aplicar sin reconstruir opciones', () => {
    assert.match(interfaz, /\$\('#destinoMasivo, #campoMasivo'\)\.on\('change', actualizarOpcionesMasivas\)/);
    assert.match(interfaz, /\$\('#valorMasivo'\)\.on\('change', actualizarBotonAplicarMasivo\)/);
    assert.doesNotMatch(interfaz, /\$\('#valorMasivo'\)\.on\('change', actualizarOpcionesMasivas\)/);
    assert.match(interfaz, /const valor = \$\('#valorMasivo'\)\.val\(\);[\s\S]*?\$\('#aplicarMasivo'\)\.on\('click'/);
});

function fila(key) {
    return {
        key, idProgramaEstudio: '1', idSala: '10', idTipo: '2', idEstado: '3',
        idMarca: '4', idModelo: '5', idGrupo: '6', incluir: true, revisada: false,
    };
}

const catalogos = {
    salas: [{ idSala: 10, idProgramaEstudio: 1 }, { idSala: 20, idProgramaEstudio: 2 }],
    grupos: [{ idGrupo: 6, idSala: 10 }, { idGrupo: 7, idSala: 20 }],
    modelos: [{ idModelo: 5, idMarca: 4 }, { idModelo: 8, idMarca: 9 }],
};

test('selecciona objetivos seleccionados, visibles o todos los filtrados', () => {
    const rows = [fila('a'), fila('b'), fila('c'), fila('d')];
    const selected = new Set(['a']);
    const filtered = [rows[1], rows[2], rows[3]];
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'selected').map(row => row.key), ['a']);
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'visible').map(row => row.key), ['b', 'c']);
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'filtered').map(row => row.key), ['b', 'c', 'd']);
});

test('la selección de resultados filtrados conserva las selecciones fuera del filtro', () => {
    const selected = new Set(['fuera']);
    operaciones.seleccionarFiltradas(selected, [fila('a'), fila('b')]);
    assert.deepEqual([...selected].sort(), ['a', 'b', 'fuera']);
    operaciones.seleccionarFiltradas(selected, [fila('a')], false);
    assert.deepEqual([...selected].sort(), ['b', 'fuera']);
});

test('aplica masivamente cada campo explícito y mantiene intactos los demás', () => {
    const cases = [
        ['programa', '2', 'idProgramaEstudio'], ['sala', '20', 'idSala'], ['tipo', '12', 'idTipo'],
        ['estado', '13', 'idEstado'], ['marca', '14', 'idMarca'], ['modelo', '15', 'idModelo'], ['grupo', '16', 'idGrupo'],
    ];
    cases.forEach(([field, value, property]) => {
        const row = fila(field);
        const before = { ...row };
        operaciones.aplicar([row], field, value, catalogos);
        assert.equal(row[property], value, `${field} se asigna`);
        assert.equal(row.revisada, true);
        if (field !== 'programa' && field !== 'sala' && field !== 'marca') {
            Object.keys(before).filter(key => key !== property && key !== 'revisada').forEach(key => assert.equal(row[key], before[key]));
        }
    });
});

test('limpia sala y grupo incompatibles al cambiar programa o sala', () => {
    const row = fila('dep');
    operaciones.aplicar([row], 'programa', '2', catalogos);
    assert.equal(row.idProgramaEstudio, '2');
    assert.equal(row.idSala, '');
    assert.equal(row.idGrupo, '');
    row.idSala = '10'; row.idGrupo = '6';
    operaciones.aplicar([row], 'sala', '20', catalogos);
    assert.equal(row.idSala, '20');
    assert.equal(row.idGrupo, '');
});

test('excluye en masa y deshace la última operación sin cambiar otros campos', () => {
    const row = fila('undo');
    const original = { ...row };
    const undo = operaciones.excluir([row]);
    assert.equal(row.incluir, false);
    assert.equal(row.revisada, true);
    operaciones.deshacer(undo);
    assert.deepEqual(row, original);
});

test('sugiere CASE, MONITOR, TECLADO y MOUSE con normalización de mayúsculas y espacios', () => {
    const tipos = ['CASE', 'MONITOR', 'TECLADO', 'MOUSE'].map((nombre, index) => ({ idTipo: index + 1, nombre }));
    const originales = ['  cAsE  ', 'monitor', 'TECLADO', ' mouse '];
    originales.forEach((descripcion, index) => {
        const row = { original: { descripcion }, idTipo: '', idMarca: '', idModelo: '' };
        const sugerencias = operaciones.sugerirCatalogos(row, { tipos });
        assert.equal(sugerencias.tipo, 'unica');
        assert.equal(row.idTipo, String(index + 1));
        assert.equal(row.original.descripcion, descripcion);
    });
});

test('no asigna tipo si falta, está vacío o hay coincidencias normalizadas ambiguas', () => {
    const tipos = [
        { idTipo: 1, nombre: 'Monitor' },
        { idTipo: 2, nombre: ' MONITOR  ' },
    ];
    const ambigua = { original: { descripcion: 'monitor' }, idTipo: '' };
    assert.equal(operaciones.sugerirCatalogos(ambigua, { tipos }).tipo, 'ambigua');
    assert.equal(ambigua.idTipo, '');

    const faltante = { original: { descripcion: 'CASE' }, idTipo: '' };
    assert.equal(operaciones.sugerirCatalogos(faltante, { tipos }).tipo, 'ninguna');
    assert.equal(faltante.idTipo, '');

    const vacia = { original: { descripcion: '  ' }, idTipo: '' };
    assert.equal(operaciones.sugerirCatalogos(vacia, { tipos }).tipo, 'vacio');
    assert.equal(vacia.idTipo, '');
});

test('al cambiar la descripción actualiza una sugerencia automática y deja intacta una asignación manual', () => {
    const tipos = [{ idTipo: 1, nombre: 'MONITOR' }, { idTipo: 2, nombre: 'TECLADO' }];
    const automatica = { original: { descripcion: 'MONITOR' }, idTipo: '1' };
    assert.equal(operaciones.sugerirTipo(automatica, 'TECLADO', tipos).estado, 'unica');
    assert.equal(automatica.idTipo, '2');
    assert.equal(operaciones.sugerirTipo(automatica, 'DESCONOCIDO', tipos).estado, 'ninguna');
    assert.equal(automatica.idTipo, '');

    const manual = { original: { descripcion: 'MONITOR' }, idTipo: '9', tipoAsignadoManualmente: true };
    operaciones.sugerirTipo(manual, 'TECLADO', tipos);
    assert.equal(manual.idTipo, '9');
});

test('sugiere marca y modelo solo si cada coincidencia es única y el modelo pertenece a la marca', () => {
    const marcas = [{ idMarca: 4, nombre: 'DELL' }];
    const modelos = [{ idModelo: 5, idMarca: 4, nombre: 'OptiPlex' }, { idModelo: 6, idMarca: 9, nombre: 'OptiPlex' }];
    const fila = { original: { descripcion: 'Monitor', marcaOriginal: ' dell ', modeloOriginal: 'OPTIPLEX' }, idTipo: '', idMarca: '', idModelo: '' };
    const sugerencias = operaciones.sugerirCatalogos(fila, { tipos: [{ idTipo: 2, nombre: 'MONITOR' }], marcas, modelos });
    assert.equal(sugerencias.tipo, 'unica');
    assert.equal(sugerencias.marca, 'unica');
    assert.equal(sugerencias.modelo, 'unica');
    assert.equal(fila.idMarca, '4');
    assert.equal(fila.idModelo, '5');
});

test('un modelo con coincidencia ambigua no se selecciona automáticamente', () => {
    const fila = { original: { descripcion: '', marcaOriginal: 'Dell', modeloOriginal: 'X' }, idTipo: '', idMarca: '', idModelo: '' };
    const sugerencias = operaciones.sugerirCatalogos(fila, {
        marcas: [{ idMarca: 1, nombre: 'Dell' }],
        modelos: [{ idModelo: 2, idMarca: 1, nombre: 'X' }, { idModelo: 3, idMarca: 1, nombre: ' x ' }],
    });
    assert.equal(sugerencias.modelo, 'ambigua');
    assert.equal(fila.idModelo, '');
});

test('guardar la revisión actualiza la fila sin cambiar filtros ni selección múltiple', () => {
    const row = { ...fila('edit'), valores: { cbi: '00001234', descripcion: 'Original', referencias: { 2025: '000001' } } };
    const selected = new Set(['edit', 'otra']);
    const filters = { sheet: 'MODULO I', query: 'monitor', page: 3 };
    operaciones.aplicarEdicionFila(row, {
        idTipo: 12,
        valores: { descripcion: 'Corregida', codigoPatrimonial: '000045', ref_2025: '000002' },
    });
    assert.equal(row.idTipo, '12');
    assert.equal(row.valores.descripcion, 'Corregida');
    assert.equal(row.valores.cbi, '00001234');
    assert.equal(row.valores.referencias[2025], '000002');
    assert.equal(row.revisada, true);
    assert.deepEqual([...selected], ['edit', 'otra']);
    assert.deepEqual(filters, { sheet: 'MODULO I', query: 'monitor', page: 3 });
});
