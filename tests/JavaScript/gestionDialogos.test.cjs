const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const formularios = [
    'modalBien.blade.php',
    'modalInventario.blade.php',
    'modalGrupo.blade.php',
    'modalInstitucion.blade.php',
    'modalProgramaEstudio.blade.php',
    'modalSala.blade.php'
];

const detalles = [
    'modalBienDetalle.blade.php',
    'modalDetalleInventario.blade.php',
    'modalGrupoDetalle.blade.php',
    'modalInstitucionDetalle.blade.php',
    'modalProgramaDetalle.blade.php',
    'modalSala.blade.php'
];

test('los formularios incluidos usan el panel común y campos con iconografía integrada', () => {
    for (const archivo of formularios) {
        const vista = fs.readFileSync(`resources/views/modales/${archivo}`, 'utf8');
        assert.match(vista, /modal-panel--gestion/, `${archivo}: panel común`);
        assert.match(vista, /input-group campo-icono/, `${archivo}: campo con icono integrado`);
    }
});

test('los detalles incluidos conservan paneles de consulta y campos de guardado identificables', () => {
    for (const archivo of detalles) {
        const vista = fs.readFileSync(`resources/views/modales/${archivo}`, 'utf8');
        assert.match(vista, /modal-panel--gestion/, `${archivo}: panel de detalle`);
        assert.match(vista, /modal-header[\s\S]*?(?:bi bi-eye|detalle-inventario-header__icon)/, `${archivo}: encabezado con icono`);
    }
});

test('el estilo común mantiene los controles dentro del modal y adapta el pie en móvil', () => {
    const estilos = fs.readFileSync('public/css/modulos/gestion-dialogos.css', 'utf8');
    assert.match(estilos, /\.modal-panel--gestion > \.modal-body[\s\S]*overflow-y: auto/);
    assert.match(estilos, /\.modal-panel--gestion \.input-group\.campo-icono > \.input-group-text[\s\S]*color: var\(--primary\)/);
    assert.match(estilos, /@media \(max-width: 575\.98px\)[\s\S]*\.modal-panel--gestion > \.modal-footer \.btn[\s\S]*flex: 1 1 8rem/);
});

test('extended forms use fieldset and legend while Group keeps its simple form', () => {
    for (const archivo of [
        'modalBien.blade.php',
        'modalInventario.blade.php',
        'modalInstitucion.blade.php',
        'modalProgramaEstudio.blade.php',
        'modalSala.blade.php'
    ]) {
        const vista = fs.readFileSync(`resources/views/modales/${archivo}`, 'utf8');
        assert.match(vista, /<fieldset[^>]*class="[^"]*seccion-formulario/, `${archivo}: fieldset`);
        assert.match(vista, /<legend[^>]*>/, `${archivo}: legend`);
    }
    const grupo = fs.readFileSync('resources/views/modales/modalGrupo.blade.php', 'utf8');
    assert.doesNotMatch(grupo, /form-section-title/);
    assert.doesNotMatch(grupo, /<fieldset[^>]*seccion-formulario/);
});

test('fieldset legend sits over the panel top border', () => {
    const estilos = fs.readFileSync('public/css/modulos/gestion.css', 'utf8');
    assert.match(estilos, /\.seccion-formulario\s*\{[\s\S]*?padding:\s*1\.15rem/);
    assert.match(estilos, /\.seccion-formulario\s*>\s*legend\s*\{[\s\S]*?margin:\s*-1\.75rem/);
    assert.match(estilos, /\.seccion-formulario\s*>\s*legend\s*\{[\s\S]*?background:\s*var\(--card/);
});
