window.notyf = new Notyf({
    duration: 2500,
    position: {
        x: 'right',
        y: 'top'
    },
    types: [
        { type: 'success', className: 'notyf-success', background: '#1f9d61', icon: false },
        { type: 'error', className: 'notyf-error', background: '#d94a45', icon: false },
        { type: 'warning', className: 'notyf-warning', background: '#d39b1d', icon: false },
        { type: 'info', className: 'notyf-info', background: '#3d6ae8', icon: false }
    ]
});

function mostrarNotyf(tipo, mensaje) {
    const tipoNormalizado = String(tipo || 'info').toLowerCase();
    const map = {
        exito: 'success',
        success: 'success',
        ok: 'success',
        error: 'error',
        danger: 'error',
        warning: 'warning',
        info: 'info'
    };

    const valor = map[tipoNormalizado] || 'info';
    window.notyf.open({ type: valor, message: mensaje });
}

function Mensaje(titulo, mensaje, icono) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: icono,
        confirmButtonColor: '#2563eb'
    });
}

function Mvalidar(titulo, mensaje, icono) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: icono,
        confirmButtonColor: '#2563eb'
    });
}

function notifi(titulo, mensaje, estado) {
    const tipo = (estado || 'info').toLowerCase();
    mostrarNotyf(tipo, mensaje || titulo);
}

function Mconfirmar(titulo, mensaje, callback) {
    Swal.fire({
        title: titulo,
        text: mensaje,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2563eb',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Sí, continuar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed && typeof callback === 'function') {
            callback();
        }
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

function badgeEstado(esPositivo, textoPositivo = 'Activo', textoNegativo = 'Inactivo') {
    const clase = esPositivo ? 'status-pill status-pill--success' : 'status-pill status-pill--danger';
    const texto = esPositivo ? textoPositivo : textoNegativo;
    return `<span class="${clase}">${texto}</span>`;
}

function filaMensajeTabla(colspan, mensaje, icono = 'bi bi-info-circle', clase = 'text-danger') {
    return `<tr><td colspan="${colspan}" class="text-center ${clase} py-4">
                <i class="${icono} fs-3 d-block mb-2"></i>${mensaje}
            </td></tr>`;
}
