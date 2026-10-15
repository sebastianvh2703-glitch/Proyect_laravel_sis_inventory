$(document).ready(function () {
    const modalUsuario = new bootstrap.Modal(document.getElementById('agregarUsuario'));
    const table = $('#dtUsuario').DataTable({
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
            { data: 'idUsuario' },
            { data: 'nickname' },
            { data: 'personal', render: function (data) {
                if (!data) return '—';
                return `${data.apellido || ''} ${data.nombre || ''}`.trim();
            } },
            { data: 'rol', render: function (data) { return data ? data.nombreRol : '—'; } },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idUsuario', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function llenarSelectPersonales() {
        return $.get(window.urlListarPersonales, function (response) {
            const select = $('#personalUsuario');
            select.empty().append('<option value="">Seleccione un personal</option>');
            (response.listar || []).forEach(function (persona) {
                const nombreCompleto = `${persona.apellido || ''} ${persona.nombre || ''}`.trim();
                select.append(`<option value="${persona.idPersonal}">${nombreCompleto || 'Sin nombre'}</option>`);
            });
        });
    }

    function llenarSelectRoles() {
        return $.get(window.urlListarRoles, function (response) {
            const select = $('#rolUsuario');
            select.empty().append('<option value="">Seleccione un rol</option>');
            (response.listar || []).forEach(function (rol) {
                select.append(`<option value="${rol.idRol}">${rol.nombreRol}</option>`);
            });
        });
    }

    function listarUsuarios() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idUsuario').val('');
        $('#nicknameUsuario').val('');
        $('#personalUsuario').val('');
        $('#rolUsuario').val('');
        $('#passwordUsuario').val('');
        $('#passwordUsuario').prop('required', true);
        $('#btnGuardarUsuario').text('Guardar');
        $('.programa-usuario-checkbox').prop('checked', false);
    }

    function llenarProgramasUsuario() {
        return $.get(window.urlListarProgramas, function (response) {
            const container = $('#programasUsuario');
            container.empty();
            const programas = response.listar || [];
            window.programasUsuario = programas;

            programas.forEach(function (programa) {
                const item = $(
                    `<label class="form-check form-check-inline mb-2 me-3">
                        <input type="checkbox" class="form-check-input programa-usuario-checkbox" value="${programa.idProgramaEstudio}">
                        <span class="form-check-label">${programa.nombre || 'Programa'}</span>
                    </label>`
                );
                container.append(item);
            });
        });
    }

    function sincronizarProgramasUsuario(usuarioProgramas) {
        const idsAsignados = new Set((usuarioProgramas || []).map(function (item) {
            return Number(item.idProgramaEstudio);
        }));

        $('.programa-usuario-checkbox').each(function () {
            const id = Number($(this).val());
            $(this).prop('checked', idsAsignados.has(id));
        });
    }

    function guardarProgramasUsuario(idUsuario) {
        const programas = (window.programasUsuario || []).map(function (programa) {
            return {
                id_programa_estudio: Number(programa.idProgramaEstudio),
                acceso: $('.programa-usuario-checkbox[value="' + programa.idProgramaEstudio + '"]').is(':checked')
            };
        });

        return $.ajax({
            type: 'POST',
            url: window.urlGuardarProgramas,
            data: {
                id_usuario: idUsuario,
                programas: programas
            }
        });
    }

    $('#frmUsuario').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idUsuario').val();
        const nickname = $('#nicknameUsuario').val().trim();
        const idPersonal = $('#personalUsuario').val();
        const idRol = $('#rolUsuario').val();
        const password = $('#passwordUsuario').val();

        if (!nickname) {
            mostrarNotyf('warning', 'El nombre de usuario es obligatorio.');
            return;
        }

        if (!idPersonal) {
            mostrarNotyf('warning', 'Debe seleccionar un personal.');
            return;
        }

        if (!idRol) {
            mostrarNotyf('warning', 'Debe seleccionar un rol.');
            return;
        }

        if (!id && !password) {
            mostrarNotyf('warning', 'La contraseña es obligatoria al crear el usuario.');
            return;
        }

        const payload = { nickname, idPersonal, idRol };
        if (password) payload.password = password;
        if (id) payload.id = id;

        const url = id ? window.urlEditar : window.urlAgregar;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                const idUsuario = id || response.usuario?.idUsuario || response.idUsuario;

                guardarProgramasUsuario(idUsuario).always(function () {
                    mostrarNotyf('success', response.men || 'Operación exitosa.');
                    modalUsuario.hide();
                    limpiarFormulario();
                    listarUsuarios();
                });
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el usuario.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtUsuario tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_usuario: id }, function (response) {
            const usuario = response.usuario;
            $('#idUsuario').val(usuario.idUsuario);
            $('#nicknameUsuario').val(usuario.nickname || '');
            $('#personalUsuario').val(usuario.idPersonal || '');
            $('#rolUsuario').val(usuario.idRol || '');
            $('#passwordUsuario').val('');
            $('#passwordUsuario').prop('required', false);
            $('#btnGuardarUsuario').text('Actualizar');

            sincronizarProgramasUsuario(usuario.usuarioProgramaEstudios || []);
            modalUsuario.show();
        });
    });

    $('#dtUsuario tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar usuario', '¿Deseas desactivar este usuario?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_usuario: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Usuario desactivado.');
                    listarUsuarios();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarUsuario').on('hidden.bs.modal', limpiarFormulario);
    $.when(llenarSelectPersonales(), llenarSelectRoles(), llenarProgramasUsuario()).then(listarUsuarios);
});
