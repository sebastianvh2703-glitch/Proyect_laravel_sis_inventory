$(document).ready(function () {
    function escaparHtml(valor) {
        return $('<div>').text(valor ?? '').html();
    }

    const puedeEditar = !!window.puedeEditar;
    const modalPersonal = new bootstrap.Modal(document.getElementById('agregarPersonal'));
    const btnNuevoPersonal = document.querySelector('[data-bs-target="#agregarPersonal"]');
    const $btnConsultarIdentidad = $('#btnConsultarIdentidad');
    const $btnSincronizarIdentidad = $('#btnSincronizarIdentidad');
    const $estadoConsultaIdentidad = $('#estadoConsultaIdentidad');
    const $sugerenciaIdentidad = $('#sugerenciaIdentidad');
    const $btnEditarIdentidad = $('#btnEditarIdentidad');
    const $badgeDatosConsultados = $('#badgeDatosConsultados');
    const $estadoProteccionIdentidad = $('#estadoProteccionIdentidad');
    let sugerenciaPendiente = null;
    let flujoConsultaIdentidad = null;
    let botonConsultaEnCurso = null;
    let identidadConsultada = false;

    if (($btnConsultarIdentidad.length || $btnSincronizarIdentidad.length)
        && window.consultaIdentidadDisponible
        && window.crearFlujoConsultaIdentidad) {
        flujoConsultaIdentidad = window.crearFlujoConsultaIdentidad({
            solicitar: function (datos) {
                return $.ajax({
                    type: 'POST',
                    url: window.urlConsultarIdentidad,
                    dataType: 'json',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    data: datos
                });
            },
            alCambiarEstado: function (estado) {
                const $boton = botonConsultaEnCurso === 'sincronizar' ? $btnSincronizarIdentidad : $btnConsultarIdentidad;
                const $spinner = $boton.find('.spinner-border');
                if (estado.tipo === 'cargando') {
                    $boton.prop('disabled', true);
                    $spinner.prop('hidden', false);
                    $estadoConsultaIdentidad.text(documentoEnModoSimulado() ? 'Ejecutando simulación local…' : 'Consultando proveedor…');
                    return;
                }

                if (estado.tipo === 'respuesta') {
                    const respuesta = estado.respuesta || {};
                    if (respuesta.estado === 'sugerencia_disponible' && respuesta.sugerencia) {
                        sugerenciaPendiente = respuesta.sugerencia;
                        $('#textoSugerenciaIdentidad').text(`${sugerenciaPendiente.nombre} ${sugerenciaPendiente.apellido}`.trim());
                        $('#etiquetaSugerenciaIdentidad').text(documentoEnModoSimulado()
                            ? 'Sugerencia ficticia (simulación local): '
                            : 'Sugerencia de Decolecta: ');
                        $sugerenciaIdentidad.prop('hidden', false);
                        $estadoConsultaIdentidad.text('Revise los datos antes de aplicarlos. No se guardarán hasta que envíe el formulario.');
                    } else {
                        sugerenciaPendiente = null;
                        $sugerenciaIdentidad.prop('hidden', true);
                        $estadoConsultaIdentidad.text(respuesta.mensaje || 'No hay una sugerencia disponible. Puede continuar manualmente.');
                    }
                } else if (estado.tipo === 'error') {
                    sugerenciaPendiente = null;
                    $sugerenciaIdentidad.prop('hidden', true);
                    const xhr = estado.error;
                    const status = xhr?.status;
                    const mensajes = {
                        401: 'La sesión ya no está habilitada. Inicie sesión nuevamente.',
                        403: 'No está autorizado para realizar esta consulta.',
                        422: 'Revise el documento y el contexto del programa. Puede continuar manualmente.',
                        429: 'Se alcanzó el límite de consultas. Puede continuar manualmente.',
                        500: 'El servicio no está disponible. Puede continuar manualmente.'
                    };
                    $estadoConsultaIdentidad.text(mensajes[status] || 'No se pudo consultar. Puede continuar manualmente.');
                } else if (estado.tipo === 'invalidada') {
                    sugerenciaPendiente = null;
                    $sugerenciaIdentidad.prop('hidden', true);
                    $estadoConsultaIdentidad.text('');
                }

                if (estado.tipo === 'finalizada' || estado.tipo === 'invalidada') {
                    $spinner.prop('hidden', true);
                    botonConsultaEnCurso = null;
                    actualizarBotonesConsultaIdentidad();
                }
            }
        });
    }

    function datosDocumentoValidos() {
        const tipo = $('#tipoDocumentoPersonal').val();
        const numero = $('#numeroDocumentoPersonal').val().trim().toUpperCase();
        if (!tipo || !numero || !/^[A-Z0-9][A-Z0-9.\/-]{0,29}$/.test(numero)) return false;
        const codigo = $('#tipoDocumentoPersonal option:selected').data('codigo');
        if (!Array.isArray(window.codigosConsultaIdentidad) || !window.codigosConsultaIdentidad.includes(codigo)) return false;
        return codigo !== 'DNI' || /^[0-9]{8}$/.test(numero);
    }

    function documentoEnModoSimulado() {
        const codigo = $('#tipoDocumentoPersonal option:selected').data('codigo');
        return !!window.modosConsultaIdentidad?.[codigo];
    }

    function programaConsultaSeleccionado() {
        if (!window.esCoordinadorPersonal) return null;
        const $selector = $('#programaConsultaIdentidad');
        if ($selector.length) return $selector.val() || null;
        const programas = Array.isArray(window.programasConsultaIdentidad) ? window.programasConsultaIdentidad : [];
        return programas.length === 1 ? String(programas[0].id) : null;
    }

    function establecerIdentidadBloqueada(bloqueada, consultada = false) {
        $('#nombrePersonal, #apellidoPersonal, #numeroDocumentoPersonal').prop('readonly', bloqueada);
        $('#tipoDocumentoPersonal').prop('disabled', bloqueada);
        identidadConsultada = bloqueada && consultada;
        $badgeDatosConsultados.prop('hidden', !identidadConsultada);

        const esAlta = !$('#idPersonal').val();
        const puedeDesbloquear = esAlta
            ? !!window.puedeCrearPersonal
            : !!window.puedeEditarIdentidad;
        $btnEditarIdentidad.prop('hidden', !bloqueada || !puedeDesbloquear);
        $estadoProteccionIdentidad.text(bloqueada ? 'Identidad protegida. Use “Editar identidad” para modificarla.' : '');
    }

    function actualizarBotonesConsultaIdentidad() {
        const esAlta = !$('#idPersonal').val();
        const tieneContexto = !window.esCoordinadorPersonal || !!programaConsultaSeleccionado();
        const disponibleAlta = !!window.consultaIdentidadDisponible && esAlta;
        const disponibleEdicion = !!window.puedeSincronizarIdentidad && !esAlta;
        const consultaPendiente = !!flujoConsultaIdentidad?.estaPendiente();
        const esDni = $('#tipoDocumentoPersonal option:selected').data('codigo') === 'DNI';

        $('#consultaIdentidadPanel').prop('hidden', !disponibleAlta && !disponibleEdicion);
        $('#avisoSimulacionIdentidad').prop('hidden', !disponibleAlta || !documentoEnModoSimulado());
        $btnConsultarIdentidad.prop('hidden', !disponibleAlta);
        $btnConsultarIdentidad.prop('disabled', !disponibleAlta || !tieneContexto || !datosDocumentoValidos() || consultaPendiente);
        $btnSincronizarIdentidad.prop('hidden', !disponibleEdicion);
        $btnSincronizarIdentidad.prop('disabled', !disponibleEdicion || !esDni || !datosDocumentoValidos() || consultaPendiente);
    }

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
    const $contenedorPersonal = $('#personalDataTableShell');
    const $estadoListaPersonal = $('#estadoTablaPersonal');
    const $mensajeListaPersonal = $('#mensajeTablaPersonal');
    const $reintentarListaPersonal = $('#reintentarTablaPersonal');

    function actualizarEstadoListaPersonal(estado, contexto = {}) {
        $estadoListaPersonal.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaPersonal.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaPersonal.prop('hidden', estado !== 'error');
        $contenedorPersonal.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaPersonal.addClass('is-loading');
            $mensajeListaPersonal.text(contexto.tieneFilas ? 'Actualizando personal…' : 'Cargando personal…');
        } else if (estado === 'empty') {
            $estadoListaPersonal.addClass('is-empty');
            $mensajeListaPersonal.text('No hay registros de personal disponibles.');
        } else if (estado === 'error') {
            $estadoListaPersonal.addClass('is-error');
            $mensajeListaPersonal.text(contexto.tieneFilas
                ? 'No se pudo actualizar el personal. Se conservan los datos anteriores.'
                : 'No se pudo cargar el personal. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaPersonal.prop('hidden', true);
            $mensajeListaPersonal.text('');
        }
    }

    const controladorCargaPersonal = crearControladorCargaDataTable(actualizarEstadoListaPersonal);
    const table = crearDataTable('#dtPersonal', {
        order: [[4, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
        exportacion: {
            formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'],
            columnas: [0, 1, 2, 3, 4]
        },
        columns: [
            { data: 'idPersonal' },
            { data: 'apellido', render: function (data, type, row) {
                const nombreCompleto = `${row.apellido || ''} ${row.nombre || ''}`.trim();
                return escaparHtml(nombreCompleto || 'Sin nombre');
            } },
            { data: 'documento', render: function (data) {
                if (!data) return 'Sin documento';
                return escaparHtml(`${data.nombre || data.codigo}: ${data.numero || ''}`);
            } },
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

                const puedeEditarRegistro = row.puede_editar === true;
                const puedeCambiarEstado = row.puede_desactivar === true;
                const botonEditar = row.st_registro && puedeEditarRegistro
                    ? '<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="' + id + '" title="Editar"><i class="bi bi-pencil"></i></button>'
                    : '';
                const botonEstado = !puedeCambiarEstado
                    ? '<span class="text-muted small">Solo consulta</span>'
                    : row.st_registro
                    ? '<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="' + id + '" title="Desactivar"><i class="bi bi-trash"></i></button>'
                    : '<button type="button" class="btn btn-sm btn-outline-success btnEliminar" data-id="' + id + '" title="Activar"><i class="bi bi-check-lg"></i></button>';

                return '<div class="d-flex justify-content-center gap-2">' + botonDetalle + botonEditar + botonEstado + '</div>';
            } }
        ]
    });

    function listarPersonales() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaPersonal.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaPersonal.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaPersonal.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaPersonal.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaPersonal.on('click', listarPersonales);

    function limpiarFormulario() {
        flujoConsultaIdentidad?.cerrar();
        $('#idPersonal').val('');
        $('#apellidoPersonal').val('');
        $('#nombrePersonal').val('');
        $('#tipoDocumentoPersonal').val('');
        $('#numeroDocumentoPersonal').val('');
        $('#telefonoPersonal').val('');
        $('#emailPersonal').val('');
        $('#direccionPersonal').val('');
        $('#btnGuardarPersonal').text('Guardar');
        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        $estadoConsultaIdentidad.text('');
        establecerIdentidadBloqueada(false);
        actualizarBotonesConsultaIdentidad();
    }

    $('#tipoDocumentoPersonal, #numeroDocumentoPersonal, #programaConsultaIdentidad').on('input change', function () {
        flujoConsultaIdentidad?.invalidar();
        actualizarBotonesConsultaIdentidad();
    });

    $('#agregarPersonal').on('show.bs.modal', function () {
        flujoConsultaIdentidad?.abrir();
        actualizarBotonesConsultaIdentidad();
    });

    $btnConsultarIdentidad.on('click', function () {
        if (!flujoConsultaIdentidad || $('#idPersonal').val() || !datosDocumentoValidos()) return;
        const datos = {
            idTipoDocumento: $('#tipoDocumentoPersonal').val(),
            numeroDocumento: $('#numeroDocumentoPersonal').val().trim().toUpperCase()
        };
        if (window.esCoordinadorPersonal) {
            const idProgramaEstudio = programaConsultaSeleccionado();
            if (!idProgramaEstudio) return;
            datos.idProgramaEstudio = idProgramaEstudio;
        }
        botonConsultaEnCurso = 'alta';
        flujoConsultaIdentidad.consultar(datos);
    });

    $btnSincronizarIdentidad.on('click', function () {
        if (!flujoConsultaIdentidad || !window.puedeSincronizarIdentidad || !$('#idPersonal').val() || !datosDocumentoValidos()) return;
        botonConsultaEnCurso = 'sincronizar';
        flujoConsultaIdentidad.consultar({
            idPersonal: $('#idPersonal').val(),
            idTipoDocumento: $('#tipoDocumentoPersonal').val(),
            numeroDocumento: $('#numeroDocumentoPersonal').val().trim().toUpperCase()
        });
    });

    $btnEditarIdentidad.on('click', function () {
        const esAlta = !$('#idPersonal').val();
        if (esAlta ? !window.puedeCrearPersonal : !window.puedeEditarIdentidad) return;
        if (!window.confirm('Se desbloquearán tipo y número de documento, nombres y apellidos para editarlos. ¿Desea continuar?')) return;

        establecerIdentidadBloqueada(false);
        $estadoConsultaIdentidad.text('Puede editar la identidad. Revise los datos antes de guardar.');
        actualizarBotonesConsultaIdentidad();
    });

    $('#btnAplicarSugerenciaIdentidad').on('click', function () {
        if (!sugerenciaPendiente) return;
        const aplicada = window.crearFlujoConsultaIdentidad.aplicarSugerencia(
            sugerenciaPendiente,
            {
                nombre: $('#nombrePersonal').val(),
                apellido: $('#apellidoPersonal').val(),
            },
            function (datos) {
                return window.confirm(
                    `La sugerencia reemplazará los nombres actuales (${datos.nombreActual || 'vacío'}; ${datos.apellidoActual || 'vacío'}) `
                    + `por (${datos.nombreSugerido}; ${datos.apellidoSugerido}). ¿Desea reemplazarlos?`
                );
            },
            function (datos) {
                $('#nombrePersonal').val(datos.nombre);
                $('#apellidoPersonal').val(datos.apellido);
            }
        );
        if (!aplicada) return;

        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        establecerIdentidadBloqueada(true, true);
        $estadoConsultaIdentidad.text('Sugerencia aplicada al formulario. Revise los datos antes de guardar.');
        actualizarBotonesConsultaIdentidad();
    });

    $('#btnDescartarSugerenciaIdentidad').on('click', function () {
        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        $estadoConsultaIdentidad.text('Sugerencia descartada. Puede continuar manualmente.');
    });

    $('#frmPersonal').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idPersonal').val();
        if (id && !window.puedeEditarIdentidad) {
            mostrarNotyf('error', 'Solo AdministraciÃ³n puede editar registros de Personal.');
            return;
        }
        const apellido = $('#apellidoPersonal').val().trim();
        const nombre = $('#nombrePersonal').val().trim();
        const idTipoDocumento = $('#tipoDocumentoPersonal').val();
        const numeroDocumento = $('#numeroDocumentoPersonal').val().trim();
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

        if ((idTipoDocumento && !numeroDocumento) || (!idTipoDocumento && numeroDocumento)) {
            mostrarNotyf('warning', 'Seleccione el tipo e ingrese el número, o deje ambos campos vacíos.');
            return;
        }

        const codigoDocumento = $('#tipoDocumentoPersonal option:selected').data('codigo');
        if (codigoDocumento === 'DNI' && !/^[0-9]{8}$/.test(numeroDocumento)) {
            mostrarNotyf('warning', 'El DNI debe contener exactamente 8 dígitos.');
            return;
        }

        const payload = {
            apellido,
            nombre,
            idTipoDocumento: idTipoDocumento || null,
            numeroDocumento: numeroDocumento || null,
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
            const documento = personal.documento;
            $('#detallePersonalDocumento').text(documento ? `${documento.nombre || documento.codigo}: ${documento.numero}` : 'Sin documento');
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
        if (!window.puedeEditarIdentidad) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_personal: id }, function (response) {
            const personal = response.personal;
            flujoConsultaIdentidad?.cerrar();
            $('#idPersonal').val(personal.idPersonal);
            $('#apellidoPersonal').val(personal.apellido || '');
            $('#nombrePersonal').val(personal.nombre || '');
            $('#tipoDocumentoPersonal').val(personal.documento?.idTipoDocumento || '');
            $('#numeroDocumentoPersonal').val(personal.documento?.numero || '');
            $('#telefonoPersonal').val(personal.telefono || '');
            $('#emailPersonal').val(personal.email || '');
            $('#direccionPersonal').val(personal.direccion || '');
            $('#btnGuardarPersonal').text('Actualizar');
            establecerIdentidadBloqueada(true);
            actualizarBotonesConsultaIdentidad();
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
    actualizarBotonesConsultaIdentidad();
});
