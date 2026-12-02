const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const app = fs.readFileSync(path.join(root, 'public/js/app.js'), 'utf8');
const topbar = fs.readFileSync(path.join(root, 'resources/views/partials/topbar.blade.php'), 'utf8');
const inventory = fs.readFileSync(path.join(root, 'public/js/modulos/inventario.js'), 'utf8');
const inventoryView = fs.readFileSync(path.join(root, 'resources/views/paginas/Minventario.blade.php'), 'utf8');
const css = fs.readFileSync(path.join(root, 'public/css/estilo.css'), 'utf8');

test('la campanita consume la bandeja persistente y no conserva avisos ficticios', () => {
    assert.match(topbar, /data-notifications-url="\{\{ route\('notificaciones\.lista'\) \}\}"/);
    assert.match(topbar, /id="persistentNotificationItems"/);
    assert.doesNotMatch(topbar, /Inventario actualizado|Entrega programada|Perfil activo/);
    assert.match(app, /cargarNotificacionesPersistentes/);
    assert.match(app, /X-CSRF-TOKEN/);
    assert.match(app, /notificationsReadAllUrl/);
    assert.match(app, /notificationsReadBase/);
    assert.match(app, /notificacionesNoLeidas/);
    assert.match(app, /titulo\.textContent = item\.titulo/);
    assert.match(app, /Cargar más notificaciones/);
    assert.match(app, /paginaNotificaciones \+ 1/);
});

test('el contador persistente se separa del conteo de alertas operativas', () => {
    assert.match(app, /notificationUnreadCount\.textContent = notificacionesNoLeidas/);
    assert.match(app, /movementNotificationCount\.textContent = String\(activas\)/);
    assert.doesNotMatch(app, /const total = noLeidas \+ activas/);
});

test('eventos y alertas muestran iconografía semántica conocida y distinguible', () => {
    assert.match(app, /inventario_cerrado:\s*\{\s*icono:\s*'bi-clipboard-check'/);
    assert.match(app, /return Object\.prototype\.hasOwnProperty\.call\(presentaciones, tipo\)[\s\S]*icono: 'bi-bell'/);
    assert.match(app, /fila\.tipo === 'ROBO' \? 'bi-shield-exclamation' : 'bi-exclamation-triangle-fill'/);
    for (const className of [
        'notification-icon--inventory', 'notification-icon--overdue', 'notification-icon--upcoming',
        'notification-icon--theft', 'notification-icon--loss', 'notification-icon--revision',
    ]) {
        assert.ok(css.includes(`.${className}`), `debe existir el estilo ${className}`);
    }
});

test('la navegación contextual mantiene el identificador y abre solo el inventario devuelto por el servidor', () => {
    assert.match(inventoryView, /window\.idInventarioContextual = @json\(\$idInventarioContextual \?\? null\)/);
    assert.match(inventory, /filtros\.id_inventario = window\.idInventarioContextual/);
    assert.match(inventory, /response\.listar\.find\(item => Number\(item\.idInventario\) === contextual\)/);
    assert.match(inventory, /listarDetallesInventario\(contextual\)/);
});

test('la campanita no usa un enlace contextual obsoleto si el servidor revocó el acceso', () => {
    assert.match(app, /respuesta\?\.contexto_disponible === false\s*\? null\s*:\s*\(respuesta\?\.url \|\| item\.dataset\.targetUrl\)/);
});
