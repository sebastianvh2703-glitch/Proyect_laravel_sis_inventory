<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Document</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('/css/estilo.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/simple-notify/dist/simple-notify.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body>
    <div class="login-escenario">

    <!-- Paneles diagonales: solo se ven en escritorio (>=1200px), ver estilo.css -->
    <div class="login-panel-claro"></div>

    <div class="login-panel-oscuro">
        <div class="login-panel-oscuro__imagen-wrap">
            <img src="{{ asset('/img/login-fondo-panel.jpg') }}"
                alt=""
                class="login-panel-oscuro__imagen">
        </div>

        <div class="login-marca-flotante">
            <i class="fa-solid fa-cash-register"></i> Sistema de Inventario
        </div>
        <div class="login-panel-oscuro__contenido">
            <div class="login-frase">
                <h2>Gestiona tu inventario<br>con claridad total.</h2>
                <p>Control de inventario, personal y bienes en un solo lugar.</p>
            </div>
        </div>
    </div>

    <div class="card-login">
        <div class="card-login__scroll">

            <div class="login-marca">
                <i class="fa-solid fa-clipboard-list login-marca__icono"></i>
                <div>
                    <strong>Sistema de Inventario</strong>
                    <span class="login-marca__subtitulo">Gestión de Inventario</span>
                </div>
            </div>

            <div class="login-card__encabezado">
                <h1>Bienvenido a tu panel de Acceso</h1>
                <p>Ingresa tus credenciales para acceder al sistema.</p>
            </div>

            <form id="frmLogin">
                <div class="mb-3">
                    <label class="form-label" for="txtUsuario">Usuario</label>
                    <div class="input-group input-group-lg">
                        <span class="input-group-text"><i class="fa-solid fa-user"></i></span>
                        <input type="text" id="txtUsuario" class="form-control" placeholder="usuario123">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label" for="txtPassword">Contraseña</label>
                    <div class="input-group input-group-lg">
                        <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" id="txtPassword" class="form-control" placeholder="********">
                        <button class="btn btn-ver-clave" type="button" id="btnVerPassword">
                            <i class="fa-solid fa-eye" id="iconoPassword"></i>
                        </button>
                    </div>
                </div>

                <div class="login-opciones">
                    <label class="switch-recordar">
                        <input type="checkbox" id="chkRecordar">
                        <span class="switch-recordar__pista"></span>
                        Recordarme
                    </label>
                    <a href="#" class="link-olvido" id="lnkOlvidoPass">¿Olvidaste tu contraseña?</a>
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn-ingresar" id="btnLogin">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> Ingresar
                    </button>
                </div>
            </form>

        </div>
        <!-- /.card-login__scroll -->
    </div>

</div>

</body>
<script src="{{ asset('/bootstrap/js/bootstrap.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="{{ asset('/js/jquery-4.0.0.min.js') }}"></script>
<script src="{{ asset('/js/datatable.js') }}"></script>
<script src="{{ asset('/js/mensaje.js') }}"></script>
<script src="{{ asset('/js/validar.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/simple-notify/dist/simple-notify.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

<!-- Extensión Buttons de DataTables: exportar a Copiar / Excel / CSV / PDF -->
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

<!-- Chart.js: usado por el módulo de Dashboard para sus gráficos -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="{{ asset('/js/login.js') }}"></script>
<script>
window.urlAcceder = "{{route('login.usuario')}}";
window.urlHome = "{{ route('home.index') }}";
</script>
</html>