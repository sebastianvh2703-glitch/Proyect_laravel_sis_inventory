const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const codigoFlujo = fs.readFileSync('public/js/modulos/consultaIdentidadPersonal.js', 'utf8');
const moduloFlujo = { exports: {} };
vm.runInNewContext(codigoFlujo, { module: moduloFlujo, globalThis: {} });
const crearFlujo = moduloFlujo.exports;

function diferido() {
    let resolver;
    let rechazar;
    const promise = new Promise((resolve, reject) => {
        resolver = resolve;
        rechazar = reject;
    });
    promise.resolver = resolver;
    promise.rechazar = rechazar;
    return promise;
}

test('el flujo evita solicitudes paralelas y conserva una única sugerencia', async () => {
    const solicitud = diferido();
    const estados = [];
    let llamadas = 0;
    const flujo = crearFlujo({
        solicitar: () => { llamadas++; return solicitud; },
        alCambiarEstado: estado => estados.push(estado.tipo),
    });

    flujo.abrir();
    const primera = flujo.consultar({ documento: 'de prueba' });
    assert.equal(flujo.estaPendiente(), true);
    assert.equal(await flujo.consultar({ documento: 'segundo intento' }), false);
    assert.equal(llamadas, 1);

    solicitud.resolver({ estado: 'sugerencia_disponible', sugerencia: { nombre: 'FICTICIO', apellido: 'NO OFICIAL' } });
    const respuesta = await primera;
    assert.equal(respuesta.estado, 'sugerencia_disponible');
    assert.deepEqual(estados, ['cargando', 'respuesta', 'finalizada']);
    assert.equal(flujo.estaPendiente(), false);
});

test('cambiar contexto o cerrar el modal invalida la respuesta atrasada', async () => {
    for (const invalidar of ['invalidar', 'cerrar']) {
        const solicitud = diferido();
        const estados = [];
        const flujo = crearFlujo({ solicitar: () => solicitud, alCambiarEstado: estado => estados.push(estado.tipo) });
        flujo.abrir();
        const resultadoTardio = flujo.consultar({ idProgramaEstudio: 1 });
        flujo[invalidar]();
        solicitud.resolver({ estado: 'sugerencia_disponible', sugerencia: { nombre: 'NO', apellido: 'APLICAR' } });
        assert.equal(await resultadoTardio, false);
        assert.equal(estados.includes('respuesta'), false);
        assert.equal(flujo.estaPendiente(), false);
    }
});

test('aplicar sugerencia requiere confirmar reemplazos manuales y solo aplica identidad', () => {
    const reemplazos = [];
    const aplicados = [];
    const sugerencia = { nombre: 'Nombre sugerido', apellido: 'Apellido sugerido' };
    const identidadActual = { nombre: 'Nombre escrito', apellido: 'Apellido escrito' };

    const cancelada = crearFlujo.aplicarSugerencia(
        sugerencia,
        identidadActual,
        datos => { reemplazos.push(datos); return false; },
        datos => aplicados.push(datos)
    );

    assert.equal(cancelada, false);
    assert.equal(reemplazos.length, 1);
    assert.equal(JSON.stringify(reemplazos[0]), JSON.stringify({
        nombreActual: 'Nombre escrito',
        apellidoActual: 'Apellido escrito',
        nombreSugerido: 'Nombre sugerido',
        apellidoSugerido: 'Apellido sugerido',
    }));
    assert.deepEqual(aplicados, []);

    const confirmada = crearFlujo.aplicarSugerencia(
        sugerencia,
        identidadActual,
        () => true,
        datos => aplicados.push(datos)
    );

    assert.equal(confirmada, true);
    assert.equal(JSON.stringify(aplicados), JSON.stringify([{ nombre: 'Nombre sugerido', apellido: 'Apellido sugerido' }]));
    assert.equal(Object.hasOwn(aplicados[0], 'email'), false);
    assert.equal(Object.hasOwn(aplicados[0], 'telefono'), false);
    assert.equal(Object.hasOwn(aplicados[0], 'direccion'), false);
});

test('sugerencia aplicada a identidad vacía no requiere confirmar y rechaza datos incompletos', () => {
    let confirmaciones = 0;
    let aplicados = 0;
    const confirmar = () => { confirmaciones++; return true; };

    assert.equal(crearFlujo.aplicarSugerencia(
        { nombre: 'Nombre', apellido: 'Apellido' },
        { nombre: '', apellido: '' },
        confirmar,
        () => { aplicados++; }
    ), true);
    assert.equal(confirmaciones, 0);
    assert.equal(aplicados, 1);
    assert.equal(crearFlujo.aplicarSugerencia(
        { nombre: 'Nombre', apellido: ' ' },
        { nombre: '', apellido: '' },
        confirmar,
        () => { aplicados++; }
    ), false);
    assert.equal(aplicados, 1);
});

test('la interfaz protege identidad y separa consulta de alta y sincronizacion', () => {
    const js = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
    const blade = fs.readFileSync('resources/views/modales/modalPersonal.blade.php', 'utf8');
    assert.match(js, /const esAlta = !\$\('#idPersonal'\)\.val\(\)/);
    assert.match(js, /if \(!sugerenciaPendiente\) return;[\s\S]*?\.aplicarSugerencia\([\s\S]*?window\.confirm\([\s\S]*?\$\('#nombrePersonal'\)\.val\(datos\.nombre\)/);
    assert.match(js, /establecerIdentidadBloqueada\(true, true\)/);
    assert.match(js, /window\.puedeEditarIdentidad/);
    assert.match(js, /idPersonal: \$\('#idPersonal'\)\.val\(\)/);
    assert.match(js, /btnSincronizarIdentidad/);
    assert.match(js, /window\.confirm\('Se desbloquear/);
    assert.match(blade, /legend[^>]*>(?:<i[^>]*><\/i>)?Identidad</);
    assert.match(blade, /legend[^>]*>(?:<i[^>]*><\/i>)?Contacto</);
    assert.match(blade, /Datos consultados/);
    assert.match(blade, /id="btnSincronizarIdentidad"/);
    assert.match(blade, /type="button"[^>]*id="btnAplicarSugerenciaIdentidad"/);
    assert.doesNotMatch(js, /\.val\(respuesta\.sugerencia\.(?:nombre|apellido)\)/);
    assert.doesNotMatch(js, /id="btnConsultarIdentidad"[^>]*type="submit"/);
    assert.match(js, /actualizarAyudaTipoDocumento/);
    assert.match(js, /replace\(\/\\D\/g, ''\)\.slice\(0, 8\)/);
    assert.match(blade, /id="avisoDocumentoManual"/);
    assert.match(js, /sugerenciaAplicada/);
    assert.match(js, /forzar_actualizacion: 1/);
});

test('los campos DNI filtran a ocho digitos y los otros documentos conservan captura manual', () => {
    const js = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
    const blade = fs.readFileSync('resources/views/modales/modalPersonal.blade.php', 'utf8');
    assert.match(js, /attr\('maxlength', esDni \? '8' : '30'\)/);
    assert.match(js, /1–30 caracteres; A–Z y 0–9, empezando con letra o número/);
    assert.match(js, /No hay consulta automática para \$\{nombreTipo\}/);
    assert.match(js, /La consulta automática de DNI no está disponible ahora/);
    assert.match(blade, /id="avisoDocumentoManual"/);
    assert.match(js, /\$\('#nombrePersonal, #apellidoPersonal'\)\.val\(''\)/);
});

test('el campo documento conserva la unión visual cuando no hay un botón de consulta visible', () => {
    const js = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
    const css = fs.readFileSync('public/css/modulos/gestion.css', 'utf8');

    assert.match(js, /campo-icono--consulta-visible/);
    assert.match(js, /\.toggleClass\('campo-icono--consulta-visible', accionVisible\)/);
    assert.match(css, /\.input-group:not\(\.has-validation\)\.campo-icono:not\(\.campo-icono--consulta-visible\) > \.form-control\.consulta-documento-control/);
    assert.match(css, /border-top-right-radius: var\(--bs-border-radius\)/);
    assert.match(css, /border-bottom-right-radius: var\(--bs-border-radius\)/);
});

test('Personal presenta duplicados y comprueba el registro local antes de iniciar DNI', () => {
    const js = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
    const blade = fs.readFileSync('resources/views/modales/modalPersonal.blade.php', 'utf8');
    const inicioAlta = js.indexOf("$btnConsultarIdentidad.on('click'");
    const finAlta = js.indexOf("$btnSincronizarIdentidad.on('click'", inicioAlta);
    const alta = js.slice(inicioAlta, finAlta);
    const inicioEdicion = finAlta;
    const finEdicion = js.indexOf("$('#abrirRegistroDuplicadoPersonal').on('click'", inicioEdicion);
    const edicion = js.slice(inicioEdicion, finEdicion);

    assert.match(blade, /id="duplicadoDocumentoPersonal"[^>]*role="status"/);
    assert.match(blade, /id="abrirRegistroDuplicadoPersonal"[^>]*hidden/);
    assert.match(blade, /id="sugerenciaIdentidad"[^>]*hidden/);
    assert.match(blade, /id="documentoSugeridoIdentidad"/);
    assert.match(blade, /id="textoSugerenciaIdentidad"/);
    assert.match(blade, /id="apellidosSugeridosIdentidad"/);
    assert.match(blade, /<button[^>]*class="[^"]*consulta-documento-boton"[^>]*id="btnConsultarIdentidad"/);
    assert.match(blade, /<button[^>]*class="[^"]*consulta-documento-boton"[^>]*id="btnSincronizarIdentidad"/);
    assert.match(alta, /comprobarDocumentoLocal\(\{ forzar: true \}\)/);
    assert.match(alta, /estado !== 'no_registrado'/);
    assert.match(alta, /flujoConsultaIdentidad\.consultar\(datos\)/);
    assert.ok(alta.indexOf("estado !== 'no_registrado'") < alta.indexOf('flujoConsultaIdentidad.consultar(datos)'));
    assert.match(edicion, /comprobarDocumentoLocal\(\{ forzar: true \}\)/);
    assert.match(edicion, /idPersonal: \$\('#idPersonal'\)\.val\(\)/);
    assert.match(edicion, /flujoConsultaIdentidad\.consultar\(/);
    assert.match(js, /abrirEdicionPersonal\(id\)/);
});
