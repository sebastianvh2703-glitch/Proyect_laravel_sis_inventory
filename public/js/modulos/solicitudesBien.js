// Solicitudes de bienes entre salas (JavaScript nativo).
(() => {
    const area = document.getElementById('areaSolicitudes');
    if (!area) return;

    const $id = id => document.getElementById(id);
    const form = $id('frmSolicitudBien');
    const lista = $id('listaSolicitudes');
    const AYUDAS = {
        TRASLADO: 'El bien cambia de sala de forma permanente.',
        PRESTAMO: 'El bien sigue perteneciendo a su sala y se devuelve en la fecha indicada.',
        ENTREGA: 'Usted queda como responsable. El bien no cambia de sala.'
    };
    let bienes = [], salas = [], solicitudes = [], filtro = '', bienPendiente = null;

    const avisar = (tipo, texto) => {
        if (typeof window.notificarSeguro === 'function') return window.notificarSeguro(tipo, texto);
        if (typeof window.mostrarNotyf === 'function') return window.mostrarNotyf(tipo, texto);
        return window.Swal?.fire({ icon: tipo, text: texto });
    };

    async function pedir(url, datos) {
        const respuesta = await fetch(url, {
            method: datos ? 'POST' : 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                ...(datos ? { 'Content-Type': 'application/json' } : {})
            },
            body: datos ? JSON.stringify(datos) : undefined
        });
        const cuerpo = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok) {
            const errores = Object.values(cuerpo.errors || {}).flat().join(' ');
            throw new Error(errores || cuerpo.message || 'No se pudo completar la operación.');
        }
        return cuerpo;
    }

    const nodo = (etiqueta, clase, texto) => {
        const e = document.createElement(etiqueta);
        if (clase) e.className = clase;
        if (texto !== undefined) e.textContent = texto;
        return e;
    };

    function seleccionarBien(id) {
        $id('solBien').value = id ? String(id) : '';
        $id('solLista').querySelectorAll('.selector-bienes__resultado').forEach(fila => {
            const marcado = fila.querySelector('input').value === $id('solBien').value;
            fila.querySelector('input').checked = marcado;
            fila.classList.toggle('is-seleccionado', marcado);
        });
        pintarVista();
    }

    function pintarBienes() {
        const termino = $id('solBuscar').value.trim().toLowerCase();
        const destino = Number($id('solDestino').value);
        const visibles = bienes.filter(b => b.idSala !== destino && `${b.etiqueta} ${b.sala} ${b.unidad}`.toLowerCase().includes(termino));
        const lista = $id('solLista');
        lista.replaceChildren(...visibles.slice(0, 60).map(b => {
            const fila = nodo('label', 'selector-bienes__resultado');
            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'solBienElegido';
            radio.value = b.idBien;
            radio.className = 'form-check-input';
            const cuerpo = nodo('span', 'selector-bienes__cuerpo');
            cuerpo.append(nodo('strong', '', b.etiqueta), nodo('small', 'selector-bienes__lugar', [b.sala, b.unidad].filter(Boolean).join(' · ')));
            fila.append(radio, cuerpo);
            return fila;
        }));
        $id('solEstadoLista').textContent = visibles.length
            ? `${visibles.length} bien(es) en otras salas${visibles.length > 60 ? ' (se muestran 60: afine la búsqueda)' : ''}.`
            : 'No hay bienes de otras salas que coincidan.';
        seleccionarBien($id('solBien').value && visibles.some(b => String(b.idBien) === $id('solBien').value) ? $id('solBien').value : '');
    }

    function pintarVista() {
        const bien = bienes.find(b => b.idBien === Number($id('solBien').value));
        const sala = salas.find(s => s.idSala === Number($id('solDestino').value));
        $id('solVistaOrigen').textContent = bien?.sala || 'Elija un bien';
        $id('solVistaOrigenUnidad').textContent = bien?.unidad || '';
        $id('solVistaDestino').textContent = sala?.sala || 'Elija su sala';
        $id('solVistaDestinoUnidad').textContent = sala?.unidad || '';
        const tipo = form.elements.tipo.value;
        $id('solAyuda').textContent = AYUDAS[tipo];
        $id('solGrupoFecha').hidden = tipo !== 'PRESTAMO';
        $id('solMotivoConteo').textContent = $id('solMotivo').value.length;
    }

    const TIPOS = {
        TRASLADO: { icono: 'arrow-left-right', texto: 'Traslado' },
        PRESTAMO: { icono: 'clock-history', texto: 'Préstamo' },
        ENTREGA: { icono: 'person-check', texto: 'Entrega' }
    };
    const icono = (nombre, clase = '') => nodo('i', `bi bi-${nombre} ${clase}`.trim());

    function tarjeta(s) {
        const tipo = TIPOS[s.tipo] || { icono: 'box-seam', texto: s.tipo };
        const caja = nodo('article', 'solicitud-tarjeta');
        caja.dataset.estado = s.estado;
        const cabecera = nodo('header', 'solicitud-tarjeta__cabecera');
        const marca = nodo('span', 'solicitud-tarjeta__icono');
        marca.append(icono(tipo.icono));
        const titulo = nodo('div', 'solicitud-tarjeta__titulo');
        titulo.append(nodo('strong', '', s.bien), nodo('small', 'texto-suave', `${tipo.texto} · ${s.fecha}`));
        const estado = { PENDIENTE: 'warning', APROBADA: 'success', RECHAZADA: 'danger' }[s.estado];
        cabecera.append(marca, titulo, nodo('span', estado ? `status-pill status-pill--${estado}` : 'rol-pill', s.estado));

        const ruta = nodo('div', 'solicitud-tarjeta__ruta');
        const lado = (rotulo, texto) => {
            const d = nodo('div');
            d.append(nodo('small', 'texto-suave', rotulo), nodo('span', '', texto));
            return d;
        };
        ruta.append(lado('Sale de', s.origen), icono('arrow-right', 'solicitud-tarjeta__flecha'), lado('Llega a', s.destino));

        const datos = nodo('dl', 'solicitud-tarjeta__datos');
        const dato = (rotulo, texto) => { datos.append(nodo('dt', '', rotulo), nodo('dd', '', texto)); };
        dato('Pedido por', s.solicitante);
        dato('Motivo', s.motivo);
        if (s.fechaRetorno) dato('Devolver el', s.fechaRetorno);
        if (s.resolutor) dato('Atendida por', `${s.resolutor}${s.respuesta ? ': ' + s.respuesta : ''}`);

        caja.append(cabecera, ruta, datos);
        const acciones = nodo('div', 'solicitud-tarjeta__acciones');
        const boton = (texto, clase, decision, iconoNombre) => {
            const b = nodo('button', `btn btn-sm ${clase}`);
            b.type = 'button';
            b.dataset.decision = decision;
            b.dataset.id = s.id;
            b.append(icono(iconoNombre, 'me-1'), document.createTextNode(texto));
            acciones.append(b);
        };
        if (s.puedeResolver) { boton('Aprobar', 'btn-success', 'APROBAR', 'check2-circle'); boton('Rechazar', 'btn-outline-danger', 'RECHAZAR', 'x-circle'); }
        if (s.puedeCancelar) boton('Cancelar solicitud', 'btn-outline-secondary', 'CANCELAR', 'slash-circle');
        if (acciones.children.length) caja.append(acciones);
        return caja;
    }

    function pintarLista() {
        const visibles = solicitudes.filter(s => !filtro || (filtro === 'resolver' ? s.puedeResolver : s.estado === filtro));
        lista.replaceChildren(...visibles.map(tarjeta));
        if (!visibles.length) {
            const vacio = nodo('div', 'solicitud-vacia');
            vacio.append(icono('inbox'), nodo('div', '', 'No hay solicitudes en esta vista.'), nodo('small', 'texto-suave', 'Use «Nueva solicitud» para pedir un bien a otra sala.'));
            lista.append(vacio);
        }
        const porAprobar = solicitudes.filter(s => s.puedeResolver).length;
        $id('contadorSolicitudes').textContent = porAprobar;
        $id('contadorSolicitudes').hidden = !porAprobar;
    }

    async function cargar() {
        try {
            const datos = await pedir(area.dataset.lista);
            solicitudes = datos.solicitudes;
            pintarLista();
            if (!form) return;
            const opciones = await pedir(area.dataset.opciones);
            ({ bienes, salas } = opciones);
            const actual = $id('solDestino').value;
            $id('solDestino').replaceChildren(...salas.map(s => new Option(`${s.sala} — ${s.unidad}`, s.idSala)));
            if (actual) $id('solDestino').value = actual;
            pintarBienes();
            if (bienPendiente) {
                const id = bienPendiente;
                bienPendiente = null;
                seleccionarBien(id);
                if ($id('solBien').value) window.inventraGuiada?.ir(form, 2);
            }
        } catch (error) {
            lista.replaceChildren(nodo('div', 'alert alert-danger', error.message));
        }
    }

    form?.addEventListener('input', evento => {
        if (evento.target.id === 'solBuscar') pintarBienes();
        else pintarVista();
    });
    form?.addEventListener('change', evento => {
        if (evento.target.name === 'solBienElegido') seleccionarBien(evento.target.value);
        else if (evento.target.id === 'solDestino') pintarBienes();
        else pintarVista();
    });

    // Validación y resumen de los pasos (los dispara operacionGuiada.js).
    form?.addEventListener('operacion:validar', evento => {
        const paso = evento.detail.paso;
        if (paso === 1 && !$id('solBien').value) evento.detail.problema = 'Elija el bien que necesita.';
        if (paso === 2) {
            if (!$id('solDestino').value) evento.detail.problema = 'Elija la sala donde lo necesita.';
            else if (form.elements.tipo.value === 'PRESTAMO' && !$id('solFecha').value) evento.detail.problema = 'Indique la fecha de devolución del préstamo.';
            else if ($id('solMotivo').value.trim().length < 5) evento.detail.problema = 'Explique brevemente para qué necesita el bien (mínimo 5 letras).';
        }
    });
    form?.addEventListener('operacion:resumir', () => {
        const caja = $id('resumenOperacionPedir');
        const bien = bienes.find(b => b.idBien === Number($id('solBien').value));
        const sala = salas.find(x => x.idSala === Number($id('solDestino').value));
        const tipo = form.elements.tipo.value;
        const fila = (rotulo, texto) => {
            const f = nodo('div', 'resumen-operacion__fila');
            f.append(nodo('span', '', rotulo), nodo('strong', '', texto));
            return f;
        };
        caja.replaceChildren(
            fila('Solicita', { TRASLADO: 'Traslado', PRESTAMO: 'Préstamo', ENTREGA: 'Entrega' }[tipo]),
            fila('Bien', bien?.etiqueta || '—'),
            fila('Sala actual', [bien?.sala, bien?.unidad].filter(Boolean).join(' · ') || '—'),
            fila('Sala que lo pide', [sala?.sala, sala?.unidad].filter(Boolean).join(' · ') || '—'),
            ...(tipo === 'PRESTAMO' ? [fila('Devolver el', $id('solFecha').value.split('-').reverse().join('/'))] : []),
            fila('Motivo', $id('solMotivo').value.trim())
        );
    });
    window.addEventListener('inventra:operacion-abierta', evento => {
        if (evento.detail?.operacion !== 'pedir') return;
        $id('solBien').value = '';
        pintarBienes();
        if (evento.detail.idBien && !bienes.length) bienPendiente = evento.detail.idBien;
        else if (evento.detail.idBien) {
            seleccionarBien(evento.detail.idBien);
            if ($id('solBien').value) window.inventraGuiada?.ir(form, 2);
            else avisar('warning', 'Ese bien no está disponible para pedir: ya está en su sala o fuera de su alcance.');
        }
        pintarVista();
    });

    form?.addEventListener('submit', async evento => {
        evento.preventDefault();
        const datos = Object.fromEntries(new FormData(form));
        if (!datos.idBien) return avisar('error', 'Elija el bien que necesita.');
        delete datos.solBienElegido;
        const boton = form.querySelector('button[type="submit"]');
        boton.disabled = true;
        try {
            const respuesta = await pedir(area.dataset.base, datos);
            avisar('success', respuesta.men);
            form.reset();
            $id('solBien').value = '';
            await cargar();
            window.inventraMov?.refrescar?.();
            window.inventraMov?.cerrarOperacion();
            window.bootstrap?.Tab.getOrCreateInstance($id('tabSolicitudes')).show();
        } catch (error) {
            avisar('error', error.message);
        } finally {
            boton.disabled = false;
        }
    });

    lista.addEventListener('click', async evento => {
        const boton = evento.target.closest('button[data-decision]');
        if (!boton) return;
        const { decision, id } = boton.dataset;
        const textos = { APROBAR: '¿Aprobar y ejecutar esta solicitud?', RECHAZAR: '¿Por qué la rechaza?', CANCELAR: '¿Cancelar su solicitud?' };
        const confirmacion = await window.Swal.fire({
            title: textos[decision],
            icon: 'question',
            input: decision === 'RECHAZAR' ? 'textarea' : undefined,
            inputValidator: decision === 'RECHAZAR' ? valor => (valor.trim() ? undefined : 'Escriba el motivo.') : undefined,
            showCancelButton: true,
            confirmButtonText: 'Confirmar',
            cancelButtonText: 'Volver'
        });
        if (!confirmacion.isConfirmed) return;
        boton.disabled = true;
        try {
            const respuesta = await pedir(`${area.dataset.base}/${id}/resolver`, {
                decision,
                respuesta: decision === 'RECHAZAR' ? confirmacion.value : null
            });
            avisar('success', respuesta.men);
            if (decision === 'APROBAR') window.inventraMov?.refrescar?.();
        } catch (error) {
            avisar('error', error.message);
        }
        await cargar();
    });

    area.querySelectorAll('[data-filtro]').forEach(boton => boton.addEventListener('click', () => {
        filtro = boton.dataset.filtro;
        area.querySelectorAll('[data-filtro]').forEach(b => {
            b.classList.toggle('btn-primary', b === boton);
            b.classList.toggle('btn-outline-primary', b !== boton);
        });
        pintarLista();
    }));

    $id('tabSolicitudes').addEventListener('shown.bs.tab', cargar);
    if (new URLSearchParams(window.location.search).get('seccion') === 'solicitudes') {
        window.bootstrap.Tab.getOrCreateInstance($id('tabSolicitudes')).show();
    } else {
        cargar();
    }
})();
