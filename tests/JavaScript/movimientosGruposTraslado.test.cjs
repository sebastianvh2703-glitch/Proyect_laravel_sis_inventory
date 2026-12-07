const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/modulos/movimientosBien.js'), 'utf8');
const appSource = fs.readFileSync(path.join(__dirname, '../../public/js/app.js'), 'utf8');
const view = fs.readFileSync(path.join(__dirname, '../../resources/views/paginas/Mmovimientos.blade.php'), 'utf8');
const topbar = fs.readFileSync(path.join(__dirname, '../../resources/views/partials/topbar.blade.php'), 'utf8');
const styles = fs.readFileSync(path.join(__dirname, '../../public/css/estilo.css'), 'utf8');
const readyHandler = source.indexOf('$(function () {');
const helpers = {};
vm.runInNewContext(`${source.slice(0, readyHandler)}
globalThis.resolverGruposDestino = resolverGruposDestino;
globalThis.filtrarGruposDestino = filtrarGruposDestino;
globalThis.actualizarSeleccionGrupoDestino = actualizarSeleccionGrupoDestino;
globalThis.resumenGruposActuales = resumenGruposActuales;
globalThis.respuestaGruposDestinoVigente = respuestaGruposDestinoVigente;
globalThis.bienesEnOtraSala = bienesEnOtraSala;
globalThis.crearControlVersionSolicitudes = crearControlVersionSolicitudes;
globalThis.estadoContadoresAlertas = estadoContadoresAlertas;
globalThis.iniciarEnvioFormularioUnico = iniciarEnvioFormularioUnico;
globalThis.extraerMensajeErrorMovimiento = extraerMensajeErrorMovimiento;
globalThis.renderTipoMovimiento = renderTipoMovimiento;
globalThis.formatearFechaMovimiento = formatearFechaMovimiento;
globalThis.renderFechaMovimiento = renderFechaMovimiento;
globalThis.renderBienesMovimiento = renderBienesMovimiento;
globalThis.renderUbicacionMovimiento = renderUbicacionMovimiento;
globalThis.renderGruposMovimiento = renderGruposMovimiento;
globalThis.renderResponsablesMovimiento = renderResponsablesMovimiento;
globalThis.renderEstadoPrestamo = renderEstadoPrestamo;
globalThis.normalizarTextoOrdenMovimiento = normalizarTextoOrdenMovimiento;
globalThis.renderDetalleMovimiento = renderDetalleMovimiento;
globalThis.renderDetallePrestamo = renderDetallePrestamo;
globalThis.alternarDetalleMovimiento = alternarDetalleMovimiento;
globalThis.datosPresentacionAlerta = datosPresentacionAlerta;
globalThis.resumenBienesAlerta = resumenBienesAlerta;
globalThis.columnasHistorialMovimiento = columnasHistorialMovimiento;
globalThis.columnasPrestamosMovimiento = columnasPrestamosMovimiento;
globalThis.escaparTextoMovimiento = escaparTextoMovimiento;`, helpers);

test('permite traslado sin grupo cuando el destino no ofrece grupos', () => {
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.resolverGruposDestino([], '', []))), {
        valido: true,
        ids: [],
        mensaje: 'La sala no tiene grupos; los bienes quedarán sin grupo.'
    });
});

test('incidencias y reversiones presentan errores Laravel de validaciÃ³n y generales sin duplicarlos', () => {
    assert.equal(helpers.extraerMensajeErrorMovimiento({
        responseJSON: { errors: { descripcion: ['La descripciÃ³n es obligatoria.'], tipo: ['Seleccione un tipo.'] } }
    }, 'fallback'), 'La descripciÃ³n es obligatoria. Seleccione un tipo.');
    assert.equal(helpers.extraerMensajeErrorMovimiento({
        responseJSON: { message: 'La solicitud no es vÃ¡lida.', errors: { motivo: ['La solicitud no es vÃ¡lida.'] } }
    }, 'fallback'), 'La solicitud no es vÃ¡lida.');
    assert.equal(helpers.extraerMensajeErrorMovimiento({ status: 500 }, 'No se pudo completar.'), 'No se pudo completar.');
    assert.match(source, /extraerMensajeErrorMovimiento\(xhr, 'No se pudo registrar la incidencia\.'/);
    assert.match(source, /extraerMensajeErrorMovimiento\(xhr, 'No se pudo registrar la correcci/);
});

test('exige decisión explícita cuando el destino tiene grupos', () => {
    const grupos = [{ idGrupo: 7 }, { idGrupo: 8 }];
    assert.equal(helpers.resolverGruposDestino(grupos, '', []).valido, false);
    assert.equal(helpers.resolverGruposDestino(grupos, 'grupos', []).valido, false);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.resolverGruposDestino(grupos, 'sin_grupo', []))).ids, []);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.resolverGruposDestino(grupos, 'grupos', ['8', '7', '8']))).ids, ['8', '7']);
    assert.match(helpers.resolverGruposDestino(grupos.map((grupo, indice) => ({ ...grupo, nombre: `Grupo ${indice + 1}` })), 'grupos', ['8', '7']).mensaje, /Grupo 2, Grupo 1/);
    assert.equal(helpers.resolverGruposDestino(grupos, 'grupos', ['99']).valido, false);
});

test('busca grupos por nombre sin distinguir mayúsculas ni tildes y admite el identificador como referencia', () => {
    const grupos = [
        { idGrupo: 17, nombre: 'Educación Física' },
        { idGrupo: 28, nombre: 'Laboratorio de química' },
    ];
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarGruposDestino(grupos, 'EDUCACION FISICA'))), [grupos[0]]);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarGruposDestino(grupos, 'QUIMICA'))), [grupos[1]]);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarGruposDestino(grupos, '17'))), [grupos[0]]);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarGruposDestino(grupos, 'no existe'))), []);
});

test('la selección múltiple evita duplicados, permite quitar una opción y descarta IDs ajenos', () => {
    const grupos = [{ idGrupo: 17, nombre: 'Educación Física' }, { idGrupo: 28, nombre: 'Química' }];
    const inicial = helpers.actualizarSeleccionGrupoDestino(grupos, [], 17, true);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.actualizarSeleccionGrupoDestino(grupos, inicial, '17', true))), ['17']);
    const dos = helpers.actualizarSeleccionGrupoDestino(grupos, inicial, 28, true);
    assert.deepEqual(JSON.parse(JSON.stringify(dos)), ['17', '28']);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.filtrarGruposDestino(grupos, 'QUIMICA'))), [grupos[1]]);
    assert.deepEqual(JSON.parse(JSON.stringify(dos)), ['17', '28'], 'buscar no debe descartar selecciones ocultas por el filtro');
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.actualizarSeleccionGrupoDestino(grupos, dos, 17, false))), ['28']);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.actualizarSeleccionGrupoDestino(grupos, ['999', '17'], 999, true))), ['17']);
});

test('resume la sala y grupos actuales de cada bien seleccionado, incluidos los casos sin grupo', () => {
    const bienes = [
        { idBien: 1, etiqueta: 'CBI-A · Mesa', nombreSalaActual: 'Sala Norte', gruposActuales: [{ nombre: 'Mobiliario' }] },
        { idBien: 2, etiqueta: 'CBI-B · Silla', nombreSalaActual: 'Sala Sur', gruposActuales: [] },
    ];
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.resumenGruposActuales(bienes, ['1', 2]))), [
        'CBI-A · Mesa — Sala Norte — Mobiliario',
        'CBI-B · Silla — Sala Sur — Sin grupo',
    ]);
});

test('descarta respuestas atrasadas si cambia la solicitud, la sala o el tipo de movimiento', () => {
    assert.equal(helpers.respuestaGruposDestinoVigente(2, 2, 12, '12', true), true);
    assert.equal(helpers.respuestaGruposDestinoVigente(1, 2, 12, '12', true), false);
    assert.equal(helpers.respuestaGruposDestinoVigente(2, 2, 12, '13', true), false);
    assert.equal(helpers.respuestaGruposDestinoVigente(2, 2, 12, '12', false), false);
});

test('impide resumir como traslado válido un bien que ya está en la sala elegida', () => {
    const bienes = [{ idBien: 1, idSala: 10 }, { idBien: 2, idSala: 11 }];
    assert.equal(helpers.bienesEnOtraSala(bienes, ['1', '2'], 12), true);
    assert.equal(helpers.bienesEnOtraSala(bienes, ['1', '2'], 10), false);
});

test('la interfaz carga por sala, muestra origen y envía una selección explícita al backend', () => {
    assert.match(source, /movimientosUrls\.gruposSala.*encodeURIComponent\(idSala\).*\/grupos/);
    assert.match(source, /respuestaGruposDestinoVigente\(solicitud, solicitudGruposDestino/);
    assert.match(source, /#resumenGruposActuales'\)\.empty\(/);
    assert.match(source, /payload\.idGruposDestino = idsGruposDestino/);
    assert.match(source, /Grupos disponibles en \$\{respuesta\.nombreSala\}/);
    assert.match(view, /Asignar grupos seleccionados a todos los bienes/);
    assert.match(view, /Dejar los bienes sin grupo/);
    assert.match(view, /id="buscarGruposDestino" type="search"/);
    assert.match(view, /id="gruposDestinoSeleccionados"[^>]*aria-label=/);
    assert.match(view, /id="conteoGruposDestino"/);
    assert.match(view, /id="reintentarGruposDestino"[^>]*type="button"/);
    assert.match(view, /id="estadoSelectorGruposDestino"[^>]*role="status"[^>]*aria-live="polite"/);
    assert.match(view, /id="cargandoGruposDestino"[^>]*role="status"[^>]*aria-live="polite"/);
    assert.match(source, /idsGruposDestinoSeleccionados = \[\]/);
    assert.match(source, /#reintentarGruposDestino'\)\.on\('click', cargarGruposDestino\)/);
    assert.match(source, /textContent = grupo\.nombre/);
    assert.match(source, /secundario\.textContent = `ID \$\{grupo\.idGrupo\}`/);
    assert.match(source, /quitar\.setAttribute\('aria-label', `Quitar grupo/);
    assert.match(source, /payload\.idGruposDestino = idsGruposDestino/);
});

test('las cargas de opciones descartan respuestas antiguas y no bloquean el inicio de los historiales', () => {
    const control = helpers.crearControlVersionSolicitudes();
    const primera = control.nueva();
    const segunda = control.nueva();
    assert.equal(control.esActual(primera), false);
    assert.equal(control.esActual(segunda), true);
    assert.match(source, /const cargaOpciones = cargarOpciones\(\);\s*const cargasListado = listar\(\);/);
    assert.doesNotMatch(source, /cargarOpciones\(\)\.then\(listar\)/);
});

test('los contadores de alertas distinguen carga, disponibilidad y error sin reutilizar valores anteriores', () => {
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.estadoContadoresAlertas('cargando'))), {
        valores: ['…', '…', '…', '…'], mensaje: 'Cargando alertas operativas…', ocupado: true,
    });
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.estadoContadoresAlertas('disponible', {
        porVencer: [{}, {}], vencidos: [{}], investigacion: [], revision: [{}, {}, {}],
    }))), { valores: [2, 1, 0, 3], mensaje: 'Alertas actualizadas.', ocupado: false });
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.estadoContadoresAlertas('disponible', {
        porVencer: [{}], vencidos: [], investigacion: [{}], revision: [],
        conteos: { porVencer: 25, vencidos: 4, investigacion: 101, revision: 0 },
    }))).valores, [25, 4, 101, 0]);
    assert.deepEqual(JSON.parse(JSON.stringify(helpers.estadoContadoresAlertas('error'))), {
        valores: ['—', '—', '—', '—'], mensaje: 'Alertas no disponibles.', ocupado: false,
    });
});

test('las alertas presentan bienes, estado, fecha y acción sin limitarse al número de préstamo', () => {
    const vencido = helpers.datosPresentacionAlerta('vencidos', {
        idPrestamoBien: 33,
        fechaPrevistaRetorno: '2026-11-28',
        bienes: [{ idBien: 7, cbi: 'CBI-DEMO-7', descripcion: 'Laptop institucional' }],
    });
    assert.equal(vencido.titulo, 'Préstamo vencido');
    assert.equal(vencido.estado, 'Vencido · devolución pendiente');
    assert.match(vencido.bienes, /CBI CBI-DEMO-7 · Laptop institucional/);
    assert.equal(vencido.fecha, 'Retorno previsto: 28/11/2026');
    assert.equal(vencido.accion, 'Ver préstamo');

    const investigacion = helpers.datosPresentacionAlerta('investigacion', {
        idIncidenciaBien: 12, idBien: 7, tipo: 'ROBO', fechaRegistro: '2026-11-27',
        bien: { idBien: 7, cbi: 'CBI-DEMO-7', descripcion: 'Laptop institucional' },
    });
    assert.equal(investigacion.estado, 'Investigación abierta');
    assert.equal(investigacion.fecha, 'Registrada: 27/11/2026');
    assert.equal(investigacion.accion, 'Ver incidencia');

    const revision = helpers.datosPresentacionAlerta('revision', {
        idBien: 7, cbi: 'CBI-DEMO-7', descripcion: 'Laptop institucional',
        estado_operativo: { nombre: 'En mantenimiento' },
    });
    assert.equal(revision.estado, 'En mantenimiento');
    assert.equal(revision.accion, 'Gestionar bien');
});

test('las listas de alertas muestran primero vencidos y revelan grupos progresivamente', () => {
    assert.match(source, /\['vencidos', 'porVencer', 'investigacion', 'revision'\]/);
    assert.match(source, /filas\.slice\(0, alertasVisibles\[categoria\]\)/);
    assert.match(source, /alertasVisibles\[categoria\] \+= 8/);
    assert.match(source, /Mostrar más/);
    assert.match(source, /Cargar más alertas/);
    assert.match(source, /conteos\.investigacion/);
});

test('el panel global reutiliza el endpoint de alertas, genera enlaces exactos y crea el contenido como texto', () => {
    assert.match(topbar, /data-movimientos-alertas-url="\{\{ route\('movimientos\.alertas'\) \}\}"/);
    assert.match(topbar, /id="movementNotificationItems"/);
    assert.match(appSource, /\$\.get\(notificationRoot\.dataset\.movimientosAlertasUrl\)/);
    assert.match(appSource, /url\.searchParams\.set\('alerta', categoria\)/);
    assert.match(appSource, /url\.searchParams\.set\('id', String\(id\)\)/);
    assert.match(appSource, /titulo\.textContent = item\.titulo/);
    assert.match(appSource, /detalle\.textContent = item\.detalle/);
    assert.match(appSource, /inventra:movimientos-alertas-cargadas/);
    assert.match(source, /inventra:movimientos-alertas-cargadas/);
    assert.match(source, /prestamos\.column\(1\)\.search\(`\^\$\{idSeguro\}\$`, true, false\)/);
    assert.doesNotMatch(source, /prestamos\.column\(0\)\.search\(/);
    assert.match(source, /mostrarPestana\(idPestana, \(\) => \{/);
    assert.match(source, /cargas\.prestamos\?\.always\(\(\) => enfocarPrestamo\(id\)\)/);
    assert.match(source, /selector\?\.seleccionar\(id\)/);
});

test('historial, préstamos y cada grupo de alertas ofrecen carga progresiva con cursor y respuestas obsoletas descartadas', () => {
    for (const id of ['cargarMasMovimientos', 'cargarMasPrestamos']) {
        assert.match(view, new RegExp(`id="${id}"[^>]*hidden`));
        assert.ok(source.includes(`$('#${id}').on('click',`));
    }
    assert.match(source, /cursorFecha: cursor\.fecha[\s\S]*cursorId: cursor\.id/);
    assert.match(source, /categoria, cursorId: cursor\.id/);
    assert.match(source, /versionLista !== solicitudesListado\.alertas/);
    assert.match(source, /r\.paginacion\?\.hayMas/);
    assert.match(source, /btn-cargar-alertas/);
});

test('el guard de envío impide solicitudes simultáneas y siempre permite restaurar el botón', () => {
    const attrs = new Map();
    const buttonAttrs = new Map();
    const button = {
        textContent: 'Guardar', disabled: false, dataset: {},
        setAttribute: (name, value) => buttonAttrs.set(name, value),
        removeAttribute: name => buttonAttrs.delete(name),
    };
    const form = {
        dataset: {}, querySelector: () => button,
        setAttribute: (name, value) => attrs.set(name, value),
        removeAttribute: name => attrs.delete(name),
    };

    const finalizar = helpers.iniciarEnvioFormularioUnico(form, 'Guardando...');
    assert.equal(typeof finalizar, 'function');
    assert.equal(button.disabled, true);
    assert.equal(button.textContent, 'Guardando...');
    assert.equal(attrs.get('aria-busy'), 'true');
    assert.equal(helpers.iniciarEnvioFormularioUnico(form, 'Guardando...'), null);

    finalizar();
    finalizar();
    assert.equal(button.disabled, false);
    assert.equal(button.textContent, 'Guardar');
    assert.equal(form.dataset.envioEnCurso, undefined);
    assert.equal(attrs.has('aria-busy'), false);
    assert.equal(buttonAttrs.has('aria-busy'), false);
    assert.equal(typeof helpers.iniciarEnvioFormularioUnico(form, 'Guardando...'), 'function');
});

test('iniciarEnvioFormularioUnico busca el submit con selectores CSS nativos', () => {
    let selectorUsado = null;
    const button = {
        textContent: 'Registrar', disabled: false, dataset: {},
        setAttribute() {}, removeAttribute() {},
    };
    const form = {
        dataset: {},
        querySelector(selector) {
            selectorUsado = selector;
            assert.notEqual(selector, ':submit', 'querySelector nativo no admite el pseudo-selector jQuery :submit');
            assert.match(selector, /button\[type="submit"\]/);
            assert.match(selector, /input\[type="submit"\]/);
            assert.match(selector, /button:not\(\[type\]\)/);
            return button;
        },
        setAttribute() {}, removeAttribute() {},
    };

    const finalizar = helpers.iniciarEnvioFormularioUnico(form, 'Registrando...');

    assert.equal(typeof finalizar, 'function');
    assert.equal(button.disabled, true);
    finalizar();
    assert.equal(button.disabled, false);
    assert.notEqual(selectorUsado, ':submit');
});

test('todas las acciones de escritura usan el bloqueo compartido y esperan a always para liberar el botón', () => {
    const formularios = [
        'frmMovimientoBien', 'frmPrestamoBien', 'frmIncidenciaBien', 'frmResolverIncidencia',
        'frmEstadoOperativoBien', 'frmReactivarBien', 'frmRevertirMovimiento', 'frmAccionPrestamo',
    ];
    for (const id of formularios) {
        const inicio = source.indexOf(`$('#${id}').on('submit'`);
        assert.notEqual(inicio, -1, `No se encontró el handler de ${id}`);
        const resto = source.slice(inicio);
        const siguiente = resto.slice(5).search(/\$\('#[^']+'\)\.on\('submit'/);
        const bloque = resto.slice(0, siguiente < 0 ? undefined : siguiente + 5);
        assert.match(bloque, /iniciarEnvioFormularioUnico/ , `${id} no bloquea envíos simultáneos`);
        assert.match(bloque, /\.always\(finalizarEnvio\)/, `${id} no restaura el botón al terminar`);
    }
});

test('la vista expone estados accesibles de carga y nombres en botones de acciones con iconos', () => {
    for (const id of ['estadoAlertasBienes', 'estadoOpcionesMovimientos', 'estadoCargaMovimientos', 'estadoCargaPrestamos']) {
        assert.match(view, new RegExp(`id="${id}"[^>]*role="status"[^>]*aria-live="polite"`));
    }
    assert.match(source, /aria-label="Extender plazo del préstamo/);
    assert.match(source, /aria-label="Registrar devolución del bien/);
    assert.match(view, /id="panelGruposTraslado"[^>]*aria-busy=/);
});

test('la navegación por áreas preserva paneles y reajusta ambas tablas al abrir Historial', () => {
    for (const [tab, panel] of [
        ['tabOperar', 'areaOperar'], ['tabSeguimiento', 'areaSeguimiento'],
        ['tabHistorial', 'areaHistorial'], ['tabGestion', 'areaGestion'],
    ]) {
        assert.match(view, new RegExp(`id="${tab}"[^>]*data-bs-target="#${panel}"[^>]*role="tab"`));
        assert.match(view, new RegExp(`id="${panel}"[^>]*role="tabpanel"[^>]*aria-labelledby="${tab}"`));
    }
    assert.match(source, /shown\.bs\.tab/);
    assert.match(source, /evento\.target\.id === 'tabHistorial'/);
    assert.match(source, /\['#dtPrestamosBien', '#dtMovimientosBien'\]/);
    assert.match(source, /columns\.adjust\(\)/);
    assert.match(source, /window\.addEventListener\('resize'/);
    assert.match(view, /id="estadoAlertasBienes"/);
    assert.match(view, /id="cantidadPorVencer"/);
    assert.match(view, /id="detalleAlertasBienes"/);
    assert.match(view, /id="frmFiltroMovimientosBien"/);
});

test('las tablas de historial no usan scroll horizontal: las columnas secundarias pasan al detalle expandible', () => {
    assert.doesNotMatch(source, /scrollX:\s*true/);
    assert.match(source, /columnasOcultablesMovimiento/);
    assert.match(source, /window\.matchMedia\(regla\.media\)/);
    assert.match(view, /class="movimientos-table-shell"[^>]*>(?:(?!<\/section>)[\s\S])*?<table id="dtPrestamosBien"/);
    assert.match(view, /class="movimientos-table-shell"[^>]*>(?:(?!<\/section>)[\s\S])*?<table id="dtMovimientosBien"/);
    assert.doesNotMatch(view, /class="table-responsive"><table id="dt(?:Prestamos|Movimientos)Bien"/);
    assert.match(source, /columns\.adjust\(\)/);
    assert.match(source, /searchPlaceholder: 'Buscar en el historial'/);
    assert.match(source, /searchPlaceholder: 'Buscar préstamos'/);
});

test('tipos de movimiento y estados se presentan con badges semánticos y conservan texto de búsqueda', () => {
    const badge = helpers.renderTipoMovimiento('TRASLADO', 'display');
    assert.match(badge, /movimiento-badge--traslado/);
    assert.match(badge, /Traslado/);
    assert.equal(helpers.renderTipoMovimiento('CAMBIO_RESPONSABLE', 'filter'), 'Cambio de responsable');
    assert.match(helpers.renderEstadoPrestamo('VIGENTE', 'display', { estado: 'VIGENTE', fechaPrevistaRetorno: '2999-12-31' }), /movimiento-badge--warning/);
    assert.equal(helpers.renderEstadoPrestamo('DEVUELTO', 'filter', { estado: 'DEVUELTO' }), 'DEVUELTO');
});

test('fechas usan una presentación legible sin alterar el valor de ordenamiento', () => {
    assert.equal(helpers.formatearFechaMovimiento('2026-11-29 14:05:31'), '29/11/2026 · 14:05');
    assert.equal(helpers.formatearFechaMovimiento('2026-11-29'), '29/11/2026');
    assert.equal(helpers.renderFechaMovimiento('2026-11-29', 'sort'), '2026-11-29');
    assert.match(helpers.renderFechaMovimiento('2026-11-29', 'display'), /datetime="2026-11-29"/);
});

test('formatea timestamps ISO con zona en la hora local y conserva entradas invalidas', () => {
    const zonaOriginal = process.env.TZ;
    try {
        process.env.TZ = 'America/Lima';
        assert.equal(helpers.formatearFechaMovimiento('2026-12-04T03:34:16.000000Z'), '03/12/2026 · 22:34');
        assert.equal(helpers.formatearFechaMovimiento('2026-12-04T03:34:16.000000+00:00'), '03/12/2026 · 22:34');

        process.env.TZ = 'Asia/Tokyo';
        assert.equal(helpers.formatearFechaMovimiento('2026-12-04T03:34:16.000000Z'), '04/12/2026 · 12:34');

        process.env.TZ = 'America/Los_Angeles';
        assert.equal(helpers.formatearFechaMovimiento('2026-12-04T03:34:16.000000Z'), '03/12/2026 · 19:34');
        assert.equal(helpers.formatearFechaMovimiento('2026-99-88T03:34:16.000000Z'), '2026-99-88T03:34:16.000000Z');
        assert.equal(helpers.formatearFechaMovimiento('fecha inválida'), 'fecha inválida');
        assert.equal(helpers.formatearFechaMovimiento(null), 'Sin fecha registrada');
    } finally {
        if (zonaOriginal === undefined) delete process.env.TZ;
        else process.env.TZ = zonaOriginal;
    }
});

test('las celdas distinguen ubicaciones, grupos y responsables, escapando contenido dinámico', () => {
    const hostile = '<img src=x onerror=alert(1)>';
    const bienes = helpers.renderBienesMovimiento([{ idBien: 17, bien: { descripcion: hostile } }], 'display');
    assert.match(bienes, /Bien #17/);
    assert.match(bienes, /&lt;img src=x onerror=alert\(1\)&gt;/);
    assert.doesNotMatch(bienes, /<img/);

    const ubicacion = helpers.renderUbicacionMovimiento([{ nombreSalaOrigen: 'Origen', nombreSalaDestino: 'Destino' }], 'display');
    assert.match(ubicacion, /Origen → Destino/);

    const grupos = helpers.renderGruposMovimiento([{ grupos_snapshot_completo: true, grupos_snapshot: [] }], 'filter');
    assert.equal(grupos, 'Sin grupo asociado → Sin grupo asociado');
    const incompletos = helpers.renderGruposMovimiento([{ grupos_snapshot_completo: false }], 'display');
    assert.match(incompletos, /Snapshot histórico no disponible/);

    const responsables = helpers.renderResponsablesMovimiento([{ nombrePersonalAnterior: 'A', nombrePersonalNuevo: 'B' }], 'display');
    assert.match(responsables, /A → B/);
});

test('el estado inválido de grupos aparece en una sola zona y las alertas usan tarjetas sin duplicar filas', () => {
    assert.match(source, /\$\('#resumenGruposDestino'\)\.text\(estado\.valido \? estado\.mensaje : ''\)/);
    assert.match(source, /\$\('#errorGruposDestino'\)\.text\(estado\.valido \? '' : estado\.mensaje\)/);
    assert.match(source, /movimiento-alert-card/);
    assert.doesNotMatch(source, /textoAlerta\[categoria\]/);
});

test('la configuración de columnas mantiene la correspondencia con datos y orden permitido', () => {
    const historial = helpers.columnasHistorialMovimiento(helpers.escaparTextoMovimiento);
    const prestamos = helpers.columnasPrestamosMovimiento(helpers.escaparTextoMovimiento, true);
    assert.deepEqual(JSON.parse(JSON.stringify(historial.map(columna => columna.data))), [
        'idMovimientoBien', 'idMovimientoBien', 'fechaMovimiento', 'tipo', 'detalles', 'detalles', 'detalles', 'detalles', 'nombreUsuario', 'referenciaDocumental',
    ]);
    assert.deepEqual(JSON.parse(JSON.stringify(historial.map(columna => columna.orderable))), [false, true, true, true, true, true, true, true, true, true]);
    assert.deepEqual(JSON.parse(JSON.stringify(prestamos.map(columna => columna.orderable))), [false, true, true, true, true, true, true, false]);
    assert.deepEqual(JSON.parse(JSON.stringify(prestamos.map(columna => columna.searchable))), [false, true, true, true, true, true, true, false]);
    assert.equal(historial[4].render([{ idBien: 1, bien: { descripcion: 'Árbol portátil' } }], 'sort'), '000000000001 arbol portatil');
    assert.equal(historial[5].render([{ nombreSalaOrigen: 'Álmacen', nombreSalaDestino: 'Ética' }], 'sort'), 'almacen → etica');
    assert.equal(historial[6].render([{ grupos_snapshot_completo: true, grupos_snapshot: [{ lado: 'origen', nombreGrupo: 'Área A' }, { lado: 'destino', nombreGrupo: 'Zona B' }] }], 'sort'), 'area a → zona b');
    assert.equal(historial[7].render([{ nombrePersonalAnterior: 'José Álvarez', nombrePersonalNuevo: 'María León' }], 'sort'), 'jose alvarez → maria leon');
    assert.equal(historial[9].render('Árbol-001', 'sort'), 'arbol-001');
});

test('la fila de historial genera nueve celdas sin mezclar usuario ni referencia', () => {
    const movimiento = {
        idMovimientoBien: 41, fechaMovimiento: '2026-11-29 10:15:00', tipo: 'TRASLADO',
        detalles: [{
            idBien: 12,
            bien: { descripcion: 'Proyector con detalle extenso que debe ocupar varias líneas sin invadir otras columnas' },
            nombreSalaOrigen: 'Sala de origen', nombreSalaDestino: 'Sala de destino',
            grupos_snapshot_completo: true,
            grupos_snapshot: [{ lado: 'origen', nombreGrupo: 'Grupo origen' }, { lado: 'destino', nombreGrupo: 'Grupo destino' }],
            nombrePersonalAnterior: 'Responsable anterior', nombrePersonalNuevo: 'Responsable nuevo',
        }],
        nombreUsuario: 'Operador', referenciaDocumental: 'REF-41',
    };
    const celdas = helpers.columnasHistorialMovimiento(helpers.escaparTextoMovimiento).map(columna => {
        const valor = movimiento[columna.data];
        return columna.render ? columna.render(valor, 'display', movimiento) : valor;
    });
    assert.equal(celdas.length, 10);
    assert.match(celdas[0], /aria-expanded="false"/);
    assert.match(celdas[1], /#41/);
    assert.match(celdas[2], /29\/11\/2026/);
    assert.match(celdas[3], /Traslado/);
    assert.match(celdas[4], /Proyector/);
    assert.match(celdas[4], /<strong class="movimiento-summary__identifier">Bien #12<\/strong>/);
    assert.match(celdas[4], /class="movimiento-summary__secondary"/);
    assert.match(celdas[5], /Sala de origen/);
    assert.match(celdas[6], /Grupo origen/);
    assert.match(celdas[7], /Responsable anterior/);
    assert.equal(celdas[8], 'Operador');
    assert.match(celdas[9], /REF-41/);
    const detalle = helpers.renderDetalleMovimiento(movimiento);
    assert.match(detalle, /<h4>Bien #12<\/h4>/);
    assert.match(detalle, /<p>Proyector con detalle extenso/);
    for (const valor of ['Proyector con detalle extenso', 'Sala de origen', 'Sala de destino', 'Grupo origen', 'Grupo destino', 'Responsable anterior', 'Responsable nuevo', 'Operador', 'REF-41']) {
        assert.ok(detalle.includes(valor), `El detalle debe conservar ${valor}`);
    }
});

test('préstamos renderiza siete celdas y mantiene los campos nulos sin crear columnas extra', () => {
    const prestamo = {
        idPrestamoBien: 88, tipoDestinatario: 'EXTERNO', nombreDestinatarioExterno: 'Unidad receptora', entidadExterna: 'Institución X',
        detalles: [{ idBien: 3, bien: { cbi: 'CBI-003', descripcion: 'Equipo' }, devolucion: false }], fechaPrestamo: '2026-11-20',
        fechaPrevistaRetorno: '2026-12-01', estado: 'VIGENTE',
    };
    const columnas = helpers.columnasPrestamosMovimiento(helpers.escaparTextoMovimiento, true);
    const celdas = columnas.map(columna => columna.render
        ? columna.render(columna.data === null ? null : prestamo[columna.data], 'display', prestamo)
        : prestamo[columna.data]);
    assert.equal(celdas.length, 8);
    assert.match(celdas[0], /aria-controls="detalle-prestamo-88"/);
    assert.match(celdas[2], /Unidad receptora/);
    assert.match(celdas[3], /Equipo/);
    assert.match(celdas[3], /<strong class="movimiento-summary__identifier">Bien #3<\/strong>/);
    assert.match(celdas[3], /CBI CBI-003/);
    assert.match(celdas[4], /20\/11\/2026/);
    assert.match(celdas[5], /01\/12\/2026/);
    const filaNula = { idPrestamoBien: 89, tipoDestinatario: 'INTERNO', destinatario_personal: null, detalles: [], fechaPrestamo: null, fechaPrevistaRetorno: null, estado: null };
    assert.equal(columnas.length, 8);
    assert.match(columnas[2].render(null, 'display', filaNula), /Personal institucional/);
    const detalle = helpers.renderDetallePrestamo({ ...prestamo, detalles: [{ idBien: 3, bien: { cbi: 'CBI-003', descripcion: 'Equipo' }, devolucion: true }] });
    assert.match(detalle, /<h4>Bien #3<\/h4>/);
    assert.match(detalle, /<p class="movimiento-detail__identifier-secondary">CBI CBI-003<\/p>/);
    for (const valor of ['CBI-003', 'Equipo', 'Devuelto', 'Externo', 'Unidad receptora', 'Institución X', '20/11/2026', '01/12/2026']) assert.ok(detalle.includes(valor));
});

test('las tablas reajustan columnas al hacer visible Historial y al redimensionar', () => {
    assert.match(source, /new ResizeObserver\(entradas =>/);
    assert.match(source, /_wrapper \.dt-scroll-body/);
    assert.match(source, /observerScrollportsHistorial\.observe\(elemento\)/);
    assert.match(source, /window\.requestAnimationFrame\(ajustarTablasHistorial\)/);
    assert.doesNotMatch(source, /ajusteHistorialProgramado|clearTimeout\(ajusteHistorial/);
    assert.match(source, /window\.addEventListener\('resize', \(\) => programarAjusteTablasHistorial\(\)/);
    assert.match(source, /shown\.bs\.tab[\s\S]*programarAjusteTablasHistorial\(\)/);
    assert.match(source, /Math\.abs\(ancho - previo\) >= 1/);
    assert.match(source, /const ajustesPendientesHistorial = new Set\(\)/);
    assert.match(source, /if \(frameAjusteHistorial\) return/);
    assert.match(source, /columns\.adjust\(\)/);
    assert.match(source, /areaHistorial.*classList\.contains\('active'\)/);
    assert.match(styles, /table-layout:\s*fixed/);
    assert.match(styles, /#dtMovimientosBien,[\s\S]*?min-width:\s*clamp\(66\.5rem, 80cqi, 88rem\)/);
    assert.match(styles, /#dtPrestamosBien,[\s\S]*?min-width:\s*56rem/);
    assert.match(styles, /#dtPrestamosBien_wrapper \.dt-scroll-head table\.dataTable thead th,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll-body table\.dataTable thead th\s*\{[^}]*padding-right:\s*0\.55rem;[^}]*padding-left:\s*0\.55rem/);
    assert.match(styles, /#dtPrestamosBien_wrapper \.movimiento-col-detalle \.movimiento-detail-header-icon\s*\{[^}]*width:\s*1rem;[^}]*height:\s*1rem/s);
    assert.match(styles, /overflow-wrap:\s*anywhere/);
    assert.match(styles, /#dtMovimientosBien_wrapper \.dt-scroll,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll\s*\{[^}]*container-name:\s*movimiento-table-viewport;[^}]*container-type:\s*inline-size/);
    assert.doesNotMatch(styles, /#dtMovimientosBien_wrapper \.dt-scroll-body,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll-body\s*\{[^}]*container-type:\s*inline-size/);
    assert.match(styles, /\.movimiento-detail\s*\{[^}]*width:\s*100%;[^}]*container-name:\s*movimiento-detail-content;[^}]*container-type:\s*inline-size/s);
    assert.match(styles, /@container movimiento-detail-content \(min-width:\s*48rem\)/);
    assert.match(styles, /@container movimiento-detail-content \(min-width:\s*75rem\)/);
    assert.match(styles, /\.movimiento-fecha\s*\{[^}]*font-size:\s*0\.75rem/);
    assert.match(styles, /\.movimiento-col-tipo \.movimiento-badge[\s\S]*?white-space:\s*normal/);
});

test('las tablas de Movimientos conservan un ancho base explícito por columna', () => {
    for (const id of ['dtMovimientosBien', 'dtPrestamosBien']) {
        const tableTag = view.match(new RegExp(`<table id="${id}"[^>]*>`))?.[0] || '';
        assert.ok(tableTag, `debe existir #${id}`);
        assert.doesNotMatch(tableTag, /\bw-100\b/);

        const inicio = source.indexOf(`function ${id === 'dtMovimientosBien' ? 'columnasHistorialMovimiento' : 'columnasPrestamosMovimiento'}`);
        const siguiente = source.indexOf('function ', inicio + 10);
        const bloque = source.slice(inicio, siguiente === -1 ? undefined : siguiente);
        const anchos = [...bloque.matchAll(/width: '(\d+)px'/g)].map(([, ancho]) => Number(ancho));
        assert.ok(anchos.length > 0, `debe haber anchos base explícitos para ${id}`);
        assert.equal(anchos.reduce((total, ancho) => total + ancho, 0), id === 'dtMovimientosBien' ? 1228 : 822);
    }
});

test('DataTables 2 de Movimientos carga la integración Bootstrap y mantiene una instancia por tabla', () => {
    assert.match(view, /@push\('styles'\)[\s\S]*dataTables\.bootstrap5\.min\.css[\s\S]*@endpush/);
    for (const id of ['dtMovimientosBien', 'dtPrestamosBien']) {
        assert.equal((source.match(new RegExp(`crearDataTable\\('#${id}'`, 'g')) || []).length, 1);
        assert.equal((view.match(new RegExp(`id="${id}"`, 'g')) || []).length, 1);
    }
    assert.doesNotMatch(source, /\.DataTable\s*\(\s*\{/);
    assert.match(styles, /\.movimientos-page \.movimientos-table-shell table\.dataTable\s*\{[^}]*--dt-order-arrow_color:\s*var\(--muted-foreground\)/);
    assert.match(styles, /--dt-order-arrow_color-current:\s*var\(--primary\)/);
    assert.equal((source.match(/activarTooltipsCabeceraMovimientos\('#dt(?:Movimientos|Prestamos)Bien'\)/g) || []).length, 2);
    assert.match(source, /selector:\s*'\[data-bs-toggle="tooltip"\]'[\s\S]*trigger:\s*'hover focus click'/);
});

test('encabezados Blade y columnas configuradas conservan una correspondencia única', () => {
    for (const [id, columnas] of [['dtMovimientosBien', 10], ['dtPrestamosBien', 8]]) {
        const tabla = view.match(new RegExp(`<table id="${id}"[\\s\\S]*?<\\/table>`))?.[0];
        assert.ok(tabla, `No se encontró ${id} en Blade`);
        assert.equal((tabla.match(/<th\b/g) || []).length, columnas, `Cabeceras de ${id}`);
        const cabeceras = [...tabla.matchAll(/<th[^>]*>([\s\S]*?)<\/th>/g)].map(resultado => {
            const contenido = resultado[1];
            const texto = contenido.replace(/<[^>]+>/g, '').trim();
            const etiquetaAccesible = contenido.match(/aria-label="([^"]+)"/)?.[1];
            return texto || (etiquetaAccesible ? `[icon:${etiquetaAccesible}]` : '');
        });
        assert.deepEqual(cabeceras, id === 'dtMovimientosBien'
            ? ['[icon:Ver detalle]', 'ID', 'Fecha', 'Tipo', 'Bienes', 'Ubicación', 'Grupos', 'Responsable', 'Registrado por', 'Referencia']
            : ['[icon:Ver detalle]', 'ID', 'Destinatario', 'Bienes', 'Préstamo', 'Retorno previsto', 'Estado', 'Acciones']);
        assert.match(tabla, /fa-circle-info/);
        assert.match(tabla, /aria-label="Ver detalle"/);
        assert.match(tabla, /data-bs-toggle="tooltip"[^>]*title="Ver detalle"/);
        const configuracion = id === 'dtMovimientosBien'
            ? helpers.columnasHistorialMovimiento(helpers.escaparTextoMovimiento)
            : helpers.columnasPrestamosMovimiento(helpers.escaparTextoMovimiento, true);
        assert.equal(configuracion.length, columnas, `Columnas configuradas de ${id}`);
        const anchos = configuracion.map(columna => columna.width);
        assert.ok(anchos.every(ancho => /^\d+px$/.test(ancho)), `Anchos base en píxeles para ${id}`);
        assert.equal(anchos.reduce((total, ancho) => total + Number.parseInt(ancho, 10), 0), id === 'dtMovimientosBien' ? 1228 : 822,
            `El presupuesto de columnas debe coincidir con el ancho mínimo de ${id}`);
        assert.deepEqual(JSON.parse(JSON.stringify(anchos)), id === 'dtMovimientosBien'
            ? ['50px', '60px', '120px', '130px', '170px', '170px', '96px', '150px', '156px', '126px']
            : ['52px', '60px', '100px', '170px', '120px', '130px', '100px', '90px']);
    }
});

test('cada detalle de movimiento se transforma una sola vez por columna y la recarga sustituye filas previas', () => {
    const detalle = {
        idBien: 12,
        bien: { descripcion: 'Proyector' },
        nombreSalaOrigen: 'Sala A',
        nombreSalaDestino: 'Sala B',
        grupos_snapshot_completo: true,
        grupos_snapshot: [],
        nombrePersonalAnterior: 'Responsable A',
        nombrePersonalNuevo: 'Responsable B',
    };
    for (const renderizar of [helpers.renderBienesMovimiento, helpers.renderUbicacionMovimiento, helpers.renderGruposMovimiento, helpers.renderResponsablesMovimiento]) {
        const resultado = renderizar([detalle], 'display');
        assert.equal((resultado.match(/movimiento-summary__text/g) || []).length, 1);
    }
    assert.match(source, /const filas = Array\.isArray\(r\.listar\) \? r\.listar : \[\];[\s\S]*?bienes\.clear\(\)\.rows\.add\(filas\)\.draw\(\)/);
    assert.match(source, /const filas = Array\.isArray\(r\.listar\) \? r\.listar : \[\];[\s\S]*?prestamos\.clear\(\)\.rows\.add\(filas\)\.draw\(\)/);
});

test('el historial tolera snapshots ocultos o nulos sin renderizar undefined ni null', () => {
    const detalle = {
        idBien: 17,
        bien: { descripcion: 'Bien autorizado' },
        nombreSalaOrigen: null,
        nombreSalaDestino: undefined,
        nombrePersonalAnterior: null,
        nombrePersonalNuevo: undefined,
        grupos_snapshot_completo: false,
        grupos_snapshot: null,
    };
    const ubicacion = helpers.renderUbicacionMovimiento([detalle], 'display');
    const grupos = helpers.renderGruposMovimiento([detalle], 'display');
    const responsables = helpers.renderResponsablesMovimiento([detalle], 'display');
    const detalleHtml = helpers.renderDetalleMovimiento({ idMovimientoBien: 1, detalles: [detalle] });
    for (const resultado of [ubicacion, grupos, responsables, detalleHtml]) {
        assert.doesNotMatch(resultado, /\bundefined\b|\bnull\b/);
    }
    assert.match(ubicacion, /Sin ubicaci/);
    assert.match(responsables, /Sin responsable/);
    assert.match(grupos, /Snapshot hist/);

    const parcial = {
        grupos_snapshot_completo: false,
        grupos_snapshot_lados_visibles: ['destino'],
        grupos_snapshot: [{ lado: 'destino', nombreGrupo: 'Grupo autorizado' }],
    };
    const gruposParciales = helpers.renderGruposMovimiento([parcial], 'filter');
    const detalleParcial = helpers.renderDetalleMovimiento({ idMovimientoBien: 2, detalles: [{ idBien: 17, ...parcial }] });
    assert.match(gruposParciales, /No disponible en este ámbito/);
    assert.match(gruposParciales, /Grupo autorizado/);
    assert.match(detalleParcial, /No disponible en este ámbito/);
    assert.match(detalleParcial, /Grupo autorizado/);
});

test('los controles de detalle usan eventos delegados y filas child sin reinicializar DataTables', () => {
    assert.equal((source.match(/\.on\('click', 'tbody button\[data-tipo-detalle=/g) || []).length, 2);
    assert.match(source, /alternarDetalleMovimiento\(fila, boton, renderDetalleMovimiento\(registro\), registro\.idMovimientoBien, 'movimiento'\)/);
    assert.match(source, /alternarDetalleMovimiento\(fila, boton, renderDetallePrestamo\(registro\), registro\.idPrestamoBien, 'préstamo'\)/);
    assert.equal((source.match(/crearDataTable\('#dtMovimientosBien'/g) || []).length, 1);
    assert.equal((source.match(/crearDataTable\('#dtPrestamosBien'/g) || []).length, 1);
    assert.match(source, /aria-expanded="\$\{abierto\}"/);
});

test('alternar detalle abre y cierra una sola fila child y actualiza estado accesible', () => {
    let abierto = false;
    let contenido = '';
    let clase = '';
    const fila = {};
    const childApi = { show() { abierto = true; return this; } };
    const child = (...args) => {
        if (args.length) {
            [contenido, clase] = args;
            return childApi;
        }
        return childApi;
    };
    child.isShown = () => abierto;
    child.hide = () => { abierto = false; return fila; };
    fila.child = child;
    const atributos = [];
    const icono = { removeClass() { return this; }, addClass() { return this; } };
    const boton = { attr(valor) { atributos.push(valor); return this; }, find() { return icono; } };

    assert.equal(helpers.alternarDetalleMovimiento(fila, boton, '<p>Detalle seguro</p>', 41, 'movimiento'), true);
    assert.equal(abierto, true);
    assert.equal(contenido, '<p>Detalle seguro</p>');
    assert.equal(clase, 'movimiento-detail-row');
    assert.equal(atributos.at(-1)['aria-expanded'], 'true');
    assert.equal(helpers.alternarDetalleMovimiento(fila, boton, '<p>Detalle seguro</p>', 41, 'movimiento'), false);
    assert.equal(abierto, false);
    assert.equal(atributos.at(-1)['aria-expanded'], 'false');
});

test('ambas tablas comparten tipografía de cabecera y conservan el ancho de Detalle', () => {
    assert.match(styles, /#dtMovimientosBien thead th,[\s\S]*?#dtPrestamosBien thead th\s*\{[^}]*font-size:\s*0\.78rem;[^}]*font-weight:\s*700;[^}]*line-height:\s*1\.25/);
    assert.match(styles, /#dtMovimientosBien_wrapper \.dt-scroll-head table\.dataTable thead th,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll-body table\.dataTable thead th\s*\{[^}]*font-size:\s*0\.78rem;[^}]*font-weight:\s*700;[^}]*line-height:\s*1\.25/);
    assert.match(styles, /#dtMovimientosBien_wrapper \.dt-scroll-head \.dt-column-title,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll-body \.dt-column-title\s*\{[^}]*font:\s*inherit/);
    assert.match(styles, /#dtPrestamosBien_wrapper \.movimiento-col-detalle \.movimiento-detail-header-icon\s*\{[^}]*width:\s*1rem/);
    assert.match(styles, /#dtMovimientosBien_wrapper \.dt-scroll-head th\.dt-orderable-asc \.dt-column-order,[\s\S]*?#dtPrestamosBien_wrapper \.dt-scroll-body th\.dt-orderable-desc \.dt-column-order\s*\{[^}]*right:\s*0\.25rem/);
    const historial = helpers.columnasHistorialMovimiento(helpers.escaparTextoMovimiento);
    const prestamos = helpers.columnasPrestamosMovimiento(helpers.escaparTextoMovimiento, true);
    assert.equal(historial[0].width, '50px');
    assert.equal(prestamos[0].width, '52px');
});

test('los contadores de seguimiento usan contraste de tema y una cuadrícula compacta adaptable', () => {
    assert.match(styles, /#panelAlertasBienes \.stat-pill\s*\{[^}]*color:\s*var\(--foreground\);[^}]*background:\s*color-mix\(in srgb, var\(--muted\) 42%, var\(--card\)\)/);
    assert.match(styles, /#panelAlertasBienes \.stat-pill__label\s*\{[^}]*color:\s*var\(--muted-foreground\)/);
    assert.match(styles, /#panelAlertasBienes \.stat-pill strong\s*\{[^}]*color:\s*var\(--foreground\);[^}]*font-variant-numeric:\s*tabular-nums/);
    assert.equal((view.match(/class="col-6 col-xl-3"/g) || []).length, 4);
});

test('contadores largos apilan etiqueta y cifra en tablet vertical y usan iconos semánticos', () => {
    assert.equal((view.match(/class="stat-pill__text"/g) || []).length, 4);
    assert.match(styles, /@media \(max-width:\s*991\.98px\)\s*\{[\s\S]*?#panelAlertasBienes \.stat-pill\s*\{[^}]*flex-direction:\s*column/);
    assert.match(styles, /#panelAlertasBienes \.stat-pill__text\s*\{[^}]*overflow-wrap:\s*anywhere/);
    for (const significado of ['upcoming', 'overdue', 'investigation', 'maintenance']) {
        assert.match(view, new RegExp(`stat-pill__icon--${significado}`));
        assert.match(styles, new RegExp(`#panelAlertasBienes \\.stat-pill__icon--${significado}\\s*\\{[^}]*color:\\s*color-mix`));
    }
});

test('el panel de alertas sigue el encabezado visual compartido y conserva su etiqueta accesible', () => {
    assert.match(view, /<section id="panelAlertasDetalle"[^>]*aria-labelledby="tituloAlertasDetalle">\s*<div class="movimiento-panel__heading"><span class="movimiento-panel__icon"><i class="fa-solid fa-bell" aria-hidden="true"><\/i><\/span>\s*<div>\s*<h5 id="tituloAlertasDetalle">Alertas y acciones de seguimiento<\/h5>\s*<p>Consulta las alertas y el estado de los bienes/);
});

test('las alertas enfocan el ID del préstamo en su columna buscable y esperan la pestaña visible', () => {
    assert.match(source, /prestamos\.column\(1\)\.search\(`\^\$\{idSeguro\}\$`, true, false\)\.draw\(\)/);
    assert.match(source, /prestamos\.column\(1\)\.search\(''\)\.draw\(\)/);
    assert.match(source, /mostrarPestana\(idPestana, \(\) => \{[\s\S]*?cargas\.prestamos\?\.always\(\(\) => enfocarPrestamo\(id\)\)/);
});

test('el formulario de incidencia distribuye selector, tipo, descripción y acción según el ancho', () => {
    assert.match(view, /id="frmIncidenciaBien"[^>]*>[\s\S]*?col-12">\s*<fieldset class="selector-bienes"[^>]*data-selector-source="bienIncidencia"[\s\S]*?col-12 col-md-4 col-xl-3[\s\S]*?col-12 col-md-5 col-xl-7[\s\S]*?col-12 col-md-3 col-xl-2/);
    assert.match(styles, /\.selector-bienes\s*\{[^}]*display:\s*grid;[^}]*gap:\s*var\(--movimientos-selector-gap\)/);
    assert.match(styles, /--movimientos-selector-gap:\s*0\.7rem/);
    assert.match(styles, /\.selector-bienes legend\s*\{[^}]*gap:\s*0\.7rem/);
    assert.match(styles, /\.selector-bienes > \.input-group,[\s\S]*?\.selector-bienes > \[data-selector-estado\]\s*\{[^}]*margin:\s*0 !important/);
});

test('Operar aplica espacios jerárquicos al selector real .movimiento-panel sin alterar Historial', () => {
    assert.match(view, /id="areaOperar"/);
    assert.match(view, /id="frmMovimientoBien"[^>]*class="d-grid movimiento-form"/);
    assert.match(view, /id="frmPrestamoBien"[^>]*class="d-grid movimiento-form"/);
    assert.match(styles, /#areaOperar \.movimiento-panel > \.movimiento-panel__heading\s*\{[^}]*margin-bottom:\s*1\.25rem/);
    assert.match(styles, /#areaOperar \.movimiento-panel > \.movimiento-form\s*\{[^}]*gap:\s*1\.15rem/);
    assert.match(styles, /#areaOperar \.movimiento-panel \.form-label\s*\{[^}]*margin-bottom:\s*0\.5rem/);
    assert.match(styles, /#areaOperar \.selector-bienes legend\s*\{[^}]*margin-bottom:\s*0\.2rem !important/);
    assert.match(styles, /#areaOperar \.selector-bienes > \.form-text\s*\{[^}]*margin-bottom:\s*0\.15rem !important/);
    assert.match(styles, /#areaOperar \.selector-bienes__seleccionados:empty\s*\{\s*display:\s*none/);
});

test('los selectores de grupos comparten el ritmo de espaciado y las listas se adaptan en tableta', () => {
    assert.match(styles, /\.selector-grupos\s*\{[^}]*display:\s*grid;[^}]*gap:\s*var\(--movimientos-selector-gap\)/);
    assert.match(styles, /\.selector-grupos > \.input-group,[\s\S]*?\.selector-grupos > \[role="status"\]\s*\{[^}]*margin:\s*0 !important/);
    assert.match(styles, /@media \(min-width:\s*576px\) and \(max-width:\s*991\.98px\)[\s\S]*?\.selector-bienes__resultados\s*\{[^}]*max-height:\s*16rem[\s\S]*?\.selector-grupos__resultados\s*\{[^}]*max-height:\s*13rem/);
    assert.match(styles, /\.campo-grupos-destino:not\(\[hidden\]\)\s*\{[^}]*display:\s*grid;[^}]*gap:\s*var\(--movimientos-selector-gap\)/);
    assert.match(styles, /#decisionGruposDestino:not\(\[hidden\]\)\s*\{[^}]*display:\s*grid;[^}]*gap:\s*var\(--movimientos-selector-gap\)/);
});

test('Gestión operativa da una fila completa a cada selector y redistribuye los campos por breakpoint', () => {
    assert.match(view, /id="frmRevertirMovimiento"[^>]*>[\s\S]*?col-12 col-lg-3[\s\S]*?col-12 col-lg-6[\s\S]*?col-12 col-lg-3/);
    assert.match(view, /id="frmEstadoOperativoBien"[^>]*>[\s\S]*?col-12">\s*<fieldset class="selector-bienes"[^>]*data-selector-source="bienEstadoOperativo"[\s\S]*?col-12 col-md-4 col-xl-3[\s\S]*?col-12 col-md-5 col-xl-7[\s\S]*?col-12 col-md-3 col-xl-2/);
    assert.match(view, /id="frmReactivarBien"[^>]*>[\s\S]*?col-12">\s*<fieldset class="selector-bienes"[^>]*data-selector-source="bienReactivar"[\s\S]*?col-12 col-md-8 col-xl-10[\s\S]*?col-12 col-md-4 col-xl-2/);
});

test('Operar unifica operaciones directas y solicitudes, y el filtro de Historial usa el estándar', () => {
    assert.match(view, /data-modo-operacion="directo"/);
    assert.match(view, /data-modo-operacion="pedir"/);
    for (const operacion of ['TRASLADO', 'ENTREGA', 'CAMBIO_RESPONSABLE', 'PRESTAMO']) {
        assert.match(view, new RegExp(`data-operacion-directa="${operacion}"`));
    }
    assert.match(view, /@include\('partials\.solicitudesBienForm'\)/);
    assert.match(source, /operacion === 'pedir'/);
    for (const id of ['filtroMovimientoDependencia', 'filtroMovimientoSala']) {
        assert.match(view, new RegExp(`class="col-12 col-sm-6 col-xl-2"><label for="${id}"`));
    }
    assert.match(view, /id="frmFiltroMovimientosBien" class="row g-2 mb-3 tabla-filtros/);
    assert.match(view, /id="filtroMovimientoPersonal"[^>]*class="form-select"/);
});

test('encabezados, filtros de Historial y buscador conservan espacio adaptable', () => {
    assert.match(view, /<header class="modulo-cabecera">[\s\S]*?<h4>Movimientos<\/h4>/);
    assert.match(styles, /\.movimiento-panel__heading > div\s*\{[^}]*flex:\s*1 1 auto;[^}]*min-width:\s*0/);
    assert.match(styles, /#panelPrestamosHistorial > \.movimiento-panel__heading,[\s\S]*?margin-bottom:\s*var\(--movimientos-heading-gap\)/);
    for (const id of ['filtroMovimientoDesde', 'filtroMovimientoHasta', 'filtroMovimientoTipo']) {
        assert.match(view, new RegExp(`class="col-12 col-sm-6 col-xl-2"><label for="${id}"`));
    }
    assert.match(view, /id="filtroMovimientoDependencia"[^>]*class="form-select"/);
    assert.match(view, /selector-bienes selector-bienes--filtro/);
    assert.match(styles, /\.dt-search\s*\{[^}]*position:\s*relative;[^}]*width:\s*min\(19rem, 36vw\)/);
    assert.match(styles, /\.dt-search label\s*\{[^}]*position:\s*absolute;[^}]*top:\s*50%;[^}]*transform:\s*translateY\(-50%\)/);
    assert.match(styles, /\.dt-search input\s*\{[^}]*width:\s*100%;[^}]*max-width:\s*100%;[^}]*box-sizing:\s*border-box;[^}]*padding:\s*0\.45rem 0\.75rem 0\.45rem 2\.25rem/);
    assert.match(styles, /@media \(max-width:\s*767\.98px\)[\s\S]*?\.movimientos-table-shell \.dt-search\s*\{[^}]*width:\s*100%[\s\S]*?\.movimientos-table-shell \.dt-search label\s*\{[^}]*width:\s*0\.9rem/);
});

test('las filas child y su contenido ocupan el ancho de tabla y distribuyen según el ancho real del detalle', () => {
    assert.match(styles, /\.movimientos-table-shell \.movement-detail-row > td\s*\{[^}]*padding:\s*0;[^}]*white-space:\s*normal/s);
    assert.match(styles, /\.movimiento-detail\s*\{[^}]*width:\s*100%;[^}]*max-width:\s*100%;[^}]*box-sizing:\s*border-box;[^}]*container-name:\s*movimiento-detail-content;[^}]*container-type:\s*inline-size/s);
    assert.match(styles, /@container movimiento-detail-content \(min-width:\s*48rem\)/);
    assert.match(styles, /@container movimiento-detail-content \(min-width:\s*75rem\)/);
    assert.doesNotMatch(styles, /\.movimiento-detail\s*\{[^}]*width:\s*100cqi/);
    assert.match(source, /fila\.child\(contenido, 'movimiento-detail-row'\)\.show\(\)/);
});
