<!DOCTYPE html>
<html lang="es">
    @include('partials.head')
    <body class="auth-body">
        <div class="auth-shell">
            @yield('content')
        </div>

        @include('partials.scripts')
        @stack('scripts')
    </body>
</html>
