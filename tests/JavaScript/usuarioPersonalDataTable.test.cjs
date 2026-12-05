const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const usuario = fs.readFileSync('public/js/modulos/usuario.js', 'utf8');
const personal = fs.readFileSync('public/js/modulos/personal.js', 'utf8');
const vistaUsuario = fs.readFileSync('resources/views/paginas/Musuario.blade.php', 'utf8');
const vistaPersonal = fs.readFileSync('resources/views/paginas/Mpersonal.blade.php', 'utf8');

for (const [nombre, javascript, vista, selector, shell, retry, columnas] of [
    ['Usuarios', usuario, vistaUsuario, '#dtUsuario', 'usuarioDataTableShell', 'reintentarTablaUsuarios', 6],
    ['Personal', personal, vistaPersonal, '#dtPersonal', 'personalDataTableShell', 'reintentarTablaPersonal', 6]
]) {
    test(`${nombre} usa una sola inicialización compartida y conserva columnas y acciones`, () => {
        assert.equal((javascript.match(new RegExp(`crearDataTable\\('${selector}'`, 'g')) || []).length, 1);
        assert.doesNotMatch(javascript, new RegExp(`\\$\\('${selector}'\\)\\.DataTable\\(`));
        assert.equal((javascript.match(/\{ data:/g) || []).length, columnas);
        assert.match(javascript, /order: \[\[4, 'asc'\], \[0, 'desc'\]\]/);
        // Usuarios pliega columnas (sin scroll horizontal); Personal conserva el scroll.
        if (nombre === 'Usuarios') assert.match(javascript, /TablaEstandar\.plegable\(/);
        else assert.match(javascript, /scrollX: true/);
        assert.match(javascript, /language: \{ emptyTable: '' \}/);
        assert.match(javascript, /\.on\('click', '\.btnEditar'/);
        assert.match(javascript, /\.on\('click', '\.btnEliminar'/);
        assert.match(vista, new RegExp(`id="${shell}" class="catalogo-datatable-shell"`));
        assert.match(vista, new RegExp(`id="${selector.slice(1)}"[^>]*style="width: 100%"`));
        assert.match(vista, /role="status"[^>]*aria-live="polite"/);
        assert.ok(vista.includes(`id="${retry}"`));
        assert.doesNotMatch(vista, new RegExp(`<div class="table-responsive">\\s*<table id="${selector.slice(1)}"`));
    });

    test(`${nombre} maneja carga, vacío, error, reintento y descarta respuestas atrasadas`, () => {
        assert.match(javascript, /crearControladorCargaDataTable\(/);
        assert.match(javascript, /\.iniciar\(\{ tieneFilas: tieneFilasAnteriores \}\)/);
        assert.match(javascript, /if \(!Array\.isArray\(response\?\.listar\)\)/);
        assert.match(javascript, /\.completar\(idSolicitud, (?:usuarios|filas)\.length > 0\)/);
        assert.match(javascript, /if \(!controladorCarga\w+\.completar\(idSolicitud, (?:usuarios|filas)\.length > 0\)\) return;/);
        assert.match(javascript, /\.fallar\(idSolicitud, \{ tieneFilas: tieneFilasAnteriores \}\)/);
        assert.match(javascript, /\.rows\.add\((?:usuarios|filas)\)\.draw\(false\)/);
        assert.match(javascript, /requestAnimationFrame\(function \(\) \{\s*table\.columns\.adjust\(\)\.draw\(false\)/);
        assert.match(javascript, new RegExp(`\\$reintentar\\w+\\.on\\('click', listar\\w+\\)`));
        assert.match(javascript, /Se conservan los datos anteriores/);
    });

    test(`${nombre} conserva exportaciones explícitas sin exportar acciones`, () => {
        assert.match(javascript, /formatos: \['copyHtml5', 'excelHtml5', 'pdfHtml5'\]/);
        assert.match(javascript, /columnas: \[0, 1, 2, 3, 4\]/);
        assert.doesNotMatch(javascript, /buttons:\s*\[/);
        assert.match(vista, /dataTables\.bootstrap5\.min\.css/);
        assert.match(vista, /buttons\.bootstrap5\.min\.css/);
        assert.match(vista, /buttons\.html5\.min\.js/);
    });
}

test('Usuarios conserva filtros y selectores de datos; Personal mantiene la consulta de identidad intacta', () => {
    assert.match(usuario, /window\.urlListarPersonales/);
    assert.match(usuario, /window\.urlListarRoles/);
    assert.match(usuario, /window\.urlListarProgramas/);
    assert.match(usuario, /llenarSelectPersonales\(\);[\s\S]*llenarSelectRoles\(\);[\s\S]*llenarProgramaInicial\(\);[\s\S]*listarUsuarios\(\);/);
    assert.match(personal, /window\.urlConsultarIdentidad/);
    assert.match(personal, /window\.urlObtenerId/);
    assert.match(personal, /puede_editar/);
    assert.match(personal, /puede_desactivar/);
    assert.match(personal, /documento\.numero/);
});
