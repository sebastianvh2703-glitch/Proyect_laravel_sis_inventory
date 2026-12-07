const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const bienJs = fs.readFileSync('public/js/modulos/bien.js', 'utf8');
const modalBien = fs.readFileSync('resources/views/modales/modalBien.blade.php', 'utf8');
const catalogosJs = fs.readFileSync('public/js/modulos/catalogos.js', 'utf8');
const modalCatalogoDetalle = fs.readFileSync('resources/views/modales/modalCatalogoDetalle.blade.php', 'utf8');
const estilosBienes = fs.readFileSync('public/css/estilo.css', 'utf8');
const estilosTablas = fs.readFileSync('public/css/tabla-estandar.css', 'utf8');

test('el cambio de sala solicita los grupos con el token vigente del formulario', () => {
    assert.match(bienJs, /function llenarSelectGrupos\(idSala, gruposActuales, formulario = solicitudFormularioActual\)/);
    assert.match(bienJs, /llenarSelectGrupos\(\$\(this\)\.val\(\), null\);/);
    assert.doesNotMatch(bienJs, /llenarSelectGrupos\(\$\(this\)\.val\(\), null, null\)/);
    assert.match(bienJs, /\$\.get\(window\.urlListarGrupos, \{ selector: 1, id_sala: salaSolicitada \}\)/);
});

test('el selector de grupos conserva selección múltiple y ofrece búsqueda, opciones y chips removibles', () => {
    assert.match(modalBien, /<input type="search" id="buscarGruposBien"[^>]*placeholder="Buscar grupos de la sala"/);
    assert.match(modalBien, /id="idGruposBien" name="idGrupos\[\]"[^>]*multiple/);
    assert.match(modalBien, /id="opcionesGruposBien"[^>]*role="group"/);
    assert.match(bienJs, /grupo\.nombre \|\| 'Grupo sin nombre'/);
    assert.match(bienJs, /Quitar grupo \$\{grupo\.nombre/);
    assert.match(bienJs, /No hay grupos que coincidan con la búsqueda\./);
    assert.match(bienJs, /No se pudieron cargar los grupos de esta sala\./);
    assert.match(bienJs, /if \(estado\) estado\.hidden = mostrar/);
});

test('la edición mezcla grupos actuales disponibles y vuelve a marcar los grupos asociados', () => {
    assert.match(bienJs, /llenarSelectGrupos\(bien\.idSala, bien\.grupos \|\| \[\], formulario\)/);
    assert.match(bienJs, /\(gruposActuales \|\| \[\]\)\.forEach\(grupo =>/);
    assert.match(bienJs, /actualizarSeleccionGrupos\(idsActuales\)/);
});

test('el ámbito informativo de Bienes usa las salas devueltas por el endpoint y muestra texto global al Administrador', () => {
    assert.match(modalBien, /data-es-administrador="@json\(\\App\\Helpers\\Permisos::esAdmin\(\)\)"/);
    assert.match(modalBien, /Puedes registrar bienes en salas de los distintos ámbitos institucionales\./);
    assert.match(bienJs, /renderizarAmbitoRegistro\(response\.listar \|\| \[\]\)/);
    assert.match(bienJs, /Salas autorizadas:/);
    assert.match(bienJs, /const esEdicion = Boolean\(\$\('#idBien'\)\.val\(\)\);[\s\S]{0,150}\$\('#bienAmbitoRegistroInfo'\)\.prop\('hidden', esEdicion\)/);
});

test('la tabla de Bienes mantiene el ID prioritario y limita el ancho de Código patrimonial', () => {
    assert.match(bienJs, /data: 'idBien', width: '4.5rem', className: 'col-centro col-id bien-col-id'/);
    assert.match(bienJs, /data: 'codigoPatrimonial', width: '8\.5rem', className: 'bien-col-codigo columna-codigo-patrimonial'/);
    assert.match(bienJs, /\[7, 70, 'Color'\][\s\S]*?\[0, 64, 'ID'\]/);
    assert.match(bienJs, /anchosMinimos: \{ 0: 72, 1: 112, 2: 112, 3: 96, 4: 104, 5: 104, 6: 128/);
    assert.match(estilosBienes, /#dtBien \.bien-col-codigo \{ width: 8\.5rem !important; max-width: 8\.5rem; white-space: nowrap; \}/);
    assert.match(estilosBienes, /th\.bien-col-codigo \.dt-column-title \{ max-width: 7\.5rem; \}/);
    assert.match(estilosTablas, /th\.columna-codigo-patrimonial \.dt-column-title[\s\S]*max-width: 7rem/);
});

test('los detalles de Catálogos usan el badge semántico compartido', () => {
    assert.match(catalogosJs, /\.html\(TablaEstandar\.badgeEstado\(activo \? 'Activo' : 'Inactivo', \{ icono: false \}\)\)/);
    assert.match(modalCatalogoDetalle, /id="detalleCatalogoEstado" aria-live="polite"/);
    assert.doesNotMatch(modalCatalogoDetalle, /id="detalleCatalogoEstado"[^>]*badge-suave-verde/);
});

test('los campos editables de los modales Nuevo/Editar tienen orientación cuando admiten placeholder', () => {
    const formularios = [
        'modalBien', 'modalGrupo', 'modalInstitucion', 'modalInventario', 'modalMarca',
        'modalModelo', 'modalPersonal', 'modalProgramaEstudio', 'modalSala',
        'modalEstado', 'modalTipo', 'modalUsuario'
    ];
    const sinPlaceholder = [];

    formularios.forEach(nombre => {
        const vista = fs.readFileSync(`resources/views/modales/${nombre}.blade.php`, 'utf8');
        const controles = vista.match(/<(?:input|textarea)\b[^>]*>/gi) || [];
        controles.forEach(tag => {
            if (/type\s*=\s*["'](?:hidden|checkbox|radio|submit|button|file|date)["']/i.test(tag)) return;
            if (/\breadonly\b/i.test(tag) || /\bplaceholder\s*=/i.test(tag)) return;
            const id = tag.match(/\bid\s*=\s*["']([^"']+)/i)?.[1] || 'control sin id';
            sinPlaceholder.push(`${nombre}:${id}`);
        });
    });

    assert.deepEqual(sinPlaceholder, []);
});

test('al editar un bien la sala queda bloqueada y se orienta hacia Trasladar', () => {
    const modal = fs.readFileSync('resources/views/modales/modalBien.blade.php', 'utf8');
    assert.match(modal, /id="bienSalaTraslado"[^>]*hidden/);
    assert.match(modal, /id="enlaceTrasladarBien"/);
    assert.match(bienJs, /function ubicarSalaSegunModo\(idBien\)/);
    assert.match(bienJs, /\$\('#idSalaBien'\)\.prop\('disabled', esEdicion\)/);
    assert.match(bienJs, /operacion=traslado/);
    assert.match(bienJs, /ubicarSalaSegunModo\(bien\.idBien\);\s*modalBien\.show\(\)/);
});
