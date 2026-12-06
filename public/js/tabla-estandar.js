// Estándar de tabla de gestión de Inventra. Guía: docs/ESTANDAR_MODULO_GESTION.md
window.TablaEstandar = (() => {
    // Botón de acción de fila. Si hay "motivo", se muestra atenuado y explica por qué.
    function boton({ id, clase, icono, texto, variante, motivo = '', datos = {} }) {
        const extra = Object.entries(datos).map(([clave, valor]) => ' data-' + clave + '="' + valor + '"').join('');
        return '<button type="button" class="btn accion-fila accion-fila--' + variante + ' ' + clase + '" data-id="' + id + '"' + extra + ' title="' + (motivo || texto) + '" aria-label="' + texto + '"' + (motivo ? ' disabled' : '') + '><i class="bi bi-' + icono + '" aria-hidden="true"></i></button>';
    }

    const grupo = botones => botones.length
        ? '<div class="acciones-fila">' + botones.join('') + '</div>'
        : '<span class="texto-suave">—</span>';

    // Flecha que va dentro de la celda principal (la que nunca se oculta).
    const flecha = () => '<button type="button" class="fila-detalle" aria-expanded="false" aria-label="Ver más datos"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>';

    /**
     * Pliega columnas según el ancho del contenedor y las muestra al desplegar la fila.
     * plegables: [[índiceColumna, anchoMínimoEnPx, 'Etiqueta'], ...] en orden de ocultación.
     */
    function plegable(table, contenedor, plegables) {
        const detalle = fila => '<dl class="fila-datos">' + plegables
            .filter(([indice]) => !table.column(indice).visible())
            .sort((a, b) => a[0] - b[0])
            .map(([indice, , etiqueta]) => '<div><dt>' + etiqueta + '</dt><dd>' + table.cell(fila.index(), indice).render('display') + '</dd></div>')
            .join('') + '</dl>';

        function marcar(tr, abierto) {
            const control = tr.querySelector('.fila-detalle');
            if (!control) return;
            control.setAttribute('aria-expanded', String(abierto));
            control.setAttribute('aria-label', abierto ? 'Ocultar datos' : 'Ver más datos');
        }

        function adaptar() {
            const ancho = contenedor.clientWidth;
            if (!ancho) return;
            plegables.forEach(([indice, minimo]) => {
                const visible = ancho >= minimo;
                if (table.column(indice).visible() !== visible) table.column(indice).visible(visible, false);
            });
            const hayOcultas = plegables.some(([indice]) => !table.column(indice).visible());
            contenedor.classList.toggle('tiene-ocultas', hayOcultas);
            table.rows().every(function () {
                if (!this.child.isShown()) return;
                if (hayOcultas) {
                    this.child(detalle(this), 'fila-expandida').show();
                } else {
                    this.child.hide();
                    marcar(this.node(), false);
                }
            });
        }

        new ResizeObserver(() => window.requestAnimationFrame(adaptar)).observe(contenedor);

        table.table().body().addEventListener('click', evento => {
            const control = evento.target.closest('.fila-detalle');
            if (!control) return;
            const tr = control.closest('tr');
            const fila = table.row(tr);
            const abrir = !fila.child.isShown();
            if (abrir) fila.child(detalle(fila), 'fila-expandida').show();
            else fila.child.hide();
            marcar(tr, abrir);
        });
    }

    return { boton, grupo, flecha, plegable };
})();
