document.addEventListener('DOMContentLoaded', () => {
    const html = document.documentElement;
    const sidebar = document.getElementById('appSidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    const themeToggle = document.getElementById('themeToggle');
    const logoutBtn = document.getElementById('logoutBtn');
    const notificationToggle = document.getElementById('notificationToggle');
    const notificationPanel = document.getElementById('notificationPanel');
    const markNotificationsReadBtn = document.getElementById('markNotificationsRead');
    const notificationRoot = notificationToggle?.closest('[data-movimientos-alertas-url]');
    const persistentNotificationItems = document.getElementById('persistentNotificationItems');
    const notificationUnreadCount = document.getElementById('notificationUnreadCount');
    const movementNotificationItems = document.getElementById('movementNotificationItems');
    const movementNotificationCount = document.getElementById('movementNotificationCount');
    const isDesktop = () => window.innerWidth >= 992;
    const SIDEBAR_COLLAPSE_KEY = 'inventra-sidebar-collapsed';
    let sidebarToggleLock = false;
    let wasDesktop = isDesktop();
    let movimientosAlertasActuales = null;
    let solicitudAlertasGlobal = null;
    let movimientoAlertasActualizadoEn = 0;
    let notificacionesNoLeidas = 0;
    let solicitudNotificaciones = null;
    let paginaNotificaciones = 1;
    let paginasNotificaciones = 1;

    const syncSidebarTooltips = () => {
        if (!sidebar) return;
        const isCollapsed = sidebar.classList.contains('is-collapsed');
        sidebar.querySelectorAll('.nav-item').forEach((item) => {
            const text = item.querySelector('span')?.textContent?.trim();
            item.title = isCollapsed && text ? text : '';
        });
    };

    const applySidebarState = (collapsed) => {
        if (!sidebar) return;
        sidebar.classList.toggle('is-collapsed', collapsed);
        sidebar.setAttribute('data-collapsed', collapsed ? 'true' : 'false');
        document.documentElement.setAttribute('data-sidebar-collapsed', collapsed ? 'true' : 'false');
        syncSidebarTooltips();
        localStorage.setItem(SIDEBAR_COLLAPSE_KEY, String(collapsed));
    };

    const activateSidebarTransitions = () => {
        document.documentElement.setAttribute('data-sidebar-ready', 'true');
    };

    const cerrarSidebarMovil = () => {
        if (!sidebar) return;
        sidebar.classList.remove('mobile-show');
        document.documentElement.classList.remove('sidebar-movil-abierto');
        if (sidebarOverlay) {
            sidebarOverlay.classList.remove('is-visible');
        }
    };

    const abrirSidebarMovil = () => {
        if (!sidebar) return;
        sidebar.classList.add('mobile-show');
        document.documentElement.classList.add('sidebar-movil-abierto');
        if (sidebarOverlay) {
            sidebarOverlay.classList.add('is-visible');
        }
    };

    const moduleSearchMap = [
        ['inicio', '/home'],
        ['dashboard', '/home'],
        ['home', '/home'],
        ['usuarios', '/modulo/usuarios'],
        ['usuario', '/modulo/usuarios'],
        ['bienes', '/modulo/bienes'],
        ['bien', '/modulo/bienes'],
        ['inventario', '/modulo/inventarios'],
        ['inventarios', '/modulo/inventarios'],
        ['tipos', '/modulo/tipos'],
        ['tipo', '/modulo/tipos'],
        ['marcas', '/modulo/marcas'],
        ['marca', '/modulo/marcas'],
        ['estados', '/modulo/estados'],
        ['estado', '/modulo/estados'],
        ['roles', '/modulo/roles'],
        ['rol', '/modulo/roles'],
        ['instituciones', '/modulo/instituciones'],
        ['institucion', '/modulo/instituciones'],
        ['personales', '/modulo/personales'],
        ['personal', '/modulo/personales'],
        ['programas', '/modulo/programas'],
        ['programa', '/modulo/programas'],
        ['modelos', '/modulo/modelos'],
        ['modelo', '/modulo/modelos'],
        ['salas', '/modulo/salas'],
        ['sala', '/modulo/salas'],
        ['grupos', '/modulo/grupos'],
        ['grupo', '/modulo/grupos']
    ];

    const aplicarTema = (tema) => {
        const esOscuro = tema === 'dark';

        html.classList.toggle('dark', esOscuro);
        html.setAttribute('data-bs-theme', esOscuro ? 'dark' : 'light');
        localStorage.setItem('inventra-theme', esOscuro ? 'dark' : 'light');

        if (themeToggle) {
            themeToggle.checked = esOscuro;
        }
    };

    const temaGuardado = localStorage.getItem('inventra-theme');
    if (temaGuardado === 'dark') {
        aplicarTema('dark');
    } else {
        aplicarTema('light');
    }

    if (sidebar) {
        const savedCollapsed = isDesktop() && localStorage.getItem(SIDEBAR_COLLAPSE_KEY) === 'true';
        applySidebarState(savedCollapsed);
        requestAnimationFrame(activateSidebarTransitions);
    }

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', () => {
            if (sidebarToggleLock) {
                return;
            }

            sidebarToggleLock = true;
            window.setTimeout(() => {
                sidebarToggleLock = false;
            }, 260);

            if (!isDesktop()) {
                const isOpen = sidebar.classList.contains('mobile-show');
                if (isOpen) {
                    cerrarSidebarMovil();
                } else {
                    abrirSidebarMovil();
                }
                return;
            }

            const willCollapse = !sidebar.classList.contains('is-collapsed');
            applySidebarState(willCollapse);
        });
    }

    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', cerrarSidebarMovil);
    }

    document.addEventListener('click', (event) => {
        if (!isDesktop()) {
            const clickedInsideSidebar = sidebar && sidebar.contains(event.target);
            const clickedToggle = sidebarToggle && sidebarToggle.contains(event.target);
            if (!clickedInsideSidebar && !clickedToggle && sidebar?.classList.contains('mobile-show')) {
                cerrarSidebarMovil();
            }
        }
    });

    sidebar?.querySelectorAll('.nav-item').forEach((item) => {
        item.addEventListener('click', () => {
            if (!isDesktop()) {
                cerrarSidebarMovil();
            }
        });
    });

    window.addEventListener('resize', () => {
        const desktop = isDesktop();

        if (desktop !== wasDesktop) {
            wasDesktop = desktop;
            cerrarSidebarMovil();
            applySidebarState(false);
        }

        syncSidebarTooltips();
    });

    if (themeToggle) {
        themeToggle.addEventListener('change', (event) => {
            aplicarTema(event.target.checked ? 'dark' : 'light');
        });
    }

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            const urlSalida = window.routeLogout || '/salir';
            Swal.fire({
                title: 'Cerrar sesión',
                text: '¿Deseas salir del sistema?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, salir',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#0d6efd'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = urlSalida;
                }
            });
        });
    }

    const perfilModal = document.getElementById('perfilModal');
    const perfilContactoForm = document.getElementById('perfilContactoForm');

    if (perfilModal && perfilContactoForm) {
        const emailInput = document.getElementById('perfilEmail');
        const telefonoInput = document.getElementById('perfilTelefono');
        const emailError = document.getElementById('perfilEmailError');
        const telefonoError = document.getElementById('perfilTelefonoError');
        const mensajePerfil = document.getElementById('perfilContactoMensaje');
        const guardarPerfil = document.getElementById('guardarPerfilContacto');
        let guardandoPerfil = false;

        const limpiarErroresPerfil = () => {
            [emailInput, telefonoInput].forEach((input) => input.classList.remove('is-invalid'));
            emailError.textContent = '';
            telefonoError.textContent = '';
        };

        perfilModal.addEventListener('shown.bs.modal', () => {
            guardarPerfil.disabled = true;
            mensajePerfil.textContent = 'Cargando datos de contacto…';
            mensajePerfil.className = 'small mb-3 text-muted';

            $.getJSON(perfilContactoForm.dataset.loadUrl)
                .done((response) => {
                    emailInput.value = response.perfil?.email || '';
                    telefonoInput.value = response.perfil?.telefono || '';
                    mensajePerfil.textContent = '';
                    guardarPerfil.disabled = false;
                    limpiarErroresPerfil();
                })
                .fail(() => {
                    mensajePerfil.textContent = 'No se pudieron cargar tus datos de contacto.';
                    mensajePerfil.className = 'small mb-3 text-danger';
                });
        });

        perfilContactoForm.addEventListener('submit', (event) => {
            event.preventDefault();
            if (guardandoPerfil) return;

            guardandoPerfil = true;
            limpiarErroresPerfil();
            guardarPerfil.disabled = true;
            mensajePerfil.textContent = 'Guardando…';
            mensajePerfil.className = 'small mb-3 text-muted';

            $.ajax({
                type: 'POST',
                url: perfilContactoForm.action,
                data: {
                    email: emailInput.value,
                    telefono: telefonoInput.value
                }
            })
                .done((response) => {
                    emailInput.value = response.perfil?.email || '';
                    telefonoInput.value = response.perfil?.telefono || '';
                    mensajePerfil.textContent = response.men || 'Datos de contacto actualizados.';
                    mensajePerfil.className = 'small mb-3 text-success';
                })
                .fail((xhr) => {
                    const errores = xhr.responseJSON?.errors || {};
                    if (errores.email) {
                        emailInput.classList.add('is-invalid');
                        emailError.textContent = errores.email[0];
                    }
                    if (errores.telefono) {
                        telefonoInput.classList.add('is-invalid');
                        telefonoError.textContent = errores.telefono[0];
                    }
                    mensajePerfil.textContent = errores.perfil?.[0]
                        || (xhr.status === 422 ? 'Revisa los datos ingresados.' : 'No se pudieron guardar tus datos de contacto.');
                    mensajePerfil.className = 'small mb-3 text-danger';
                })
                .always(() => {
                    guardandoPerfil = false;
                    guardarPerfil.disabled = false;
                });
        });
    }

    const cerrarPanelNotificaciones = () => {
        if (notificationPanel) {
            notificationPanel.classList.remove('is-open');
        }
        if (notificationToggle) {
            notificationToggle.classList.remove('is-active');
            notificationToggle.setAttribute('aria-expanded', 'false');
        }
    };

    const conteoAlertasOperativas = respuesta => Object.values(respuesta?.conteos || {}).reduce((total, cantidad) => total + (Number(cantidad) || 0), 0);

    const crearRutaAlertaGlobal = (categoria, id) => {
        if (!notificationRoot) return '#';
        const url = new URL(notificationRoot.dataset.movimientosIndexUrl, window.location.origin);
        url.searchParams.set('alerta', categoria);
        url.searchParams.set('id', String(id));
        return url.toString();
    };

    const textoBienesAlertaGlobal = bienes => {
        const filas = Array.isArray(bienes) ? bienes : [];
        if (!filas.length) return 'Bien asociado no disponible';
        const primero = filas[0];
        const identificador = primero.cbi ? `CBI ${primero.cbi}` : `Bien #${primero.idBien ?? '—'}`;
        const descripcion = primero.descripcion || 'Sin descripción registrada';
        return filas.length > 1 ? `${identificador} · ${descripcion} · y ${filas.length - 1} más` : `${identificador} · ${descripcion}`;
    };

    const actualizarPuntoNotificaciones = () => {
        const activas = conteoAlertasOperativas(movimientosAlertasActuales);
        if (notificationUnreadCount) {
            notificationUnreadCount.textContent = notificacionesNoLeidas > 99 ? '99+' : String(notificacionesNoLeidas);
            notificationUnreadCount.hidden = notificacionesNoLeidas <= 0;
        }
        if (notificationToggle) {
            notificationToggle.setAttribute('aria-label', notificacionesNoLeidas ? `Notificaciones, ${notificacionesNoLeidas} sin leer` : 'Notificaciones');
        }
        if (movementNotificationCount) {
            movementNotificationCount.textContent = String(activas);
            movementNotificationCount.hidden = activas === 0;
        }
    };

    const renderizarNotificacionesPersistentes = (respuesta, anexar = false) => {
        if (!persistentNotificationItems) return;
        notificacionesNoLeidas = Number(respuesta?.no_leidas) || 0;
        paginaNotificaciones = Number(respuesta?.pagina) || 1;
        paginasNotificaciones = Number(respuesta?.paginas) || 1;
        actualizarPuntoNotificaciones();
        if (!anexar) persistentNotificationItems.replaceChildren();
        const items = Array.isArray(respuesta?.notificaciones) ? respuesta.notificaciones : [];
        if (!items.length && !persistentNotificationItems.querySelector('.notification-item')) {
            const vacio = document.createElement('div');
            vacio.className = 'notification-operational__status';
            vacio.setAttribute('role', 'status');
            vacio.textContent = 'No tienes notificaciones.';
            persistentNotificationItems.append(vacio);
            return;
        }
        items.forEach(item => {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = `notification-item${item.leida ? '' : ' is-unread'}`;
            boton.dataset.notificationId = String(item.id);
            boton.dataset.targetUrl = item.url || '';
            boton.dataset.contextual = item.es_contextual ? 'true' : 'false';
            boton.setAttribute('role', 'listitem');
            boton.setAttribute('aria-label', `${item.titulo}. ${item.descripcion}${item.leida ? '. Leída.' : '. Sin leer.'}`);
            const presentacion = presentacionNotificacion(item.tipo);
            const icono = document.createElement('span');
            icono.className = `notification-item__icon ${presentacion.clase}`;
            icono.setAttribute('aria-hidden', 'true');
            const glyph = document.createElement('i');
            glyph.className = `bi ${presentacion.icono}`;
            glyph.setAttribute('aria-hidden', 'true');
            icono.append(glyph);
            const contenido = document.createElement('span');
            contenido.className = 'notification-item__content';
            const titulo = document.createElement('strong');
            titulo.textContent = item.titulo || 'Notificación';
            const descripcion = document.createElement('small');
            descripcion.textContent = item.descripcion || '';
            const fecha = document.createElement('small');
            const fechaDate = item.fecha ? new Date(item.fecha) : null;
            fecha.textContent = fechaDate && !Number.isNaN(fechaDate.getTime())
                ? fechaDate.toLocaleString()
                : '';
            contenido.append(titulo, descripcion, fecha);
            boton.append(icono, contenido);
            persistentNotificationItems.append(boton);
        });
        persistentNotificationItems.querySelector('[data-notification-more]')?.remove();
        if (paginaNotificaciones < paginasNotificaciones) {
            const mas = document.createElement('button');
            mas.type = 'button';
            mas.className = 'notification__mark-read align-self-center';
            mas.dataset.notificationMore = 'true';
            mas.textContent = 'Cargar más notificaciones';
            persistentNotificationItems.append(mas);
        }
    };

    const presentacionNotificacion = tipo => {
        const presentaciones = {
            inventario_cerrado: { icono: 'bi-clipboard-check', clase: 'notification-icon--inventory' },
            clave_solicitada: { icono: 'bi-key', clase: 'notification-icon--clave' },
        };

        return Object.prototype.hasOwnProperty.call(presentaciones, tipo)
            ? presentaciones[tipo]
            : { icono: 'bi-bell', clase: 'notification-icon--generic' };
    };

    const cargarNotificacionesPersistentes = (pagina = 1, anexar = false) => {
        if (!notificationRoot || !persistentNotificationItems) return;
        if (solicitudNotificaciones) return solicitudNotificaciones;
        persistentNotificationItems.setAttribute('aria-busy', 'true');
        if (!anexar) {
            persistentNotificationItems.replaceChildren();
            const estado = document.createElement('div');
            estado.className = 'notification-operational__status';
            estado.setAttribute('role', 'status');
            estado.textContent = 'Cargando notificaciones…';
            persistentNotificationItems.append(estado);
        }
        solicitudNotificaciones = $.get(notificationRoot.dataset.notificationsUrl, { page: pagina })
            .done(respuesta => renderizarNotificacionesPersistentes(respuesta, anexar))
            .fail(() => {
                const mensaje = 'No se pudieron cargar las notificaciones. Inténtalo de nuevo.';
                if (anexar) {
                    const estadoError = document.createElement('div');
                    estadoError.className = 'notification-operational__status';
                    estadoError.setAttribute('role', 'status');
                    estadoError.textContent = mensaje;
                    persistentNotificationItems.append(estadoError);
                } else {
                    persistentNotificationItems.textContent = mensaje;
                    notificacionesNoLeidas = 0;
                    actualizarPuntoNotificaciones();
                }
            })
            .always(() => {
                persistentNotificationItems.removeAttribute('aria-busy');
                solicitudNotificaciones = null;
            });
        return solicitudNotificaciones;
    };

    const renderizarAlertasGlobales = respuesta => {
        movimientosAlertasActuales = respuesta;
        movimientoAlertasActualizadoEn = Date.now();
        if (!movementNotificationItems) return;

        const definiciones = [
            { categoria: 'vencidos', titulo: 'Préstamo vencido', estado: 'Devolución pendiente', icono: 'bi-exclamation-triangle-fill', clase: 'notification-icon--overdue' },
            { categoria: 'porVencer', titulo: 'Préstamo por vencer', estado: 'Retorno próximo', icono: 'bi-calendar-event', clase: 'notification-icon--upcoming' },
            { categoria: 'investigacion', titulo: 'Investigación pendiente', estado: 'Requiere seguimiento', icono: 'bi-search', clase: 'notification-icon--investigation' },
            { categoria: 'revision', titulo: 'Bien en revisión o mantenimiento', estado: 'Atención operativa', icono: 'bi-tools', clase: 'notification-icon--revision' },
        ];
        const items = definiciones.flatMap(definicion => (respuesta?.[definicion.categoria] || []).map(fila => {
            const prestamo = definicion.categoria === 'vencidos' || definicion.categoria === 'porVencer';
            const bienes = prestamo ? fila.bienes : fila.bien ? [fila.bien] : [fila];
            const id = prestamo ? fila.idPrestamoBien : definicion.categoria === 'investigacion' ? fila.idIncidenciaBien : fila.idBien;
            const fecha = prestamo ? fila.fechaPrevistaRetorno : definicion.categoria === 'investigacion' ? fila.fechaRegistro : null;
            const tipo = definicion.categoria === 'investigacion' ? (fila.tipo === 'ROBO' ? 'Robo' : 'Pérdida') : '';
            const iconoInvestigacion = fila.tipo === 'ROBO' ? 'bi-shield-exclamation' : 'bi-exclamation-triangle-fill';
            return {
                ...definicion,
                icono: definicion.categoria === 'investigacion' ? iconoInvestigacion : definicion.icono,
                clase: definicion.categoria === 'investigacion'
                    ? (fila.tipo === 'ROBO' ? 'notification-icon--theft' : 'notification-icon--loss')
                    : definicion.clase,
                id,
                detalle: `${tipo ? `${tipo} · ` : ''}${textoBienesAlertaGlobal(bienes)}`,
                fecha,
                ruta: crearRutaAlertaGlobal(definicion.categoria, id),
            };
        }));
        const total = conteoAlertasOperativas(respuesta);
        movementNotificationItems.replaceChildren();

        if (!total) {
            const vacio = document.createElement('div');
            vacio.className = 'notification-operational__status';
            vacio.setAttribute('role', 'status');
            vacio.textContent = 'No hay alertas operativas pendientes.';
            movementNotificationItems.append(vacio);
        } else {
            items.slice(0, 8).forEach(item => {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'notification-item movement-notification-item';
                boton.dataset.route = item.ruta;
                boton.setAttribute('role', 'listitem');
                boton.setAttribute('aria-label', `${item.titulo}. ${item.estado}. ${item.detalle}${item.fecha ? `. Fecha: ${item.fecha}` : ''}. Abrir registro.`);

                const icono = document.createElement('span');
                icono.className = `notification-item__icon ${item.clase}`;
                const glyph = document.createElement('i');
                glyph.className = `bi ${item.icono}`;
                glyph.setAttribute('aria-hidden', 'true');
                icono.append(glyph);

                const contenido = document.createElement('span');
                contenido.className = 'notification-item__content';
                const titulo = document.createElement('strong');
                titulo.textContent = item.titulo;
                const detalle = document.createElement('small');
                detalle.textContent = item.detalle;
                const prioridad = document.createElement('small');
                prioridad.className = 'movement-notification-item__state';
                prioridad.textContent = item.fecha ? `${item.estado} · ${item.fecha}` : item.estado;
                contenido.append(titulo, detalle, prioridad);
                boton.append(icono, contenido);
                movementNotificationItems.append(boton);
            });
            if (total > Math.min(items.length, 8)) {
                const resumen = document.createElement('div');
                resumen.className = 'notification-operational__status';
                resumen.textContent = `Se muestran ${Math.min(items.length, 8)} de ${total} alertas activas. Consulte Seguimiento para ver todas.`;
                movementNotificationItems.append(resumen);
            }
        }
        actualizarPuntoNotificaciones();
    };

    const cargarAlertasGlobales = () => {
        if (!notificationRoot || !movementNotificationItems) return;
        if (document.querySelector('.movimientos-page') && !movimientosAlertasActuales) {
            movementNotificationItems.textContent = 'Cargando alertas operativas…';
            return;
        }
        if (Date.now() - movimientoAlertasActualizadoEn < 30000 && movimientosAlertasActuales) {
            renderizarAlertasGlobales(movimientosAlertasActuales);
            return;
        }
        if (solicitudAlertasGlobal) return;
        movementNotificationItems.textContent = 'Cargando alertas operativas…';
        solicitudAlertasGlobal = $.get(notificationRoot.dataset.movimientosAlertasUrl)
            .done(renderizarAlertasGlobales)
            .fail(() => {
                movementNotificationItems.textContent = 'No se pudieron cargar las alertas. Puede abrir Seguimiento para reintentar.';
            })
            .always(() => { solicitudAlertasGlobal = null; });
    };

    window.addEventListener('inventra:movimientos-alertas-cargadas', evento => {
        renderizarAlertasGlobales(evento.detail);
    });
    window.addEventListener('inventra:movimientos-alertas-error', () => {
        if (movementNotificationItems) movementNotificationItems.textContent = 'No se pudieron cargar las alertas. Puede abrir Seguimiento para reintentar.';
    });

    if (notificationToggle && notificationPanel) {
        notificationToggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = notificationPanel.classList.contains('is-open');
            notificationPanel.classList.toggle('is-open', !isOpen);
            notificationToggle.classList.toggle('is-active', !isOpen);
            notificationToggle.setAttribute('aria-expanded', String(!isOpen));
            if (!isOpen) {
                cargarNotificacionesPersistentes();
                cargarAlertasGlobales();
            }
        });

        document.addEventListener('click', (event) => {
            if (!notificationPanel.contains(event.target) && !notificationToggle.contains(event.target)) {
                cerrarPanelNotificaciones();
            }
        });
    }

    if (markNotificationsReadBtn) {
        markNotificationsReadBtn.addEventListener('click', () => {
            if (!notificationRoot) return;
            markNotificationsReadBtn.disabled = true;
            $.ajax({
                method: 'POST',
                url: notificationRoot.dataset.notificationsReadAllUrl,
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }
            }).done(() => {
                notificacionesNoLeidas = 0;
                persistentNotificationItems?.querySelectorAll('.notification-item.is-unread').forEach(item => item.classList.remove('is-unread'));
                actualizarPuntoNotificaciones();
                mostrarNotyf('success', 'Notificaciones marcadas como leídas.');
            }).fail(() => {
                mostrarNotyf('error', 'No se pudieron actualizar las notificaciones.');
            }).always(() => {
                markNotificationsReadBtn.disabled = false;
            });
        });
    }

    notificationPanel?.addEventListener('click', event => {
        if (event.target.closest('[data-notification-more]')) {
            event.preventDefault();
            cargarNotificacionesPersistentes(paginaNotificaciones + 1, true);
            return;
        }
        const item = event.target.closest('.notification-item[data-notification-id]');
        if (!item || !notificationPanel.contains(item)) return;
        event.preventDefault();
        if (item.dataset.requesting === 'true') return;
        item.dataset.requesting = 'true';
        $.ajax({
            method: 'POST',
            url: `${notificationRoot.dataset.notificationsReadBase}/${encodeURIComponent(item.dataset.notificationId)}/leer`,
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }
        }).done(respuesta => {
            if (item.classList.contains('is-unread')) {
                item.classList.remove('is-unread');
                notificacionesNoLeidas = Number.isFinite(Number(respuesta?.no_leidas))
                    ? Number(respuesta.no_leidas)
                    : Math.max(0, notificacionesNoLeidas - 1);
                actualizarPuntoNotificaciones();
            }
            const destino = respuesta?.contexto_disponible === false
                ? null
                : (respuesta?.url || item.dataset.targetUrl);
            if (destino) {
                cerrarPanelNotificaciones();
                window.location.href = destino;
            } else if (item.dataset.contextual === 'true' && respuesta?.contexto_disponible === false) {
                mostrarNotyf('warning', 'El registro ya no está disponible para tu ámbito.');
            }
        }).fail(xhr => {
            const mensaje = xhr.status === 404
                ? 'El registro ya no está disponible para tu ámbito.'
                : 'No se pudo actualizar la notificación.';
            mostrarNotyf('warning', mensaje);
        }).always(() => { delete item.dataset.requesting; });
    });

    actualizarPuntoNotificaciones();
    cargarNotificacionesPersistentes();

    const searchInput = document.getElementById('globalSearch');
    if (searchInput) {
        searchInput.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            const texto = (searchInput.value || '').trim();
            if (!texto) {
                mostrarNotyf('warning', 'Escribe algo para buscar un módulo.');
                return;
            }

            const clave = texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const coincidencia = moduleSearchMap.find(([palabra]) => clave.includes(palabra) || palabra.includes(clave));

            if (coincidencia) {
                window.location.href = coincidencia[1];
                return;
            }

            mostrarNotyf('info', 'No encontré un módulo relacionado con esa búsqueda.');
        });
    }
});
