@extends('plantillas.auth')

@section('content')
    <div class="login-escenario">
        <div class="login-panel-claro"></div>
        <div class="login-panel-oscuro">
            <div class="login-panel-oscuro__imagen-wrap">
                <img src="{{ asset('img/login-fondo-panel.jpg') }}" alt="" class="login-panel-oscuro__imagen">
            </div>

            <div class="login-marca-flotante">
                <i class="bi bi-clipboard-check"></i> Sistema de Inventario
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
                    <i class="bi bi-clipboard-data login-marca__icono"></i>
                    <div>
                        <strong>Inventra</strong>
                        <span class="login-marca__subtitulo">Sistema de Inventario</span>
                    </div>
                </div>

                <div class="login-card__encabezado">
                    <h1>Bienvenido a tu panel de acceso</h1>
                    <p>Ingresa tus credenciales para acceder al sistema.</p>
                </div>

                <form id="frmLogin" novalidate>
                    <div class="mb-3">
                        <label class="form-label" for="txtUsuario">Usuario</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                            <input type="text" id="txtUsuario" class="form-control" placeholder="usuario123">
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="txtPassword">Contraseña</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" id="txtPassword" class="form-control" placeholder="********">
                            <button class="btn btn-ver-clave" type="button" id="btnVerPassword">
                                <i class="bi bi-eye" id="iconoPassword"></i>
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
                            <i class="bi bi-box-arrow-in-right"></i> Ingresar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.urlAcceder = "{{ route('login.usuario') }}";
        window.urlHome = "{{ route('home.index') }}";
        window.urlOlvido = "{{ route('password.olvido') }}";
    </script>
    <script src="{{ asset('js/login.js') }}"></script>
@endpush
