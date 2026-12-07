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

test('Instituciones conserva DataTables, columnas, orden, carga protegida y exportaciones deshabilitadas', () => {
    assert.match(institucion, /crearDataTable\('#dtInstitucion'/);
    assert.match(institucion, /order: \[\[4, 'asc'\], \[0, 'desc'\]\]/);
    assert.equal((institucion.match(/\{ data:/g) || []).length, 6);
    assert.match(institucion, /crearControladorCargaDataTable\(/);
    assert.match(institucion, /requestAnimationFrame/);
    assert.doesNotMatch(institucion, /buttons:|exportacion:/);
    assert.match(vistaInstitucion, /class="estructura-datatable-shell"/);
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
    for (const campo of ['ruc', 'nombre', 'fundadoEn', 'director', 'telefono', 'email', 'direccion', 'sitioWeb', 'mision', 'vision']) {
        assert.ok(institucion.includes(campo), `se conserva el campo ${campo}`);
    }
    assert.match(institucion, /\$\.get\(window\.urlListar\)/);
    assert.match(institucion, /\$\.get\(window\.urlObtenerId, \{ id_institucion: id \}/);
    assert.match(institucion, /window\.urlEditar/);
    assert.match(institucion, /window\.urlEliminar/);
});

test('las acciones globales de alta quedan reservadas al Administrador sin quitar edición asignada', () => {
    assert.match(vistaPrograma, /window\.puedeCrearPrograma = @json\(\\App\\Helpers\\Permisos::esAdmin\(\)\)/);
    assert.match(vistaPrograma, /@if \(\\App\\Helpers\\Permisos::esAdmin\(\)\)[\s\S]*data-bs-target="#agregarProgramaEstudio"/);
    assert.match(programa, /const puedeCrearPrograma = !!window\.puedeCrearPrograma/);
    assert.match(programa, /id \? !puedeEditar : !puedeCrearPrograma/);
    assert.match(programa, /if \(!puedeEditar\)[\s\S]*\.btnEditar/);

    assert.match(vistaInstitucion, /window\.puedeAdministrarInstituciones = @json\(\\App\\Helpers\\Permisos::esAdmin\(\)\)/);
    assert.match(vistaInstitucion, /@if \(\\App\\Helpers\\Permisos::esAdmin\(\)\)[\s\S]*data-bs-target="#agregarInstitucion"/);
    assert.match(institucion, /if \(!puedeAdministrarInstituciones\) return ''/);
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
