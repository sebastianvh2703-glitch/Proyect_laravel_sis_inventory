// ----------------------- Configuración Global de DataTables -----------------------

$.extend(true, $.fn.dataTable.defaults, {
    language: {
        decimal: ',',
        emptyTable: 'No hay datos disponibles en la tabla',
        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
        infoEmpty: 'Mostrando 0 a 0 de 0 registros',
        infoFiltered: '(filtrado de _MAX_ registros en total)',
        infoPostFix: '',
        thousands: '.',
        lengthMenu: 'Mostrar _MENU_ registros',
        loadingRecords: 'Cargando...',
        processing: 'Procesando...',
        search: 'Buscar:',
        zeroRecords: 'No se encontraron resultados',
        paginate: {
            first: 'Primero',
            last: 'Último',
            next: 'Siguiente',
            previous: 'Anterior'
        },
        aria: {
            sortAscending: ': activar para ordenar la columna de manera ascendente',
            sortDescending: ': activar para ordenar la columna de manera descendente'
        }
    },
    pageLength: 10,
    lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'Todos']],
    responsive: true,
    autoWidth: false,
    searching: true,
    ordering: true,
    paging: true,
    info: true
});

const formatosExportacionDataTable = {
    copyHtml5: 'Copiar',
    excelHtml5: 'Excel',
    pdfHtml5: 'PDF'
};

function esObjetoPlanoDataTable(valor) {
    return valor !== null && typeof valor === 'object' && !Array.isArray(valor)
        && Object.prototype.toString.call(valor) === '[object Object]';
}

function clonarOpcionesDataTable(valor) {
    if (Array.isArray(valor)) {
        return valor.map(clonarOpcionesDataTable);
    }

    if (esObjetoPlanoDataTable(valor)) {
        return Object.fromEntries(Object.entries(valor).map(([clave, contenido]) => [clave, clonarOpcionesDataTable(contenido)]));
    }

    return valor;
}

function combinarOpcionesDataTable(base, especificas) {
    const resultado = clonarOpcionesDataTable(base);

    Object.entries(especificas || {}).forEach(([clave, valor]) => {
        if (esObjetoPlanoDataTable(valor) && esObjetoPlanoDataTable(resultado[clave])) {
            resultado[clave] = combinarOpcionesDataTable(resultado[clave], valor);
        } else {
            // Las matrices (columns, lengthMenu, order, etc.) reemplazan la matriz completa.
            resultado[clave] = clonarOpcionesDataTable(valor);
        }
    });

    return resultado;
}

const tooltipsDelegadosDataTable = new WeakMap();
function activarTooltipsBootstrap(contenedor) {
    const raiz = typeof contenedor === 'string' ? document.querySelector(contenedor) : contenedor;
    if (!raiz || typeof window === 'undefined' || !window.bootstrap?.Tooltip || tooltipsDelegadosDataTable.has(raiz)) return;
    tooltipsDelegadosDataTable.set(raiz, new window.bootstrap.Tooltip(raiz, { selector: '[data-bs-toggle="tooltip"]' }));
}

function crearBotonesExportacionDataTable(exportacion) {
    if (exportacion === undefined || exportacion === null) return null;

    if (!exportacion || !Array.isArray(exportacion.formatos) || exportacion.formatos.length === 0) {
        throw new Error('La exportación requiere formatos explícitos.');
    }

    if (!Array.isArray(exportacion.columnas) || exportacion.columnas.length === 0
        || exportacion.columnas.some(indice => !Number.isInteger(indice) || indice < 0)
        || new Set(exportacion.columnas).size !== exportacion.columnas.length) {
        throw new Error('La exportación requiere índices de columnas explícitos, únicos y no negativos.');
    }

    const formatos = [...new Set(exportacion.formatos)];
    const noPermitidos = formatos.filter(formato => !Object.prototype.hasOwnProperty.call(formatosExportacionDataTable, formato));
    if (noPermitidos.length > 0) {
        throw new Error(`Formato de exportación no permitido: ${noPermitidos.join(', ')}.`);
    }

    return formatos.map(formato => ({
        extend: formato,
        text: formatosExportacionDataTable[formato],
        exportOptions: { columns: [...exportacion.columnas] }
    }));
}

/**
 * Construye opciones visuales comunes de DataTables 2 sin imponer AJAX,
 * columnas de negocio ni exportaciones. Las opciones del módulo prevalecen.
 * Las exportaciones requieren formatos y columnas explícitos.
 */
function crearConfiguracionDataTable(opciones = {}) {
    if (!opciones || typeof opciones !== 'object' || Array.isArray(opciones)) {
        throw new TypeError('Las opciones de DataTable deben ser un objeto.');
    }

    if (Object.prototype.hasOwnProperty.call(opciones, 'buttons')) {
        throw new Error('Configure exportaciones mediante la opción explícita "exportacion".');
    }

    const opcionesModulo = clonarOpcionesDataTable(opciones);
    const exportacion = opcionesModulo.exportacion;
    delete opcionesModulo.exportacion;

    const valoresGlobales = $.fn.dataTable.defaults;
    const comunes = {
        language: clonarOpcionesDataTable(valoresGlobales.language),
        paging: valoresGlobales.paging,
        pageLength: valoresGlobales.pageLength,
        lengthMenu: clonarOpcionesDataTable(valoresGlobales.lengthMenu),
        searching: valoresGlobales.searching,
        ordering: valoresGlobales.ordering,
        info: valoresGlobales.info,
        autoWidth: true,
        responsive: false,
        scrollX: false,
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging'
        }
    };

    const configuracion = combinarOpcionesDataTable(comunes, opcionesModulo);
    const botones = crearBotonesExportacionDataTable(exportacion);

    if (botones) {
        configuracion.buttons = botones;
        const posicionSuperior = configuracion.layout.topStart;
        const elementos = Array.isArray(posicionSuperior)
            ? [...posicionSuperior]
            : posicionSuperior === null || posicionSuperior === undefined || posicionSuperior === false
                ? []
                : [posicionSuperior];

        if (!elementos.includes('buttons')) elementos.push('buttons');
        configuracion.layout.topStart = elementos;
    }

    return configuracion;
}

/**
 * Inicializa una sola tabla con opciones compartidas y propias del módulo.
 * Rechaza selectores inválidos e instancias existentes; nunca las destruye.
 */
function crearDataTable(selector, opciones = {}) {
    const $tabla = $(selector);

    if (!$tabla.length) {
        throw new Error(`No se encontró la tabla DataTables: ${selector}.`);
    }
    if ($tabla.length !== 1) {
        throw new Error('crearDataTable requiere un selector que identifique una sola tabla.');
    }
    if (typeof $.fn.DataTable?.isDataTable !== 'function') {
        throw new Error('DataTables debe cargarse antes de inicializar sus tablas.');
    }
    if ($.fn.DataTable.isDataTable($tabla[0])) {
        throw new Error(`La tabla ${selector} ya está inicializada; no se destruirá automáticamente.`);
    }

    const configuracion = crearConfiguracionDataTable(opciones);
    const botones = configuracion.buttons || [];
    const registrados = $.fn.dataTable.ext?.buttons || {};
    const noRegistrados = botones
        .map(boton => boton.extend)
        .filter(formato => !Object.prototype.hasOwnProperty.call(registrados, formato));

    if (noRegistrados.length > 0) {
        throw new Error(`Faltan las extensiones Buttons requeridas: ${[...new Set(noRegistrados)].join(', ')}.`);
    }

    return $tabla.DataTable(configuracion);
}

/**
 * Mantiene únicamente vigente la solicitud más reciente de una tabla.
 * El callback recibe loading, loaded, empty o error y metadatos opcionales.
 */
function crearControladorCargaDataTable(onCambio) {
    let solicitudVigente = 0;

    return {
        iniciar: function (contexto = {}) {
            const solicitud = ++solicitudVigente;
            onCambio('loading', contexto);
            return solicitud;
        },
        completar: function (solicitud, tieneFilas, contexto = {}) {
            if (solicitud !== solicitudVigente) return false;
            onCambio(tieneFilas ? 'loaded' : 'empty', contexto);
            return true;
        },
        fallar: function (solicitud, contexto = {}) {
            if (solicitud !== solicitudVigente) return false;
            onCambio('error', contexto);
            return true;
        }
    };
}

/**
 * Crea un filtro exacto para una columna cuyos valores visibles son etiquetas,
 * pero cuya selección está identificada por un ID almacenado en la fila.
 * DataTables 2 admite predicados como término de búsqueda de columna.
 */
function crearFiltroExactoDataTable(valor, obtenerValores) {
    if (!valor) return '';
    if (typeof obtenerValores !== 'function') {
        throw new TypeError('El filtro exacto requiere una función para obtener los valores de la fila.');
    }

    const seleccionado = String(valor);
    return function (_termino, fila) {
        const valores = obtenerValores(fila);
        const lista = Array.isArray(valores) ? valores : [valores];
        return lista.some(item => item !== null && item !== undefined && String(item) === seleccionado);
    };
}

/**
 * Comparte búsqueda, paginación, estados y carga protegida para listados en tarjetas.
 * La función cargar debe devolver una jqXHR o una Promise con el arreglo de registros.
 */
function crearListadoTarjetas(selector, opciones = {}) {
    const raiz = document.querySelector(selector);
    if (!raiz || document.querySelectorAll(selector).length !== 1) {
        throw new Error(`No se encontró un único listado de tarjetas: ${selector}.`);
    }

    const grilla = raiz.querySelector('[data-card-grid]');
    const buscar = raiz.querySelector('[data-card-search]');
    const cantidad = raiz.querySelector('[data-card-page-size]');
    const informacion = raiz.querySelector('[data-card-info]');
    const paginas = raiz.querySelector('[data-card-pages]');
    const anterior = raiz.querySelector('[data-card-previous]');
    const siguiente = raiz.querySelector('[data-card-next]');
    const primero = raiz.querySelector('[data-card-first]');
    const ultimo = raiz.querySelector('[data-card-last]');
    const estado = raiz.querySelector('[data-card-status]');
    const mensajeEstado = raiz.querySelector('[data-card-status-message]');
    const spinner = raiz.querySelector('[data-card-spinner]');
    const reintentar = raiz.querySelector('[data-card-retry]');
    const limpiarFiltros = raiz.querySelector('[data-card-clear-filters]');
    const filtros = Array.from(raiz.querySelectorAll('[data-card-filter]'));

    if (![grilla, buscar, cantidad, informacion, paginas, anterior, siguiente, estado, mensajeEstado, spinner, reintentar].every(Boolean)
        || typeof opciones.cargar !== 'function' || typeof opciones.renderizar !== 'function') {
        throw new Error('El listado de tarjetas requiere sus controles y las funciones cargar/renderizar.');
    }
    activarTooltipsBootstrap(raiz);

    let registros = [];
    let consulta = '';
    let pagina = 1;
    let tamanio = Number(cantidad.value) || 10;
    let solicitudActual = 0;
    let estadoActual = 'loading';
    let mensajeVigente = 'Cargando registros…';

    function textoBusqueda(registro) {
        const texto = typeof opciones.textoBusqueda === 'function'
            ? opciones.textoBusqueda(registro)
            : JSON.stringify(registro ?? {});
        return String(texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
    }

    function mostrarEstado(tipo, mensaje) {
        estadoActual = tipo;
        mensajeVigente = mensaje || '';
        estado.hidden = tipo === 'loaded';
        estado.classList.toggle('is-loading', tipo === 'loading');
        estado.classList.toggle('is-error', tipo === 'error');
        estado.classList.toggle('is-empty', tipo === 'empty' || tipo === 'no-results');
        spinner.hidden = tipo !== 'loading';
        reintentar.hidden = tipo !== 'error';
        mensajeEstado.textContent = mensajeVigente;
        raiz.setAttribute('aria-busy', tipo === 'loading' ? 'true' : 'false');
    }

    function registrosFiltrados() {
        return registros.filter(registro => {
            if (consulta && !textoBusqueda(registro).includes(consulta)) return false;
            return filtros.every(filtro => {
                if (!filtro.value) return true;
                const valor = String(filtro.dataset.cardFilter || '').split('.').reduce((actual, clave) => actual?.[clave], registro);
                return String(valor ?? '') === String(filtro.value);
            });
        });
    }

    function dibujar() {
        const filtrados = registrosFiltrados();
        const total = filtrados.length;
        const maximo = tamanio === -1 ? 1 : Math.max(1, Math.ceil(total / tamanio));
        pagina = Math.min(Math.max(1, pagina), maximo);
        const inicioIndice = tamanio === -1 ? 0 : (pagina - 1) * tamanio;
        const visibles = tamanio === -1 ? filtrados : filtrados.slice(inicioIndice, inicioIndice + tamanio);

        grilla.innerHTML = visibles.map(registro => opciones.renderizar(registro)).join('');
        grilla.setAttribute('aria-busy', estadoActual === 'loading' ? 'true' : 'false');

        if (estadoActual !== 'loading' && estadoActual !== 'error') {
            if (registros.length === 0) mostrarEstado('empty', opciones.mensajeVacio || raiz.dataset.emptyMessage || 'No hay registros disponibles.');
            else if (total === 0) mostrarEstado('no-results', 'No se encontraron registros con esos criterios.');
            else mostrarEstado('loaded', '');
        }

        const desde = total === 0 ? 0 : inicioIndice + 1;
        const hasta = total === 0 ? 0 : inicioIndice + visibles.length;
        informacion.textContent = `Mostrando ${desde}–${hasta} de ${total} registros`;
        anterior.disabled = pagina <= 1 || total === 0;
        siguiente.disabled = pagina >= maximo || total === 0;
        if (primero) primero.disabled = pagina <= 1 || total === 0;
        if (ultimo) ultimo.disabled = pagina >= maximo || total === 0;
        // El botón Limpiar solo aparece cuando hay algo que limpiar, igual que en las tablas.
        if (limpiarFiltros) {
            const filtroRuta = raiz.querySelector('[data-card-active-filter]');
            limpiarFiltros.hidden = !(consulta || filtros.some(filtro => filtro.value) || (filtroRuta && !filtroRuta.hidden));
        }
        paginas.replaceChildren();

        const crearBotonPagina = (numero, etiqueta = String(numero), activo = false, deshabilitado = false) => {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = `btn btn-sm ${activo ? 'btn-primary' : 'btn-outline-secondary'}`;
            boton.textContent = etiqueta;
            boton.disabled = deshabilitado;
            boton.setAttribute('aria-label', etiqueta === String(numero) ? `Página ${numero}` : etiqueta);
            if (activo) boton.setAttribute('aria-current', 'page');
            boton.addEventListener('click', () => { pagina = numero; dibujar(); });
            paginas.appendChild(boton);
        };

        if (total > 0) {
            const inicio = Math.max(1, Math.min(pagina - 2, maximo - 4));
            const fin = Math.min(maximo, inicio + 4);
            if (inicio > 1) {
                crearBotonPagina(1);
                if (inicio > 2) paginas.appendChild(document.createTextNode('…'));
            }
            for (let numero = inicio; numero <= fin; numero++) crearBotonPagina(numero, String(numero), numero === pagina);
            if (fin < maximo) {
                if (fin < maximo - 1) paginas.appendChild(document.createTextNode('…'));
                crearBotonPagina(maximo);
            }
        }
    }

    function establecerRegistros(nuevos) {
        if (!Array.isArray(nuevos)) throw new TypeError('La respuesta del listado debe ser una lista.');
        registros = nuevos;
        pagina = 1;
        if (typeof opciones.despuesDeCargar === 'function') opciones.despuesDeCargar(registros.slice());
        mostrarEstado('loaded', '');
        dibujar();
    }

    function fallar(idSolicitud) {
        if (idSolicitud !== solicitudActual) return;
        mostrarEstado('error', registros.length
            ? (opciones.mensajeErrorConDatos || 'No se pudo actualizar. Se conservan los registros anteriores.')
            : (opciones.mensajeError || 'No se pudieron cargar los registros. Compruebe la conexión e inténtelo nuevamente.'));
        dibujar();
    }

    function completar(idSolicitud, respuesta) {
        if (idSolicitud !== solicitudActual) return;
        try {
            const lista = typeof opciones.extraer === 'function' ? opciones.extraer(respuesta) : respuesta;
            establecerRegistros(lista);
        } catch (_error) {
            fallar(idSolicitud);
        }
    }

    function recargar() {
        const idSolicitud = ++solicitudActual;
        mostrarEstado('loading', registros.length
            ? (opciones.mensajeActualizacion || 'Actualizando…')
            : (opciones.mensajeCarga || 'Cargando registros…'));
        dibujar();

        let peticion;
        try {
            peticion = opciones.cargar();
        } catch (_error) {
            fallar(idSolicitud);
            return;
        }

        if (peticion && typeof peticion.done === 'function' && typeof peticion.fail === 'function') {
            peticion.done(respuesta => completar(idSolicitud, respuesta)).fail(() => fallar(idSolicitud));
        } else {
            Promise.resolve(peticion).then(respuesta => completar(idSolicitud, respuesta), () => fallar(idSolicitud));
        }
    }

    buscar.addEventListener('input', () => {
        consulta = buscar.value.trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
        pagina = 1;
        dibujar();
    });
    cantidad.addEventListener('change', () => {
        tamanio = Number(cantidad.value) || 10;
        pagina = 1;
        dibujar();
    });
    filtros.forEach(filtro => filtro.addEventListener('change', () => { pagina = 1; dibujar(); }));
    anterior.addEventListener('click', () => { if (pagina > 1) { pagina--; dibujar(); } });
    siguiente.addEventListener('click', () => { pagina++; dibujar(); });
    primero?.addEventListener('click', () => { pagina = 1; dibujar(); });
    ultimo?.addEventListener('click', () => { pagina = Number.MAX_SAFE_INTEGER; dibujar(); });
    reintentar.addEventListener('click', recargar);
    limpiarFiltros?.addEventListener('click', () => {
        const filtroRuta = raiz.querySelector('[data-card-active-filter]');
        const quitarFiltroRuta = raiz.querySelector('[data-card-clear-route-filter]');
        if (filtroRuta && !filtroRuta.hidden && quitarFiltroRuta) {
            quitarFiltroRuta.click();
            return;
        }

        buscar.value = '';
        consulta = '';
        filtros.forEach(filtro => { filtro.value = ''; });
        pagina = 1;
        dibujar();
    });

    mostrarEstado('loading', opciones.mensajeCarga || 'Cargando registros…');
    return {
        recargar,
        establecerRegistros,
        datos: () => registros.slice(),
        filtrar: texto => { buscar.value = texto || ''; buscar.dispatchEvent(new Event('input')); },
        estado: () => estadoActual
    };
}

/** Evita estados repetidos durante las exportaciones asíncronas de Buttons. */
function crearControladorExportacionDataTable(onCambio) {
    let procesando = false;

    return {
        actualizar: function (nuevoEstado, tipo) {
            if (nuevoEstado === procesando) return false;
            procesando = nuevoEstado;
            onCambio(procesando, tipo);
            return true;
        },
        estaProcesando: function () {
            return procesando;
        }
    };
}

/**
 * Configura un DataTable con opciones predeterminadas y exportación de datos.
 * @param {string} selector - ID o clase de la tabla.
 * @param {string} url - Ruta del controlador PHP.
 * @param {object} parametrosAccion - Objeto con la acción
 * @param {array} columnas - Definición de columnas
 * @param {boolean} esPopup - true para ocultar botones de exportación y achicar vista.
 */
function configurarDataTable(selector, url, parametrosAccion, columnas, esPopup = false) {
    let botonesConfig = esPopup ? [] : [
        {
            extend: "copy",
            text: '<i class="bi bi-copy p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-success btn-sm p-2",
            titleAttr: 'Copiar'
        },
        {
            extend: "excel",
            text: '<i class="bi bi-file-earmark-excel p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-danger btn-sm p-2",
            titleAttr: "Exportar Excel"
        },
        {
            extend: "csv",
            text: '<i class="bi bi-filetype-csv p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-primary btn-sm p-2",
            titleAttr: "Exportar CSV"
        },
        {
            extend: "pdf",
            text: '<i class="bi bi-file-earmark-pdf p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-info btn-sm p-2",
            titleAttr: "Exportar PDF"
        }
    ];

    destruirDataTable(selector);

    return $(selector).DataTable({
        ajax: {
            url: url,
            type: 'POST',
            data: parametrosAccion,
            dataSrc: '',
            error: function (xhr, error, thrown) {
                console.error("Error en DataTable:", xhr.responseText);
                notifi('Error de Conexión', 'No se pudieron cargar los datos de la tabla.', 'error');
            }
        },
        columns: columnas,
        // Estructura con Flexbox de Bootstrap y 'table-responsive'
        dom: esPopup
            ? "<'row mb-3'<'col-sm-12 text-center text-md-end'f>>" +
              "<'row'<'col-sm-12 table-responsive'tr>>" + 
              "<'row mt-3 align-items-center'<'col-sm-12 col-md-5 text-center text-md-start'i> <'col-sm-12 col-md-7 d-flex justify-content-center justify-content-md-end'p>>"
            : "<'row mb-2'<'col-sm-12 text-center text-md-start'l>>" + 
              "<'row mb-3 align-items-center'<'col-sm-12 col-md-6 text-center text-md-start mb-3 mb-md-0'B> <'col-sm-12 col-md-6 text-center text-md-end'f>>" +
              "<'row'<'col-sm-12 table-responsive'tr>>" + 
              "<'row mt-3 align-items-center'<'col-sm-12 col-md-5 text-center text-md-start'i> <'col-sm-12 col-md-7 d-flex justify-content-center justify-content-md-end'p>>",
        buttons: botonesConfig,
        lengthMenu: [[5, 10, 25, -1], [5, 10, 25, "Todos"]],
        pageLength: esPopup ? 5 : 10,
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        autoWidth: false,
        responsive: false,
        destroy: true
    });
}

/**
 * Destruye y limpia un DataTable
 * @param {string} selector - El ID de la tabla
 */
function destruirDataTable(selector) {
    if ($.fn.DataTable.isDataTable(selector)) {
        $(selector).DataTable().clear().destroy();
    }

    $.fn.dataTable.tables({ api: true }).iterator('table', function (settings) {
        if ($(settings.nTable).attr('id') === selector.replace('#', '')) {
            this.destroy();
        }
    });
}
