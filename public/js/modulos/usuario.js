$(document).ready(function () {
    function escaparHtml(valor) {
        return $('<div>').text(valor ?? '').html();
    }

    function normalizarRol(nombre) {
        return String(nombre || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase().replace(/\s+/g, ' ');
    }

    function rolAsignablePorCoordinador(nombre) {
        return ['ASISTENTE', 'ASISTENTE DE SALA', 'CONSULTA'].includes(normalizarRol(nombre));
    }

    function esAdministrador(nombre) {
        return normalizarRol(nombre) === 'ADMINISTRADOR';
    }

    const modalUsuario = new bootstrap.Modal(document.getElementById('agregarUsuario'));
    const $contenedorUsuarios = $('#usuarioDataTableShell');
    const $estadoListaUsuarios = $('#estadoTablaUsuarios');
    const $mensajeListaUsuarios = $('#mensajeTablaUsuarios');
    const $reintentarListaUsuarios = $('#reintentarTablaUsuarios');

    function actualizarEstadoListaUsuarios(estado, contexto = {}) {
        $estadoListaUsuarios.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaUsuarios.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaUsuarios.prop('hidden', estado !== 'error');
        $contenedorUsuarios.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaUsuarios.addClass('is-loading');
            $mensajeListaUsuarios.text(contexto.tieneFilas ? 'Actualizando usuarios…' : 'Cargando usuarios…');
        } else if (estado === 'empty') {
            $estadoListaUsuarios.addClass('is-empty');
            $mensajeListaUsuarios.text('No hay usuarios disponibles.');
        } else if (estado === 'error') {
            $estadoListaUsuarios.addClass('is-error');
            $mensajeListaUsuarios.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los usuarios. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los usuarios. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaUsuarios.prop('hidden', true);
            $mensajeListaUsuarios.text('');
        }
    }

    const controladorCargaUsuarios = crearControladorCargaDataTable(actualizarEstadoListaUsuarios);
    const table = crearDataTable('#dtUsuario', {
        order: [[4, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
        initComplete: function () { document.querySelector('#usuarioDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar usuario o rol'); },
        exportacion: {
            formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'],
            columnas: [0, 1, 2, 3, 4]
        },
        columns: [
            { data: 'idUsuario' },
            { data: 'nickname', render: function (data, type) {
                if (type !== 'display') return escaparHtml(data);
                return '<span class="usuario-celda"><span class="usuario-avatar" aria-hidden="true">' + escaparHtml(String(data || '?').charAt(0)) + '</span>' + escaparHtml(data) + '</span>';
            } },
            { data: 'personal', render: function (data) {
                if (!data) return '—';
                return escaparHtml(`${data.apellido || ''} ${data.nombre || ''}`.trim());
            } },
            { data: 'rol', render: function (data, type) {
                if (!data) return '—';
                if (type !== 'display') return escaparHtml(data.nombreRol);
                const iconos = { ADMINISTRADOR: 'shield-lock', COORDINADOR: 'diagram-3', ASISTENTE: 'person-gear', CONSULTA: 'eye' };
                const icono = iconos[normalizarRol(data.nombreRol).split(' ')[0]] || 'person';
                return '<span class="rol-pill"><i class="bi bi-' + icono + '" aria-hidden="true"></i>' + escaparHtml(data.nombreRol) + '</span>';
            } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idUsuario', orderable: false, render: function (id, type, row) {
                const puedeGestionarUsuario = window.usuarioPuedeAsignarRolesPrivilegiados || rolAsignablePorCoordinador(row.rol?.nombreRol);
                const opciones = [];
                const item = function (clase, icono, texto, extra) {
                    return '<li><button type="button" class="dropdown-item ' + clase + ' ' + (extra || '') + '" data-id="' + id + '"><i class="bi bi-' + icono + ' me-2" aria-hidden="true"></i>' + texto + '</button></li>';
                };

                if (row.st_registro && puedeGestionarUsuario) opciones.push(item('btnEditar', 'pencil', 'Editar datos'));
                if (row.st_registro && window.usuarioPuedeAsignarRolesPrivilegiados) opciones.push(item('btnPermisos', 'shield-check', 'Permisos de bienes'));

                if (window.usuarioPuedeAsignarRolesPrivilegiados && puedeGestionarUsuario) {
                    if (row.st_registro) {
                        const esUltimoAdministradorActivo = esAdministrador(row.rol?.nombreRol)
                            && !window.hayMasDeUnAdministradorActivo;

                        if (!esUltimoAdministradorActivo) {
                            opciones.push(item('btnEliminar', 'person-dash', 'Desactivar', 'text-danger'));
                        }
                    } else {
                        opciones.push(item('btnEliminar', 'person-check', 'Activar', 'text-success'));
                    }
                }

                if (!opciones.length) return '<span class="texto-suave">—</span>';

                return '<div class="dropdown d-flex justify-content-center"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false" aria-label="Acciones del usuario" title="Acciones"><i class="bi bi-gear" aria-hidden="true"></i></button><ul class="dropdown-menu dropdown-menu-end">' + opciones.join('') + '</ul></div>';
            } }
        ]
    });

    function llenarSelectPersonales() {
        return $.get(window.urlListarPersonales, { solo_activos: 1 }, function (response) {
            const select = $('#personalUsuario');
            select.empty().append($('<option>', { value: '', text: 'Seleccione un personal' }));
            (response.listar || []).forEach(function (persona) {
                const nombreCompleto = `${persona.apellido || ''} ${persona.nombre || ''}`.trim();
                select.append($('<option>', {
                    value: persona.idPersonal,
                    text: nombreCompleto || 'Sin nombre'
                }));
            });
        });
    }

    function llenarSelectRoles() {
        return $.get(window.urlListarRoles, function (response) {
            const select = $('#rolUsuario');
            select.empty().append($('<option>', { value: '', text: 'Seleccione un rol' }));
            (response.listar || []).forEach(function (rol) {
                if (!(rol.st_registro === true || rol.st_registro === 1 || rol.st_registro === '1')) return;
                if (!window.usuarioPuedeAsignarRolesPrivilegiados && !rolAsignablePorCoordinador(rol.nombreRol)) return;
                select.append($('<option>', {
                    value: rol.idRol,
                    text: rol.nombreRol || 'Rol sin nombre'
                }));
            });
        });
    }

    function listarUsuarios() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaUsuarios.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaUsuarios.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const usuarios = response.listar;
                const administradoresActivos = usuarios.filter(function (usuario) {
                    return esAdministrador(usuario.rol?.nombreRol)
                        && (usuario.st_registro === true || usuario.st_registro === 1 || usuario.st_registro === '1');
                });

                window.hayMasDeUnAdministradorActivo = administradoresActivos.length > 1;
                if (!controladorCargaUsuarios.completar(idSolicitud, usuarios.length > 0)) return;
                table.clear().rows.add(usuarios).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaUsuarios.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaUsuarios.on('click', listarUsuarios);

    function limpiarFormulario() {
        $('#idUsuario').val('');
        $('#nicknameUsuario').val('');
        $('#personalUsuario').val('');
        $('#rolUsuario').val('');
        $('#passwordUsuario').val('');
        $('#passwordUsuario').prop('required', true);
        $('#btnGuardarUsuario').text('Guardar');
        $('#programasUsuario input[type="checkbox"]').prop('checked', false);
        sugerirCatalogos();
    }

    // Sugerencia inicial según el rol; el usuario puede cambiarla.
    function sugerirCatalogos() {
        const nombre = $('#rolUsuario').val() ? $('#rolUsuario option:selected').text() : '';
        const rol = normalizarRol(nombre).split(' ')[0];
        const sugeridos = { ADMINISTRADOR: ['tipo', 'marca', 'modelo', 'estado', 'rol'], COORDINADOR: ['tipo', 'marca', 'modelo', 'estado'] }[rol] || [];
        $('#permisosCatalogosUsuario .permiso-catalogo').each(function () {
            $(this).prop('checked', sugeridos.includes(this.value));
        });
        $('#sugerenciaCatalogos').text(rol ? 'Marcado según el rol ' + nombre + '.' : '');
    }

    function llenarProgramasUsuario() {
        return $.get(window.urlListarProgramas, function (response) {
            const container = $('#programasUsuario');
            container.empty();
            const programas = response.listar || [];
            window.programasUsuario = programas;

            if (!programas.length) {
                container.append('<div class="text-muted small">No hay programas de estudio disponibles.</div>');
                return;
            }

            programas.forEach(function (programa) {
                const id = String(programa.idProgramaEstudio);
                const item = $('<label>', {
                    class: 'programa-option d-flex align-items-center gap-2'
                });
                const checkbox = $('<input>', {
                    type: 'checkbox',
                    class: 'form-check-input programa-check',
                    value: id
                });
                const nombre = $('<span>').text(programa.nombre || 'Programa');

                item.append(checkbox, nombre);
                container.append(item);
            });
        }).fail(function (xhr) {
            const container = $('#programasUsuario');
            const detalle = xhr.responseJSON?.message || 'No se pudieron cargar los programas de estudio.';
            window.programasUsuario = [];
            container.html('<div class="text-danger small">Error al cargar los programas.</div>');
            mostrarNotyf('error', detalle);
        });
    }

    function obtenerPermisosCatalogosSeleccionados() {
        return $('#permisosCatalogosUsuario .permiso-catalogo:checked').map(function () {
            return this.value;
        }).get();
    }

    function sincronizarPermisosCatalogos(permisos) {
        const seleccionados = Array.isArray(permisos) ? permisos : ['tipo', 'marca', 'modelo', 'estado', 'rol'];
        $('#permisosCatalogosUsuario .permiso-catalogo').each(function () {
            $(this).prop('checked', seleccionados.includes(this.value));
        });
    }

    function obtenerProgramasSeleccionados() {
        return $('#programasUsuario input.programa-check:checked').map(function () {
            return Number(this.value);
        }).get();
    }

    function sincronizarProgramasUsuario(usuarioProgramas) {
        const idsAsignados = (usuarioProgramas || [])
            .filter(function (item) { return item.acceso; })
            .map(function (item) { return String(item.idProgramaEstudio); });

        $('#programasUsuario input.programa-check').prop('checked', false);
        idsAsignados.forEach(function (id) {
            $('#programasUsuario input.programa-check[value="' + id + '"]').prop('checked', true);
        });
    }

    $('#rolUsuario').on('change', sugerirCatalogos);

    function ofrecerPermisos(usuario, nombreRol) {
        if (!window.abrirPermisosUsuario || !usuario?.idUsuario || esAdministrador(nombreRol)) return;
        window.Swal.fire({
            icon: 'success',
            title: 'Cuenta creada',
            text: '¿Desea asignar ahora los permisos de ' + usuario.nickname + '? También puede hacerlo después desde la tuerca de su fila.',
            showCancelButton: true,
            confirmButtonText: 'Asignar permisos',
            cancelButtonText: 'Más tarde'
        }).then(function (resultado) {
            if (resultado.isConfirmed) window.abrirPermisosUsuario(usuario.idUsuario, usuario.nickname, nombreRol);
        });
    }

    $('#dtUsuario tbody').on('click', '.btnPermisos', function () {
        const fila = table.row($(this).closest('tr')).data();
        if (fila) window.abrirPermisosUsuario(fila.idUsuario, fila.nickname, fila.rol?.nombreRol);
    });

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

        const programasSeleccionados = obtenerProgramasSeleccionados();
        if (!programasSeleccionados.length) {
            mostrarNotyf('warning', 'Debe seleccionar al menos un programa de estudio.');
            return;
        }

        const payload = { nickname, idPersonal, idRol, programas: programasSeleccionados, permisosCatalogos: obtenerPermisosCatalogosSeleccionados() };
        if (password) payload.password = password;
        if (id) payload.id = id;

        const url = id ? window.urlEditar : window.urlAgregar;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                const nombreRol = $('#rolUsuario option:selected').text();
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                if (!id) $('#agregarUsuario').one('hidden.bs.modal', function () { ofrecerPermisos(response.usuario, nombreRol); });
                cerrarModalConFoco(modalUsuario);
                limpiarFormulario();
                listarUsuarios();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || xhr.responseJSON?.message || 'No se pudo guardar el usuario.');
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

            sincronizarProgramasUsuario(usuario.usuarioProgramaEstudios || usuario.usuario_programa_estudios || []);
            sincronizarPermisosCatalogos(usuario.permisosCatalogos);
            modalUsuario.show();
        });
    });

    $('#dtUsuario tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        const fila = table.row($(this).closest('tr')).data();
        const activar = fila && !fila.st_registro;
        Mconfirmar(activar ? 'Activar usuario' : 'Desactivar usuario', activar ? '¿Deseas volver a activar este usuario?' : '¿Deseas desactivar este usuario?', function () {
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
    llenarSelectPersonales();
    llenarSelectRoles();
    llenarProgramasUsuario();
    listarUsuarios();
});
