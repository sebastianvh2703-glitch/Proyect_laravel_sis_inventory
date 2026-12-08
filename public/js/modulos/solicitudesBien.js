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
    let bienes = [], salas = [], solicitudes = [], filtro = '';

    const avisar = (tipo, texto) => typeof window.notificarSeguro === 'function'
        ? window.notificarSeguro(tipo, texto)
        : window.Swal?.fire({ icon: tipo, text: texto });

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

    function pintarBienes() {
        const termino = $id('solBuscar').value.trim().toLowerCase();
        const destino = Number($id('solDestino').value);
        const visibles = bienes.filter(b => b.idSala !== destino && `${b.etiqueta} ${b.sala} ${b.unidad}`.toLowerCase().includes(termino));
        const actual = $id('solBien').value;
        $id('solBien').replaceChildren(...visibles.map(b => new Option(`${b.etiqueta} — ${b.sala}`, b.idBien)));
        if (!visibles.length) {
            const vacio = new Option('No hay bienes disponibles para pedir', '');
            vacio.disabled = true;
            $id('solBien').append(vacio);
        }
        $id('solBien').value = actual;
        pintarVista();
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
    }

    function tarjeta(s) {
        const caja = nodo('article', 'solicitud-tarjeta');
        caja.dataset.estado = s.estado;
        const cuerpo = nodo('div');
        const cabecera = nodo('div', 'd-flex justify-content-between align-items-start gap-2 mb-2');
        const titulo = nodo('div');
        titulo.append(nodo('div', 'fw-bold', s.bien), nodo('div', 'small texto-suave', `${s.tipo} · pedido por ${s.solicitante} · ${s.fecha}`));
        const estado = { PENDIENTE: 'warning', APROBADA: 'success', RECHAZADA: 'danger' }[s.estado];
        cabecera.append(titulo, nodo('span', estado ? `status-pill status-pill--${estado}` : 'rol-pill', s.estado));
        cuerpo.append(cabecera, nodo('div', 'small mb-1', `${s.origen}  →  ${s.destino}`), nodo('div', 'small', `Motivo: ${s.motivo}`));
        if (s.fechaRetorno) cuerpo.append(nodo('div', 'small', `Devolver el ${s.fechaRetorno}`));
        if (s.resolutor) cuerpo.append(nodo('div', 'small texto-suave mt-1', `Atendida por ${s.resolutor}${s.respuesta ? ': ' + s.respuesta : ''}`));

        const acciones = nodo('div', 'd-flex gap-2 mt-3');
        const boton = (texto, clase, decision) => {
            const b = nodo('button', `btn btn-sm ${clase}`, texto);
            b.type = 'button';
            b.dataset.decision = decision;
            b.dataset.id = s.id;
            acciones.append(b);
        };
        if (s.puedeResolver) { boton('Aprobar', 'btn-success', 'APROBAR'); boton('Rechazar', 'btn-outline-danger', 'RECHAZAR'); }
        if (s.puedeCancelar) boton('Cancelar solicitud', 'btn-outline-secondary', 'CANCELAR');
        if (acciones.children.length) cuerpo.append(acciones);
        caja.append(cuerpo);
        return caja;
    }

    function pintarLista() {
        const visibles = solicitudes.filter(s => !filtro || (filtro === 'resolver' ? s.puedeResolver : s.estado === filtro));
        lista.replaceChildren(...visibles.map(tarjeta));
        if (!visibles.length) {
            const vacio = nodo('div', 'solicitud-vacia');
            vacio.append(nodo('i', 'fa-regular fa-folder-open'), nodo('div', '', 'No hay solicitudes en esta vista.'));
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
        } catch (error) {
            lista.replaceChildren(nodo('div', 'alert alert-danger', error.message));
        }
    }

    form?.addEventListener('input', evento => {
        if (evento.target.id === 'solBuscar' || evento.target.id === 'solDestino') pintarBienes();
        else pintarVista();
    });
    form?.addEventListener('change', pintarVista);
    window.addEventListener('inventra:operacion-abierta', evento => {
        if (evento.detail?.operacion !== 'pedir') return;
        pintarBienes();
        if (evento.detail.idBien) $id('solBien').value = String(evento.detail.idBien);
        pintarVista();
        window.setTimeout(() => $id('solBuscar')?.focus({ preventScroll: true }), 300);
    });

    form?.addEventListener('submit', async evento => {
        evento.preventDefault();
        const datos = Object.fromEntries(new FormData(form));
        if (!datos.idBien) return avisar('error', 'Elija el bien que necesita.');
        const boton = form.querySelector('button[type="submit"]');
        boton.disabled = true;
        try {
            const respuesta = await pedir(area.dataset.base, datos);
            avisar('success', respuesta.men);
            $id('solMotivo').value = '';
            $id('solBien').value = '';
            await cargar();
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
