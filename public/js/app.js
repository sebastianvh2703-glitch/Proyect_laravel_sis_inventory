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
    const notificationItems = document.querySelectorAll('.notification-item');
    const isDesktop = () => window.innerWidth >= 992;
    const SIDEBAR_COLLAPSE_KEY = 'inventra-sidebar-collapsed';
    let sidebarToggleLock = false;
    let wasDesktop = isDesktop();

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
        if (sidebarOverlay) {
            sidebarOverlay.classList.remove('is-visible');
        }
    };

    const abrirSidebarMovil = () => {
        if (!sidebar) return;
        sidebar.classList.add('mobile-show');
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

    const cerrarPanelNotificaciones = () => {
        if (notificationPanel) {
            notificationPanel.classList.remove('is-open');
        }
        if (notificationToggle) {
            notificationToggle.classList.remove('is-active');
        }
    };

    if (notificationToggle && notificationPanel) {
        notificationToggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = notificationPanel.classList.contains('is-open');
            notificationPanel.classList.toggle('is-open', !isOpen);
            notificationToggle.classList.toggle('is-active', !isOpen);
        });

        document.addEventListener('click', (event) => {
            if (!notificationPanel.contains(event.target) && !notificationToggle.contains(event.target)) {
                cerrarPanelNotificaciones();
            }
        });
    }

    if (markNotificationsReadBtn) {
        markNotificationsReadBtn.addEventListener('click', () => {
            document.querySelectorAll('.notification-item.is-unread').forEach((item) => {
                item.classList.remove('is-unread');
            });
            const dot = document.querySelector('.notif-dot');
            if (dot) {
                dot.style.display = 'none';
            }
            mostrarNotyf('success', 'Notificaciones marcadas como leídas.');
        });
    }

    notificationItems.forEach((item) => {
        item.addEventListener('click', () => {
            const route = item.dataset.route;
            if (route) {
                cerrarPanelNotificaciones();
                window.location.href = route;
            }
        });
    });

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
