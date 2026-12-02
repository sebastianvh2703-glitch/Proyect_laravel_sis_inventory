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
        <div class="topbar__notifications" data-movimientos-alertas-url="{{ route('movimientos.alertas') }}" data-movimientos-index-url="{{ route('movimientos.index') }}" data-notifications-url="{{ route('notificaciones.lista') }}" data-notifications-read-base="{{ url('notificaciones') }}" data-notifications-read-all-url="{{ route('notificaciones.leer-todas') }}">
            <button class="icon-button" id="notificationToggle" type="button" aria-label="Notificaciones" aria-expanded="false" aria-controls="notificationPanel">
                <i class="bi bi-bell"></i>
                <span class="notif-dot" id="notificationUnreadCount" hidden></span>
            </button>

            <div class="topbar__notifications-panel" id="notificationPanel" aria-live="polite">
                <div class="topbar__notifications-header">
                    <strong>Notificaciones</strong>
                    <button type="button" class="notification__mark-read" id="markNotificationsRead">Marcar todas como leídas</button>
                </div>

                <div class="topbar__notification-list" id="persistentNotificationItems" role="list" aria-live="polite">
                    <div class="notification-operational__status" role="status">Abre Notificaciones para consultar tus avisos.</div>
                </div>

                <section class="notification-operational" aria-labelledby="movementNotificationsTitle">
                    <div class="notification-operational__heading">
                        <strong id="movementNotificationsTitle">Alertas operativas</strong>
                        <span id="movementNotificationCount" class="movement-alert-count" hidden>0</span>
                    </div>
                    <div id="movementNotificationItems" class="topbar__notification-list" role="list" aria-live="polite">
                        <div class="notification-operational__status" role="status">Abre Notificaciones para consultar alertas activas.</div>
                    </div>
                    <a class="notification-operational__link" href="{{ route('movimientos.index', ['seccion' => 'seguimiento']) }}">Ver todas las alertas en Seguimiento</a>
                </section>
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
