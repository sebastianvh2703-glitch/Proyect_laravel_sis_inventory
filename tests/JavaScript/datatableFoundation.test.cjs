const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const codigo = fs.readFileSync('public/js/datatable.js', 'utf8');

function combinarProfundo(destino, fuente) {
    Object.entries(fuente || {}).forEach(([clave, valor]) => {
        if (Array.isArray(valor)) {
            destino[clave] = structuredClone(valor);
        } else if (valor && Object.prototype.toString.call(valor) === '[object Object]') {
            destino[clave] = combinarProfundo(destino[clave] || {}, valor);
        } else {
            destino[clave] = valor;
        }
    });
    return destino;
}

function cargarFundacion() {
    const inicializaciones = [];
    const elementos = new Map();
    const inicializadas = new Set();

    function $(selector) {
        const valor = Array.isArray(selector) ? selector : elementos.get(selector);
        const encontrados = Array.isArray(valor) ? valor : valor === undefined ? [] : [valor];
        const seleccion = { length: encontrados.length };
        encontrados.forEach((elemento, indice) => { seleccion[indice] = elemento; });
        seleccion.DataTable = function (configuracion) {
            inicializaciones.push({ elemento: encontrados[0], configuracion });
            inicializadas.add(encontrados[0]);
            return { tabla: encontrados[0] };
        };
        return seleccion;
    }

    $.extend = function (profundo, destino, fuente) {
        return profundo ? combinarProfundo(destino, fuente) : Object.assign(destino, fuente);
    };
    $.fn = {
        dataTable: {
            defaults: {
                language: {
                    search: 'Buscar:',
                    emptyTable: 'No hay datos disponibles',
                    paginate: { first: 'Primero', next: 'Siguiente' }
                },
                pageLength: 10,
                lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'Todos']],
                paging: true,
                searching: true,
                ordering: true,
                info: true
            },
            ext: { buttons: {} }
        },
        DataTable: {
            isDataTable: elemento => inicializadas.has(elemento)
        }
    };

    const contexto = { $, window: {} };
    vm.runInNewContext(codigo, contexto, { filename: 'public/js/datatable.js' });

    return { contexto, elementos, inicializaciones, registrarBotones: (...nombres) => nombres.forEach(nombre => { $.fn.dataTable.ext.buttons[nombre] = {}; }) };
}

test('crearConfiguracionDataTable devuelve presentacion comun en espanol sin AJAX ni exportacion implicita', () => {
    const { contexto } = cargarFundacion();
    const configuracion = contexto.crearConfiguracionDataTable();

    assert.equal(configuracion.language.search, 'Buscar:');
    assert.equal(configuracion.language.paginate.first, 'Primero');
    assert.equal(configuracion.pageLength, 10);
    assert.deepEqual(Array.from(configuracion.lengthMenu[0]), [5, 10, 25, 50, -1]);
    assert.equal(configuracion.paging, true);
    assert.equal(configuracion.searching, true);
    assert.equal(configuracion.ordering, true);
    assert.equal(configuracion.info, true);
    assert.equal(configuracion.autoWidth, true);
    assert.equal(configuracion.responsive, false);
    assert.equal(configuracion.scrollX, false);
    assert.deepEqual(JSON.parse(JSON.stringify(configuracion.layout)), {
        topStart: 'pageLength',
        topEnd: 'search',
        bottomStart: 'info',
        bottomEnd: 'paging'
    });
    assert.equal(Object.hasOwn(configuracion, 'buttons'), false);
    assert.equal(Object.hasOwn(configuracion, 'ajax'), false);
});

test('las opciones del modulo prevalecen y las matrices reemplazan completamente los valores comunes', () => {
    const { contexto } = cargarFundacion();
    const callback = function () {};
    const columnas = [{ data: 'nombre', render: callback }];
    const configuracion = contexto.crearConfiguracionDataTable({
        columns: columnas,
        lengthMenu: [[20, -1], [20, 'Todos']],
        pageLength: 20,
        ordering: false,
        scrollX: true,
        layout: { topEnd: 'searchBuilder' }
    });

    assert.notEqual(configuracion.columns, columnas);
    assert.deepEqual(JSON.parse(JSON.stringify(configuracion.columns.map(columna => columna.data))), ['nombre']);
    assert.equal(configuracion.columns[0].render, callback);
    assert.deepEqual(Array.from(configuracion.lengthMenu[0]), [20, -1]);
    assert.equal(configuracion.pageLength, 20);
    assert.equal(configuracion.ordering, false);
    assert.equal(configuracion.scrollX, true);
    assert.deepEqual(JSON.parse(JSON.stringify(configuracion.layout)), {
        topStart: 'pageLength',
        topEnd: 'searchBuilder',
        bottomStart: 'info',
        bottomEnd: 'paging'
    });
});

test('la exportacion necesita formatos y columnas explicitos y excluye formatos no autorizados', () => {
    const { contexto } = cargarFundacion();

    assert.throws(() => contexto.crearConfiguracionDataTable({ exportacion: { formatos: ['excelHtml5'] } }), /columnas explícitos/);
    assert.throws(() => contexto.crearConfiguracionDataTable({ exportacion: { formatos: ['excelHtml5'], columnas: [] } }), /columnas explícitos/);
    assert.throws(() => contexto.crearConfiguracionDataTable({ exportacion: { formatos: ['print'], columnas: [0] } }), /Formato de exportación no permitido/);
    assert.throws(() => contexto.crearConfiguracionDataTable({ exportacion: { formatos: ['copyHtml5'], columnas: [0, 0] } }), /columnas explícitos/);
    assert.throws(() => contexto.crearConfiguracionDataTable({ buttons: ['excelHtml5'] }), /opción explícita/);

    const configuracion = contexto.crearConfiguracionDataTable({
        columns: [{ data: 'nombre' }, { data: 'acciones' }],
        exportacion: { formatos: ['copyHtml5', 'excelHtml5'], columnas: [0] }
    });

    assert.deepEqual(JSON.parse(JSON.stringify(configuracion.buttons.map(boton => boton.extend))), ['copyHtml5', 'excelHtml5']);
    assert.deepEqual(JSON.parse(JSON.stringify(configuracion.buttons.map(boton => boton.exportOptions.columns))), [[0], [0]]);
    assert.deepEqual(Array.from(configuracion.layout.topStart), ['pageLength', 'buttons']);
});

test('crearDataTable inicializa una tabla sin imponer AJAX y mantiene callbacks y opciones del modulo', () => {
    const { contexto, elementos, inicializaciones } = cargarFundacion();
    const elemento = { id: 'tablaPrueba' };
    elementos.set('#tablaPrueba', elemento);
    const callback = function () {};
    const api = contexto.crearDataTable('#tablaPrueba', {
        columns: [{ data: 'nombre', createdCell: callback }],
        order: [[0, 'asc']],
        scrollX: true
    });

    assert.deepEqual(api, { tabla: elemento });
    assert.equal(inicializaciones.length, 1);
    assert.equal(inicializaciones[0].configuracion.columns[0].createdCell, callback);
    assert.deepEqual(JSON.parse(JSON.stringify(inicializaciones[0].configuracion.order)), [[0, 'asc']]);
    assert.equal(inicializaciones[0].configuracion.scrollX, true);
    assert.equal(Object.hasOwn(inicializaciones[0].configuracion, 'ajax'), false);
});

test('una tabla ya inicializada o un selector ambiguo se rechazan sin destruir ni reinicializar', () => {
    const { contexto, elementos, inicializaciones } = cargarFundacion();
    const existente = { id: 'existente' };
    elementos.set('#existente', existente);
    contexto.crearDataTable('#existente');

    assert.throws(() => contexto.crearDataTable('#existente'), /ya está inicializada/);
    assert.equal(inicializaciones.length, 1);

    elementos.set('.varias', [{ id: 'a' }, { id: 'b' }]);
    assert.throws(() => contexto.crearDataTable('.varias'), /una sola tabla/);
    assert.throws(() => contexto.crearDataTable('#ausente'), /No se encontró la tabla/);
    assert.equal(inicializaciones.length, 1);
});

test('la inicializacion con exportacion explicita requiere las extensiones Buttons cargadas', () => {
    const { contexto, elementos, inicializaciones, registrarBotones } = cargarFundacion();
    const elemento = { id: 'tablaExportable' };
    elementos.set('#tablaExportable', elemento);
    const opciones = { exportacion: { formatos: ['excelHtml5'], columnas: [0] } };

    assert.throws(() => contexto.crearDataTable('#tablaExportable', opciones), /Faltan las extensiones Buttons requeridas/);
    assert.equal(inicializaciones.length, 0);

    registrarBotones('excelHtml5');
    contexto.crearDataTable('#tablaExportable', opciones);
    assert.equal(inicializaciones.length, 1);
    assert.deepEqual(JSON.parse(JSON.stringify(inicializaciones[0].configuracion.buttons[0].exportOptions.columns)), [0]);
});
