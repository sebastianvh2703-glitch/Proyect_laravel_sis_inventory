const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const programa = fs.readFileSync('public/js/modulos/programaestudio.js', 'utf8');
const institucion = fs.readFileSync('public/js/modulos/institucion.js', 'utf8');
const vistaPrograma = fs.readFileSync('resources/views/paginas/Mprogramaestudio.blade.php', 'utf8');
const vistaInstitucion = fs.readFileSync('resources/views/paginas/Minstitucion.blade.php', 'utf8');
const partialTarjetas = fs.readFileSync('resources/views/partials/listado-tarjetas.blade.php', 'utf8');
const css = fs.readFileSync('public/css/estilo.css', 'utf8');
const reporte = fs.readFileSync('public/js/modulos/reporte.js', 'utf8');
const vistaReporte = fs.readFileSync('resources/views/paginas/Mreporte.blade.php', 'utf8');
const estilosDialogosGestion = fs.readFileSync('public/css/modulos/gestion-dialogos.css', 'utf8');

test('Programas usa tarjetas institucionales con filtros, estados de carga y acciones existentes', () => {
    assert.match(programa, /crearListadoTarjetas\('#listaProgramasEstudio'/);
    assert.match(programa, /programa\.institucion\?\.nombre/);
    assert.match(programa, /programa\.coordinadorArea\?\.nombre/);
    assert.match(programa, /asistenteAreaT1/);
    assert.match(programa, /asistenteAreaT2/);
    assert.match(programa, /mensajeErrorConDatos/);
    assert.match(programa, /window\.puedeEditar/);
    assert.match(programa, /window\.urlEliminar/);
    assert.match(programa, /conservarResponsableHistorico\(/);
    assert.match(programa, /listaProgramas\.recargar\(\)/);
    assert.match(vistaPrograma, /partials\.listado-tarjetas/);
    assert.match(vistaPrograma, /'campo' => 'institucion\.idInstitucion'/);
    assert.match(vistaPrograma, /'campo' => 'st_registro'/);
    assert.doesNotMatch(vistaPrograma, /id="dtProgramaEstudio"/);
});

test('Instituciones usa tarjetas con filtro de estado, predeterminada y carga protegida', () => {
    assert.match(institucion, /crearListadoTarjetas\('#listaInstituciones'/);
    assert.match(institucion, /mensajeErrorConDatos/);
    assert.match(institucion, /listaInstituciones\.recargar\(\)/);
    assert.match(institucion, /esPredeterminada/);
    assert.match(institucion, /btnPredeterminar/);
    assert.match(institucion, /btnQuitarPredeterminada/);
    assert.match(vistaInstitucion, /partials\.listado-tarjetas/);
    assert.match(vistaInstitucion, /'campo' => 'st_registro'/);
    assert.doesNotMatch(vistaInstitucion, /id="dtInstitucion"/);
    assert.doesNotMatch(institucion, /crearDataTable\(/);
});

test('Programas conserva formulario, responsables, navegación a salas, detalle y acciones', () => {
    assert.match(programa, /\$\.get\(window\.urlListarInstituciones/);
    assert.match(programa, /llenarSelectPersonales\('coordinador'/);
    assert.match(programa, /llenarSelectPersonales\('asistente'/);
    assert.match(programa, /idInstitucion,\s*nombre,\s*descripcion,\s*observacion,\s*idCoordinadorArea,\s*idAsistenteAreaT1,\s*idAsistenteAreaT2/);
    assert.match(programa, /detalleProgramaVerSalas.*window\.urlSalasPrograma/s);
    assert.match(programa, /\$\('#listaProgramasEstudio'\)\.on\('click', '\.btnVerPrograma'/);
    assert.match(programa, /\$\('#listaProgramasEstudio'\)\.on\('click', '\.btnEditar'/);
    assert.match(programa, /\$\('#listaProgramasEstudio'\)\.on\('click', '\.btnEliminar'/);
});

test('Instituciones conserva campos, edición, desactivación y respuestas JSON existentes', () => {
    for (const campo of ['ruc', 'nombre', 'fundadoEn', 'director', 'telefono', 'email', 'direccion', 'sitioWeb']) {
        assert.ok(institucion.includes(campo), `se conserva el campo ${campo}`);
    }
    assert.match(institucion, /\$\.get\(window\.urlListar\)/);
    assert.match(institucion, /\$\.get\(window\.urlObtenerId, \{ id_institucion: id \}/);
    assert.match(institucion, /window\.urlEditar/);
    assert.match(institucion, /window\.urlEliminar/);
    assert.doesNotMatch(institucion, /mision|vision/i);
});

test('Instituciones consulta RUC mediante el endpoint protegido y conserva el ingreso manual', () => {
    const modal = fs.readFileSync('resources/views/modales/modalInstitucion.blade.php', 'utf8');
    assert.match(modal, /id="btnBuscarRucInstitucion"[^>]*disabled/);
    assert.match(modal, /<button[^>]*class="[^"]*consulta-documento-boton"[^>]*id="btnBuscarRucInstitucion"/);
    assert.match(modal, /id="btnSincronizarRucInstitucion"[^>]*hidden[^>]*disabled/);
    assert.match(modal, /id="estadoConsultaRuc"[^>]*role="status"/);
    assert.match(modal, /id="vistaPreviaRuc"[^>]*hidden/);
    for (const campo of [
        'datoEstadoRuc', 'datoCondicionRuc', 'datoUbicacionRuc', 'datoDireccionRuc', 'datoTipoRuc',
        'datoActividadEconomicaRuc', 'datoNumeroTrabajadoresRuc', 'datoTipoFacturacionRuc',
        'datoTipoContabilidadRuc', 'datoComercioExteriorRuc', 'datoAgenteRetencionRuc',
        'datoBuenContribuyenteRuc', 'detalleDireccionDesglosadaRuc', 'datoUbigeoRuc', 'datoViaTipoRuc',
        'datoViaNombreRuc', 'datoZonaCodigoRuc', 'datoZonaTipoRuc', 'datoNumeroRuc', 'datoInteriorRuc',
        'datoLoteRuc', 'datoDptoRuc', 'datoManzanaRuc', 'datoKilometroRuc', 'detalleLocalesAnexosRuc'
    ]) assert.ok(modal.includes(`id="${campo}"`), `muestra ${campo} en la vista previa avanzada`);
    assert.doesNotMatch(modal, /misionInstitucion|visionInstitucion/);
    assert.match(institucion, /window\.consultaRucDisponible/);
    assert.match(institucion, /window\.urlConsultarRucInstitucion/);
    assert.match(institucion, /aplicarDatosRucInstitucion/);
    assert.match(institucion, /type: 'POST',[\s\S]*?url: window\.urlConsultarRucInstitucion/);
    assert.match(institucion, /sugerenciaRuc = respuesta\.datos/);
    assert.match(institucion, /JSON\.stringify\(locales, null, 2\)/);
    assert.match(institucion, /aplicarDatosRuc\(sugerenciaRuc, \{ sobrescribir: true \}\)/);
    assert.doesNotMatch(institucion, /aplicarDatosRuc\(datos\);/);
    assert.match(institucion, /if \(sobrescribir \|\| !campo\.val\(\)\.trim\(\)\)/);
    assert.doesNotMatch(institucion, /api\.decolecta\.com/);
});

test('Instituciones verifica el RUC local antes de consultar y permite abrir el registro duplicado', () => {
    const modal = fs.readFileSync('resources/views/modales/modalInstitucion.blade.php', 'utf8');
    const institucion = fs.readFileSync('public/js/modulos/institucion.js', 'utf8');
    const inicioConsulta = institucion.indexOf('function iniciarConsultaRuc(');
    const finConsulta = institucion.indexOf("$btnBuscarRuc.on('click'", inicioConsulta);
    const flujoConsulta = institucion.slice(inicioConsulta, finConsulta);
    const inicioEdicion = institucion.indexOf("$('#abrirInstitucionDuplicada').on('click'");
    const finEdicion = institucion.indexOf("$('#btnAplicarDatosRuc').on('click'", inicioEdicion);
    const flujoEdicion = institucion.slice(inicioEdicion, finEdicion);

    assert.match(modal, /id="duplicadoRucInstitucion"[^>]*role="status"/);
    assert.match(modal, /id="abrirInstitucionDuplicada"[^>]*hidden/);
    assert.match(flujoConsulta, /comprobarRucLocal\(\{ forzar: true \}\)/);
    assert.match(flujoConsulta, /estado !== 'no_registrado'/);
    assert.match(flujoConsulta, /consultarRuc\(forzar\)/);
    assert.ok(flujoConsulta.indexOf("estado !== 'no_registrado'") < flujoConsulta.indexOf('consultarRuc(forzar)'));
    assert.match(institucion, /idInstitucion: \$\('#idInstitucion'\)\.val\(\)/);
    assert.match(flujoEdicion, /abrirEdicionInstitucion\(id\)/);
});

test('las acciones globales de alta quedan reservadas al Administrador sin quitar edición asignada', () => {
    assert.match(vistaPrograma, /window\.puedeCrearPrograma = @json\(\\App\\Helpers\\Permisos::esAdmin\(\)\)/);
    assert.match(vistaPrograma, /@if \(\\App\\Helpers\\Permisos::esAdmin\(\)\)[\s\S]*data-bs-target="#agregarProgramaEstudio"/);
    assert.match(programa, /const puedeCrearPrograma = !!window\.puedeCrearPrograma/);
    assert.match(programa, /id \? !puedeEditar : !puedeCrearPrograma/);
    assert.match(programa, /if \(!puedeEditar\)[\s\S]*\.btnEditar/);

    assert.match(vistaInstitucion, /window\.puedeAdministrarInstituciones = @json\(\\App\\Helpers\\Permisos::esAdmin\(\)\)/);
    assert.match(vistaInstitucion, /@if \(\\App\\Helpers\\Permisos::esAdmin\(\)\)[\s\S]*data-bs-target="#agregarInstitucion"/);
    assert.match(institucion, /const admin = puedeAdministrarInstituciones \?/);
    assert.match(institucion, /if \(!puedeAdministrarInstituciones\) return;/);
});

test('Programas usa las tarjetas y estilos compartidos sin cambiar estilos globales de DataTables', () => {
    assert.match(vistaPrograma, /partials\.listado-tarjetas/);
    assert.match(partialTarjetas, /data-card-list/);
    assert.match(partialTarjetas, /data-card-filter/);
    assert.match(partialTarjetas, /data-card-clear-filters/);
    assert.match(css, /\.organizacion-card-grid/);
    assert.match(css, /\.organizacion-card-list__controls/);
    assert.match(css, /\.estructura-datatable-shell \.dt-scroll\s*\{[^}]*width:\s*100%/s);
    assert.doesNotMatch(css, /(^|\n)\.dt-container\s*\{/);
});

test('Reportes puede limpiar todos los filtros sin descartar consultas atrasadas', () => {
    assert.match(vistaReporte, /id="limpiarFiltrosReporte"/);
    assert.match(reporte, /\$\('#limpiarFiltrosReporte'\)\.on\('click'/);
    assert.match(reporte, /cargarSalas\('', ''\)/);
    assert.match(reporte, /let solicitudInventarios = 0/);
    assert.match(reporte, /if \(solicitud !== solicitudInventarios\) return/);
});

test('desplegar el detalle del reporte no selecciona el inventario de la fila', () => {
    assert.match(reporte, /TablaEstandar\.plegable\(table, document\.getElementById\('reporteTablaShell'\)/);
    assert.match(reporte, /if \(\$\(event\.target\)\.closest\('input, button, a'\)\.length\) return/);
});

test('los modales de gestión mantienen cabecera y pie visibles mientras desplazan el formulario', () => {
    for (const vista of [
        'resources/views/paginas/Mbien.blade.php',
        'resources/views/paginas/Mgrupo.blade.php',
        'resources/views/paginas/MimportacionBienes.blade.php',
        'resources/views/paginas/Minstitucion.blade.php',
        'resources/views/paginas/Mprogramaestudio.blade.php',
        'resources/views/paginas/Msala.blade.php'
    ]) {
        assert.match(fs.readFileSync(vista, 'utf8'), /css\/modulos\/gestion-dialogos\.css/);
    }
    for (const modal of [
        'modalBien.blade.php', 'modalBienDetalle.blade.php', 'modalGrupo.blade.php', 'modalGrupoDetalle.blade.php',
        'modalInstitucion.blade.php', 'modalInstitucionDetalle.blade.php', 'modalProgramaEstudio.blade.php',
        'modalProgramaDetalle.blade.php', 'modalSala.blade.php'
    ]) {
        assert.match(fs.readFileSync(`resources/views/modales/${modal}`, 'utf8'), /modal-panel--gestion/);
    }
    assert.match(estilosDialogosGestion, /min-height:\s*0/);
    assert.match(estilosDialogosGestion, /overflow-y:\s*auto/);
    assert.match(estilosDialogosGestion, /flex:\s*0 0 auto/);
});
