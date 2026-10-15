window.esc = function (valor) {
    const texto = (valor === null || valor === undefined) ? '' : String(valor);
    const template = document.createElement('template');
    template.innerHTML = texto;
    return template.textContent || template.innerText || '';
};

window.formatDate = function (valor) {
    if (!valor) return '-';

    const fecha = new Date(valor);
    if (Number.isNaN(fecha.getTime())) {
        return valor;
    }

    return fecha.toLocaleDateString('es-PE', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
    });
};
