<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Inventra')</title>

    <link href="{{ asset('vendor/fonts/fonts.css') }}" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/notyf/notyf.min.css') }}">

    <script>
        (function() {
            const storedTheme = localStorage.getItem('inventra-theme');
            const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            const isDark = storedTheme === 'dark' || (!storedTheme && prefersDark);

            document.documentElement.classList.toggle('dark', isDark);
            document.documentElement.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');

            const storedCollapse = localStorage.getItem('inventra-sidebar-collapsed');
            document.documentElement.setAttribute('data-sidebar-collapsed', storedCollapse === 'true' ? 'true' : 'false');
        })();
    </script>

    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('css/componentes.css') }}">
    <link rel="stylesheet" href="{{ asset('css/estilo.css') }}">

    @stack('styles')
</head>
