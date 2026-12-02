$(function () {
    const etiquetas = {
        entregar: 'Entregar', trasladar: 'Trasladar', asignar_responsable: 'Asignar responsable',
        prestar: 'Prestar', extender_prestamo: 'Extender préstamo', devolver: 'Devolver',
        reactivar: 'Reactivar', registrar_incidencia: 'Registrar incidencias', corregir: 'Corregir o revertir movimientos'
    };
    const $usuario = $('#usuarioAlcanceBienes');
    const $deps = $('#listaDependenciasBienes');
    const $acciones = $('#listaAccionesBienes');
    const $guardar = $('#guardarAlcanceBienes');

    (window.accionesBienesDisponibles || []).forEach(accion => {
        $acciones.append(`<label class="form-check"><input class="form-check-input accion-bien" type="checkbox" value="${accion}"><span class="form-check-label">${etiquetas[accion] || accion}</span></label>`);
    });

    $.get(window.alcanceBienesUrls.usuarios).done(r => (r.listar || []).forEach(u => {
        const etiqueta = [u.nickname, u.rol, u.personal].filter(Boolean).join(' · ');
        $usuario.append($('<option>', { value: u.idUsuario, text: etiqueta }));
    })).fail(() => mostrarNotyf('error', 'No se pudo cargar la lista de usuarios.'));

    $.get(window.alcanceBienesUrls.dependencias).done(r => {
        $deps.empty();
        (r.listar || []).forEach(d => {
            const id = `dependencia_${d.idDependencia}`;
            const $label = $('<label>', { class: 'form-check', for: id });
            $label.append($('<input>', { class: 'form-check-input dependencia-bien', type: 'checkbox', id, value: d.idDependencia }));
            $label.append($('<span>', { class: 'form-check-label', text: d.nombre }));
            $deps.append($label);
        });
        if (!(r.listar || []).length) $deps.text('No hay dependencias activas.');
    }).fail(() => $deps.text('No se pudieron cargar las dependencias.'));

    $usuario.on('change', function () {
        const id = $(this).val();
        $guardar.prop('disabled', !id);
        if (!id) return;
        $.get(window.alcanceBienesUrls.obtener, { idUsuario: id }).done(r => {
            $('.dependencia-bien').prop('checked', false).each(function () {
                $(this).prop('checked', (r.dependencias || []).map(String).includes(String(this.value)));
            });
            $('.accion-bien').prop('checked', false).each(function () {
                $(this).prop('checked', (r.acciones || []).includes(this.value));
            });
            $('#resumenProgramasBienes').text((r.programas || []).length
                ? `Programas actualmente autorizados: ${(r.programas || []).join(', ')}.`
                : 'No tiene programas asignados. El acceso a dependencias requiere autorización explícita.');
        }).fail(() => mostrarNotyf('error', 'No se pudieron cargar las autorizaciones.'));
    });

    $guardar.on('click', function () {
        const idUsuario = $usuario.val();
        if (!idUsuario) return;
        const $boton = $(this).prop('disabled', true);
        $.post(window.alcanceBienesUrls.guardar, {
            idUsuario,
            dependencias: $('.dependencia-bien:checked').map((_i, el) => el.value).get(),
            acciones: $('.accion-bien:checked').map((_i, el) => el.value).get()
        }).done(r => mostrarNotyf('success', r.men || 'Autorizaciones guardadas.'))
            .fail(xhr => mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudieron guardar las autorizaciones.'))
            .always(() => $boton.prop('disabled', !$usuario.val()));
    });
});
