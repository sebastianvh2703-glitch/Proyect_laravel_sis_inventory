const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const contexto = { module: { exports: {} } };
vm.runInNewContext(fs.readFileSync('public/js/modulos/importacionBienesOperaciones.js', 'utf8'), contexto);
const operaciones = contexto.module.exports;
const interfaz = fs.readFileSync('public/js/modulos/importacionBienes.js', 'utf8');

test('limpia solo las filas alcanzadas tras una operación masiva y evita acumularlas', () => {
    const rows = [
        { key: 'visible-1', idProgramaEstudio: '1', idSala: '10', incluir: true, revisada: false },
        { key: 'visible-2', idProgramaEstudio: '1', idSala: '10', incluir: true, revisada: false },
        { key: 'oculta', idProgramaEstudio: '1', idSala: '10', incluir: true, revisada: false },
        { key: 'siguiente', idProgramaEstudio: '1', idSala: '10', incluir: true, revisada: false },
    ];
    const selected = new Set(['visible-1', 'visible-2', 'oculta']);
    const targets = operaciones.seleccionarObjetivos(rows, selected, rows.slice(0, 2), 0, 2, 'selected');
    operaciones.aplicar(targets, 'estado', '9', catalogos);
    operaciones.limpiarSeleccionDeFilas(selected, targets);
    assert.deepEqual([...selected], ['oculta']);
    assert.equal(rows[0].idEstado, '9');
    assert.equal(rows[1].idEstado, '9');
    selected.add('siguiente');
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, rows, 0, 4, 'selected').map(row => row.key), ['oculta', 'siguiente']);
});

test('la interfaz solo limpia selección después de aplicar el cambio masivo', () => {
    const applyBody = interfaz.slice(interfaz.indexOf('function aplicarMasivo'), interfaz.indexOf('function abrirEdicion'));
    assert.ok(applyBody.indexOf('operacionesMasivas.aplicar') < applyBody.indexOf('limpiarSeleccionDeFilas'));
    assert.match(interfaz, /try \{\s*aplicarMasivo\(campo, valor, objetivo\);\s*\} catch/);
    assert.match(interfaz, /#mensajeMasivo'\)\.text\('No se aplicó el cambio/);
});

test('un cambio masivo inválido no modifica parcialmente filas ni pierde el snapshot', () => {
    const rows = [fila('one'), fila('two')];
    const before = rows.map(row => ({ ...row }));
    assert.throws(() => operaciones.aplicar(rows, 'programa', '2', {
        salas: null, grupos: [], modelos: [],
    }));
    assert.deepEqual(rows, before);
});

test('cambiar el valor masivo conserva la selección y habilita Aplicar sin reconstruir opciones', () => {
    assert.match(interfaz, /\$\('#destinoMasivo, #campoMasivo'\)\.on\('change', actualizarOpcionesMasivas\)/);
    assert.match(interfaz, /\$\('#valorMasivo'\)\.on\('change', actualizarBotonAplicarMasivo\)/);
    assert.doesNotMatch(interfaz, /\$\('#valorMasivo'\)\.on\('change', actualizarOpcionesMasivas\)/);
    assert.match(interfaz, /const valor = \$\('#valorMasivo'\)\.val\(\);[\s\S]*?\$\('#aplicarMasivo'\)\.on\('click'/);
});

test('la interfaz transmite confirmación explícita y ofrece acciones inclusivas separadas de selección', () => {
    assert.match(interfaz, /operacionesMasivas\.serializarFila\(f, seleccionadas\.has\(f\.key\)\)/);
    assert.match(fs.readFileSync('public/js/modulos/importacionBienesOperaciones.js', 'utf8'), /confirmarObservaciones: Boolean\(fila\.confirmarObservaciones\)/);
    assert.match(interfaz, /Confirmo que revisé esta observación/);
    assert.match(interfaz, /#incluirListas/);
    assert.match(interfaz, /#excluirErrores/);
    assert.match(interfaz, /#excluirObservaciones/);
    assert.match(interfaz, /#seleccionarVisibles/);
    assert.match(interfaz, /#seleccionarFiltradas/);
});

test('normaliza S/N y vacíos como ausencia de CBI sin convertir otras variantes', () => {
    assert.equal(operaciones.normalizarCbiParaUnicidad(' S/N '), null);
    assert.equal(operaciones.normalizarCbiParaUnicidad(''), null);
    assert.equal(operaciones.normalizarCbiParaUnicidad('   '), null);
    assert.equal(operaciones.normalizarCbiParaUnicidad('s/n'), null);
    assert.equal(operaciones.normalizarCbiParaUnicidad('SN'), 'SN');
    assert.equal(operaciones.normalizarCbiParaUnicidad('S-N'), 'S-N');
    assert.equal(operaciones.normalizarCbiParaUnicidad('SIN NUMERO'), 'SIN NUMERO');
    assert.equal(operaciones.normalizarCbiParaUnicidad('SIN NÚMERO'), 'SIN NÚMERO');
});

test('la vista previa no convierte la ausencia de CBI en una observación que requiere confirmación', () => {
    const observaciones = interfaz.slice(
        interfaz.indexOf('function observacionesFila'),
        interfaz.indexOf('function estadoFila')
    );
    assert.ok(observaciones.length > 0);
    assert.doesNotMatch(observaciones, /CBI|codigoPatrimonial/);
    assert.match(observaciones, /estadoExcel/);
});

test('una repetición compatible se presenta como consolidación y no como error de duplicidad', () => {
    assert.equal(operaciones.requiereRevisionPorDuplicado(2, true), false);
    assert.equal(operaciones.requiereRevisionPorDuplicado(2, false), true);
    assert.equal(operaciones.requiereRevisionPorDuplicado(1, false), false);
    assert.match(interfaz, /requiereRevisionPorDuplicado\(duplicados\.get\(cbi\) \|\| 0, consolidable\)/);
    assert.match(interfaz, /texto: conjunto && resoluciones\.has\(conjunto\.id\) \? 'Resuelto · un bien' : 'Se consolidará en un bien'/);
    assert.match(interfaz, /\$\('#resumenBienesUnicos'\)\.text\(bienesUnicosListos\)/);
});

test('la compatibilidad del conjunto se calcula con los valores actuales editados', () => {
    const miembros = [
        { idProgramaEstudio: '1', idSala: '10', idTipo: '', idEstado: '2', idMarca: '', idModelo: '' },
        { idProgramaEstudio: '1', idSala: '10', idTipo: '5', idEstado: '2', idMarca: '3', idModelo: '7' },
    ];
    const campos = ['idProgramaEstudio', 'idSala', 'idTipo', 'idEstado', 'idMarca', 'idModelo'];
    assert.equal(operaciones.valoresCompartiblesActuales(miembros, campos), true);
    miembros[0].idModelo = '8';
    assert.equal(operaciones.valoresCompartiblesActuales(miembros, campos), false);
    assert.match(interfaz, /function compartirBienValido\(fila\)[\s\S]*?valoresCompartiblesActuales\(miembros/);
    assert.doesNotMatch(interfaz, /compartidoExcelCompatible|conflictoIdentidadExcel/);
    assert.match(interfaz, /const consolidable = compartirBienValido\(fila\)/);
    assert.match(interfaz, /function conjuntosConflictoIdentidad\(\)[\s\S]*?conflictosIdentidadActuales\(fila\)\.length > 0/);
});

test('las especificaciones secundarias se resuelven sin confundirlas con identidad y conservan la selección', () => {
    assert.match(interfaz, /function conflictosIdentidadActuales\(fila\)[\s\S]*?for \(const campo of \['descripcion', 'serieMedida', 'color'\]\)/);
    assert.match(interfaz, /function diferenciasSecundariasActuales\(miembros\)/);
    assert.match(interfaz, /seleccione en Resolver repetidos qué otras especificaciones conservar/);
    assert.match(interfaz, /class="form-select form-select-sm atributo-resolucion/);
    assert.match(interfaz, /atributosElegidos\[campo\] = opciones\[indice\]/);
    assert.match(interfaz, /fila\.valores\[campo\] = valor/);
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
    const selected = new Set(['a', 'b']);
    const filtered = [rows[1], rows[2], rows[3]];
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'selected').map(row => row.key), ['b']);
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'visible').map(row => row.key), ['b', 'c']);
    assert.deepEqual(operaciones.seleccionarObjetivos(rows, selected, filtered, 0, 2, 'filtered').map(row => row.key), ['b', 'c', 'd']);
});

test('la operación sobre seleccionadas conserva filas seleccionadas que el filtro oculta', () => {
    const rows = [fila('visible'), fila('oculta')];
    const selected = new Set(['visible', 'oculta']);
    const targets = operaciones.seleccionarObjetivos(rows, selected, [rows[0]], 0, 1, 'selected');
    operaciones.aplicar(targets, 'estado', '9', catalogos);
    operaciones.limpiarSeleccionDeFilas(selected, targets);
    assert.equal(rows[0].idEstado, '9');
    assert.equal(rows[1].idEstado, '3');
    assert.deepEqual([...selected], ['oculta']);
});

test('la selección de resultados filtrados conserva las selecciones fuera del filtro', () => {
    const selected = new Set(['fuera']);
    operaciones.seleccionarFiltradas(selected, [fila('a'), fila('b')]);
    assert.deepEqual([...selected].sort(), ['a', 'b', 'fuera']);
    operaciones.seleccionarFiltradas(selected, [fila('a')], false);
    assert.deepEqual([...selected].sort(), ['b', 'fuera']);
});

test('la inclusión masiva modifica solo las filas filtradas y conserva la selección independiente', () => {
    const rows = [fila('visible'), fila('other')];
    rows.forEach(row => { row.incluir = false; });
    const selected = new Set(['other']);
    const undo = operaciones.cambiarInclusion([rows[0]], true);
    assert.equal(rows[0].incluir, true);
    assert.equal(rows[1].incluir, false);
    assert.deepEqual([...selected], ['other']);
    operaciones.deshacer(undo);
    assert.equal(rows[0].incluir, false);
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

test('un cambio de fila invalida una confirmación humana anterior', () => {
    const row = { ...fila('ack'), confirmarObservaciones: true, valores: { descripcion: 'Antes', referencias: {} } };
    operaciones.aplicarEdicionFila(row, { valores: { descripcion: 'Después' } });
    assert.equal(row.confirmarObservaciones, false);
});

test('consume sugerencias normalizadas por el servidor y asigna solo una coincidencia única', () => {
    const row = {
        original: { descripcion: 'CASE' }, idTipo: '', idMarca: '', idModelo: '',
        sugerenciasCatalogoInicial: {
            tipo: { estado: 'unica', id: 1 },
            marca: { estado: 'aproximada', id: 2 },
            modelo: { estado: 'ambigua', id: null },
        },
    };
    const sugerencias = operaciones.sugerirCatalogos(row, {});
    assert.equal(sugerencias.tipo, 'unica');
    assert.equal(sugerencias.marca, 'aproximada');
    assert.equal(sugerencias.modelo, 'ambigua');
    assert.equal(row.idTipo, '1');
    assert.equal(row.idMarca, '');
    assert.equal(row.idModelo, '');
    assert.equal(row.original.descripcion, 'CASE');
});

test('no asigna el tipo ante sugerencias ausentes, aproximadas o ambiguas', () => {
    ['ninguna', 'vacio', 'aproximada', 'ambigua'].forEach(estado => {
        const row = { idTipo: '', sugerenciasCatalogoInicial: { tipo: { estado, id: estado === 'aproximada' ? 5 : null } } };
        assert.equal(operaciones.sugerirCatalogos(row, {}).tipo, estado);
        assert.equal(row.idTipo, '');
    });
});

test('el cambio de descripción requiere selección explícita del tipo en la interfaz', () => {
    assert.match(interfaz, /\$\('#editar_descripcion'\)\.on\('input',[\s\S]*?sugerenciaTipoEnEdicion = 'pendiente'/);
    assert.match(interfaz, /if \(!tipoManualEnEdicion\) \{[\s\S]*?\$\('#editar_idTipo'\)\.val\(''\)/);
    assert.doesNotMatch(interfaz, /coincidenciasCatalogo|sugerirTipo/);
});

test('asigna marca y modelo solo desde sugerencias únicas del servidor', () => {
    const fila = {
        idTipo: '', idMarca: '', idModelo: '',
        sugerenciasCatalogoInicial: {
            tipo: { estado: 'unica', id: 2 }, marca: { estado: 'unica', id: 4 },
            modelo: { estado: 'unica', id: 5 },
        },
    };
    const sugerencias = operaciones.sugerirCatalogos(fila, {});
    assert.equal(sugerencias.tipo, 'unica');
    assert.equal(sugerencias.marca, 'unica');
    assert.equal(sugerencias.modelo, 'unica');
    assert.equal(fila.idMarca, '4');
    assert.equal(fila.idModelo, '5');
});

test('un modelo con marca pendiente o coincidencia ambigua no se selecciona automáticamente', () => {
    const fila = { idTipo: '', idMarca: '', idModelo: '', sugerenciasCatalogoInicial: {
        marca: { estado: 'ninguna' }, modelo: { estado: 'marca_pendiente' },
    } };
    const sugerencias = operaciones.sugerirCatalogos(fila, {});
    assert.equal(sugerencias.modelo, 'marca_pendiente');
    fila.sugerenciasCatalogoInicial.modelo = { estado: 'ambigua', id: null };
    assert.equal(operaciones.sugerirCatalogos(fila, {}).modelo, 'ambigua');
    assert.equal(fila.idModelo, '');
});

test('reconoce marcadores ausentes de modelo sin normalizar CBI SN o S-N', () => {
    ['S/M', ' s/n ', 'NO TIENE', 'Sin modelo', 'N/A', '-'].forEach(valor => assert.equal(operaciones.esModeloAusente(valor), true));
    assert.equal(operaciones.esModeloAusente('HP 24h'), false);
    assert.equal(operaciones.normalizarCbiParaUnicidad('SN'), 'SN');
    assert.equal(operaciones.normalizarCbiParaUnicidad('S-N'), 'S-N');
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

test('the preview displays missing-value markers and keeps raw source fields available', () => {
    assert.match(interfaz, /fila\.valores\.cbi \|\| 'S\/N'/);
    assert.match(interfaz, /fila\.valores\.codigoPatrimonial \|\| 'S\/N'/);
    assert.match(interfaz, /fila\.original\.marcaOriginal \|\| 'S\/M'/);
    assert.match(interfaz, /fila\.original\.modeloOriginal \|\| 'S\/M'/);
    assert.match(interfaz, /marcaOriginalFuente/);
    assert.match(interfaz, /modeloOriginalFuente/);
    assert.match(interfaz, /bloque \$\{fila\.bloqueOrigen/);
});

test('preserva COD. PATR. y CBI al preparar la fila y serializar el payload', () => {
    const origen = {
        key: 'fila-196', hojaOrigen: 'lab 01 2026', filaOrigen: 196, bloqueOrigen: 2,
        original: {
            cbi: '266590', codigoPatrimonial: '53874', codigoPatrimonialFuente: '53874',
            descripcion: 'MONITOR', referencias: { 2025: '0001' },
        },
    };
    const fila = operaciones.crearFilaEditable(origen, '7');
    const payload = operaciones.serializarFila(fila, true);
    assert.equal(fila.valores.cbi, '266590');
    assert.equal(fila.valores.codigoPatrimonial, '53874');
    assert.equal(fila.valores.codigoPatrimonialFuente, '53874');
    assert.equal(fila.idProgramaEstudio, '7');
    assert.equal(payload.valores.cbi, '266590');
    assert.equal(payload.valores.codigoPatrimonial, '53874');
    assert.equal(payload.seleccionada, true);

    const sinIdentificadores = operaciones.crearFilaEditable({
        key: 'fila-201', original: { cbi: 'S/N', codigoPatrimonial: null, codigoPatrimonialFuente: 'S/N', referencias: {} },
    });
    const payloadSinIdentificadores = operaciones.serializarFila(sinIdentificadores);
    assert.equal(payloadSinIdentificadores.valores.cbi, 'S/N');
    assert.equal(payloadSinIdentificadores.valores.codigoPatrimonial, null);
    assert.equal(payloadSinIdentificadores.valores.codigoPatrimonialFuente, 'S/N');
});

test('la vista previa identifica grupos por sala y recalcula su estado al cambiar la sala', () => {
    assert.match(interfaz, /function estadoGrupo\(fila\)/);
    assert.match(interfaz, /grupoDetectado/);
    assert.match(interfaz, /gruposParaRevision/);
    assert.match(interfaz, /String\(grupo\.idSala\) === String\(fila\.idSala\)/);
    assert.match(interfaz, /Se reutilizará/);
    assert.match(interfaz, /Se creará al importar/);
    assert.match(interfaz, /Pendiente: seleccione sala/);
    assert.match(interfaz, /\$\('#editar_idSala'\)\.on\('change', function \(\)/);
});

test('la vista previa explica bienes compartidos, fila principal, asociaciones y unidades físicas', () => {
    assert.match(interfaz, /function resumenBienCompartido\(fila\)/);
    assert.match(interfaz, /Fila principal/);
    assert.match(interfaz, /Asociación adicional/);
    assert.match(interfaz, /\$\{miembros\.length\} filas se consolidarán en un bien/);
    assert.match(interfaz, /Posible bien compartido/);
    assert.match(interfaz, /Advertencia de ubicación/);
    assert.match(interfaz, /Ubicación por resolver/);
});

test('el modal agrupa conflictos de identidad y muestra trazabilidad sin ofrecer una fusión automática', () => {
    assert.match(interfaz, /function conjuntosConflictoIdentidad\(\)/);
    assert.match(interfaz, /conflictosIdentidad\.forEach/);
    assert.match(interfaz, /Requiere revisión de filas/);
    assert.match(interfaz, /Corrija las filas o excluya las que no correspondan/);
    assert.match(interfaz, /origenesConjunto\(conflicto\.miembros\)/);
    assert.match(interfaz, /catalogosCompartibles\(fila\)/);
    assert.match(interfaz, /function conflictosIdentidadActuales\(fila\)/);
    assert.match(interfaz, /Diferencias en \$\{conflictosIdentidad\.join\(', '\)\}/);
    assert.match(interfaz, /serieMedida: \['', 'S\/N', 'S\/C', 'N\/A', 'NO APLICA', '-'\]/);
});
