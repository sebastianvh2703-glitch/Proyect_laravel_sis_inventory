const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const sala = fs.readFileSync('public/js/modulos/sala.js', 'utf8');
const grupo = fs.readFileSync('public/js/modulos/grupo.js', 'utf8');
const dependencia = fs.readFileSync('public/js/modulos/dependencia.js', 'utf8');
const datatable = fs.readFileSync('public/js/datatable.js', 'utf8');
const vistaSala = fs.readFileSync('resources/views/paginas/Msala.blade.php', 'utf8');
const vistaGrupo = fs.readFileSync('resources/views/paginas/Mgrupo.blade.php', 'utf8');
const vistaDependencia = fs.readFileSync('resources/views/paginas/Mdependencia.blade.php', 'utf8');
const modalSala = fs.readFileSync('resources/views/modales/modalSala.blade.php', 'utf8');
const modalGrupo = fs.readFileSync('resources/views/modales/modalGrupoDetalle.blade.php', 'utf8');
const css = fs.readFileSync('public/css/estilo.css', 'utf8');

for (const [nombre, javascript, vista, lista, mensaje] of [
    ['Salas', sala, vistaSala, '#listaSalas', 'No se pudieron cargar las salas'],
    ['Grupos', grupo, vistaGrupo, '#listaGrupos', 'No se pudieron cargar los grupos'],
    ['Dependencias', dependencia, vistaDependencia, '#listaDependencias', 'No se pudieron cargar las dependencias']
]) {
    test(`${nombre} presenta tarjetas mediante el controlador compartido`, () => {
        assert.ok(javascript.includes(`crearListadoTarjetas('${lista}'`));
        assert.ok(vista.includes(`'id' => '${lista.slice(1)}'`));
        assert.match(javascript, /textoBusqueda:/);
        assert.match(javascript, /renderizar:/);
        assert.match(javascript, /\.recargar\(\)/);
        assert.ok(javascript.includes(mensaje));
        assert.match(javascript, /bi bi-eye|fa-solid fa-eye|variante: 'ver'/);
        assert.doesNotMatch(vista, /<table[^>]+id="dt(Sala|Grupo|Dependencia)"/);
        assert.doesNotMatch(javascript, /crearDataTable\('#dt(Sala|Grupo|Dependencia)'/);
    });

    test(`${nombre} conserva acciones autorizadas y evita la propagación desde los botones`, () => {
        assert.match(javascript, /puedeEditar|administrar/);
        assert.match(javascript, /event\.stopPropagation\(\)/);
        assert.match(javascript, /aria-label=/);
        assert.match(javascript, /btnVerSala|btnVer|btn-ver-dependencia/);
        assert.match(javascript, /btnEditar|btn-editar-dependencia/);
        assert.ok(vista.includes("@include('partials.listado-tarjetas'"));
    });
}

test('el controlador compartido conserva controles, estados, datos previos y descarta respuestas atrasadas', () => {
    assert.match(datatable, /function crearListadoTarjetas\(/);
    assert.match(datatable, /data-card-search/);
    assert.match(datatable, /data-card-page-size/);
    assert.match(datatable, /data-card-info/);
    assert.match(datatable, /data-card-pages/);
    assert.match(datatable, /data-card-retry/);
    assert.match(datatable, /let solicitudActual = 0/);
    assert.match(datatable, /const idSolicitud = \+\+solicitudActual/);
    assert.match(datatable, /idSolicitud !== solicitudActual/);
    assert.match(datatable, /Se conservan los registros anteriores/);
    assert.match(datatable, /normalize\('NFD'\)/);
});

test('los detalles de Sala y Grupo usan la tabla responsiva compartida; Dependencias muestra solo indicadores', () => {
    for (const [javascript, selector, modal] of [
        [sala, '#dtSalaDetalleBienes', modalSala],
        [sala, '#dtSalaDetalleGrupos', modalSala],
        [grupo, '#dtGrupoDetalleBienes', modalGrupo]
    ]) {
        assert.ok(javascript.includes(`crearDataTable('${selector}'`));
        assert.ok(modal.includes(`id="${selector.slice(1)}"`));
        assert.match(javascript, /\.rows\.add\(bienes\)\.draw\(\)/);
        assert.match(javascript, /solicitudDetalle(?:Sala|Grupo)?\w*\+\+|solicitudDetalle\+\+/);
        assert.match(javascript, /shown\.bs\.modal/);
        assert.match(javascript, /hidden\.bs\.modal/);
    }
    assert.match(sala, /TablaEstandar\.plegable\(detalleSalas/);
    assert.match(sala, /TablaEstandar\.plegable\(detalleGruposSala/);
    assert.match(grupo, /TablaEstandar\.plegable\(detalleGrupos/);
    assert.match(sala, /data: 'idBien', className: 'sala-detail-id-cell text-center', render: function \(valor, tipo\)[^\n]*tabla-id/);
    assert.match(grupo, /data: 'idBien', className: 'grupo-detail-id-cell text-center', render: function \(valor, tipo\)[^\n]*tabla-id/);
    assert.doesNotMatch(sala, /\[1, 60, 'ID'\]/);
    assert.doesNotMatch(grupo, /\[1, 60, 'ID'\]/);
    assert.match(sala, /usarLayoutAuto: true, limitarPorAnchoReal: true/);
    assert.match(grupo, /usarLayoutAuto: true, limitarPorAnchoReal: true/);
    assert.match(css, /#dtSalaDetalleBienes td\.sala-detail-id-cell,[\s\S]*?#dtGrupoDetalleBienes td\.grupo-detail-id-cell/);
    assert.match(sala, /\[5, 132, 'Marca \/ modelo'\], \[4, 108, 'Código patrimonial'\], \[3, 76, 'CBI'\]/);
    assert.match(grupo, /\[5, 132, 'Marca \/ modelo'\], \[4, 108, 'Código patrimonial'\], \[3, 76, 'CBI'\]/);
    assert.match(sala, /className: 'columna-codigo-patrimonial'/);
    assert.match(grupo, /className: 'columna-codigo-patrimonial'/);
    assert.match(sala, /anchosMinimos: \{ 0: 44, 1: 64, 2: 136, 3: 76, 4: 108, 5: 132, 6: 92 \}/);
    assert.match(grupo, /anchosMinimos: \{ 0: 44, 1: 64, 2: 136, 3: 76, 4: 108, 5: 132, 6: 92 \}/);
    assert.doesNotMatch(sala, /scrollX:\s*true|scrollY:\s*'30vh'/);
    assert.doesNotMatch(grupo, /scrollX:\s*true|scrollY:\s*'30vh'/);
    assert.match(modalSala, /tabla-estandar__tabla/);
    assert.match(modalGrupo, /tabla-estandar__tabla/);
    assert.match(sala, /function ajustarTablaDetalleSalaVisible\(tabla, selector\)/);
    assert.match(sala, /requestAnimationFrame\(function \(\) \{[\s\S]*?tabla\.columns\.adjust\(\);[\s\S]*?tabla\.draw\(false\)/);
    assert.match(sala, /shown\.bs\.tab/);
    assert.match(sala, /ajustarPestanaDetalleSalaActiva/);
    assert.match(grupo, /requestAnimationFrame\(function \(\) \{[\s\S]*?detalleGrupos\.columns\.adjust\(\);[\s\S]*?detalleGrupos\.draw\(false\)/);
    assert.doesNotMatch(dependencia, /dtDependenciaDetalleBienes/);
    assert.doesNotMatch(vistaDependencia, /<table/);
    assert.doesNotMatch(grupo, /append\(`\s*<tr>/);
});

test('las vistas y estilos implementan una grilla responsive con Font Awesome ya disponible', () => {
    for (const vista of [vistaSala, vistaGrupo, vistaDependencia]) {
        assert.match(vista, /@include\('partials\.listado-tarjetas'/);
    }
    const partial = fs.readFileSync('resources/views/partials/listado-tarjetas.blade.php', 'utf8');
    assert.match(partial, /data-card-search/);
    assert.match(partial, /data-card-page-size/);
    assert.match(partial, /data-card-previous/);
    assert.match(partial, /data-card-next/);
    assert.match(partial, /data-card-status/);
    assert.match(css, /\.organizacion-card-grid\s*\{[^}]*repeat\(auto-fill/s);
    assert.match(css, /\.organizacion-card\s*\{[^}]*border-radius/s);
    const mobileStyles = css.slice(css.indexOf('@media (max-width: 767.98px)', css.indexOf('.organizacion-card-grid')));
    assert.match(mobileStyles, /\.organizacion-card-list__pagination\s*\{/);
    for (const vista of [vistaSala, vistaGrupo]) {
        assert.match(vista, /dataTables\.bootstrap5\.min\.css/);
    }
    assert.doesNotMatch(vistaDependencia, /dataTables\.bootstrap5\.min\.css/);
    assert.match(vistaDependencia, /\['etiqueta' => 'Estado', 'campo' => 'st_registro'\]/);
});

test('las solicitudes originales, filtros y llamadas de consulta permanecen en el módulo correspondiente', () => {
    assert.ok(sala.includes('$.get(window.urlListarProgramas, { operativos: 1 }'));
    assert.ok(sala.includes('$.get(window.urlListarDependencias, { operativas: 1 }'));
    assert.match(sala, /\$\.get\(window\.urlListar,\s*\{\s*incluir_inactivos:\s*1/);
    assert.ok(grupo.includes('$.get(window.urlListarSalas, { operativas: 1 }'));
    assert.ok(dependencia.includes('window.dependenciaUrls.listar'));
    assert.ok(dependencia.includes('window.dependenciaUrls.obtener'));
});

test('Bienes ofrece filtros de catálogo y estado operativo sin exportar acciones', () => {
    const jsBien = fs.readFileSync('public/js/modulos/bien.js', 'utf8');
    const vistaBien = fs.readFileSync('resources/views/paginas/Mbien.blade.php', 'utf8');
    assert.match(vistaBien, /id="filtroBienEstadoOperativo"/);
    assert.match(vistaBien, /<th>Estado operativo<\/th>/);
    assert.match(jsBien, /estado_operativo\.nombre/);
    assert.match(jsBien, /filtroBienEstadoOperativo.*9/);
    assert.match(jsBien, /columns: \[0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10\]/);
    assert.match(jsBien, /order: \[\[10, 'asc'\]/);
});

test('el filtro de Salas lee la relación programa con la clave JSON snake_case de Eloquent', () => {
    assert.match(sala, /sala\.programa_estudio \|\| sala\.programaEstudio/);
    assert.match(sala, /campoId === 'idProgramaEstudio' \? programa\?\.nombre/);
    assert.match(vistaSala, /'campo' => 'idProgramaEstudio'/);
});

test('los módulos que renderizan acciones compartidas cargan TablaEstandar antes de sus scripts', () => {
    for (const [vista, modulo] of [
        [vistaSala, 'sala'],
        [vistaGrupo, 'grupo'],
        [fs.readFileSync('resources/views/paginas/Mprogramaestudio.blade.php', 'utf8'), 'programaestudio']
    ]) {
        const helper = vista.indexOf('js/tabla-estandar.js');
        const scriptModulo = vista.indexOf(`js/modulos/${modulo}.js`);
        assert.ok(helper >= 0, `${modulo}: falta cargar el helper de acciones`);
        assert.ok(scriptModulo > helper, `${modulo}: el helper debe cargarse antes del módulo`);
    }
});
