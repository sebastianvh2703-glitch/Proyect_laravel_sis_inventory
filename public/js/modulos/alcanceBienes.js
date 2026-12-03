$(function () {
    const acciones = {
        entregar: { etiqueta: 'Entregar', descripcion: 'Registra la entrega de bienes dentro del ámbito autorizado.', grupo: 'bienes' },
        trasladar: { etiqueta: 'Trasladar', descripcion: 'Mueve bienes entre ubicaciones autorizadas.', grupo: 'bienes' },
        asignar_responsable: { etiqueta: 'Asignar responsable', descripcion: 'Cambia el responsable o custodio de un bien.', grupo: 'bienes' },
        prestar: { etiqueta: 'Prestar', descripcion: 'Registra préstamos de bienes.', grupo: 'prestamos' },
        extender_prestamo: { etiqueta: 'Extender préstamo', descripcion: 'Amplía el plazo de un préstamo vigente.', grupo: 'prestamos' },
        devolver: { etiqueta: 'Devolver', descripcion: 'Registra la devolución de bienes prestados.', grupo: 'prestamos' },
        reactivar: { etiqueta: 'Reactivar', descripcion: 'Reactiva un bien conforme a las validaciones vigentes.', grupo: 'incidencias' },
        cambiar_estado_operativo: { etiqueta: 'Cambiar estado operativo', descripcion: 'Actualiza el estado operativo de un bien.', grupo: 'incidencias' },
        registrar_incidencia: { etiqueta: 'Registrar incidencia', descripcion: 'Registra una incidencia para su seguimiento.', grupo: 'incidencias' },
        corregir: { etiqueta: 'Corregir o revertir movimientos', descripcion: 'Solicita corrección o reversión sujeta a las reglas de integridad.', grupo: 'incidencias' },
        inventariar: { etiqueta: 'Inventariar', descripcion: 'Permite operar inventarios según la política vigente del sistema.', grupo: 'inventarios' }
    };
    const idsPorGrupo = {
        bienes: '#accionesGrupoBienes',
        prestamos: '#accionesGrupoPrestamos',
        incidencias: '#accionesGrupoIncidencias',
        inventarios: '#accionesGrupoInventarios'
    };
    const $usuario = $('#usuarioAlcanceBienes');
    const $dependencias = $('#listaDependenciasBienes');
    const $historicas = $('#listaDependenciasHistoricas');
    const $acciones = $('#listaAccionesBienes');
    const $estadoCarga = $('#estadoCargaAlcance');
    const $reintentar = $('#reintentarCargaAlcance');
    const $resumenUsuario = $('#resumenUsuarioAlcance');
    const $contenido = $('#contenidoAutorizacionesAlcance');
    const $guardar = $('#guardarAlcanceBienes');
    const $estadoCambios = $('#estadoCambiosAlcance');
    const $detalleCambios = $('#detalleCambiosAlcance');
    const $modalConfirmacion = $('#modalConfirmarCambiosAlcance');
    const $resumenConfirmacion = $('#resumenConfirmacionAlcance');
    const modalNode = document.getElementById('modalConfirmarCambiosAlcance');
    const confirmacion = window.bootstrap?.Modal && modalNode
        ? window.bootstrap.Modal.getOrCreateInstance(modalNode)
        : null;

    const idsAccionesCatalogo = (window.accionesBienesDisponibles || []).filter(clave => acciones[clave]);
    const usuariosPorId = new Map();
    const dependenciasPorId = new Map();
    let usuariosListos = false;
    let dependenciasListas = false;
    let usuariosCargando = false;
    let dependenciasCargando = false;
    let falloUsuarios = false;
    let falloDependencias = false;
    let versionUsuarios = 0;
    let versionDependencias = 0;
    let versionSeleccion = 0;
    let versionCargaIniciada = null;
    let usuarioSeleccionado = null;
    let rolSeleccionado = null;
    let cuentaHabilitada = false;
    let cargaAutorizacionesPendiente = false;
    let cargaAutorizacionesValida = false;
    let cargaAutorizacionesFallida = false;
    let guardando = false;
    let guardadoFallido = false;
    let lineaBase = null;
    let accionesPreservadas = [];
    let programasUsuario = [];
    let dependenciasHistoricas = [];
    let dependenciasVigentesUsuario = [];
    let solicitudAutorizaciones = null;
    let confirmacionPendiente = null;

    function normalizarRol(rol) {
        const normalizado = String(rol || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/\s+/g, ' ').trim();
        if (normalizado === 'ADMINISTRADOR') return 'ADMINISTRADOR';
        if (normalizado === 'COORDINADOR' || normalizado === 'COORDINADOR DE AREA') return 'COORDINADOR';
        if (normalizado === 'ASISTENTE' || normalizado === 'ASISTENTE DE SALA') return 'ASISTENTE';
        if (normalizado === 'CONSULTA') return 'CONSULTA';
        return 'DESCONOCIDO';
    }

    function esRolOperativo() {
        return ['COORDINADOR', 'ASISTENTE', 'CONSULTA'].includes(rolSeleccionado);
    }

    function puedeEditarDependencias() {
        return ['COORDINADOR', 'ASISTENTE', 'CONSULTA'].includes(rolSeleccionado);
    }

    function puedeEditarAcciones() {
        return ['COORDINADOR', 'ASISTENTE'].includes(rolSeleccionado);
    }

    function solicitudVigente(version, idUsuario) {
        return version === versionSeleccion
            && usuarioSeleccionado === idUsuario
            && String($usuario.val() || '') === idUsuario;
    }

    function mostrarEstadoCarga(mensaje, tipo = 'info', mostrar = true) {
        $estadoCarga
            .removeClass('alert-info alert-warning alert-danger alert-success')
            .addClass(`alert-${tipo}`)
            .text(mensaje)
            .prop('hidden', !mostrar);
    }

    function actualizarEstadoOpciones() {
        const errores = [];
        if (falloUsuarios) errores.push('usuarios');
        if (falloDependencias) errores.push('dependencias');

        if (errores.length) {
            mostrarEstadoCarga(`No se pudieron cargar ${errores.join(' y ')}. Reintente para continuar.`, 'danger');
            $estadoCarga.attr('aria-busy', 'false');
            $reintentar.prop('hidden', false);
            $usuario.prop('disabled', true);
            return;
        }
        if (!usuariosListos || !dependenciasListas || usuariosCargando || dependenciasCargando) {
            mostrarEstadoCarga('Cargando usuarios y ámbitos disponibles…', 'info');
            $estadoCarga.attr('aria-busy', 'true');
            $reintentar.prop('hidden', true);
            $usuario.prop('disabled', true);
            return;
        }

        mostrarEstadoCarga('', 'info', false);
        $estadoCarga.attr('aria-busy', 'false');
        $reintentar.prop('hidden', true);
        $usuario.prop('disabled', false);
        if (usuarioSeleccionado !== null) cargarAutorizacionesSiListo(versionSeleccion, usuarioSeleccionado);
    }

    function cargarUsuarios() {
        const version = ++versionUsuarios;
        usuariosCargando = true;
        falloUsuarios = false;
        actualizarEstadoOpciones();
        $.get(window.alcanceBienesUrls.usuarios)
            .done(respuesta => {
                if (version !== versionUsuarios) return;
                usuariosPorId.clear();
                $usuario.find('option:not(:first)').remove();
                (respuesta.listar || []).forEach(usuario => {
                    const id = String(usuario.idUsuario);
                    usuariosPorId.set(id, usuario);
                    const nombre = String(usuario.personal || '').trim();
                    const etiqueta = [nombre || usuario.nickname, nombre && usuario.nickname ? usuario.nickname : '', usuario.rol || 'Rol no disponible']
                        .filter(Boolean).join(' · ');
                    $usuario.append($('<option>', { value: id, text: etiqueta }));
                });
                usuariosListos = true;
                usuariosCargando = false;
                actualizarEstadoOpciones();
            })
            .fail(() => {
                if (version !== versionUsuarios) return;
                usuariosCargando = false;
                falloUsuarios = true;
                actualizarEstadoOpciones();
            });
    }

    function cargarDependencias() {
        const version = ++versionDependencias;
        dependenciasCargando = true;
        falloDependencias = false;
        actualizarEstadoOpciones();
        $.get(window.alcanceBienesUrls.dependencias)
            .done(respuesta => {
                if (version !== versionDependencias) return;
                dependenciasPorId.clear();
                (respuesta.listar || []).forEach(dependencia => dependenciasPorId.set(String(dependencia.idDependencia), dependencia));
                dependenciasListas = true;
                dependenciasCargando = false;
                actualizarEstadoOpciones();
            })
            .fail(() => {
                if (version !== versionDependencias) return;
                dependenciasCargando = false;
                falloDependencias = true;
                actualizarEstadoOpciones();
            });
    }

    function listaValoresMarcados(selector) {
        return $(selector + ':checked').map((_indice, elemento) => String(elemento.value)).get().sort();
    }

    function estadoFormulario() {
        return {
            dependencias: puedeEditarDependencias() ? listaValoresMarcados('.dependencia-bien') : [],
            acciones: puedeEditarAcciones() ? listaValoresMarcados('.accion-bien') : [...accionesPreservadas].sort()
        };
    }

    function formularioModificado() {
        return lineaBase !== null && JSON.stringify(estadoFormulario()) !== JSON.stringify(lineaBase);
    }

    function datosListosParaEdicion() {
        return usuariosListos
            && dependenciasListas
            && usuarioSeleccionado !== null
            && cargaAutorizacionesValida
            && !cargaAutorizacionesPendiente
            && !cargaAutorizacionesFallida
            && !guardando;
    }

    function controlesEditables() {
        return datosListosParaEdicion() && esRolOperativo();
    }

    function actualizarEstadoAcciones() {
        $('.alcance-action-item').each(function () {
            const $item = $(this);
            const $checkbox = $item.find('.accion-bien');
            const $state = $item.find('.alcance-action-item__state');
            if ($checkbox.length) {
                const concedida = $checkbox.prop('checked') === true;
                $item.toggleClass('is-granted', concedida);
                $state.text(concedida ? 'Concedido' : 'No concedido');
            }
        });
    }

    function actualizarControles() {
        const baseEdit = datosListosParaEdicion();
        const editarAmbito = baseEdit && puedeEditarDependencias();
        const editarAcciones = baseEdit && puedeEditarAcciones();
        $('.dependencia-bien').prop('disabled', !editarAmbito);
        $('.accion-bien').prop('disabled', !editarAcciones);
        $guardar.prop('disabled', !controlesEditables() || !formularioModificado());
        actualizarEstadoAcciones();

        if (rolSeleccionado === 'ADMINISTRADOR') {
            $estadoCambios.text('Acceso implícito por rol');
            $detalleCambios.text('El Administrador no requiere concesiones individuales y esta pantalla no cambia esa política.');
        } else if (formularioModificado()) {
            $estadoCambios.text(guardadoFallido ? 'Guardado fallido; hay cambios pendientes' : 'Cambios pendientes de guardar');
            $detalleCambios.text(guardadoFallido
                ? 'Los cambios no se consideran guardados. Corrija el problema o reintente.'
                : 'Revise los ámbitos y acciones seleccionados antes de confirmar.');
        } else if (cargaAutorizacionesFallida) {
            $estadoCambios.text('No se pudo cargar la configuración');
            $detalleCambios.text('No es posible guardar hasta volver a cargar las autorizaciones.');
        } else if (cargaAutorizacionesValida) {
            $estadoCambios.text('Sin cambios pendientes');
            $detalleCambios.text('El rol, el ámbito y la acción deben coincidir para permitir una operación.');
        }
    }

    function representarProgramas(respuesta) {
        const $lista = $('#listaProgramasAlcance').empty();
        const programas = respuesta.programasDetalle || [];
        const ids = respuesta.programasAsignados || respuesta.programas || [];
        if (!programas.length) {
            const mensaje = ids.length
                ? 'Hay asignaciones sin un programa visible. Revise Usuarios y asignaciones.'
                : rolSeleccionado === 'ADMINISTRADOR'
                    ? 'No hay asignaciones individuales para mostrar. El acceso institucional del Administrador no depende de esta lista.'
                    : 'No hay programas asignados para mostrar.';
            $lista.append($('<li>', { class: 'alcance-empty-state', text: mensaje }));
            return ids.length;
        }

        programas.forEach(programa => {
            const $item = $('<li>', { class: 'alcance-readonly-item' });
            $item.append($('<span>', { class: 'alcance-readonly-item__name', text: programa.nombre || 'Programa sin nombre disponible' }));
            $item.append($('<span>', {
                class: `alcance-badge ${programa.estado === 'Activo' ? 'alcance-badge--success' : 'alcance-badge--neutral'}`,
                text: programa.estado || 'Estado no disponible'
            }));
            $lista.append($item);
        });
        return ids.length || programas.length;
    }

    function representarDependencias(respuesta) {
        const $lista = $dependencias.empty();
        dependenciasVigentesUsuario = (respuesta.dependencias || []).map(String);
        const esAdmin = rolSeleccionado === 'ADMINISTRADOR';

        if (esAdmin) {
            if (!dependenciasPorId.size) {
                $lista.append($('<p>', { class: 'alcance-empty-state', text: 'No hay dependencias activas disponibles.' }));
            }
            dependenciasPorId.forEach(dependencia => {
                const $item = $('<div>', { class: 'alcance-readonly-item' });
                $item.append($('<span>', { class: 'alcance-readonly-item__name', text: dependencia.nombre }));
                $item.append($('<span>', { class: 'alcance-badge alcance-badge--implicit', text: 'Incluida por rol' }));
                $lista.append($item);
            });
        } else if (!puedeEditarDependencias()) {
            $lista.append($('<p>', { class: 'alcance-empty-state', text: 'No hay una matriz de ámbitos editable para este rol.' }));
        } else if (!dependenciasPorId.size) {
            $lista.append($('<p>', { class: 'alcance-empty-state', text: 'No hay dependencias activas disponibles.' }));
        } else {
            dependenciasPorId.forEach((dependencia, id) => {
                const inputId = `alcanceDependencia_${id}`;
                const $label = $('<label>', { class: 'alcance-choice-item', for: inputId });
                const $input = $('<input>', { class: 'form-check-input dependencia-bien', type: 'checkbox', id: inputId, value: id });
                $input.prop('checked', dependenciasVigentesUsuario.includes(id));
                const $copy = $('<span>', { class: 'alcance-choice-item__copy' });
                $copy.append($('<strong>', { text: dependencia.nombre }));
                $copy.append($('<small>', { text: 'Acceso organizacional para operaciones permitidas por el rol.' }));
                $label.append($input).append($copy);
                $lista.append($label);
            });
        }

        dependenciasHistoricas = respuesta.dependenciasHistoricas || [];
        $historicas.empty();
        if (dependenciasHistoricas.length) {
            $historicas.append($('<h6>', { class: 'alcance-history-list__title', text: 'Relaciones históricas no operativas' }));
            $historicas.append($('<p>', { class: 'alcance-help', text: 'Se conservan como referencia y no conceden acceso a una dependencia inactiva o eliminada.' }));
            const $items = $('<ul>', { class: 'alcance-readonly-list' });
            dependenciasHistoricas.forEach(dependencia => {
                const $item = $('<li>', { class: 'alcance-readonly-item' });
                $item.append($('<span>', { class: 'alcance-readonly-item__name', text: dependencia.nombre || 'Dependencia sin nombre disponible' }));
                $item.append($('<span>', { class: 'alcance-badge alcance-badge--warning', text: dependencia.estado || 'Histórica' }));
                $items.append($item);
            });
            $historicas.append($items).prop('hidden', false);
        } else {
            $historicas.prop('hidden', true);
        }
    }

    function representarAcciones(respuesta) {
        Object.values(idsPorGrupo).forEach(selector => $(selector).empty());
        accionesPreservadas = (respuesta.acciones || []).filter(clave => idsAccionesCatalogo.includes(clave)).sort();
        const esAdmin = rolSeleccionado === 'ADMINISTRADOR';
        const esConsulta = rolSeleccionado === 'CONSULTA';
        const puedeEditar = puedeEditarAcciones();

        idsAccionesCatalogo.forEach(clave => {
            const definicion = acciones[clave];
            const $container = $(idsPorGrupo[definicion.grupo]);
            const $item = $('<div>', { class: 'alcance-action-item' });
            const $icon = $('<span>', { class: 'alcance-action-item__icon', 'aria-hidden': 'true' });
            const iconos = {
                entregar: 'fa-box', trasladar: 'fa-right-left', asignar_responsable: 'fa-user-tag', prestar: 'fa-handshake',
                extender_prestamo: 'fa-calendar-plus', devolver: 'fa-box-open', reactivar: 'fa-rotate-left',
                cambiar_estado_operativo: 'fa-sliders', registrar_incidencia: 'fa-triangle-exclamation', corregir: 'fa-clock-rotate-left', inventariar: 'fa-clipboard-check'
            };
            $icon.append($('<i>', { class: `fa-solid ${iconos[clave] || 'fa-check'}`, 'aria-hidden': 'true' }));
            const $copy = $('<span>', { class: 'alcance-action-item__copy' });
            $copy.append($('<strong>', { text: definicion.etiqueta }));
            $copy.append($('<small>', { text: definicion.descripcion }));

            if (puedeEditar) {
                const inputId = `accionBien_${clave}`;
                const $input = $('<input>', { class: 'form-check-input accion-bien', type: 'checkbox', id: inputId, value: clave });
                $input.prop('checked', accionesPreservadas.includes(clave));
                const $label = $('<label>', { class: 'alcance-action-item__control', for: inputId, 'aria-label': definicion.etiqueta });
                $label.append($input);
                $item.append($icon).append($copy).append($label);
                $item.append($('<span>', { class: 'alcance-action-item__state', text: accionesPreservadas.includes(clave) ? 'Concedido' : 'No concedido' }));
            } else {
                const textoEstado = esAdmin
                    ? 'Implícito por rol'
                    : esConsulta
                        ? 'No disponible para Consulta'
                        : 'No editable para este rol';
                const claseEstado = esAdmin ? 'alcance-badge--implicit' : 'alcance-badge--neutral';
                $item.append($icon).append($copy);
                $item.append($('<span>', { class: `alcance-badge ${claseEstado}`, text: textoEstado }));
            }
            $container.append($item);
        });

        const $aviso = $('#mensajeRolAccionesAlcance').prop('hidden', false).removeClass('alcance-role-notice--info alcance-role-notice--warning');
        if (esAdmin) {
            $aviso.addClass('alcance-role-notice--info').text('Administrador dispone de acceso institucional y permisos funcionales implícitos. Las casillas no son necesarias ni editables.');
        } else if (esConsulta) {
            $aviso.addClass('alcance-role-notice--warning').text('Consulta conserva su capacidad de lectura; las acciones de escritura no están disponibles y no se pueden conceder desde esta pantalla.');
        } else if (puedeEditar) {
            $aviso.addClass('alcance-role-notice--info').text('Una acción concedida solo puede ejecutarse dentro del ámbito vigente y con las demás validaciones del servidor.');
        } else {
            $aviso.addClass('alcance-role-notice--warning').text('El rol seleccionado no cuenta con controles funcionales editables en este panel.');
        }
    }

    function mostrarResumenUsuario(usuario, respuesta) {
        const nombre = String(usuario.personal || '').trim() || usuario.nickname || 'Usuario sin nombre disponible';
        const etiquetaRol = usuario.rol || 'Rol no disponible';
        const cuentaActiva = typeof respuesta.cuentaHabilitada === 'boolean'
            ? respuesta.cuentaHabilitada
            : usuario.cuentaHabilitada === true;
        const esAdmin = rolSeleccionado === 'ADMINISTRADOR';
        const cantidadProgramas = representarProgramas(respuesta);
        const cantidadDependencias = esAdmin ? dependenciasPorId.size : (respuesta.dependencias || []).length;
        const cantidadAcciones = esAdmin ? idsAccionesCatalogo.length : (rolSeleccionado === 'CONSULTA' ? 0 : accionesPreservadas.length);

        $('#resumenNombreAlcance').text(nombre);
        $('#resumenRolAlcance').text(etiquetaRol).removeClass('alcance-badge--neutral alcance-badge--role-admin alcance-badge--role-consulta').addClass(
            esAdmin ? 'alcance-badge--role-admin' : rolSeleccionado === 'CONSULTA' ? 'alcance-badge--role-consulta' : 'alcance-badge--neutral'
        );
        $('#resumenEstadoCuentaAlcance')
            .text(cuentaActiva ? 'Cuenta habilitada' : 'Cuenta inhabilitada')
            .removeClass('alcance-badge--success alcance-badge--warning')
            .addClass(cuentaActiva ? 'alcance-badge--success' : 'alcance-badge--warning');
        $('#avisoCuentaInhabilitadaAlcance').prop('hidden', cuentaActiva);

        $('#cantidadProgramasAlcance').text(String(cantidadProgramas));
        $('#tipoProgramasAlcance').text('asignados desde Usuarios');
        $('#cantidadDependenciasAlcance').text(String(cantidadDependencias));
        $('#tipoDependenciasAlcance').text(esAdmin ? 'incluidas por acceso institucional' : 'autorizadas y activas');
        $('#cantidadAccionesAlcance').text(String(cantidadAcciones));
        $('#tipoAccionesAlcance').text(esAdmin ? 'implícitas por rol' : rolSeleccionado === 'CONSULTA' ? 'acciones de escritura disponibles' : 'concedidas en el panel');

        const $aviso = $('#avisoRolImplicitoAlcance').prop('hidden', !esAdmin).removeClass('alcance-role-notice--info');
        if (esAdmin) {
            $aviso.addClass('alcance-role-notice--info').text('Este Administrador dispone de acceso institucional implícito. Los ámbitos y permisos individuales mostrados por otros roles no limitan su acceso efectivo.');
        } else {
            $aviso.text('');
        }
        $resumenUsuario.prop('hidden', false);
        $('#resumenEstadoCuentaAlcance').attr('aria-label', `Estado de cuenta: ${cuentaActiva ? 'habilitada' : 'inhabilitada'}`);
    }

    function actualizarResumenCambios() {
        if (rolSeleccionado === 'ADMINISTRADOR') {
            $estadoCambios.text('Acceso implícito por rol');
            $detalleCambios.text('No se guardan concesiones individuales para este Administrador desde este panel.');
            $guardar.prop('disabled', true);
            return;
        }
        const cambios = formularioModificado();
        $estadoCambios.text(cambios ? 'Cambios pendientes de guardar' : cargaAutorizacionesFallida ? 'No se pudo cargar la configuración' : 'Sin cambios pendientes');
        $detalleCambios.text(cambios
            ? 'Revise los ámbitos y acciones seleccionados; el servidor volverá a validar cada autorización.'
            : cargaAutorizacionesFallida
                ? 'No es posible guardar hasta volver a cargar las autorizaciones.'
                : 'La autorización efectiva requiere rol, ámbito y acción cuando corresponde.');
        $guardar.prop('disabled', !controlesEditables() || !cambios);
    }

    function limpiarConfirmacion() {
        confirmacionPendiente = null;
        if (confirmacion) confirmacion.hide();
    }

    function limpiarAutorizaciones() {
        $resumenUsuario.prop('hidden', true);
        $contenido.prop('hidden', true);
        $('#listaProgramasAlcance').empty();
        $dependencias.empty().attr('aria-busy', 'false');
        $historicas.empty().prop('hidden', true);
        Object.values(idsPorGrupo).forEach(selector => $(selector).empty());
        $acciones.attr('aria-busy', 'false');
        cargaAutorizacionesValida = false;
        cargaAutorizacionesFallida = false;
        lineaBase = null;
        guardadoFallido = false;
        accionesPreservadas = [];
        programasUsuario = [];
        dependenciasHistoricas = [];
        dependenciasVigentesUsuario = [];
        actualizarResumenCambios();
    }

    function cargarAutorizacionesSiListo(version, idUsuario) {
        if (!usuariosListos || !dependenciasListas || !solicitudVigente(version, idUsuario)) return;
        if (versionCargaIniciada === version) return;

        versionCargaIniciada = version;
        cargaAutorizacionesPendiente = true;
        cargaAutorizacionesValida = false;
        cargaAutorizacionesFallida = false;
        $dependencias.attr('aria-busy', 'true');
        $acciones.attr('aria-busy', 'true');
        $estadoCarga.attr('aria-busy', 'true');
        mostrarEstadoCarga('Cargando autorizaciones del usuario seleccionado…', 'info');
        $reintentar.prop('hidden', true);

        const solicitud = $.get(window.alcanceBienesUrls.obtener, { idUsuario });
        solicitudAutorizaciones = solicitud;
        solicitud.done(respuesta => {
            if (!solicitudVigente(version, idUsuario)) return;
            const usuario = usuariosPorId.get(idUsuario);
            if (!usuario) return;

            const usuarioActualizado = { ...usuario, rol: respuesta.rol || usuario.rol };
            rolSeleccionado = normalizarRol(usuarioActualizado.rol);
            cuentaHabilitada = typeof respuesta.cuentaHabilitada === 'boolean'
                ? respuesta.cuentaHabilitada
                : usuario.cuentaHabilitada === true;
            programasUsuario = respuesta.programasDetalle || [];
            dependenciasHistoricas = respuesta.dependenciasHistoricas || [];
            representarDependencias(respuesta);
            representarAcciones(respuesta);
            mostrarResumenUsuario(usuarioActualizado, respuesta);

            lineaBase = estadoFormulario();
            cargaAutorizacionesValida = true;
            cargaAutorizacionesFallida = false;
            $contenido.prop('hidden', false);
            mostrarEstadoCarga('', 'info', false);
            $estadoCarga.attr('aria-busy', 'false');
        }).fail(() => {
            if (!solicitudVigente(version, idUsuario)) return;

            cargaAutorizacionesFallida = true;
            cargaAutorizacionesValida = false;
            $contenido.prop('hidden', true);
            $resumenUsuario.prop('hidden', true);
            mostrarEstadoCarga('No se pudieron cargar las autorizaciones de esta cuenta. Reintente antes de realizar cambios.', 'danger');
            $estadoCarga.attr('aria-busy', 'false');
            $reintentar.text('Reintentar autorizaciones').prop('hidden', false);
            mostrarNotyf('error', 'No se pudieron cargar las autorizaciones.');
        }).always(() => {
            if (!solicitudVigente(version, idUsuario)) return;

            cargaAutorizacionesPendiente = false;
            solicitudAutorizaciones = null;
            $dependencias.attr('aria-busy', 'false');
            $acciones.attr('aria-busy', 'false');
            actualizarControles();
            actualizarResumenCambios();
        });
    }

    function cargarUsuarioSeleccionado() {
        const idUsuario = String($usuario.val() || '');
        const usuario = usuariosPorId.get(idUsuario);
        const version = ++versionSeleccion;
        const anterior = solicitudAutorizaciones;
        solicitudAutorizaciones = null;
        if (anterior && typeof anterior.abort === 'function') anterior.abort();
        limpiarConfirmacion();
        limpiarAutorizaciones();

        if (!idUsuario || !usuario) {
            usuarioSeleccionado = null;
            rolSeleccionado = null;
            cuentaHabilitada = false;
            cargaAutorizacionesPendiente = false;
            $estadoCarga.attr('aria-busy', 'false');
            mostrarEstadoCarga('Seleccione un usuario para consultar sus autorizaciones. Los programas se administran desde Usuarios y asignaciones.', 'info', usuariosListos && dependenciasListas);
            $reintentar.prop('hidden', true);
            actualizarResumenCambios();
            return;
        }

        usuarioSeleccionado = idUsuario;
        rolSeleccionado = normalizarRol(usuario.rol);
        cuentaHabilitada = usuario.cuentaHabilitada === true;
        versionCargaIniciada = null;
        cargaAutorizacionesPendiente = true;
        mostrarEstadoCarga('Cargando autorizaciones del usuario seleccionado…', 'info');
        $estadoCarga.attr('aria-busy', 'true');
        $reintentar.prop('hidden', true);
        actualizarResumenCambios();
        cargarAutorizacionesSiListo(version, idUsuario);
    }

    function valoresDeDiferencia(actual, base) {
        const conjuntoBase = new Set(base || []);
        return (actual || []).filter(valor => !conjuntoBase.has(valor));
    }

    function obtenerNombresAccion(claves) {
        return claves.map(clave => acciones[clave]?.etiqueta).filter(Boolean);
    }

    function resumenDeCambios(anterior, nuevo) {
        const concederDependencias = valoresDeDiferencia(nuevo.dependencias, anterior.dependencias)
            .map(id => dependenciasPorId.get(id)?.nombre).filter(Boolean);
        const revocarDependencias = valoresDeDiferencia(anterior.dependencias, nuevo.dependencias)
            .map(id => dependenciasPorId.get(id)?.nombre).filter(Boolean);
        const concederAcciones = obtenerNombresAccion(valoresDeDiferencia(nuevo.acciones, anterior.acciones));
        const revocarAcciones = obtenerNombresAccion(valoresDeDiferencia(anterior.acciones, nuevo.acciones));
        const partes = [`Usuario: ${$('#resumenNombreAlcance').text()}.`];
        if (concederDependencias.length) partes.push(`Se autorizarán dependencias: ${concederDependencias.join(', ')}.`);
        if (revocarDependencias.length) partes.push(`Se revocarán dependencias: ${revocarDependencias.join(', ')}.`);
        if (concederAcciones.length) partes.push(`Se concederán acciones: ${concederAcciones.join(', ')}.`);
        if (revocarAcciones.length) partes.push(`Se revocarán acciones: ${revocarAcciones.join(', ')}.`);
        return partes.join(' ');
    }

    function cerrarModalConfirmacion() {
        if (confirmacion) confirmacion.hide();
        confirmacionPendiente = null;
    }

    function enviarCambios(pendiente) {
        if (!pendiente || !solicitudVigente(pendiente.version, pendiente.idUsuario) || !controlesEditables()) return;
        if (JSON.stringify(estadoFormulario()) !== JSON.stringify(pendiente.estado)) {
            cerrarModalConfirmacion();
            actualizarResumenCambios();
            return;
        }

        guardando = true;
        guardadoFallido = false;
        actualizarControles();
        $estadoCambios.text('Guardando autorizaciones…');
        $detalleCambios.text('Espere la confirmación del servidor antes de cambiar de cuenta.');
        $.post(window.alcanceBienesUrls.guardar, pendiente.payload)
            .done(() => {
                guardadoFallido = false;
                mostrarNotyf('success', `Autorizaciones de ${pendiente.nombreUsuario} guardadas correctamente.`);
                if (solicitudVigente(pendiente.version, pendiente.idUsuario)) {
                    lineaBase = {
                        dependencias: [...pendiente.estado.dependencias],
                        acciones: [...pendiente.estado.acciones]
                    };
                    $estadoCambios.text('Cambios guardados');
                    $detalleCambios.text(`El servidor confirmó las autorizaciones de ${pendiente.nombreUsuario}.`);
                }
            })
            .fail(xhr => {
                guardadoFallido = true;
                const mensaje = xhr.responseJSON?.message || `No se pudieron guardar las autorizaciones de ${pendiente.nombreUsuario}.`;
                mostrarNotyf('error', mensaje);
                if (solicitudVigente(pendiente.version, pendiente.idUsuario)) {
                    $estadoCambios.text('Guardado fallido; hay cambios pendientes');
                    $detalleCambios.text('Los cambios no se consideran guardados. Corrija el problema o reintente.');
                }
            })
            .always(() => {
                guardando = false;
                if (solicitudVigente(pendiente.version, pendiente.idUsuario)) {
                    actualizarControles();
                    if (!formularioModificado() && lineaBase !== null) {
                        $estadoCambios.text('Cambios guardados');
                        $detalleCambios.text(`El servidor confirmó las autorizaciones de ${pendiente.nombreUsuario}.`);
                    }
                } else {
                    actualizarControles();
                }
            });
    }

    function actualizarEstadoAccionesYResumen() {
        actualizarEstadoAcciones();
        actualizarResumenCambios();
    }

    $usuario.prop('disabled', true);
    $estadoCarga.attr('aria-busy', 'true');
    $dependencias.attr('aria-busy', 'true');
    $acciones.attr('aria-busy', 'true');

    $usuario.on('change', cargarUsuarioSeleccionado);
    $(document).on('change', '#listaDependenciasBienes .dependencia-bien, #listaAccionesBienes .accion-bien', actualizarEstadoAccionesYResumen);
    $guardar.on('click', function () {
        if (!controlesEditables() || !formularioModificado() || confirmacionPendiente) return;
        const idUsuario = usuarioSeleccionado;
        const user = usuariosPorId.get(idUsuario);
        const estado = estadoFormulario();
        const payload = { idUsuario, dependencias: estado.dependencias, acciones: estado.acciones };
        confirmacionPendiente = {
            idUsuario,
            version: versionSeleccion,
            nombreUsuario: String(user?.personal || '').trim() || user?.nickname || `usuario ${idUsuario}`,
            estado,
            payload
        };
        $resumenConfirmacion.text(resumenDeCambios(lineaBase || { dependencias: [], acciones: [] }, estado));
        if (confirmacion) confirmacion.show();
    });
    $('#confirmarGuardarAlcance').on('click', function () {
        const pendiente = confirmacionPendiente;
        cerrarModalConfirmacion();
        enviarCambios(pendiente);
    });
    $modalConfirmacion.on('hidden.bs.modal', function () { confirmacionPendiente = null; });
    $reintentar.on('click', function () {
        if (cargaAutorizacionesFallida && usuarioSeleccionado) {
            cargarUsuarioSeleccionado();
            return;
        }
        if (!usuariosListos) cargarUsuarios();
        if (!dependenciasListas) cargarDependencias();
    });

    cargarUsuarios();
    cargarDependencias();
});
