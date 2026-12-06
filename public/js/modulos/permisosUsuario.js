// Accesos y permisos desde la tabla de usuarios (JavaScript nativo).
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
    const CATALOGOS = {
        tipo: ['Tipos de bien', 'Crear y editar tipos'],
        marca: ['Marcas', 'Crear y editar marcas'],
        modelo: ['Modelos', 'Crear y editar modelos'],
        estado: ['Estados', 'Crear y editar estados'],
        rol: ['Roles', 'Exclusivo del Administrador']
    };
    const AYUDA_CATALOGOS = {
        ADMINISTRADOR: 'El Administrador edita todos los catálogos.',
        COORDINADOR: 'Lo que no marque queda en solo lectura.',
        ASISTENTE: 'Este rol consulta los catálogos en solo lectura.',
        CONSULTA: 'Este rol consulta los catálogos en solo lectura.'
    };
    const SUGERIDOS_CATALOGOS = { COORDINADOR: ['tipo', 'marca', 'modelo', 'estado'] };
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
        nodo.querySelectorAll('[data-cuenta]').forEach(pastilla => {
            pastilla.textContent = pastilla.dataset.cuenta.split(',').reduce((total, grupo) => total + marcados(grupo).length, 0);
        });
        $id('permisosUsuarioContador').textContent = actual
            ? `Programas: ${marcados('programa').length} · Dependencias: ${marcados('dependencia').length}`
            : '';
    }

    function pintar(destino, opciones, vacio) {
        $id(destino).replaceChildren(...opciones);
        if (!opciones.length) $id(destino).textContent = vacio;
    }

    window.abrirPermisosUsuario = async (idUsuario, nombre, rolNombre) => {
        const rol = normalizar(rolNombre);
        actual = null;
        $id('permisosUsuarioSubtitulo').textContent = `${nombre} · ${rolNombre || 'Sin rol'}`;
        $id('permisosUsuarioAyuda').textContent = 'Cargando accesos…';
        ['permisosUsuarioProgramas', 'permisosUsuarioDependencias', 'permisosUsuarioCatalogos', 'permisosUsuarioAcciones'].forEach(id => $id(id).replaceChildren());
        $id('btnGuardarPermisos').disabled = true;
        $id('permisosUsuarioAviso').hidden = true;
        $id('permisosUsuarioHistoricas').hidden = true;
        $id('bloqueLimiteAltas').hidden = true;
        $id('limiteAltas').value = '';
        window.bootstrap.Tab.getOrCreateInstance($id('pestanaAmbitos')).show();
        contar();
        modal.show();

        try {
            const datos = await pedir(`${nodo.dataset.obtener}?idUsuario=${encodeURIComponent(idUsuario)}`);
            const esAdmin = rol === 'ADMINISTRADOR';
            const avanzado = Boolean(datos.puedeAvanzado);
            const lectura = Boolean(datos.soloLectura) || esAdmin;
            const delegables = datos.operacionesDelegables || [];
            const sinOperaciones = esAdmin || rol === 'CONSULTA';
            const verOperaciones = avanzado || (rol !== 'CONSULTA' && (datos.soloLectura || delegables.length > 0));
            actual = { idUsuario, rol, avanzado, delegables, conLimite: Boolean(datos.limite) };
            nodo.querySelectorAll('[data-avanzado]').forEach(elemento => { elemento.hidden = !avanzado; });
            nodo.querySelectorAll('[data-operaciones]').forEach(elemento => { elemento.hidden = !verOperaciones; });
            nodo.querySelectorAll('[data-edicion]').forEach(elemento => { if (lectura) elemento.hidden = true; });

            pintar('permisosUsuarioProgramas', datos.programas.map(p => opcion('programa', p.idProgramaEstudio, p.nombre, '',
                esAdmin || datos.programasAsignados.includes(Number(p.idProgramaEstudio)), lectura)), 'No hay programas disponibles.');
            pintar('permisosUsuarioDependencias', datos.dependenciasDisponibles.map(d => opcion('dependencia', d.idDependencia, d.nombre, '',
                esAdmin || datos.dependencias.includes(Number(d.idDependencia)), lectura)), 'No hay dependencias disponibles.');
            pintar('permisosUsuarioCatalogos', Object.entries(CATALOGOS).map(([clave, [titulo, detalle]]) => {
                const bloqueado = rol !== 'COORDINADOR' || clave === 'rol';
                return opcion('catalogo', clave, titulo, detalle, esAdmin || (!bloqueado && datos.catalogos.includes(clave)), bloqueado);
            }), '');
            pintar('permisosUsuarioAcciones', Object.entries(ACCIONES).map(([clave, [titulo, detalle]]) => {
                const ajena = !avanzado && !delegables.includes(clave);
                return opcion('accion', clave, titulo, ajena && !datos.soloLectura ? 'Usted no la tiene: no puede cambiarla' : detalle,
                    esAdmin || (!sinOperaciones && datos.acciones.includes(clave)), sinOperaciones || lectura || ajena);
            }), '');

            if (datos.limite) {
                $id('bloqueLimiteAltas').hidden = false;
                $id('limiteAltas').value = datos.limite.limite;
                $id('ayudaLimiteAltas').textContent = `Este mes lleva ${datos.limite.usadas}.`;
            }

            const historicas = datos.dependenciasHistoricas || [];
            $id('permisosUsuarioHistoricas').textContent = `Sin acceso por estar inactivas: ${historicas.map(d => d.nombre).join(', ')}.`;
            $id('permisosUsuarioHistoricas').hidden = !historicas.length;
            $id('permisosUsuarioAviso').hidden = datos.cuentaHabilitada !== false;
            $id('ayudaCatalogos').textContent = AYUDA_CATALOGOS[rol] || '';
            let ayuda = AYUDAS[rol] || 'Revise los accesos de esta cuenta.';
            if (datos.soloLectura) ayuda = 'Estos son sus accesos. Solo el Administrador puede cambiarlos.';
            else if (datos.compartida) ayuda = 'Esta cuenta también trabaja fuera de su ámbito. Puede darle o quitarle solo lo suyo; las operaciones las define el Administrador.';
            else if (!avanzado) ayuda = 'Puede asignar sus programas y dependencias, y las operaciones que usted mismo tiene.';
            $id('permisosUsuarioAyuda').textContent = ayuda;
            $id('btnPermisosSugeridos').hidden = !SUGERIDOS[rol];
            $id('btnPermisosLimpiar').hidden = sinOperaciones;
            $id('btnPermisosLimpiar').textContent = avanzado ? 'Quitar catálogos y operaciones' : 'Quitar operaciones';
            $id('btnGuardarPermisos').hidden = lectura;
            $id('btnGuardarPermisos').disabled = lectura;
            contar();
        } catch (error) {
            $id('permisosUsuarioAyuda').textContent = error.message;
        }
    };

    function marcar(grupo, lista) {
        nodo.querySelectorAll(`input[name="${grupo}"]:not(:disabled)`).forEach(c => { c.checked = lista.includes(c.value); });
        contar();
    }

    nodo.addEventListener('change', contar);
    $id('btnPermisosSugeridos').addEventListener('click', () => {
        marcar('accion', SUGERIDOS[actual?.rol] || []);
        marcar('catalogo', SUGERIDOS_CATALOGOS[actual?.rol] || []);
        window.mostrarNotyf('success', 'Sugerencias marcadas. Revise y guarde.');
    });
    $id('btnPermisosLimpiar').addEventListener('click', () => {
        marcar('accion', []);
        marcar('catalogo', []);
    });
    $id('btnGuardarPermisos').addEventListener('click', async () => {
        if (!actual) return;
        const boton = $id('btnGuardarPermisos');
        boton.disabled = true;
        try {
            const datos = {
                idUsuario: actual.idUsuario,
                programas: marcados('programa').map(Number),
                dependencias: marcados('dependencia').map(Number)
            };
            if (actual.avanzado) {
                Object.assign(datos, { catalogos: marcados('catalogo'), acciones: marcados('accion') });
                if (actual.conLimite) datos.limiteAltas = $id('limiteAltas').value === '' ? null : Number($id('limiteAltas').value);
            } else if (actual.delegables.length) {
                datos.acciones = marcados('accion').filter(accion => actual.delegables.includes(accion));
            }
            const respuesta = await pedir(nodo.dataset.guardar, datos);
            window.mostrarNotyf('success', respuesta.men);
            modal.hide();
            document.dispatchEvent(new CustomEvent('accesos:guardados'));
        } catch (error) {
            window.mostrarNotyf('error', error.message);
        } finally {
            boton.disabled = false;
        }
    });
})();
