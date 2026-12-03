const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/modulos/alcanceBienes.js', 'utf8');

class FakeElement {
    constructor(tag = 'div', attrs = {}) {
        this.tag = tag;
        this.attrs = { ...attrs };
        this.classes = new Set(String(attrs.class || '').split(/\s+/).filter(Boolean));
        this.props = { ...attrs };
        this.value = attrs.value ?? '';
        this.rawText = attrs.text ?? '';
        this.children = [];
        this.handlers = {};
        this.parent = null;
        this.connected = true;
    }
}

class Deferred {
    constructor() { this.doneHandlers = []; this.failHandlers = []; this.alwaysHandlers = []; this.settled = false; }
    done(handler) { this.doneHandlers.push(handler); return this; }
    fail(handler) { this.failHandlers.push(handler); return this; }
    always(handler) { this.alwaysHandlers.push(handler); return this; }
    abort() { this.aborted = true; return this; }
    resolve(value) {
        if (this.settled) return;
        this.settled = true;
        this.doneHandlers.forEach(handler => handler(value));
        this.alwaysHandlers.forEach(handler => handler());
    }
    reject(value = {}) {
        if (this.settled) return;
        this.settled = true;
        this.failHandlers.forEach(handler => handler(value));
        this.alwaysHandlers.forEach(handler => handler());
    }
}

function crearEntorno() {
    const elementos = new Map();
    const todos = [];
    const delegados = [];
    const solicitudesGet = [];
    const solicitudesPost = [];
    const mensajes = [];
    const modalInstances = new Map();

    function registrar(elemento) { if (!todos.includes(elemento)) todos.push(elemento); return elemento; }
    function getById(id) {
        if (!elementos.has(id)) elementos.set(id, registrar(new FakeElement('div', { id })));
        return elementos.get(id);
    }
    function crear(tag, attrs = {}) { return registrar(new FakeElement(tag, attrs)); }
    function textOf(elemento) { return elemento.rawText + elemento.children.filter(child => child.connected).map(textOf).join(''); }
    function descendientes(elemento) { return elemento.children.flatMap(hijo => [hijo, ...descendientes(hijo)]); }
    function coincide(elemento, selector) {
        if (!elemento.connected) return false;
        if (selector === 'option:not(:first)') return elemento.tag === 'option' && elemento.parent?.children.filter(child => child.tag === 'option')[0] !== elemento;
        const checked = selector.endsWith(':checked');
        const base = checked ? selector.slice(0, -8) : selector;
        if (base.startsWith('.')) return elemento.classes.has(base.slice(1)) && (!checked || elemento.props.checked === true);
        if (base.startsWith('#')) return elemento.attrs.id === base.slice(1);
        return false;
    }
    function seleccionar(selector) {
        if (selector === document) return [document];
        if (selector instanceof FakeElement) return [selector];
        if (typeof selector !== 'string') return [];
        if (selector.startsWith('<')) return [crear(selector.match(/^<([a-z0-9]+)/i)?.[1] || 'div')];
        const grupos = selector.split(',').map(item => item.trim());
        if (grupos.length === 1 && grupos[0].startsWith('#')) return [getById(grupos[0].slice(1))];
        return [...new Set(todos.filter(elemento => grupos.some(grupo => coincide(elemento, grupo))))];
    }
    function detach(elemento) {
        elemento.connected = false;
        elemento.children.forEach(detach);
        if (elemento.parent) elemento.parent.children = elemento.parent.children.filter(child => child !== elemento);
    }
    function appendNode(parent, child) {
        child.parent = parent;
        child.connected = true;
        parent.children.push(child);
    }
    function dispatch(elemento, event) {
        (elemento.handlers[event] || []).forEach(handler => handler.call(elemento));
        delegados.filter(entry => entry.event === event).forEach(entry => {
            const selectors = entry.selector.split(',').map(item => item.trim());
            if (selectors.some(selector => selector.startsWith('#listaDependenciasBienes') && elemento.classes.has('dependencia-bien')
                || selector.startsWith('#listaAccionesBienes') && elemento.classes.has('accion-bien'))) {
                entry.handler.call(elemento);
            }
        });
    }

    class Wrapper {
        constructor(items) { this.items = items; this.length = items.length; this.items.forEach((item, index) => { this[index] = item; }); }
        append(child) {
            this.items.forEach(parent => {
                if (child instanceof Wrapper) child.items.forEach(elemento => { elemento.parent = parent; elemento.connected = true; parent.children.push(elemento); });
                else if (typeof child === 'string') parent.rawText += child;
            });
            return this;
        }
        empty() { this.items.forEach(parent => { parent.children.forEach(detach); parent.children = []; parent.rawText = ''; }); return this; }
        remove() { this.items.forEach(detach); return this; }
        find(selector) {
            const matches = this.items.flatMap(parent => descendientes(parent).filter(elemento => coincide(elemento, selector)));
            return new Wrapper([...new Set(matches)]);
        }
        on(event, selectorOrHandler, maybeHandler) {
            if (this.items[0] === document) delegados.push({ event, selector: selectorOrHandler, handler: maybeHandler });
            else this.items.forEach(elemento => { (elemento.handlers[event] ||= []).push(selectorOrHandler); });
            return this;
        }
        val(value) {
            if (value === undefined) return this.items[0]?.value ?? '';
            this.items.forEach(elemento => { elemento.value = value; });
            return this;
        }
        prop(name, value) {
            if (value === undefined) return this.items[0]?.props[name];
            this.items.forEach(elemento => { elemento.props[name] = value; });
            return this;
        }
        attr(name, value) {
            if (value === undefined) return this.items[0]?.attrs[name];
            this.items.forEach(elemento => {
                elemento.attrs[name] = value;
                if (name === 'class') elemento.classes = new Set(String(value).split(/\s+/).filter(Boolean));
            });
            return this;
        }
        text(value) {
            if (value === undefined) return this.items[0] ? textOf(this.items[0]) : '';
            this.items.forEach(elemento => { elemento.children.forEach(detach); elemento.children = []; elemento.rawText = String(value); });
            return this;
        }
        addClass(value) { this.items.forEach(el => String(value).split(/\s+/).forEach(clase => el.classes.add(clase))); return this; }
        removeClass(value) { this.items.forEach(el => String(value || '').split(/\s+/).forEach(clase => el.classes.delete(clase))); return this; }
        toggleClass(value, state) {
            this.items.forEach(el => {
                const add = state === undefined ? !el.classes.has(value) : Boolean(state);
                if (add) el.classes.add(value); else el.classes.delete(value);
            });
            return this;
        }
        each(callback) { this.items.forEach((el, index) => callback.call(el, index, el)); return this; }
        map(callback) { return { get: () => this.items.map((el, index) => callback(index, el)) }; }
    }

    function $(selector, attrs) {
        if (typeof selector === 'function') { selector(); return new Wrapper([]); }
        if (typeof selector === 'string' && selector.startsWith('<')) {
            const element = crear(selector.match(/^<([a-z0-9]+)/i)?.[1] || 'div', attrs || {});
            if (attrs?.text !== undefined) element.rawText = String(attrs.text);
            return new Wrapper([element]);
        }
        return new Wrapper(seleccionar(selector));
    }
    $.get = (...args) => { const request = new Deferred(); solicitudesGet.push({ args, request }); return request; };
    $.post = (...args) => { const request = new Deferred(); solicitudesPost.push({ args, request }); return request; };

    const window = {
        accionesBienesDisponibles: [
            'entregar', 'trasladar', 'asignar_responsable', 'prestar', 'extender_prestamo', 'devolver', 'reactivar',
            'cambiar_estado_operativo', 'registrar_incidencia', 'corregir', 'inventariar'
        ],
        alcanceBienesUrls: { usuarios: '/usuarios', dependencias: '/dependencias', obtener: '/obtener', guardar: '/guardar' },
        bootstrap: { Modal: { getOrCreateInstance(node) {
            if (!modalInstances.has(node)) modalInstances.set(node, {
                visible: false,
                show() { this.visible = true; },
                hide() { this.visible = false; dispatch(node, 'hidden.bs.modal'); }
            });
            return modalInstances.get(node);
        } } }
    };
    const document = { getElementById: getById };
    // Reproduce la jerarquía relevante del Blade para que find() y los eventos
    // delegados operen sobre los mismos contenedores que en el navegador.
    const userSelect = getById('usuarioAlcanceBienes');
    userSelect.value = '';
    appendNode(userSelect, crear('option', { value: '' }));
    const summary = getById('resumenUsuarioAlcance');
    ['resumenNombreAlcance', 'resumenRolAlcance', 'resumenEstadoCuentaAlcance', 'avisoCuentaInhabilitadaAlcance', 'cantidadProgramasAlcance', 'tipoProgramasAlcance', 'cantidadDependenciasAlcance', 'tipoDependenciasAlcance', 'cantidadAccionesAlcance', 'tipoAccionesAlcance'].forEach(id => appendNode(summary, getById(id)));
    const content = getById('contenidoAutorizacionesAlcance');
    const actionList = getById('listaAccionesBienes');
    ['accionesGrupoBienes', 'accionesGrupoPrestamos', 'accionesGrupoIncidencias', 'accionesGrupoInventarios'].forEach(id => appendNode(actionList, getById(id)));
    ['listaProgramasAlcance', 'listaDependenciasBienes', 'listaDependenciasHistoricas', 'avisoRolImplicitoAlcance', 'mensajeRolAccionesAlcance', 'listaAccionesBienes', 'estadoCambiosAlcance', 'detalleCambiosAlcance', 'guardarAlcanceBienes'].forEach(id => appendNode(content, getById(id)));
    summary.props.hidden = true;
    content.props.hidden = true;
    getById('avisoCuentaInhabilitadaAlcance').props.hidden = true;
    getById('avisoCuentaInhabilitadaAlcance').rawText = 'La cuenta está inhabilitada. Sus autorizaciones no habilitan el acceso mientras la cuenta, su Personal o su rol sigan inactivos.';
    getById('avisoRolImplicitoAlcance').props.hidden = true;
    getById('mensajeRolAccionesAlcance').props.hidden = true;
    getById('modalConfirmarCambiosAlcance').props.hidden = true;
    getById('guardarAlcanceBienes').props.disabled = true;
    vm.runInNewContext(source, { $, window, document, mostrarNotyf: (_type, message) => mensajes.push(message), console });

    const usuarios = [
        { idUsuario: 1, nickname: 'admin', personal: 'Ana Administradora', rol: 'Administrador', cuentaHabilitada: true },
        { idUsuario: 2, nickname: 'coordinador', personal: 'Carlos Coordinador', rol: 'Coordinador de Area', cuentaHabilitada: true },
        { idUsuario: 3, nickname: 'asistente', personal: 'Sofía Asistente', rol: 'Asistente de Sala', cuentaHabilitada: true },
        { idUsuario: 4, nickname: 'consulta', personal: 'Tania Consulta', rol: 'Consulta', cuentaHabilitada: true },
        { idUsuario: 5, nickname: 'inactivo', personal: 'Usuario Inactivo', rol: 'Asistente de Sala', cuentaHabilitada: false }
    ];
    const deps = [{ idDependencia: 21, nombre: 'Archivo Central' }, { idDependencia: 22, nombre: 'Biblioteca' }];

    function selectUser(id) { const node = getById('usuarioAlcanceBienes'); node.value = id === null ? '' : String(id); dispatch(node, 'change'); }
    function checkbox(className, value) { return todos.find(el => el.connected && el.classes.has(className) && String(el.value) === String(value)); }
    function check(className, value, checked = true) {
        const node = checkbox(className, value);
        assert.ok(node, `No se encontró ${className}=${value}`);
        node.props.checked = checked;
        dispatch(node, 'change');
    }
    function click(id) { dispatch(getById(id), 'click'); }
    function completeOptions(order = ['users', 'deps']) {
        const resolveUsers = () => solicitudesGet.find(item => item.args[0] === '/usuarios' && !item.request.settled)?.request.resolve({ listar: usuarios });
        const resolveDeps = () => solicitudesGet.find(item => item.args[0] === '/dependencias' && !item.request.settled)?.request.resolve({ listar: deps });
        order.forEach(item => item === 'users' ? resolveUsers() : resolveDeps());
    }
    function requestForUser(id) { return solicitudesGet.filter(item => item.args[0] === '/obtener').at(-1)?.request; }
    function loadUser(id, data = {}) {
        selectUser(id);
        const request = requestForUser(id);
        request.resolve({ dependencias: [], acciones: [], programas: [], programasAsignados: data.programas || [], programasDetalle: [], dependenciasHistoricas: [], rol: usuarios.find(user => user.idUsuario === id)?.rol, cuentaHabilitada: true, ...data });
        return request;
    }
    function save() { click('guardarAlcanceBienes'); }
    function confirmSave() { click('confirmarGuardarAlcance'); }
    function isDisabled(id) { return getById(id).props.disabled === true; }
    function isVisible(id) { return getById(id).props.hidden !== true; }
    function text(id) { return new Wrapper([getById(id)]).text(); }
    function inputs(clase) { return todos.filter(el => el.connected && el.classes.has(clase)); }

    return { $, window, document, todos, usuarios, mensajes, solicitudesGet, solicitudesPost, modalInstances, completeOptions, selectUser, requestForUser, loadUser, check, click: id => dispatch(getById(id), 'click'), save, confirmSave, isDisabled, isVisible, text, inputs };
}

test('programas se presentan por nombre en solo lectura y dependencias históricas quedan separadas', () => {
    const e = crearEntorno();
    e.completeOptions(['deps', 'users']);
    e.loadUser(3, {
        programas: [301],
        programasDetalle: [{ idProgramaEstudio: 301, nombre: 'Gestión Pública', estado: 'Activo' }],
        dependencias: [21],
        dependenciasHistoricas: [{ idDependencia: 22, nombre: 'Biblioteca Antigua', estado: 'Eliminada lógicamente' }],
        acciones: ['prestar']
    });

    assert.match(e.text('listaProgramasAlcance'), /Gestión Pública/);
    assert.doesNotMatch(e.text('listaProgramasAlcance'), /301/);
    assert.equal(e.inputs('dependencia-bien').length, 2);
    assert.equal(e.inputs('dependencia-bien').find(input => input.value === '21').props.checked, true);
    assert.match(e.text('listaDependenciasHistoricas'), /Biblioteca Antigua/);
    assert.match(e.text('listaDependenciasHistoricas'), /Eliminada lógicamente/);
    assert.match(e.text('listaDependenciasHistoricas'), /no conceden acceso/);
});

test('Administrador ve ámbito y acciones implícitos sin controles individuales ni opción de guardado', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(1, {
        programas: [11, 12],
        programasAsignados: [11],
        programasDetalle: [{ idProgramaEstudio: 11, nombre: 'Programa Uno', estado: 'Activo' }],
        acciones: ['prestar']
    });

    assert.match(e.text('avisoRolImplicitoAlcance'), /acceso institucional implícito/);
    assert.equal(e.inputs('accion-bien').length, 0);
    assert.equal(e.inputs('dependencia-bien').length, 0);
    assert.match(e.text('listaAccionesBienes'), /Implícito por rol/);
    assert.equal(e.text('cantidadAccionesAlcance'), '11');
    assert.equal(e.text('cantidadProgramasAlcance'), '1', 'cuenta solo la asignación individual, no todos los programas del acceso implícito');
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    assert.match(e.text('tipoProgramasAlcance'), /asignados desde Usuarios/);
});

test('cambiar de Administrador a otro rol no deja visible el aviso de acceso implícito anterior', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(1, { programas: [11], programasDetalle: [{ idProgramaEstudio: 11, nombre: 'Programa Uno', estado: 'Activo' }] });
    assert.equal(e.isVisible('avisoRolImplicitoAlcance'), true);

    e.loadUser(2);

    assert.equal(e.isVisible('avisoRolImplicitoAlcance'), false);
    assert.doesNotMatch(e.text('avisoRolImplicitoAlcance'), /Administrador/);
    assert.equal(e.text('tipoProgramasAlcance'), 'asignados desde Usuarios');
});

test('Consulta no puede conceder escrituras, puede mantener su ámbito de lectura y conserva acciones guardadas no efectivas', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(4, { dependencias: [], acciones: ['prestar'] });

    assert.equal(e.inputs('accion-bien').length, 0);
    assert.match(e.text('mensajeRolAccionesAlcance'), /no están disponibles/);
    assert.equal(e.text('cantidadAccionesAlcance'), '0');
    e.check('dependencia-bien', 21, true);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), false);
    e.save();
    assert.match(e.text('resumenConfirmacionAlcance'), /Archivo Central/);
    e.confirmSave();

    assert.equal(e.solicitudesPost.length, 1);
    assert.equal(JSON.stringify(e.solicitudesPost[0].args[1]), JSON.stringify({ idUsuario: '4', dependencias: ['21'], acciones: ['prestar'] }));
});

test('Coordinador y Asistente conservan controles únicamente para las once claves actuales', () => {
    for (const id of [2, 3]) {
        const e = crearEntorno();
        e.completeOptions();
        e.loadUser(id);
        assert.equal(e.inputs('accion-bien').length, 11);
        assert.equal(e.inputs('dependencia-bien').length, 2);
        assert.equal(e.inputs('accion-bien').some(input => input.value === 'inventariar'), true);
        assert.match(e.text('mensajeRolAccionesAlcance'), /solo puede ejecutarse dentro del ámbito/);
        e.check('accion-bien', 'trasladar', true);
        assert.equal(e.isDisabled('guardarAlcanceBienes'), false);
    }
    assert.match(source, /entregar: \{ etiqueta:/);
    assert.match(source, /cambiar_estado_operativo: \{ etiqueta:/);
    assert.match(source, /inventariar: \{ etiqueta:/);
    assert.doesNotMatch(source, /acciones\s*=\s*\{[^}]*'nueva_accion'/s);
});

test('usuario inhabilitado queda claramente identificado sin cambiar el contrato de datos del panel', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(5, { cuentaHabilitada: false, rol: 'Asistente de Sala' });

    assert.match(e.text('resumenEstadoCuentaAlcance'), /Cuenta inhabilitada/);
    assert.equal(e.isVisible('avisoCuentaInhabilitadaAlcance'), true);
    assert.match(e.text('avisoCuentaInhabilitadaAlcance'), /no habilitan el acceso/);
});

test('respuesta obsoleta se descarta y al deseleccionar se limpia la información anterior', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.selectUser(2);
    const antigua = e.requestForUser(2);
    e.selectUser(3);
    const actual = e.requestForUser(3);
    actual.resolve({ dependencias: [22], acciones: ['devolver'], programas: [], programasDetalle: [], dependenciasHistoricas: [], rol: 'Asistente de Sala', cuentaHabilitada: true });
    antigua.resolve({ dependencias: [21], acciones: ['prestar'], programas: [], programasDetalle: [], dependenciasHistoricas: [], rol: 'Coordinador de Area', cuentaHabilitada: true });

    assert.match(e.text('resumenNombreAlcance'), /Sofía Asistente/);
    assert.equal(e.inputs('dependencia-bien').find(input => input.value === '22').props.checked, true);
    assert.equal(e.inputs('accion-bien').find(input => input.value === 'devolver').props.checked, true);
    assert.equal(e.inputs('accion-bien').find(input => input.value === 'prestar').props.checked, false);

    e.selectUser(null);
    assert.equal(e.isVisible('resumenUsuarioAlcance'), false);
    assert.equal(e.isVisible('contenidoAutorizacionesAlcance'), false);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    assert.match(e.text('estadoCargaAlcance'), /Seleccione un usuario/);
});

test('carga pendiente y error mantienen Guardar bloqueado; se ofrece reintento', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.selectUser(3);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    e.requestForUser(3).reject();
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    assert.equal(e.isVisible('reintentarCargaAlcance'), true);
    assert.match(e.text('estadoCargaAlcance'), /No se pudieron cargar las autorizaciones/);

    e.click('reintentarCargaAlcance');
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    e.requestForUser(3).resolve({ dependencias: [], acciones: [], programas: [], programasDetalle: [], dependenciasHistoricas: [], rol: 'Asistente de Sala', cuentaHabilitada: true });
    assert.equal(e.isVisible('contenidoAutorizacionesAlcance'), true);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true, 'sin cambios no hay un guardado habilitado');
});

test('confirmación resume diferencias, doble confirmación no duplica y éxito actualiza la línea base', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(3);
    e.check('dependencia-bien', 21, true);
    e.check('accion-bien', 'prestar', true);
    e.save();

    assert.equal(e.modalInstances.get(e.document.getElementById('modalConfirmarCambiosAlcance')).visible, true);
    assert.match(e.text('resumenConfirmacionAlcance'), /Archivo Central/);
    assert.match(e.text('resumenConfirmacionAlcance'), /Prestar/);
    e.confirmSave();
    e.confirmSave();
    assert.equal(e.solicitudesPost.length, 1);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true, 'bloqueado mientras espera confirmación del servidor');
    e.solicitudesPost[0].request.resolve({ men: 'Actualizado' });
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true, 'la línea base coincide con lo confirmado');
    e.check('accion-bien', 'devolver', true);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), false, 'un cambio posterior vuelve a quedar pendiente');
});

test('un guardado fallido conserva la línea base anterior y permite reintentar', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(3);
    e.check('accion-bien', 'prestar', true);
    e.save();
    e.confirmSave();
    e.solicitudesPost[0].request.reject({ responseJSON: { message: 'Error de validación' } });

    assert.equal(e.isDisabled('guardarAlcanceBienes'), false);
    assert.match(e.text('estadoCambiosAlcance'), /Guardado fallido/);
    assert.ok(e.mensajes.includes('Error de validación'));
    e.save();
    assert.equal(e.modalInstances.get(e.document.getElementById('modalConfirmarCambiosAlcance')).visible, true);
});

test('guardado iniciado para una cuenta no modifica la línea base de otra selección', () => {
    const e = crearEntorno();
    e.completeOptions();
    e.loadUser(2);
    e.check('accion-bien', 'trasladar', true);
    e.save();
    e.confirmSave();
    const guardadoAnterior = e.solicitudesPost[0].request;

    e.selectUser(3);
    e.requestForUser(3).resolve({ dependencias: [], acciones: ['devolver'], programas: [], programasDetalle: [], dependenciasHistoricas: [], rol: 'Asistente de Sala', cuentaHabilitada: true });
    guardadoAnterior.resolve({ men: 'Se guardó la cuenta anterior' });

    assert.match(e.text('resumenNombreAlcance'), /Sofía Asistente/);
    assert.equal(e.inputs('accion-bien').find(input => input.value === 'devolver').props.checked, true);
    assert.equal(e.inputs('accion-bien').find(input => input.value === 'trasladar').props.checked, false);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    assert.ok(e.mensajes.some(message => message.includes('Carlos Coordinador')));
});

test('fallo de opciones mantiene selector y guardado bloqueados, y permite reintentar', () => {
    const e = crearEntorno();
    e.solicitudesGet.find(item => item.args[0] === '/usuarios').request.resolve({ listar: e.usuarios });
    e.solicitudesGet.find(item => item.args[0] === '/dependencias').request.reject();
    assert.equal(e.isDisabled('usuarioAlcanceBienes'), true);
    assert.equal(e.isDisabled('guardarAlcanceBienes'), true);
    assert.equal(e.isVisible('reintentarCargaAlcance'), true);
    e.click('reintentarCargaAlcance');
    assert.equal(e.solicitudesGet.filter(item => item.args[0] === '/dependencias').length, 2);
});
