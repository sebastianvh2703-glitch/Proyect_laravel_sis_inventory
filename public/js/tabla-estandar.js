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

    function badgeEstado(valor, opciones = {}) {
        const texto = String(valor ?? '').trim() || 'Sin estado';
        const estado = texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const peligroso = /\b(inactivo|inactiva|desactivado|desactivada|anulado|anulada|baja|malo|mala|no disponible)\b/.test(estado);
        const advertencia = /\b(regular|mantenimiento|revision|pendiente)\b/.test(estado);
        const favorable = /\b(activo|activa|abierto|abierta|disponible|operativo|operativa|bueno|buena)\b/.test(estado);
        const variante = peligroso ? 'danger' : advertencia ? 'warning' : favorable ? 'success' : 'neutral';
        const icono = variante === 'danger' ? 'x-circle' : variante === 'warning' ? 'exclamation-circle' : variante === 'success' ? 'check-circle' : 'info-circle';
        const seguro = texto.replace(/[&<>"']/g, caracter => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter]);
        const iconoHtml = opciones.icono === false ? '' : '<i class="bi bi-' + icono + ' me-1" aria-hidden="true"></i>';
        return '<span class="status-pill status-pill--' + variante + '">' + iconoHtml + seguro + '</span>';
    }

    // Flecha que va dentro de la celda principal (la que nunca se oculta).
    const flecha = () => '<button type="button" class="fila-detalle" aria-expanded="false" aria-label="Ver más datos"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>';

    /**
     * Pliega columnas según el ancho del contenedor y las muestra al desplegar la fila.
     * plegables: [[índiceColumna, anchoMínimoEnPx, 'Etiqueta'], ...] en orden de ocultación.
     */
    function plegable(table, contenedor, plegables, opciones = {}) {
        const anchosMinimos = opciones.anchosMinimos && typeof opciones.anchosMinimos === 'object'
            ? opciones.anchosMinimos
            : null;
        const columnaControl = Number.isInteger(opciones.columnaControl)
            ? opciones.columnaControl
            : null;
        const escucharResizeVentana = opciones.escucharResizeVentana === true;
        const adaptarAlDibujar = opciones.adaptarAlDibujar === true;
        const usarLayoutAuto = opciones.usarLayoutAuto === true;
        const limitarPorAnchoReal = opciones.limitarPorAnchoReal === true;
        const ajustarAnchoAlContenido = opciones.ajustarAnchoAlContenido === true;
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

        function aplicarAnchosMinimos() {
            if (!anchosMinimos) return;
            Object.entries(anchosMinimos).forEach(([indice, valor]) => {
                const ancho = Math.max(0, Number(valor) || 0);
                if (!ancho) return;
                const columna = table.column(Number(indice));
                const elementos = [columna.header?.(), ...(columna.nodes?.().toArray?.() || [])].filter(Boolean);
                elementos.forEach(elemento => {
                    elemento.style.minWidth = `${ancho}px`;
                });
            });
        }

        function adaptar() {
            const ancho = contenedor.clientWidth;
            if (!ancho) return;

            aplicarAnchosMinimos();
            const nodoTabla = table.table?.().node?.();
            if (nodoTabla && anchosMinimos && usarLayoutAuto) {
                nodoTabla.style.setProperty('table-layout', 'auto', 'important');
                nodoTabla.classList?.toggle('tabla-estandar__tabla--contenido', ajustarAnchoAlContenido);
                nodoTabla.style.width = ajustarAnchoAlContenido ? 'auto' : '100%';
                const marcoTabla = nodoTabla.closest?.('.dt-layout-table')?.firstElementChild;
                marcoTabla?.classList?.toggle('tabla-estandar__marco--contenido', ajustarAnchoAlContenido);
            }

            if (anchosMinimos) {
                const columnasVisibles = new Set();
                const cantidadColumnas = table.columns().count();

                for (let indice = 0; indice < cantidadColumnas; indice++) {
                    if (indice !== columnaControl && table.column(indice).visible()) columnasVisibles.add(indice);
                }
                plegables.forEach(([indice]) => columnasVisibles.add(indice));

                const anchoMinimo = indice => {
                    const reglaPlegable = plegables.find(([indicePlegable]) => indicePlegable === indice);
                    const valor = Object.prototype.hasOwnProperty.call(anchosMinimos, indice)
                        ? anchosMinimos[indice]
                        : (reglaPlegable ? reglaPlegable[1] : 0);
                    return Math.max(0, Number(valor) || 0);
                };
                let anchoRequerido = [...columnasVisibles].reduce((total, indice) => total + anchoMinimo(indice), 0);
                const anchoControl = columnaControl === null ? 0 : anchoMinimo(columnaControl);
                let ocultas = () => plegables.some(([indice]) => !columnasVisibles.has(indice));

                for (const [indice] of plegables) {
                    const reservaControl = columnaControl !== null && ocultas() ? anchoControl : 0;
                    if (anchoRequerido + reservaControl <= ancho) break;
                    if (!columnasVisibles.has(indice)) continue;
                    columnasVisibles.delete(indice);
                    anchoRequerido -= anchoMinimo(indice);
                }

                let cambioVisibilidad = false;
                plegables.forEach(([indice]) => {
                    const visible = columnasVisibles.has(indice);
                    if (table.column(indice).visible() === visible) return;
                    table.column(indice).visible(visible, false);
                    cambioVisibilidad = true;
                });
                if (columnaControl !== null) {
                    const visible = ocultas();
                    if (table.column(columnaControl).visible() !== visible) {
                        table.column(columnaControl).visible(visible, false);
                        cambioVisibilidad = true;
                    }
                }
                if (cambioVisibilidad) table.columns.adjust();

                const nodoTabla = table.table?.().node?.();
                if (limitarPorAnchoReal && nodoTabla) {
                    for (const [indice] of plegables) {
                        if (nodoTabla.getBoundingClientRect().width <= ancho + 1) break;
                        if (!columnasVisibles.has(indice)) continue;
                        columnasVisibles.delete(indice);
                        anchoRequerido -= anchoMinimo(indice);
                        table.column(indice).visible(false, false);
                        if (columnaControl !== null && !table.column(columnaControl).visible()) {
                            table.column(columnaControl).visible(true, false);
                        }
                        table.columns.adjust();
                    }
                }
            } else {
                plegables.forEach(([indice, minimo]) => {
                    const visible = ancho >= minimo;
                    if (table.column(indice).visible() !== visible) table.column(indice).visible(visible, false);
                });
            }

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

        let cuadroAdaptacion = 0;
        let temporizadorResizeVentana = 0;
        const programarAdaptacion = () => {
            if (cuadroAdaptacion) return;
            cuadroAdaptacion = window.requestAnimationFrame(() => {
                cuadroAdaptacion = 0;
                adaptar();
            });
        };
        const programarAdaptacionTrasRedimensionar = () => {
            if (temporizadorResizeVentana) window.clearTimeout(temporizadorResizeVentana);
            temporizadorResizeVentana = window.setTimeout(() => {
                temporizadorResizeVentana = 0;
                programarAdaptacion();
            }, 180);
        };
        const observer = typeof ResizeObserver === 'function'
            ? new ResizeObserver(programarAdaptacion)
            : null;
        observer?.observe(contenedor);
        if (escucharResizeVentana || !observer) {
            window.addEventListener('resize', programarAdaptacionTrasRedimensionar, { passive: true });
            table.on?.('destroy.dt', () => {
                window.removeEventListener('resize', programarAdaptacionTrasRedimensionar);
                observer?.disconnect();
                if (cuadroAdaptacion) window.cancelAnimationFrame(cuadroAdaptacion);
                if (temporizadorResizeVentana) window.clearTimeout(temporizadorResizeVentana);
            });
        }
        if (adaptarAlDibujar) {
            table.on?.('draw.dt', programarAdaptacion);
            table.on?.('destroy.dt', () => table.off?.('draw.dt', programarAdaptacion));
        }
        adaptar();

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

    return { boton, grupo, flecha, plegable, badgeEstado };
})();
