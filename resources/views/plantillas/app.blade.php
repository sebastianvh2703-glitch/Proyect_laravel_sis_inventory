<!DOCTYPE html>
<html lang="es" class="{{ session('theme') === 'dark' ? 'dark' : '' }}">
    @include('partials.head')
    <body class="app-layout">
        <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

        <div class="app-shell">
            @include('partials.sidebar')

            <div class="app-main">
                @include('partials.topbar')
                @include('partials.breadcrumb')

                <main class="app-content">
                    @hasSection('contenido')
                        @yield('contenido')
                    @else
                        @yield('content')
                    @endif
                </main>
            </div>
        </div>

        <script>
            window.routeLogout = "{{ route('salir.index') }}";
        </script>

        @yield('modales')
        @yield('enlaces')
        @include('partials.modal-perfil')
        @include('partials.scripts')
        @stack('scripts')
    </body>
</html>
