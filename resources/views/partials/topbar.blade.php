<header class="topbar">
    <div class="topbar__left">
        <button class="topbar__toggle" id="sidebarToggle" type="button" aria-label="Alternar menú">
            <i class="bi bi-list"></i>
        </button>
        <div>
            <span class="topbar__eyebrow">Módulo</span>
            <h1>@yield('titulo_modulo', 'Dashboard')</h1>
        </div>
    </div>

    <div class="topbar__search">
        <i class="bi bi-search"></i>
        <input id="globalSearch" type="search" placeholder="Buscar módulos o bienes">
    </div>

    <div class="topbar__actions">
        <div class="topbar__notifications">
            <button class="icon-button" id="notificationToggle" type="button" aria-label="Notificaciones">
                <i class="bi bi-bell"></i>
                <span class="notif-dot"></span>
            </button>

            <div class="topbar__notifications-panel" id="notificationPanel" aria-live="polite">
                <div class="topbar__notifications-header">
                    <strong>Notificaciones</strong>
                    <button type="button" class="notification__mark-read" id="markNotificationsRead">Marcar leídas</button>
                </div>

                <div class="topbar__notification-list">
                    <button class="notification-item is-unread" type="button" data-route="/modulo/bienes">
                        <span class="notification-item__icon bg-primary"><i class="bi bi-box-seam"></i></span>
                        <span class="notification-item__content">
                            <strong>Inventario actualizado</strong>
                            <small>3 bienes requieren revisión.</small>
                        </span>
                    </button>

                    <button class="notification-item is-unread" type="button" data-route="/modulo/inventarios">
                        <span class="notification-item__icon bg-success"><i class="bi bi-clipboard-check"></i></span>
                        <span class="notification-item__content">
                            <strong>Entrega programada</strong>
                            <small>Inventario 2026-07 listo para entrega.</small>
                        </span>
                    </button>

                    <button class="notification-item" type="button" data-route="/modulo/usuarios">
                        <span class="notification-item__icon bg-warning"><i class="bi bi-person-check"></i></span>
                        <span class="notification-item__content">
                            <strong>Perfil activo</strong>
                            <small>Tu sesión se inició correctamente.</small>
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <button class="profile-button" type="button" data-bs-toggle="modal" data-bs-target="#perfilModal">
            <div class="profile-button__avatar">
                {{ strtoupper(substr(session('usuario', 'U'), 0, 1)) }}
            </div>
            <div class="profile-button__meta">
                <strong>{{ session('usuario', 'Usuario') }}</strong>
                <small>{{ session('nomRol', 'Invitado') }}</small>
            </div>
        </button>
    </div>
</header>
