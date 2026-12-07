const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const sharedSource = fs.readFileSync('public/js/datatable.js', 'utf8');
const bienSource = fs.readFileSync('public/js/modulos/bien.js', 'utf8');
const bienDetailView = fs.readFileSync('resources/views/modales/modalBienDetalle.blade.php', 'utf8');

function extractFunction(source, name) {
    const start = source.indexOf(`function ${name}(`);
    assert.notEqual(start, -1, `No se encontró ${name}`);
    const opening = source.indexOf(') {', start) + 2;
    let depth = 0;
    for (let index = opening; index < source.length; index++) {
        if (source[index] === '{') depth++;
        if (source[index] === '}') {
            depth--;
            if (depth === 0) return source.slice(start, index + 1);
        }
    }
    throw new Error(`No se pudo extraer ${name}`);
}

const context = vm.createContext({ TypeError });
vm.runInContext(`${extractFunction(sharedSource, 'crearFiltroExactoDataTable')}; this.filtro = crearFiltroExactoDataTable;`, context);

test('los filtros por ID comparan contra relaciones, no contra las etiquetas visibles', () => {
    const filas = [
        { sala: { idSala: 7, nombre: 'Laboratorio' }, grupos: [{ idGrupo: 3 }], tipo: { idTipo: 2 }, estado: { idEstado: 4 }, estado_operativo: { idEstadoOperativo: 8 } },
        { sala: { idSala: 9, nombre: 'Oficina' }, grupos: [{ idGrupo: 4 }, { idGrupo: 3 }], tipo: { idTipo: 5 }, estado: { idEstado: 6 }, estado_operativo: null }
    ];
    const obtener = [
        row => row.sala?.idSala,
        row => row.grupos.map(grupo => grupo.idGrupo),
        row => row.tipo?.idTipo,
        row => row.estado?.idEstado,
        row => row.estado_operativo?.idEstadoOperativo
    ];

    const sala = context.filtro('7', obtener[0]);
    const grupo = context.filtro('3', obtener[1]);
    const tipo = context.filtro('2', obtener[2]);
    const estado = context.filtro('4', obtener[3]);
    const operativo = context.filtro('8', obtener[4]);

    assert.deepEqual(filas.map(fila => sala('', fila)), [true, false]);
    assert.deepEqual(filas.map(fila => grupo('', fila)), [true, true]);
    assert.deepEqual(filas.map(fila => tipo('', fila)), [true, false]);
    assert.deepEqual(filas.map(fila => estado('', fila)), [true, false]);
    assert.deepEqual(filas.map(fila => operativo('', fila)), [true, false]);
    assert.equal(context.filtro('', obtener[0]), '');
});

test('Bienes conecta sus cinco filtros con los identificadores de las relaciones', () => {
    assert.match(bienSource, /crearFiltroExactoDataTable\(valor, obtenerValores\)/);
    assert.match(bienSource, /#filtroBienSala'\)\.on\('change', \(\) => \{ aplicarFiltroColumnaBienes\('#filtroBienSala', 1, bien => bien\.sala\?\.idSala\); actualizarFiltrosBienes\(\); \}\)/);
    assert.match(bienSource, /#filtroBienGrupo'\)\.on\('change', \(\) => \{ aplicarFiltroColumnaBienes\('#filtroBienGrupo', 2, bien => \(bien\.grupos \|\| \[\]\)\.map\(grupo => grupo\.idGrupo\)\); actualizarFiltrosBienes\(\); \}\)/);
    assert.match(bienSource, /bien\.tipo\?\.idTipo/);
    assert.match(bienSource, /bien\.estado\?\.idEstado/);
    assert.match(bienSource, /bien\.estado_operativo\?\.idEstadoOperativo/);
    assert.match(bienSource, /limpiarFiltrosBienes/);
    assert.match(bienSource, /\$\('#filtroBienPrograma, #filtroBienSala, #filtroBienGrupo, #filtroBienTipo, #filtroBienEstado, #filtroBienEstadoOperativo'\)\.val\(''\)/);
});

test('Bienes conserva el programa de navegación y carga opciones desde el endpoint autorizado', () => {
    assert.match(bienSource, /let bienQueryPrograma = parametrosBienes\.get\('idProgramaEstudio'\)/);
    assert.match(bienSource, /\$\.get\(window\.urlListarProgramas, \{ operativos: 1 \}\)/);
    assert.match(bienSource, /parametros\.idProgramaEstudio = bienQueryPrograma/);
    assert.match(bienSource, /#filtroBienPrograma/);
    assert.match(bienSource, /parametrosBienes\.delete\('idProgramaEstudio'\)/);
    assert.match(fs.readFileSync('resources/views/paginas/Mbien.blade.php', 'utf8'), /id="filtroBienPrograma"/);
});

test('las referencias históricas de Bienes reutilizan la tabla adaptable sin reconstruir filas desde el DOM', () => {
    assert.match(bienDetailView, /id="dtBienReferenciasHistoricas"/);
    assert.match(bienDetailView, /class="table tabla-estandar__tabla/);
    assert.match(bienSource, /crearDataTable\('#dtBienReferenciasHistoricas'/);
    assert.match(bienSource, /TablaEstandar\.plegable\(tablaReferenciasHistoricas[\s\S]*?columnaControl: 0/);
    assert.match(bienSource, /tablaReferenciasHistoricas\.clear\(\)\.rows\.add\(referenciasHistoricasActuales\)\.draw\(\)/);
    assert.match(bienSource, /const referencias = \[\.\.\.referenciasHistoricasActuales\]/);
    assert.doesNotMatch(bienSource, /#referenciasHistoricasBien tr/);
});
