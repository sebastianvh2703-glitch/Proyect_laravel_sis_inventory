const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/datatable.js', 'utf8');

function extractFunction(name) {
    const start = source.indexOf(`function ${name}(`);
    assert.notEqual(start, -1, `No se encontró ${name}`);
    const opening = source.indexOf(') {', start) + 2;
    let depth = 0;
    for (let index = opening; index < source.length; index++) {
        if (source[index] === '{') depth++;
        if (source[index] === '}') {
            depth--;
            if (depth === 0) return source.slice(start, index + 1);
        }
    }
    throw new Error(`No se pudo extraer ${name}`);
}

class Element {
    constructor(value = '') {
        this.value = value;
        this.hidden = false;
        this.disabled = false;
        this.textContent = '';
        this.innerHTML = '';
        this.dataset = {};
        this.attributes = {};
        this.children = [];
        this.listeners = {};
        this.classes = new Set();
        this.classList = {
            toggle: (name, force) => force ? this.classes.add(name) : this.classes.delete(name)
        };
    }
    addEventListener(name, callback) { (this.listeners[name] ||= []).push(callback); }
    dispatchEvent(event) { (this.listeners[event.type] || []).forEach(callback => callback(event)); }
    click() { this.dispatchEvent({ type: 'click' }); }
    setAttribute(name, value) { this.attributes[name] = value; }
    appendChild(child) { this.children.push(child); }
    replaceChildren(...children) { this.children = children; }
}

function createContext() {
    const names = [
        'data-card-grid', 'data-card-search', 'data-card-page-size', 'data-card-info',
        'data-card-pages', 'data-card-previous', 'data-card-next', 'data-card-status',
        'data-card-status-message', 'data-card-spinner', 'data-card-retry', 'data-card-filter', 'data-card-clear-filters'
    ];
    const controls = Object.fromEntries(names.map(name => [name, new Element(name === 'data-card-page-size' ? '2' : '')]));
    const root = new Element();
    root.dataset = { emptyMessage: 'No hay organizaciones.' };
    root.querySelector = selector => controls[selector.slice(1, -1)] || null;
    controls['data-card-filter'].dataset = { cardFilter: 'idProgramaEstudio' };
    root.querySelectorAll = selector => selector === '[data-card-filter]' ? [controls['data-card-filter']] : [];
    root.setAttribute = Element.prototype.setAttribute;
    const document = {
        querySelector: () => root,
        querySelectorAll: () => [root],
        createElement: () => new Element(),
        createTextNode: text => ({ textContent: text })
    };
    const context = vm.createContext({ document, activarTooltipsBootstrap: () => {}, Event: class { constructor(type) { this.type = type; } } });
    vm.runInContext(`${extractFunction('crearListadoTarjetas')}; this.crearListadoTarjetas = crearListadoTarjetas;`, context);
    return { context, root, controls };
}

const tick = () => new Promise(resolve => setImmediate(resolve));

test('el listado comparte búsqueda, selector, rango y paginación', async () => {
    const { context, controls } = createContext();
    const list = context.crearListadoTarjetas('#listado', {
        cargar: () => Promise.resolve([
            { nombre: 'Administración' }, { nombre: 'Contabilidad' }, { nombre: 'Desarrollo' }
        ]),
        textoBusqueda: row => row.nombre,
        renderizar: row => `<article>${row.nombre}</article>`
    });

    list.recargar();
    await tick();
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Administración</article><article>Contabilidad</article>');
    assert.equal(controls['data-card-info'].textContent, 'Mostrando 1–2 de 3 registros');
    assert.equal(controls['data-card-next'].disabled, false);

    controls['data-card-next'].click();
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Desarrollo</article>');
    assert.equal(controls['data-card-info'].textContent, 'Mostrando 3–3 de 3 registros');

    controls['data-card-search'].value = 'administracion';
    controls['data-card-search'].dispatchEvent({ type: 'input' });
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Administración</article>');
    assert.equal(controls['data-card-info'].textContent, 'Mostrando 1–1 de 1 registros');
});

test('el listado descarta respuestas atrasadas y conserva registros cuando falla la actualización', async () => {
    const { context, controls } = createContext();
    const solicitudes = [];
    const list = context.crearListadoTarjetas('#listado', {
        cargar: () => new Promise((resolve, reject) => solicitudes.push({ resolve, reject })),
        renderizar: row => `<article>${row.nombre}</article>`
    });

    list.recargar();
    list.recargar();
    solicitudes[1].resolve([{ nombre: 'Vigente' }]);
    await tick();
    solicitudes[0].resolve([{ nombre: 'Atrasada' }]);
    await tick();
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Vigente</article>');

    list.recargar();
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Vigente</article>');
    solicitudes[2].reject(new Error('fallo de red'));
    await tick();
    assert.equal(list.estado(), 'error');
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Vigente</article>');
    assert.equal(controls['data-card-retry'].hidden, false);
});

test('el filtro del módulo se combina con la búsqueda y recalcula el rango', async () => {
    const { context, controls } = createContext();
    const list = context.crearListadoTarjetas('#listado', {
        cargar: () => Promise.resolve([
            { nombre: 'Sala norte', idProgramaEstudio: 7 },
            { nombre: 'Sala sur', idProgramaEstudio: 8 }
        ]),
        textoBusqueda: row => row.nombre,
        renderizar: row => `<article>${row.nombre}</article>`
    });
    list.recargar();
    await tick();
    controls['data-card-search'].value = 'sur';
    controls['data-card-search'].dispatchEvent({ type: 'input' });
    controls['data-card-filter'].value = '8';
    controls['data-card-filter'].dispatchEvent({ type: 'change' });
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Sala sur</article>');
    assert.equal(controls['data-card-info'].textContent, 'Mostrando 1–1 de 1 registros');
    controls['data-card-clear-filters'].click();
    assert.equal(controls['data-card-search'].value, '');
    assert.equal(controls['data-card-filter'].value, '');
    assert.equal(controls['data-card-grid'].innerHTML, '<article>Sala norte</article><article>Sala sur</article>');
    assert.equal(controls['data-card-info'].textContent, 'Mostrando 1–2 de 2 registros');
});
