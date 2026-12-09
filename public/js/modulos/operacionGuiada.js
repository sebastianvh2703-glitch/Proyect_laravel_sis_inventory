// Asistente por pasos de las operaciones de Movimientos (traslado, entrega, cambio de responsable, préstamo).
// Solo gestiona la navegación, la validación de cada paso y el resumen; el envío lo hace movimientosBien.js.
(function () {
    'use strict';

    const estado = new WeakMap();
    const aviso = (tipo, texto) => {
        if (typeof window.mostrarNotyf === 'function') window.mostrarNotyf(tipo, texto);
    };
    const valor = id => (document.getElementById(id)?.value || '').trim();

    function pasoActual(form) { return estado.get(form) || 1; }
    function totalPasos(form) { return Number(form.dataset.pasosTotal || 1); }

    function ir(form, numero) {
        if (!form?.dataset.pasosTotal) return;
        const total = totalPasos(form);
        const paso = Math.max(1, Math.min(total, numero));
        estado.set(form, paso);
        form.querySelectorAll('[data-paso]').forEach(panel => { panel.hidden = Number(panel.dataset.paso) !== paso; });
        form.querySelectorAll('[data-paso-indicador]').forEach(item => {
            const n = Number(item.dataset.pasoIndicador);
            item.classList.toggle('is-activo', n === paso);
            item.classList.toggle('is-hecho', n < paso);
            if (n === paso) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
        });
        form.querySelector('[data-paso-atras]').hidden = paso === 1;
        form.querySelector('[data-paso-siguiente]').hidden = paso === total;
        form.querySelector('[data-paso-enviar]').hidden = paso !== total;
        if (paso === total) resumir(form);
        form.querySelector('.modal-body')?.scrollTo({ top: 0 });
        const foco = form.querySelector(`[data-paso="${paso}"] input:not([type="hidden"]):not([disabled]), [data-paso="${paso}"] select:not([disabled])`);
        window.setTimeout(() => foco?.focus({ preventScroll: true }), 60);
    }

    function iniciar(form) {
        if (!form?.dataset.pasosTotal) return;
        ir(form, 1);
    }

    function datos() { return window.inventraMov?.datos() || { bienes: [], salas: [], personales: [] }; }
    function bienesElegidos(idFuente) {
        const ids = window.inventraMov?.selector(idFuente)?.obtenerIds() || [];
        const todos = datos().bienes;
        return ids.map(id => todos.find(b => String(b.idBien) === String(id))).filter(Boolean);
    }

    // Devuelve el texto del problema del paso, o '' si todo está bien.
    function problema(form, paso) {
        if (form.id === 'frmSolicitudBien') {
            const evento = new CustomEvent('operacion:validar', { detail: { paso, problema: '' } });
            form.dispatchEvent(evento);
            return evento.detail.problema;
        }
        const esMov = form.id === 'frmMovimientoBien';
        const idFuente = esMov ? 'bienesMovimiento' : 'bienesPrestamo';
        if (paso === 1) {
            const selector = window.inventraMov?.selector(idFuente);
            if (!selector?.disponible()) return 'Espere a que se carguen los bienes o use Actualizar.';
            return selector.obtenerIds().length ? '' : 'Elija al menos un bien para continuar.';
        }
        if (paso === 2 && esMov) {
            const tipo = valor('tipoMovimientoBien');
            if (tipo === 'TRASLADO') {
                const sala = valor('salaDestinoMovimiento');
                if (!sala) return 'Elija la sala de destino.';
                if (bienesElegidos(idFuente).some(b => String(b.idSala) === sala)) return 'La sala de destino debe ser distinta de la sala actual de todos los bienes elegidos.';
                if (!document.getElementById('cargandoGruposDestino').hidden) return 'Espere a que se carguen los grupos de la sala.';
                if (!document.getElementById('errorGruposDestino').hidden && document.getElementById('reintentarGruposDestino') && !document.getElementById('reintentarGruposDestino').hidden) return 'No se pudieron cargar los grupos: use Reintentar.';
                if (!document.getElementById('decisionGruposDestino').hidden) {
                    const decision = form.querySelector('input[name="decisionGruposDestino"]:checked')?.value;
                    if (!decision) return 'Indique qué pasa con los grupos: asignar grupos de la sala o dejar sin grupo.';
                    if (decision === 'grupos' && !document.getElementById('gruposDestinoMovimiento').selectedOptions.length) return 'Seleccione al menos un grupo o elija “Dejar sin grupo”.';
                }
                return '';
            }
            const nuevo = valor('personalDestinoMovimiento');
            if (!nuevo) return tipo === 'ENTREGA' ? 'Elija a quién se entrega.' : 'Elija al nuevo responsable.';
            if (tipo === 'CAMBIO_RESPONSABLE' && bienesElegidos(idFuente).some(b => String(b.idResponsable) === nuevo)) return 'Alguno de los bienes ya está a cargo de esa persona. Elija un responsable distinto.';
            return '';
        }
        if (paso === 2) {
            if (valor('tipoDestinatarioPrestamo') === 'EXTERNO') {
                if (!valor('nombreExternoPrestamo') || !valor('entidadExternaPrestamo')) return 'Indique el nombre y la entidad del destinatario externo.';
            } else if (!valor('personalPrestamo')) return 'Elija a quién se presta el bien.';
            return valor('fechaRetornoPrestamo') ? '' : 'Indique la fecha prevista de retorno.';
        }
        return '';
    }

    function linea(rotulo, texto) {
        const fila = document.createElement('div');
        fila.className = 'resumen-operacion__fila';
        const r = document.createElement('span'); r.textContent = rotulo;
        const t = document.createElement('strong'); t.textContent = texto;
        fila.append(r, t);
        return fila;
    }

    function resumir(form) {
        if (form.id === 'frmSolicitudBien') { form.dispatchEvent(new CustomEvent('operacion:resumir')); return; }
        const esMov = form.id === 'frmMovimientoBien';
        const caja = document.getElementById(esMov ? 'resumenOperacionMovimiento' : 'resumenOperacionPrestamo');
        if (!caja) return;
        const { salas, personales } = datos();
        const elegidos = bienesElegidos(esMov ? 'bienesMovimiento' : 'bienesPrestamo');
        caja.replaceChildren();
        const lista = document.createElement('ul');
        lista.className = 'resumen-operacion__bienes';
        elegidos.slice(0, 8).forEach(b => {
            const li = document.createElement('li');
            li.textContent = `${b.codigoPatrimonial || b.cbi || `Bien ${b.idBien}`} · ${b.descripcion}` + (b.nombreSalaActual ? ` — ${b.nombreSalaActual}` : '');
            lista.append(li);
        });
        if (elegidos.length > 8) { const li = document.createElement('li'); li.textContent = `y ${elegidos.length - 8} bien(es) más`; lista.append(li); }
        caja.append(linea('Operación', esMov ? ({ TRASLADO: 'Traslado', ENTREGA: 'Entrega', CAMBIO_RESPONSABLE: 'Cambio de responsable' })[valor('tipoMovimientoBien')] : 'Préstamo'), linea(elegidos.length === 1 ? 'Bien' : `${elegidos.length} bienes`, ''), lista);
        if (esMov) {
            if (valor('tipoMovimientoBien') === 'TRASLADO') {
                caja.append(linea('Sala de destino', salas.find(s => String(s.idSala) === valor('salaDestinoMovimiento'))?.nombre || '—'));
                caja.append(linea('Grupos', document.getElementById('resumenGruposDestino').textContent || 'Sin grupo'));
            } else {
                const nombreNuevo = personales.find(p => String(p.idPersonal) === valor('personalDestinoMovimiento'))?.nombre || '—';
                if (valor('tipoMovimientoBien') === 'CAMBIO_RESPONSABLE') {
                    const anteriores = [...new Set(elegidos.map(b => b.responsable).filter(Boolean))];
                    caja.append(linea('De', anteriores.join(', ') || '—'));
                }
                caja.append(linea(valor('tipoMovimientoBien') === 'ENTREGA' ? 'Se entrega a' : 'Pasa a', nombreNuevo));
            }
        } else {
            const externo = valor('tipoDestinatarioPrestamo') === 'EXTERNO';
            caja.append(linea('Destinatario', externo ? `${valor('nombreExternoPrestamo')} (${valor('entidadExternaPrestamo')})` : (personales.find(p => String(p.idPersonal) === valor('personalPrestamo'))?.nombre || '—')));
            caja.append(linea('Debe volver el', valor('fechaRetornoPrestamo').split('-').reverse().join('/')));
        }
    }

    function siguiente(form) {
        const actual = pasoActual(form);
        const texto = problema(form, actual);
        if (texto) { aviso('warning', texto); return false; }
        ir(form, actual + 1);
        return true;
    }

    document.addEventListener('click', evento => {
        const form = evento.target.closest?.('form[data-pasos-total]');
        if (!form) return;
        if (evento.target.closest('[data-paso-siguiente]')) siguiente(form);
        if (evento.target.closest('[data-paso-atras]')) ir(form, pasoActual(form) - 1);
    });

    // Enter en un paso intermedio avanza en vez de enviar.
    document.addEventListener('submit', evento => {
        const form = evento.target;
        if (!form.matches?.('form[data-pasos-total]')) return;
        if (pasoActual(form) < totalPasos(form)) {
            evento.preventDefault();
            evento.stopImmediatePropagation();
            siguiente(form);
        }
    }, true);

    window.inventraGuiada = { iniciar, ir, siguiente };
})();
