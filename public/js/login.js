$(document).ready(function () {

    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });
    // Cacheamos elementos del DOM que usamos repetidamente para mejorar el rendimiento
    const $txtUsuario = $('#txtUsuario');
    const $txtPassword = $('#txtPassword');
    const $btnLogin = $('#btnLogin');

    // =========================================================================
    // 1. ANIMACIÓN DE ENTRADA Y FOCO AUTOMÁTICO
    // =========================================================================

    // Escuchamos el fin de la animación en la tarjeta
    $('.card-login').one('animationend', function (e) {
        const animName = e.originalEvent.animationName;
        if (animName === "entradaTarjetaEscritorio" || animName === "entradaTarjetaMovil") {
            $txtUsuario.focus();
        }
    });

    // Disparamos la animación visual
    setTimeout(() => $('body').addClass('loaded'), 100);

    // Fallback de seguridad: si la animación falla, forzamos el foco tras 2.5s
    setTimeout(() => { if (!$txtUsuario.is(':focus')) $txtUsuario.focus(); }, 2500);


    // =========================================================================
    // 2. VER/OCULTAR CONTRASEÑA
    // =========================================================================
    $('#btnVerPassword').on('click', function () {
        const isPassword = $txtPassword.attr('type') === 'password';

        // Operadores ternarios y toggleClass reducen el if/else a 3 líneas
        $txtPassword.attr('type', isPassword ? 'text' : 'password');
        $('#iconoPassword').toggleClass('fa-eye fa-eye-slash');
        $(this).css('opacity', isPassword ? '1' : '0.5');
    });


    // =========================================================================
    // 3. OLVIDO DE CONTRASEÑA
    // =========================================================================
    $('#lnkOlvidoPass').on('click', e => {
        e.preventDefault();
        pedirNuevaClave();
    });

    // Avisa al responsable de la cuenta; la contraseña la restablece él.
    async function pedirNuevaClave() {
        const resultado = await Swal.fire({
            icon: 'question',
            title: '¿Olvidaste tu contraseña?',
            text: 'Escribe tu usuario. Avisaremos a tu coordinador o administrador para que te entregue una contraseña temporal.',
            input: 'text',
            inputLabel: 'Usuario',
            inputValue: $txtUsuario.val().trim(),
            inputAttributes: { maxlength: 20, autocomplete: 'username', autocapitalize: 'off' },
            showCancelButton: true,
            confirmButtonText: 'Enviar aviso',
            cancelButtonText: 'Cancelar',
            showLoaderOnConfirm: true,
            inputValidator: valor => String(valor || '').trim() ? undefined : 'Escriba su usuario.',
            preConfirm: async valor => {
                try {
                    return await $.ajax({ type: 'POST', url: window.urlOlvido, dataType: 'json', data: { nickname: valor.trim() } });
                } catch (xhr) {
                    Swal.showValidationMessage(xhr.status === 429
                        ? 'Demasiados intentos. Espere un minuto.'
                        : 'No se pudo enviar el aviso. Inténtelo nuevamente.');
                    return false;
                }
            }
        });
        if (resultado.isConfirmed && resultado.value) {
            Swal.fire({ icon: 'success', title: 'Aviso enviado', text: resultado.value.men });
        }
    }

    $('#frmLogin').on('submit', function (e) {
        e.preventDefault();

        const usuario = $txtUsuario.val().trim();
        const password = $txtPassword.val().trim();

        // Validación de campos vacíos
        if (!usuario || !password) {
            Swal.fire({
                position: 'top-end',
                icon: 'warning',
                title: 'Campos obligatorios',
                showConfirmButton: false,
                timer: 1500,
                returnFocus: false,
                didClose: () => !usuario ? $txtUsuario.focus() : $txtPassword.focus()
            });
            return;
        }

        $.ajax({
            type: 'POST',
            url: window.urlAcceder,
            dataType: 'json',
            data: { nickname: usuario, password: password },
            beforeSend: () => {
                $btnLogin.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Verificando...');
            },
            beforeSend: () => {
                $btnLogin.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Verificando...');
            },
            success: res => {
                if (res.success === 'exito') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Bienvenido',
                        text: '¡Inicio de sesión correcto!',
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => window.location.href = window.urlHome);
                } else {
                    $btnLogin.prop('disabled', false).html('<i class="fa-solid fa-arrow-right-to-bracket"></i> Ingresar');
                    Swal.fire({
                        position: 'top-end',
                        icon: 'error',
                        title: res.success,
                        showConfirmButton: false,
                        timer: 2000,
                        returnFocus: false,
                        didClose: () => {
                            $txtUsuario.val('').focus();
                            $txtPassword.val('');
                        }
                    });
                }
            },
            error: () => {
                $btnLogin.prop('disabled', false).html('<i class="fa-solid fa-arrow-right-to-bracket"></i> Ingresar');
                Swal.fire('Error', 'No se pudo conectar con el servidor', 'error');
            }
        });
    });

});