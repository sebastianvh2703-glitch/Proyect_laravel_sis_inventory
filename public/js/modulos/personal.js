$(document).ready(function () {
    function escaparHtml(valor) {
        return $('<div>').text(valor ?? '').html();
    }

    const puedeEditar = !!window.puedeEditar;
    const modalPersonal = new bootstrap.Modal(document.getElementById('agregarPersonal'));
    const btnNuevoPersonal = document.querySelector('[data-bs-target="#agregarPersonal"]');

    if (btnNuevoPersonal) {
        btnNuevoPersonal.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarPersonal');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtPersonal').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[4, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idPersonal' },
            { data: 'apellido', render: function (data, type, row) {
                const nombreCompleto = `${row.apellido || ''} ${row.nombre || ''}`.trim();
                return escaparHtml(nombreCompleto || 'Sin nombre');
            } },
            { data: 'dni', render: function (data) { return escaparHtml(data || 'Sin DNI'); } },
            { data: 'email', render: function (data) { return escaparHtml(data || 'Sin correo'); } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idPersonal', orderable: false, render: function (id, type, row) {
                const botonDetalle = '<button type="button" class="btn btn-sm btn-outline-info btnDetalle" data-id="' + id + '" title="Ver detalles"><i class="bi bi-list-ul"></i></button>';
                if (!puedeEditar) {
                    return '<div class="d-flex justify-content-center gap-2">' + botonDetalle + '<span class="text-muted small">Solo lectura</span></div>';
                }

                const puedeEditarRegistro = row.puede_editar !== false;
                const botonEditar = row.st_registro && puedeEditarRegistro
                    ? '<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="' + id + '" title="Editar"><i class="bi bi-pencil"></i></button>'
                    : '';
                const botonEstado = !puedeEditarRegistro
                    ? '<span class="text-muted small">Solo consulta</span>'
                    : row.st_registro && row.puede_desactivar === false
                        ? ''
                        : row.st_registro
                    ? '<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="' + id + '" title="Desactivar"><i class="bi bi-trash"></i></button>'
                    : '<button type="button" class="btn btn-sm btn-outline-success btnEliminar" data-id="' + id + '" title="Activar"><i class="bi bi-check-lg"></i></button>';

                return '<div class="d-flex justify-content-center gap-2">' + botonDetalle + botonEditar + botonEstado + '</div>';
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
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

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
                cerrarModalConFoco(modalPersonal);
                limpiarFormulario();
                listarPersonales();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el personal.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtPersonal tbody').on('click', '.btnDetalle', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_personal: id }, function (response) {
            const personal = response.personal || {};
            $('#detallePersonalNombre').text([personal.apellido, personal.nombre].filter(Boolean).join(' ') || 'Sin nombre');
            $('#detallePersonalDni').text(personal.dni || 'Sin DNI');
            $('#detallePersonalEmail').text(personal.email || 'Sin correo');
            $('#detallePersonalTelefono').text(personal.telefono || 'Sin teléfono');
            $('#detallePersonalDireccion').text(personal.direccion || 'Sin dirección');
            $('#detallePersonalEstado').text(personal.st_registro ? 'Activo' : 'Inactivo');
            new bootstrap.Modal(document.getElementById('detallePersonal')).show();
        }).fail(function () {
            mostrarNotyf('error', 'No se pudieron cargar los detalles del personal.');
        });
    });

    $('#dtPersonal tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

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
        }).fail(function (xhr) {
            const mensaje = xhr.responseJSON?.message || 'No se pudieron cargar los datos para editar este personal.';
            mostrarNotyf('error', mensaje);
        });
    });

    $('#dtPersonal tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        Mconfirmar('Cambiar estado del personal', '¿Deseas cambiar el estado de este registro? Si lo desactivas, también se desactivará su usuario vinculado.', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_personal: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Estado del personal actualizado.');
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
