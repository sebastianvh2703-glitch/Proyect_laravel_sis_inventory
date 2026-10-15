$(document).ready(function () {
    const modalPersonal = new bootstrap.Modal(document.getElementById('agregarPersonal'));
    const table = $('#dtPersonal').DataTable({
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
        },
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        columns: [
            { data: 'idPersonal' },
            { data: 'apellido', render: function (data, type, row) {
                const nombreCompleto = `${row.apellido || ''} ${row.nombre || ''}`.trim();
                return nombreCompleto || '—';
            } },
            { data: 'dni' },
            { data: 'email', render: function (data) { return data || '—'; } },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idPersonal', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function listarPersonales() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idPersonal').val('');
        $('#apellidoPersonal').val('');
        $('#nombrePersonal').val('');
        $('#dniPersonal').val('');
        $('#telefonoPersonal').val('');
        $('#emailPersonal').val('');
        $('#direccionPersonal').val('');
        $('#btnGuardarPersonal').text('Guardar');
    }

    $('#frmPersonal').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idPersonal').val();
        const apellido = $('#apellidoPersonal').val().trim();
        const nombre = $('#nombrePersonal').val().trim();
        const dni = $('#dniPersonal').val().trim();
        const telefono = $('#telefonoPersonal').val().trim();
        const email = $('#emailPersonal').val().trim();
        const direccion = $('#direccionPersonal').val().trim();

        if (!apellido) {
            mostrarNotyf('warning', 'El apellido es obligatorio.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre es obligatorio.');
            return;
        }

        if (!dni) {
            mostrarNotyf('warning', 'El DNI es obligatorio.');
            return;
        }

        const payload = {
            apellido,
            nombre,
            dni,
            telefono: telefono || null,
            email: email || null,
            direccion: direccion || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                modalPersonal.hide();
                limpiarFormulario();
                listarPersonales();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el personal.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtPersonal tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_personal: id }, function (response) {
            const personal = response.personal;
            $('#idPersonal').val(personal.idPersonal);
            $('#apellidoPersonal').val(personal.apellido || '');
            $('#nombrePersonal').val(personal.nombre || '');
            $('#dniPersonal').val(personal.dni || '');
            $('#telefonoPersonal').val(personal.telefono || '');
            $('#emailPersonal').val(personal.email || '');
            $('#direccionPersonal').val(personal.direccion || '');
            $('#btnGuardarPersonal').text('Actualizar');
            modalPersonal.show();
        });
    });

    $('#dtPersonal tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar personal', '¿Deseas desactivar este registro de personal?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_personal: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Personal desactivado.');
                    listarPersonales();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarPersonal').on('hidden.bs.modal', limpiarFormulario);
    listarPersonales();
});
