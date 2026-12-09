const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const sourcePath = path.join(__dirname, '../../public/js/modulos/movimientosBien.js');
const source = fs.readFileSync(sourcePath, 'utf8');
const readyHandler = source.indexOf('$(function () {');
assert.notEqual(readyHandler, -1, 'el módulo debe conservar su inicialización jQuery');

const helpers = {};
vm.runInNewContext(`${source.slice(0, readyHandler)}
globalThis.renderTextoMovimiento = renderTextoMovimiento;
globalThis.renderReferenciaMovimiento = renderReferenciaMovimiento;
globalThis.renderBienesMovimiento = renderBienesMovimiento;
globalThis.renderUbicacionMovimiento = renderUbicacionMovimiento;
globalThis.renderResponsablesMovimiento = renderResponsablesMovimiento;`, helpers);

test('escapa etiquetas, atributos de evento y caracteres HTML para mostrar como texto', () => {
    const contenido = `<img src="x" onerror='alert(1)'>& "texto"`;
    const resultado = helpers.renderTextoMovimiento(contenido, 'display');

    assert.equal(resultado, '&lt;img src=&quot;x&quot; onerror=&#39;alert(1)&#39;&gt;&amp; &quot;texto&quot;');
    assert.doesNotMatch(resultado, /<\/?[a-z][^>]*>/i);
    assert.match(resultado, /onerror=&#39;alert\(1\)&#39;/);
});

test('escapa descripciones, ubicaciones y responsables en las celdas compuestas', () => {
    const filas = [{
        bien: { descripcion: '<svg onload="alert(1)">' },
        nombreSalaOrigen: 'Sala & "A"',
        nombreSalaDestino: '<b>Destino</b>',
        nombrePersonalAnterior: "O'Brien",
        nombrePersonalNuevo: '<img src=x onerror=alert(1)>'
    }];

    const descripcion = helpers.renderBienesMovimiento(filas, 'display');
    const ubicaciones = helpers.renderUbicacionMovimiento(filas, 'display');
    const responsables = helpers.renderResponsablesMovimiento(filas, 'display');

    assert.match(descripcion, /&lt;svg onload=&quot;alert\(1\)&quot;&gt;/);
    assert.match(ubicaciones, /Sala &amp; &quot;A&quot;/);
    assert.match(ubicaciones, /&lt;b&gt;Destino&lt;\/b&gt;/);
    assert.match(responsables, /O&#39;Brien/);
    assert.match(responsables, /&lt;img src=x onerror=alert\(1\)&gt;/);
    for (const valor of [descripcion, ubicaciones, responsables]) {
        assert.doesNotMatch(valor, /<svg|<b>|<img/i);
    }
});

test('mantiene los valores originales para ordenamiento y búsqueda de DataTables', () => {
    const valor = '<b>texto</b> & dato';
    assert.equal(helpers.renderTextoMovimiento(valor, 'filter'), valor);
    assert.equal(helpers.renderTextoMovimiento(valor, 'sort'), valor);
    assert.equal(helpers.renderTextoMovimiento('ÁRBOL', 'sort'), 'arbol');
    assert.equal(helpers.renderBienesMovimiento([{ idBien: 1, bien: { descripcion: valor } }], 'filter'), `Bien #1 · ${valor}`);
    assert.equal(helpers.renderUbicacionMovimiento([{ nombreSalaOrigen: valor, nombreSalaDestino: 'Destino' }], 'filter'), `${valor} → Destino`);
});

test('las dos tablas conectan sus datos dinámicos a los renderizadores seguros', () => {
    assert.match(source, /data: 'nombreUsuario',[^\n]*render: \(v, type\) => renderTextoMovimiento/);
    assert.match(source, /data: 'referenciaDocumental',[^\n]*render: renderReferenciaMovimiento/);
    assert.match(source, /data: 'detalles',[^\n]*render: renderBienesMovimiento/);
    assert.match(source, /data: 'detalles',[^\n]*render: renderUbicacionMovimiento/);
    assert.match(source, /data: 'detalles',[^\n]*render: renderResponsablesMovimiento/);
    assert.match(source, /TablaEstandar\.boton\(\{ id, clase: 'btn-extender-prestamo'/);
    assert.match(source, /const notificarSeguro = \(tipo, mensaje\) => mostrarNotyf\(tipo, escapar\(mensaje\)\)/);
});
