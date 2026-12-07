/**
 * Añade una relación aria-controls a los detalles plegables de las tablas de
 * gestión incluidas. Se carga solo en esas pantallas para no cambiar módulos
 * de referencia ni Movimientos.
 */
window.configurarDetalleAccesibleTabla = function (table, tableId) {
    const body = table?.table?.().body?.();
    if (!body || !tableId) return;

    let secuencia = 0;
    const sincronizarPaneles = () => {
        body.querySelectorAll('.fila-detalle').forEach(control => {
            const fila = control.closest('tr');
            const filaDetalle = fila?.nextElementSibling;
            const panel = filaDetalle?.classList.contains('fila-expandida')
                ? filaDetalle.querySelector('.fila-datos')
                : null;
            if (!panel) {
                if (control.getAttribute('aria-expanded') === 'false') control.removeAttribute('aria-controls');
                return;
            }

            const id = control.getAttribute('aria-controls') || `${tableId}-detalle-${++secuencia}`;
            if (control.getAttribute('aria-controls') !== id) control.setAttribute('aria-controls', id);
            if (panel.id !== id) panel.id = id;
        });
    };

    body.addEventListener('click', evento => {
        const control = evento.target.closest('.fila-detalle');
        if (!control || !body.contains(control)) return;
        if (!control.hasAttribute('aria-controls')) {
            control.setAttribute('aria-controls', `${tableId}-detalle-${++secuencia}`);
        }
        window.requestAnimationFrame(sincronizarPaneles);
    });

    if (window.MutationObserver) {
        const observador = new MutationObserver(() => window.requestAnimationFrame(sincronizarPaneles));
        observador.observe(body, { childList: true, subtree: true });
    }
};
