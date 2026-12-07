const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const source = fs.readFileSync('public/js/modulos/programaestudio.js', 'utf8');
const dependencia = fs.readFileSync('public/js/modulos/dependencia.js', 'utf8');
const sala = fs.readFileSync('public/js/modulos/sala.js', 'utf8');
const grupo = fs.readFileSync('public/js/modulos/grupo.js', 'utf8');
const view = fs.readFileSync('resources/views/paginas/Mprogramaestudio.blade.php', 'utf8');
const detallePrograma = fs.readFileSync('resources/views/modales/modalProgramaDetalle.blade.php', 'utf8');
const detalleDependencia = fs.readFileSync('resources/views/paginas/Mdependencia.blade.php', 'utf8');
const detalleSala = fs.readFileSync('resources/views/modales/modalSala.blade.php', 'utf8');
const detalleBien = fs.readFileSync('resources/views/modales/modalBienDetalle.blade.php', 'utf8');
const css = fs.readFileSync('public/css/estilo.css', 'utf8');

test('las cuatro tarjetas usan el mismo pie horizontal con badges reales a la izquierda y acciones a la derecha', () => {
    for (const modulo of [source, dependencia, sala, grupo]) {
        assert.match(modulo, /organizacion-card__footer[\s\S]*?organizacion-card__counts[\s\S]*?organizacion-card__actions/);
    }
    assert.match(source, /programa\.salas_count/);
    assert.match(source, /programa\.bienes_count/);
    assert.match(source, /totalSalas === 1 \? 'sala' : 'salas'/);
    assert.match(source, /totalBienes === 1 \? 'bien' : 'bienes'/);
    assert.match(dependencia, /totalSalas === 1 \? 'sala' : 'salas'/);
    assert.match(dependencia, /totalBienes === 1 \? 'bien' : 'bienes'/);
    assert.match(sala, /totalBienes === 1 \? 'bien' : 'bienes'/);
    assert.match(sala, /totalGrupos === 1 \? 'grupo' : 'grupos'/);
    assert.match(grupo, /totalBienes === 1 \? 'bien' : 'bienes'/);
    assert.match(source, /class="organizacion-card__count"><i class="bi bi-door-open"/);
    assert.match(source, /class="organizacion-card__count"><i class="bi bi-boxes"/);
    assert.doesNotMatch(source, /programa-card__preview|programa-card__room-list|programa-card__goods-preview/);
    assert.doesNotMatch(source, /Ver salas|Ver bienes/);
    assert.match(detallePrograma, /detalleProgramaVerSalas/);
    assert.doesNotMatch(detallePrograma, /detalleProgramaVerBienes|Ver bienes de este programa/);
    assert.match(detallePrograma, /id="detalleProgramaVerSalas" href="#" class="btn btn-primary"/);
    assert.ok(source.includes("$('#detalleProgramaVerSalas').attr('href', `${window.urlSalasPrograma}?id_programa_estudio="));
    assert.doesNotMatch(source, /detalleProgramaVerBienes|urlBienesPrograma/);
    assert.doesNotMatch(view, /urlBienesPrograma/);
    assert.doesNotMatch(detalleDependencia, /Ver bienes de esta dependencia|detalleDependenciaVerBienes/);
    assert.match(dependencia, /clase: 'btn-ver-dependencia', icono: 'eye',[^}]*variante: 'ver'/);
    for (const modulo of [source, sala, grupo]) {
        assert.match(modulo, /TablaEstandar\.grupo\(/);
        assert.match(modulo, /icono: 'eye'/);
        assert.match(modulo, /icono: 'pencil'/);
        assert.doesNotMatch(modulo, /class="btn btn-primary btn(?:VerPrograma|VerSala|Ver|\-ver-dependencia)/);
    }
    assert.match(css, /\.organizacion-card__footer\s*\{[^}]*justify-content:\s*space-between;[^}]*border-top:\s*1px solid var\(--border\);/s);
    assert.match(css, /\.organizacion-card__footer\s*\{[^}]*flex-wrap:\s*nowrap/s);
    assert.match(css, /\.organizacion-card__counts\s*\{[^}]*flex-wrap:\s*nowrap/s);
    assert.match(css, /\.organizacion-card__actions\s*\{[^}]*flex-wrap:\s*nowrap/s);
    assert.match(css, /\.organizacion-card__count\s*\{[^}]*white-space:\s*nowrap/s);
    assert.match(css, /grid-template-columns:\s*repeat\(auto-fill,\s*minmax\(min\(100%,\s*22rem\),\s*1fr\)\)/);
    assert.doesNotMatch(css, /@container organizacion-card|\.organizacion-card__footer[^}]*flex-direction:\s*column/);
    assert.match(css, /@media \(max-width:\s*390px\)[\s\S]*?\.organizacion-card\s*\{[^}]*padding:\s*\.45rem/s);
    assert.match(css, /@media \(max-width:\s*390px\)[\s\S]*?\.organizacion-card__count\s*\{[^}]*font-size:\s*\.62rem/s);
    assert.match(css, /@media \(max-width:\s*390px\)[\s\S]*?\.organizacion-card__actions \.btn\s*\{[^}]*min-width:\s*2\.125rem;[^}]*min-height:\s*2\.5rem/s);
    assert.match(css, /\.btn-primary,\s*\.btn-primary:hover,\s*\.btn-primary:focus,\s*\.btn-primary:active\s*\{[^}]*background:\s*var\(--inventra-primary-gradient\)/s);
});

test('el detalle de Bien mantiene el grid y presenta iconos semánticos junto a los campos', () => {
    assert.match(detalleBien, /organizacion-detail-grid/);
    assert.match(detalleBien, /organizacion-detail-item--wide/);
    assert.match(detalleBien, /organizacion-detail-item--full/);
    for (const icono of ['bi-door-open', 'bi-building', 'bi-person-badge', 'bi-layers', 'bi-upc-scan', 'bi-text-left', 'bi-clock-history']) {
        assert.ok(detalleBien.includes(`bi ${icono}`), `Falta el icono ${icono} en el detalle`);
    }
});

test('el detalle de Sala conserva tabs, indicador activo y acciones separadas de la paginación', () => {
    assert.match(detalleSala, /nav-pills sala-detail-views/);
    assert.match(detalleSala, /detalleSalaBienesTab[\s\S]*?bi-boxes/);
    assert.match(detalleSala, /detalleSalaGruposTab[\s\S]*?bi-layers/);
    assert.equal((detalleSala.match(/sala-detail-table-action/g) || []).length, 2);
    assert.match(detalleSala, /id="detalleSalaVerBienes" class="btn btn-primary"/);
    assert.match(detalleSala, /id="detalleSalaVerGrupos" class="btn btn-primary"/);
    assert.ok(sala.includes("$('#detalleSalaVerBienes').on('click'"));
    assert.ok(sala.includes("$('#detalleSalaVerGrupos').on('click'"));
    assert.match(css, /\.sala-detail-views \.nav-link\.active\s*\{[^}]*background:\s*var\(--primary\)/s);
    assert.match(css, /\.sala-detail-views \.nav-link\s*\{[^}]*border-radius:\s*999px[^}]*background:\s*var\(--card\)/s);
    assert.match(css, /\.sala-detail-views > \.nav-item\s*\{[^}]*box-shadow:\s*none;[^}]*transform:\s*none/s);
    assert.match(css, /\.sala-detail-views > \.nav-item:hover,[\s\S]*?background:\s*transparent;[\s\S]*?box-shadow:\s*none;[\s\S]*?transform:\s*none/s);
    assert.match(css, /\.sala-detail-views \.nav-link:not\(\.active\):hover\s*\{[^}]*box-shadow:\s*none;[^}]*transform:\s*none/s);
    assert.match(css, /\.sala-detail-table-action\s*\{[^}]*margin-top:\s*1rem/s);
});
