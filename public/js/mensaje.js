// UTILERÍAS DE MENSAJES Y ALERTAS

let alertaActiva = null; // Control para Notify

function Mensaje(titulo, mensaje, icono) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: icono
    });
}
function Mvalidar(titulo, mensaje, icono) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: icono,
        confirmButtonColor: '#2563eb',
        customClass: { popup: 'mi-alerta-borde' },
        showClass: { popup: 'animate__animated animate__backInDown animate__faster' },
        hideClass: { popup: 'animate__animated animate__backOutDown animate__faster' }
    });
}

function notifi(titulo, mensaje, estado) {
    if (alertaActiva !== null) {
        alertaActiva.close();
        if (alertaActiva.wrapper) alertaActiva.wrapper.remove();
    }
    alertaActiva = new Notify({
        title: titulo,
        text: mensaje,
        status: estado, // 'success', 'error', 'warning', 'info'
        effect: 'fade',
        speed: 300,
        showIcon: true,
        showCloseButton: true,
        autoclose: true,
        autotimeout: 2500, 
        position: 'right bottom',
        type: 'outlined', // 'filled', 'outlined'
    });
}

function Mconfirmar(titulo, mensaje, callback) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2563eb',
        cancelButtonColor: '#6b7280',
        confirmButtonText: '<i class="fa-solid fa-check me-1"></i> Sí, continuar',
        cancelButtonText: '<i class="fa-solid fa-xmark me-1"></i> Cancelar',
        customClass: { popup: 'mi-alerta-borde' }
    }).then((result) => {
        if (result.isConfirmed && callback) callback();
    });
}

function Mcargando(mensaje = 'Procesando, por favor espere...') {
    Swal.fire({
        title: mensaje,
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
}

function McerrarCargando() {
    Swal.close();
}

// ============ UTILERÍAS DE FORMATO ============

function formatMoney(valor) {
    const simbolo = (window.AppConfig && window.AppConfig.moneda) ? window.AppConfig.moneda : 'S/';
    const numero = parseFloat(valor || 0);
    return `${simbolo} ${numero.toFixed(2)}`;
}

function badgeEstado(esPositivo, textoPositivo = 'Activo', textoNegativo = 'Inactivo') {
    const clase = esPositivo ? 'badge-suave-verde' : 'badge-suave-rojo';
    const texto = esPositivo ? textoPositivo : textoNegativo;
    return `<span class="badge ${clase}">${texto}</span>`;
}

function obtenerSimboloMoneda() {
    return (window.AppConfig && window.AppConfig.moneda) ? window.AppConfig.moneda : 'S/';
}

function filaMensajeTabla(colspan, mensaje, icono = 'fa-circle-info', clase = 'text-danger') {
    return `<tr><td colspan="${colspan}" class="text-center ${clase} py-4">
                <i class="fa-solid ${icono} fa-2x mb-2"></i><br>${mensaje}
            </td></tr>`;
}