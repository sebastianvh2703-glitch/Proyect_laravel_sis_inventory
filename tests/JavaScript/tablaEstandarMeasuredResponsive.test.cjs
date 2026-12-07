const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const codigo = fs.readFileSync('public/js/tabla-estandar.js', 'utf8');

function prepararTabla(visibilidadInicial = [true, true, true, true], anchosRenderizados = []) {
    let observar;
    let redimensionarVentana;
    let redibujarTabla;
    let ajustes = 0;
    const visibles = [...visibilidadInicial];
    const clases = new Set();
    const body = { addEventListener() {} };
    const contenedor = {
        clientWidth: 800,
        classList: {
            toggle(nombre, activo) {
                if (activo) clases.add(nombre);
                else clases.delete(nombre);
            }
        }
    };
    const columnas = () => ({ count: () => visibles.length });
    columnas.adjust = () => { ajustes++; };
    const clasesTabla = new Set();
    const clasesMarco = new Set();
    const listaClases = clases => ({
        toggle(nombre, activo) {
            if (activo) clases.add(nombre);
            else clases.delete(nombre);
        }
    });
    const marcoTabla = { classList: listaClases(clasesMarco) };
    const nodoTabla = {
        style: { setProperty() {} },
        classList: listaClases(clasesTabla),
        closest: () => ({ firstElementChild: marcoTabla }),
        getBoundingClientRect: () => ({ width: visibles.reduce((total, visible, indice) => total + (visible ? (anchosRenderizados[indice] || 0) : 0), 0) })
    };
    const tabla = {
        columns: columnas,
        column: indice => ({
            visible(valor) {
                if (arguments.length === 0) return visibles[indice];
                visibles[indice] = valor;
                return this;
            }
        }),
        rows: () => ({ every() {} }),
        table: () => ({ body: () => body, node: () => nodoTabla })
    };
    tabla.on = (evento, callback) => { if (evento === 'draw.dt') redibujarTabla = callback; };
    tabla.off = () => {};
    const contexto = {
        window: {
            requestAnimationFrame: callback => callback(),
            addEventListener: (nombre, callback) => { if (nombre === 'resize') redimensionarVentana = callback; },
            removeEventListener() {},
            setTimeout: callback => { callback(); return 1; },
            clearTimeout() {}
        },
        ResizeObserver: class {
            constructor(callback) { observar = callback; }
            observe() {}
        }
    };
    vm.runInNewContext(codigo, contexto);
    return {
        api: contexto.window.TablaEstandar || contexto.TablaEstandar,
        tabla,
        contenedor,
        visibles,
        clases,
        clasesTabla,
        clasesMarco,
        ajustes: () => ajustes,
        redimensionar: ancho => {
            contenedor.clientWidth = ancho;
            observar([{ contentRect: { width: ancho } }]);
        },
        redimensionarVentana: ancho => {
            contenedor.clientWidth = ancho;
            redimensionarVentana?.();
        },
        redibujar: ancho => {
            contenedor.clientWidth = ancho;
            redibujarTabla?.();
        }
    };
}

test('el detalle solo aparece cuando el ancho real no alcanza para las columnas mínimas', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[1, 100, 'Sala'], [2, 100, 'Estado']], {
        anchosMinimos: { 0: 160, 1: 100, 2: 100, 3: 140 }
    });

    caso.redimensionar(800);
    assert.deepEqual(caso.visibles, [true, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);
    assert.equal(caso.ajustes(), 0);

    caso.redimensionar(350);
    assert.deepEqual(caso.visibles, [true, false, false, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);
    assert.equal(caso.ajustes(), 1);

    caso.redimensionar(500);
    assert.deepEqual(caso.visibles, [true, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);
    assert.equal(caso.ajustes(), 2);
});

test('el helper habilita ajuste al contenido en las tablas de detalle configuradas', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[2, 100, 'Estado']], {
        anchosMinimos: { 0: 120, 1: 160, 2: 100, 3: 120 },
        usarLayoutAuto: true,
        ajustarAnchoAlContenido: true
    });

    assert.equal(caso.clasesTabla.has('tabla-estandar__tabla--contenido'), true);
    assert.equal(caso.clasesMarco.has('tabla-estandar__marco--contenido'), true);
});

test('la llamada por anchos fijos conserva el comportamiento usado por Catálogos', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[0, 520, 'ID'], [3, 440, 'Estado']]);

    caso.redimensionar(500);
    assert.deepEqual(caso.visibles, [false, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);

    caso.redimensionar(600);
    assert.deepEqual(caso.visibles, [true, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);
});

test('el control de detalle solo ocupa espacio y aparece cuando hay columnas ocultas', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[3, 220, 'Fecha'], [2, 280, 'Responsable']], {
        anchosMinimos: { 0: 42, 1: 170, 2: 280, 3: 220 },
        columnaControl: 0
    });

    caso.redimensionar(800);
    assert.deepEqual(caso.visibles, [false, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);

    caso.redimensionar(500);
    assert.deepEqual(caso.visibles, [true, true, true, false]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);

    caso.redimensionar(260);
    assert.deepEqual(caso.visibles, [true, true, false, false]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);

    caso.redimensionar(800);
    assert.deepEqual(caso.visibles, [false, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);
});

test('las tablas señaladas recalculan columnas también ante resize de ventana', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[1, 100, 'Sala'], [2, 100, 'Estado']], {
        anchosMinimos: { 0: 160, 1: 100, 2: 100, 3: 140 },
        escucharResizeVentana: true
    });

    caso.redimensionarVentana(350);
    assert.deepEqual(caso.visibles, [true, false, false, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);

    caso.redimensionarVentana(800);
    assert.deepEqual(caso.visibles, [true, true, true, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), false);
});

test('las tablas señaladas recalculan columnas después de actualizar sus filas', () => {
    const caso = prepararTabla();
    caso.api.plegable(caso.tabla, caso.contenedor, [[1, 100, 'Sala'], [2, 100, 'Estado']], {
        anchosMinimos: { 0: 160, 1: 100, 2: 100, 3: 140 },
        adaptarAlDibujar: true
    });

    caso.redibujar(350);
    assert.deepEqual(caso.visibles, [true, false, false, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);
});

test('el badge de estado conserva semántica visual y escapa el texto', () => {
    const contexto = { window: {} };
    vm.runInNewContext(codigo, contexto);
    const badge = contexto.window.TablaEstandar.badgeEstado;

    assert.match(badge('Activo'), /status-pill--success/);
    assert.match(badge('Inactivo'), /status-pill--danger/);
    assert.match(badge('En revisión'), /status-pill--warning/);
    const badgeCatalogo = badge('Activo', { icono: false });
    assert.match(badgeCatalogo, /^<span class="status-pill status-pill--success">Activo<\/span>$/);
    assert.doesNotMatch(badgeCatalogo, /<i\b/);
    assert.match(badge('Activo'), /<i class="bi bi-check-circle/);
    assert.match(badge('<img src=x onerror=alert(1)>'), /&lt;img src=x onerror=alert\(1\)&gt;/);
    assert.doesNotMatch(badge('<img src=x>'), /<img/);
});

test('el contenido desplegado corresponde a las columnas ocultas de la misma fila', () => {
    let redimensionar;
    let listener;
    let detalle;
    const visibles = [true, true, true];
    const rowNode = { querySelector: () => ({ setAttribute() {} }) };
    const childState = { abierto: false };
    function child(contenido) { if (arguments.length) detalle = contenido; return child; }
    child.isShown = () => childState.abierto;
    child.show = () => { childState.abierto = true; };
    child.hide = () => { childState.abierto = false; };
    const row = { index: () => 0, node: () => rowNode, child };
    const body = { addEventListener: (_nombre, callback) => { listener = callback; } };
    const contenedor = { clientWidth: 100, classList: { toggle() {} } };
    const columnas = () => ({ count: () => visibles.length });
    columnas.adjust = () => {};
    const tabla = {
        columns: columnas,
        column: indice => ({ visible(valor) { if (arguments.length) visibles[indice] = valor; return visibles[indice]; } }),
        rows: () => ({ every(callback) { callback.call(row); } }),
        table: () => ({ body: () => body }),
        cell: (_fila, indice) => ({ render: () => `valor-${indice}` }),
        row: () => row
    };
    const contexto = {
        window: { requestAnimationFrame: callback => callback() },
        ResizeObserver: class { constructor(callback) { redimensionar = callback; } observe() {} }
    };
    vm.runInNewContext(codigo, contexto);
    contexto.window.TablaEstandar.plegable(tabla, contenedor, [[1, 100, 'Sala'], [2, 100, 'Estado']], { anchosMinimos: { 0: 80, 1: 100, 2: 100 } });
    redimensionar();

    const control = { closest: () => rowNode };
    listener({ target: { closest: selector => selector === '.fila-detalle' ? control : null } });
    assert.match(detalle, /Sala/);
    assert.match(detalle, /valor-1/);
    assert.match(detalle, /Estado/);
    assert.match(detalle, /valor-2/);
});

test('the measured rendered width folds one more column before content is compressed', () => {
    const caso = prepararTabla([true, true, true, true], [80, 160, 140, 120]);
    caso.api.plegable(caso.tabla, caso.contenedor, [[1, 100, 'Sala'], [2, 100, 'Estado'], [3, 100, 'Acciones']], {
        anchosMinimos: { 0: 40, 1: 100, 2: 100, 3: 100 },
        limitarPorAnchoReal: true
    });

    caso.redimensionar(300);
    assert.deepEqual(caso.visibles, [true, false, false, true]);
    assert.equal(caso.clases.has('tiene-ocultas'), true);
});
