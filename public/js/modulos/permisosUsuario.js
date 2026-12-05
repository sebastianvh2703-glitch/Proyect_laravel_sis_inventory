// Permisos de bienes desde la tabla de usuarios (JavaScript nativo).
(() => {
    const nodo = document.getElementById('modalPermisosUsuario');
    if (!nodo) return;

    const ACCIONES = {
        entregar: ['Entregar', 'Registrar entregas de bienes'],
        trasladar: ['Trasladar', 'Mover bienes entre salas'],
        asignar_responsable: ['Asignar responsable', 'Cambiar el custodio de un bien'],
        prestar: ['Prestar', 'Registrar préstamos'],
        extender_prestamo: ['Extender préstamo', 'Ampliar el plazo'],
        devolver: ['Devolver', 'Registrar devoluciones'],
        reactivar: ['Reactivar', 'Reactivar un bien (sensible)'],
        cambiar_estado_operativo: ['Cambiar estado', 'Actualizar el estado operativo'],
        registrar_incidencia: ['Registrar incidencia', 'Reportar problemas'],
        corregir: ['Corregir o revertir', 'Deshacer movimientos (sensible)'],
        inventariar: ['Inventariar', 'Operar inventarios']
    };
    const SUGERIDOS = {
        COORDINADOR: ['entregar', 'trasladar', 'asignar_responsable', 'prestar', 'extender_prestamo', 'devolver', 'cambiar_estado_operativo', 'registrar_incidencia', 'inventariar'],
        ASISTENTE: ['devolver', 'registrar_incidencia', 'inventariar']
    };
    const AYUDAS = {
        ADMINISTRADOR: 'El administrador ya tiene acceso completo. No necesita permisos adicionales.',
        COORDINADOR: 'Administra bienes y procesos solo dentro de sus ámbitos autorizados.',
        ASISTENTE: 'Ejecuta únicamente las operaciones que marque aquí.',
        CONSULTA: 'Solo lectura: puede darle ámbitos para consultar, pero ninguna operación.'
    };

    const $id = id => document.getElementById(id);
    const modal = window.bootstrap.Modal.getOrCreateInstance(nodo);
    let actual = null;

    const normalizar = rol => String(rol || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().trim().split(/\s+/)[0];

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
        if (!respuesta.ok) throw new Error(Object.values(cuerpo.errors || {}).flat().join(' ') || cuerpo.message || 'No se pudo completar la operación.');
        return cuerpo;
    }

    function opcion(grupo, valor, titulo, detalle, marcado, bloqueado) {
        const columna = document.createElement('div');
        columna.className = 'col-sm-6';
        const etiqueta = document.createElement('label');
        etiqueta.className = 'permiso-opcion';
        const casilla = document.createElement('input');
        Object.assign(casilla, { type: 'checkbox', className: 'form-check-input', name: grupo, value: valor, checked: marcado, disabled: bloqueado });
        const texto = document.createElement('span');
        const fuerte = document.createElement('strong');
        fuerte.textContent = titulo;
        texto.append(fuerte);
        if (detalle) {
            const pequeno = document.createElement('small');
            pequeno.textContent = detalle;
            texto.append(pequeno);
        }
        etiqueta.append(casilla, texto);
        columna.append(etiqueta);
        return columna;
    }

    const marcados = grupo => [...nodo.querySelectorAll(`input[name="${grupo}"]:checked`)].map(c => c.value);

    function contar() {
        $id('permisosUsuarioContador').textContent = actual
            ? `Operaciones: ${marcados('accion').length} · Dependencias: ${marcados('dependencia').length}`
            : '';
    }

    window.abrirPermisosUsuario = async (idUsuario, nombre, rolNombre) => {
        const rol = normalizar(rolNombre);
        actual = null;
        $id('permisosUsuarioSubtitulo').textContent = `${nombre} · ${rolNombre || 'Sin rol'}`;
        $id('permisosUsuarioAyuda').textContent = 'Cargando permisos…';
        $id('permisosUsuarioDependencias').replaceChildren();
        $id('permisosUsuarioAcciones').replaceChildren();
        $id('btnGuardarPermisos').disabled = true;
        $id('permisosUsuarioProgramas').replaceChildren();
        $id('permisosUsuarioAviso').hidden = true;
        $id('permisosUsuarioHistoricas').hidden = true;
        contar();
        modal.show();

        try {
            const [datos, catalogo] = await Promise.all([
                pedir(`${nodo.dataset.obtener}?idUsuario=${encodeURIComponent(idUsuario)}`),
                pedir(nodo.dataset.dependencias)
            ]);
            const esAdmin = rol === 'ADMINISTRADOR';
            const sinOperaciones = esAdmin || rol === 'CONSULTA';
            actual = { idUsuario, rol };

            const dependencias = catalogo.listar.map(d => opcion('dependencia', d.idDependencia, d.nombre, '', datos.dependencias.includes(Number(d.idDependencia)), esAdmin));
            $id('permisosUsuarioDependencias').replaceChildren(...dependencias);
            if (!dependencias.length) $id('permisosUsuarioDependencias').textContent = 'No hay dependencias registradas.';

            $id('permisosUsuarioAcciones').replaceChildren(...Object.entries(ACCIONES).map(([clave, [titulo, detalle]]) =>
                opcion('accion', clave, titulo, detalle, esAdmin || (!sinOperaciones && datos.acciones.includes(clave)), sinOperaciones)));

            const programas = (datos.programasDetalle || []).map(programa => {
                const pastilla = document.createElement('span');
                pastilla.className = 'rol-pill';
                pastilla.textContent = programa.estado === 'Activo' ? programa.nombre : `${programa.nombre} (${programa.estado})`;
                return pastilla;
            });
            $id('permisosUsuarioProgramas').replaceChildren(...programas);
            if (esAdmin) $id('permisosUsuarioProgramas').textContent = 'Todos: acceso institucional.';
            else if (!programas.length) $id('permisosUsuarioProgramas').textContent = 'Sin programas asignados.';

            const historicas = datos.dependenciasHistoricas || [];
            $id('permisosUsuarioHistoricas').textContent = `Sin acceso por estar inactivas: ${historicas.map(d => d.nombre).join(', ')}.`;
            $id('permisosUsuarioHistoricas').hidden = !historicas.length;
            $id('permisosUsuarioAviso').hidden = datos.cuentaHabilitada !== false;

            $id('permisosUsuarioAyuda').textContent = AYUDAS[rol] || 'Revise los permisos de esta cuenta.';
            $id('btnPermisosSugeridos').hidden = !SUGERIDOS[rol];
            $id('btnPermisosLimpiar').hidden = sinOperaciones;
            $id('btnGuardarPermisos').hidden = esAdmin;
            $id('btnGuardarPermisos').disabled = esAdmin;
            contar();
        } catch (error) {
            $id('permisosUsuarioAyuda').textContent = error.message;
        }
    };

    function marcarAcciones(lista) {
        nodo.querySelectorAll('input[name="accion"]:not(:disabled)').forEach(c => { c.checked = lista.includes(c.value); });
        contar();
    }

    nodo.addEventListener('change', contar);
    $id('btnPermisosSugeridos').addEventListener('click', () => marcarAcciones(SUGERIDOS[actual?.rol] || []));
    $id('btnPermisosLimpiar').addEventListener('click', () => marcarAcciones([]));
    $id('btnGuardarPermisos').addEventListener('click', async () => {
        if (!actual) return;
        const boton = $id('btnGuardarPermisos');
        boton.disabled = true;
        try {
            const respuesta = await pedir(nodo.dataset.guardar, {
                idUsuario: actual.idUsuario,
                dependencias: marcados('dependencia').map(Number),
                acciones: marcados('accion')
            });
            window.mostrarNotyf('success', respuesta.men);
            modal.hide();
        } catch (error) {
            window.mostrarNotyf('error', error.message);
        } finally {
            boton.disabled = false;
        }
    });
})();
