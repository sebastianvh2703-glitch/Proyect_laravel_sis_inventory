$(document).ready(function () {
    const modalInstitucion = new bootstrap.Modal(document.getElementById('agregarInstitucion'));
    const table = $('#dtInstitucion').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[4, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idInstitucion' },
            { data: 'ruc', render: function (data) { return data || 'Sin RUC'; } },
            { data: 'nombre' },
            { data: 'director', render: function (data) { return data || 'Sin director'; } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idInstitucion', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function listarInstituciones() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idInstitucion').val('');
        $('#rucInstitucion').val('');
        $('#nombreInstitucion').val('');
        $('#fundadoEnInstitucion').val('');
        $('#directorInstitucion').val('');
        $('#telefonoInstitucion').val('');
        $('#emailInstitucion').val('');
        $('#direccionInstitucion').val('');
        $('#sitioWebInstitucion').val('');
        $('#misionInstitucion').val('');
        $('#visionInstitucion').val('');
        $('#btnGuardarInstitucion').text('Guardar');
    }

    $('#frmInstitucion').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idInstitucion').val();
        const ruc = $('#rucInstitucion').val().trim();
        const nombre = $('#nombreInstitucion').val().trim();
        const fundadoEn = $('#fundadoEnInstitucion').val();
        const director = $('#directorInstitucion').val().trim();
        const telefono = $('#telefonoInstitucion').val().trim();
        const email = $('#emailInstitucion').val().trim();
        const direccion = $('#direccionInstitucion').val().trim();
        const sitioWeb = $('#sitioWebInstitucion').val().trim();
        const mision = $('#misionInstitucion').val().trim();
        const vision = $('#visionInstitucion').val().trim();

        if (!ruc) {
            mostrarNotyf('warning', 'El RUC es obligatorio.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la institución es obligatorio.');
            return;
        }

        const payload = {
            ruc,
            nombre,
            fundadoEn: fundadoEn || null,
            director: director || null,
            telefono: telefono || null,
            email: email || null,
            direccion: direccion || null,
            sitioWeb: sitioWeb || null,
            mision: mision || null,
            vision: vision || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalInstitucion);
                limpiarFormulario();
                listarInstituciones();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la institución.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtInstitucion tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_institucion: id }, function (response) {
            const institucion = response.institucion;
            $('#idInstitucion').val(institucion.idInstitucion);
            $('#rucInstitucion').val(institucion.ruc || '');
            $('#nombreInstitucion').val(institucion.nombre || '');
            $('#fundadoEnInstitucion').val(institucion.fundadoEn || '');
            $('#directorInstitucion').val(institucion.director || '');
            $('#telefonoInstitucion').val(institucion.telefono || '');
            $('#emailInstitucion').val(institucion.email || '');
            $('#direccionInstitucion').val(institucion.direccion || '');
            $('#sitioWebInstitucion').val(institucion.sitioWeb || '');
            $('#misionInstitucion').val(institucion.mision || '');
            $('#visionInstitucion').val(institucion.vision || '');
            $('#btnGuardarInstitucion').text('Actualizar');
            modalInstitucion.show();
        });
    });

    $('#dtInstitucion tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar institución', '¿Deseas desactivar esta institución?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_institucion: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Institución desactivada.');
                    listarInstituciones();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarInstitucion').on('hidden.bs.modal', limpiarFormulario);
    listarInstituciones();
});
