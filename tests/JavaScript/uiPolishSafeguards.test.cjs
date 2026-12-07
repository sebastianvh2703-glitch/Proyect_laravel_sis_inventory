const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const leer = ruta => fs.readFileSync(ruta, 'utf8');
const bienes = leer('public/js/modulos/bien.js');
const inventario = leer('public/js/modulos/inventario.js');
const inventarioCss = leer('public/css/modulos/inventario.css');
const tablaEstandarCss = leer('public/css/tabla-estandar.css');
const importacion = leer('public/js/modulos/importacionBienes.js');
const reporte = leer('public/js/modulos/reporte.js');
const vistaReporte = leer('resources/views/paginas/Mreporte.blade.php');
const estilosReporte = leer('public/css/modulos/reporte.css');
const detalleAccesible = leer('public/js/modulos/detalle-tabla-accesible.js');

test('limpiar filtros de Bienes conserva la bÃºsqueda y elimina el filtro de ruta sin recargar la pÃ¡gina', () => {
    const limpiar = bienes.match(/\$\('#limpiarFiltrosBienes'\)\.on\('click',[\s\S]*?\n    \}\);/);
    assert.ok(limpiar);
    assert.match(limpiar[0], /bienQueryPrograma = ''/);
    assert.match(limpiar[0], /listarBienes\(\)/);
    assert.doesNotMatch(limpiar[0], /table\.search\(['"]['"]\)|location\.reload/);
});

test('limpiar filtros de Inventarios conserva la bÃºsqueda general de la tabla', () => {
    const limpiar = inventario.match(/function volverAlListadoCompleto\(\) \{[\s\S]*?\n    \}/);
    assert.ok(limpiar);
    assert.match(limpiar[0], /filterNumero\.val\(''\)/);
    assert.match(limpiar[0], /llenarFiltroSalas\(\)\.always\(listarInventarios\)/);
    assert.doesNotMatch(limpiar[0], /table\.search\(/);
    assert.match(inventario, /filtrosActivosInventario\.on\('input change', actualizarVisibilidadLimpiarInventario\)/);
});

test('limpiar filtros del importador no borra bÃºsqueda ni selecciÃ³n de filas', () => {
    const limpiar = importacion.match(/\$\('#limpiarFiltros'\)\.on\('click',[\s\S]*?\n    \}\);/);
    assert.ok(limpiar);
    assert.match(limpiar[0], /filtrosImportacion\.val\(''\)/);
    assert.doesNotMatch(limpiar[0], /buscarFilaImportacion|seleccionadas\.clear/);
    assert.match(leer('resources/views/paginas/MimportacionBienes.blade.php'), /id="limpiarFiltros"[^>]*hidden/);
});

test('limpiar filtros de Reportes conserva la selecciÃ³n si el inventario sigue visible', () => {
    const limpiar = reporte.match(/\$\('#limpiarFiltrosReporte'\)\.on\('click',[\s\S]*?\n    \}\);/);
    assert.ok(limpiar);
    assert.match(limpiar[0], /\$\('#salaReporte'\)\.val\(''\)/);
    assert.doesNotMatch(limpiar[0], /inventarioSeleccionadoId\s*=\s*null/);
    assert.match(limpiar[0], /actualizarVisibilidadLimpiarReporte\(\)/);
    assert.match(vistaReporte, /id="limpiarFiltrosReporte"[^>]*hidden/);
});

test('el encabezado de Reportes pertenece a la tarjeta de la pÃ¡gina y no al Ã¡rea imprimible', () => {
    assert.match(vistaReporte, /class="surface-card[^\"]*reporte-page"[^>]*>\s*<header class="modulo-cabecera">/);
    assert.match(vistaReporte, /<header class="modulo-cabecera">[\s\S]*?<div id="reportePrintArea" class="reporte-print-area">/);
});

test('las listas de Programas, Salas y Grupos conservan bÃºsqueda y estado al limpiar sus filtros', () => {
    for (const [ruta, nombre] of [
        ['public/js/modulos/programaestudio.js', 'listaProgramas'],
        ['public/js/modulos/sala.js', 'listaSalas'],
        ['public/js/modulos/grupo.js', 'listaGrupos']
    ]) {
        const codigo = leer(ruta);
        assert.match(codigo, new RegExp(`${nombre}\\.filtrar\\([^;]*data-card-search`));
        assert.doesNotMatch(codigo, /window\.location\.reload\(\)/);
        assert.match(codigo, /data-card-clear-filters/);
    }
});

test('los detalles plegables enlazan el control con el panel para tecnologÃ­as de asistencia', () => {
    assert.match(detalleAccesible, /setAttribute\('aria-controls', id\)/);
    assert.match(detalleAccesible, /panel\.id = id/);
    assert.match(detalleAccesible, /removeAttribute\('aria-controls'\)/);
    for (const vista of [
        'resources/views/paginas/Mbien.blade.php',
        'resources/views/paginas/Minstitucion.blade.php',
        'resources/views/paginas/Minventario.blade.php',
        'resources/views/paginas/Mreporte.blade.php'
    ]) assert.match(leer(vista), /js\/modulos\/detalle-tabla-accesible\.js/);
});

test('Inventarios prioriza unidad y acciones legibles antes de plegar columnas secundarias en mÃ³vil', () => {
    assert.doesNotMatch(inventario, /inventario-id-mobile/);
    assert.match(tablaEstandarCss, /table\.tabla-estandar__tabla > thead > tr > th[\s\S]*?white-space:\s*nowrap/);
    assert.match(inventarioCss, /\.inventario-page \.inventario-table-shell #dtInventario_wrapper table#dtInventario > tbody > tr > td\s*\{[\s\S]*?white-space:\s*normal[\s\S]*?overflow-wrap:\s*anywhere/);
    assert.doesNotMatch(inventarioCss, /\.dt-scroll-head/);
    assert.match(inventarioCss, /\.inventario-col-acciones \.acciones-fila\s*\{[\s\S]*?grid-template-columns:\s*repeat\(2/);
    assert.doesNotMatch(inventarioCss, /dt-scroll col:nth-child\(\d+\)/);
    assert.match(inventario, /\[2, 104, 'Sala'\][\s\S]*\[8, 84, 'Estado'\][\s\S]*\[0, 64, 'ID'\]/);
    assert.match(inventario, /anchosMinimos: \{ 0: 64,[\s\S]*1: 132,[\s\S]*10: 96 \}/);
    assert.match(inventario, /adaptarAlDibujar: true/);
});

test('las acciones por fila mantienen la misma iconografÃ­a sin cambiar sus selectores', () => {
    for (const [ruta, selector] of [
        ['public/js/modulos/bien.js', 'btnEditar'],
        ['public/js/modulos/inventario.js', 'btnEditar'],
        ['public/js/modulos/programaestudio.js', 'btnEditar'],
        ['public/js/modulos/sala.js', 'btnEditar'],
        ['public/js/modulos/grupo.js', 'btnEditar']
    ]) {
        const codigo = leer(ruta);
        assert.match(codigo, new RegExp(`clase: '${selector}', icono: 'pencil'`));
        assert.match(codigo, /TablaEstandar\.grupo\(/);
    }
    const institucion = leer('public/js/modulos/institucion.js');
    assert.match(institucion, /accion-fila--editar btnEditar[\s\S]*?bi bi-pencil/);
    assert.match(institucion, /accion-fila--desactivar btnEliminar[\s\S]*?bi bi-x-circle/);
    for (const ruta of [
        'public/js/modulos/bien.js', 'public/js/modulos/programaestudio.js',
        'public/js/modulos/sala.js', 'public/js/modulos/grupo.js'
    ]) {
        const codigo = leer(ruta);
        assert.ok(codigo.includes("'x-circle'"), `falta icono de desactivaciÃ³n en ${ruta}`);
        assert.ok(codigo.includes("'check-circle'"), `falta icono de activaciÃ³n en ${ruta}`);
    }
});

test('las ayudas de gestiÃ³n describen el mÃ³dulo y se apilan en mÃ³vil', () => {
    for (const ruta of [
        'resources/views/paginas/Mbien.blade.php',
        'resources/views/paginas/Minstitucion.blade.php',
        'resources/views/paginas/Minventario.blade.php',
        'resources/views/paginas/Mreporte.blade.php',
        'resources/views/paginas/Mprogramaestudio.blade.php',
        'resources/views/paginas/Msala.blade.php',
        'resources/views/paginas/Mgrupo.blade.php',
        'resources/views/paginas/MimportacionBienes.blade.php',
        'resources/views/paginas/Mcatalogo.blade.php',
        'resources/views/paginas/Mdependencia.blade.php',
        'resources/views/paginas/Mpersonal.blade.php',
        'resources/views/paginas/Musuario.blade.php'
    ]) {
        const vista = leer(ruta);
        assert.match(vista, /ayuda-breve--contextual/);
        assert.match(vista, /ayuda-breve__bloque/);
        assert.match(vista, /bi-info-circle/);
    }
    const css = leer('public/css/modulos/gestion.css');
    assert.match(css, /\.ayuda-breve--contextual \.ayuda-breve__contenido[\s\S]*?grid-template-columns/);
    assert.match(css, /@media \(max-width: 767\.98px\)[\s\S]*?\.ayuda-breve--contextual \.ayuda-breve__contenido[\s\S]*?grid-template-columns: minmax\(0, 1fr\)/);
    assert.doesNotMatch(leer('resources/views/paginas/Mmovimientos.blade.php'), /ayuda-breve--contextual/);
});

test('el selector de cantidad de Reportes mantiene su etiqueta en una sola lÃ­nea', () => {
    assert.match(estilosReporte, /\.reporte-page \.dt-length label\s*\{[^}]*display: flex[^}]*align-items: center[^}]*white-space: nowrap/s);
    assert.match(estilosReporte, /\.reporte-page \.dt-length select\s*\{[^}]*display: inline-block[^}]*width: auto/s);
});


test('el detalle de Bienes separa estado administrativo, condición física y estado operativo', () => {
    assert.match(bienes, /#detalleBienEstado'\)\.html\(insigniaEstadoBien\(bien\.st_registro \? 'Activo' : 'Inactivo'\)\)/);
    assert.match(bienes, /#detalleBienCondicionFisica'\)\.html\(insigniaEstadoBien\(bien\.condicionFisicaActual \|\| bien\.estado\?\.nombre \|\| 'No registrada'\)\)/);
    assert.match(bienes, /#detalleBienEstadoOperativo'\)\.html\(insigniaEstadoBien\(bien\.estado_operativo\?\.nombre/);
});

test('los grupos de icono e input de Inventarios comparten bordes y foco', () => {
    assert.match(inventarioCss, /\.input-group\.campo-icono\s*\{[\s\S]*?display:\s*flex/);
    assert.match(inventarioCss, /\.input-group-text\s*\{[\s\S]*?border-right:\s*0/);
    assert.match(inventarioCss, /\.input-group\.campo-icono[\s\S]{0,500}border-left:\s*0/);
    assert.match(inventarioCss, /\.input-group\.campo-icono:focus-within/);
});
