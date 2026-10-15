$(document).ready(function () {
    const modalInventario = new bootstrap.Modal(document.getElementById('agregarInventario'));
    const modalDetalleInventario = new bootstrap.Modal(document.getElementById('detalleInventario'));
    const filterEstado = $('#filtroEstadoInventario');

    function estadoBadge(estado) {
        const value = estado || 'ABIERTO';
        const map = {
            ABIERTO: 'bg-success-subtle text-success',
            CERRADO: 'bg-primary-subtle text-primary',
            ANULADO: 'bg-danger-subtle text-danger'
        };

        return `<span class="badge ${map[value] || 'bg-secondary-subtle text-secondary'}">${value}</span>`;
    }

    const table = $('#dtInventario').DataTable({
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
            { data: 'idInventario' },
            { data: 'programaEstudio.nombre', render: function (data) { return data || '—'; } },
            { data: 'sala.nombre', render: function (data) { return data || '—'; } },
            { data: 'serie', render: function (data, type, row) { return `${data || ''}-${row.numero || ''}`; } },
            { data: 'coordinadorArea', render: function (data) { return data ? `${data.nombre} ${data.apellido}`.trim() : '—'; } },
            { data: 'fechaEntrega', render: function (data) { return data ? new Date(data).toLocaleDateString('es-PE') : '—'; } },
            { data: 'st_inventario', render: function (data) { return estadoBadge(data); } },
            { data: 'idInventario', orderable: false, render: function (id, type, row) {
                const btnEstado = row.st_inventario === 'CERRADO'
                    ? `<button type="button" class="btn btn-sm btn-outline-success btnReabrir" data-id="${id}" title="Reabrir"><i class="bi bi-arrow-counterclockwise"></i></button>`
                    : `<button type="button" class="btn btn-sm btn-outline-primary btnCerrar" data-id="${id}" title="Cerrar"><i class="bi bi-check2-circle"></i></button>`;

                const btnAnular = row.st_inventario !== 'ANULADO'
                    ? `<button type="button" class="btn btn-sm btn-outline-danger btnAnular" data-id="${id}" title="Anular"><i class="bi bi-slash-circle"></i></button>`
                    : '';

                return `
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-info btnDetalle" data-id="${id}" title="Detalle"><i class="bi bi-list-ul"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}" title="Editar"><i class="bi bi-pencil"></i></button>
                        ${btnEstado}
                        ${btnAnular}
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}" title="Eliminar"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function poblarSelect(selector, data, valueField, labelField, placeholder) {
        const select = $(selector);
        select.empty().append(`<option value="">${placeholder}</option>`);
        (data || []).forEach(function (item) {
            const label = `${item.nombre || ''} ${item.apellido || ''}`.trim() || item.nombre || item.descripcion || item.codigo || item.numero || 'Registro';
            select.append(`<option value="${item[valueField]}">${label}</option>`);
        });
    }

    function llenarSelectProgramas() {
        return $.get(window.urlListarProgramas, function (response) {
            poblarSelect('#idProgramaEstudioInventario', response.listar || [], 'idProgramaEstudio', 'nombre', 'Seleccione un programa');
        });
    }

    function llenarSelectSalas() {
        return $.get(window.urlListarSalas, function (response) {
            poblarSelect('#idSalaInventario', response.listar || [], 'idSala', 'nombre', 'Seleccione una sala');
        });
    }

    function llenarSelectPersonales() {
        return $.get(window.urlListarPersonales, function (response) {
            const personal = response.listar || [];
            poblarSelect('#idCoordinadorAreaInventario', personal, 'idPersonal', 'nombre', 'Seleccione un coordinador');
            poblarSelect('#idAsistenteAreaT1Inventario', personal, 'idPersonal', 'nombre', 'Seleccione un asistente T1');
            poblarSelect('#idAsistenteAreaT2Inventario', personal, 'idPersonal', 'nombre', 'Seleccione un asistente T2');
        });
    }

    function llenarSelectBienesDetalle() {
        return $.get(window.urlListarBienes, function (response) {
            const bienes = response.listar || [];
            const select = $('#idBienDetalleInventario');
            select.empty().append('<option value="">Seleccione un bien</option>');
            bienes.forEach(function (bien) {
                const label = `${bien.descripcion || 'Sin descripción'}${bien.cbi ? ' | ' + bien.cbi : ''}`;
                select.append(`<option value="${bien.idBien}">${label}</option>`);
            });
        });
    }

    function listarInventarios() {
        const estado = filterEstado.val();

        $.get(window.urlListar, { estado: estado || undefined }, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function cambiarEstadoInventario(idInventario, nuevoEstado, mensaje) {
        Mconfirmar('Actualizar estado', mensaje, function () {
            $.ajax({
                type: 'POST',
                url: window.urlCambiarEstado,
                data: {
                    id_inventario: idInventario,
                    st_inventario: nuevoEstado
                },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Estado actualizado.');
                    listarInventarios();
                },
                error: function (xhr) {
                    const mensaje = xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo cambiar el estado.';
                    mostrarNotyf('error', mensaje);
                }
            });
        });
    }

    function listarDetallesInventario(idInventario) {
        const tbody = $('#tablaDetalleInventario');
        tbody.empty();

        $.get(window.urlListarDetallesInventario, { id_inventario: idInventario }, function (response) {
            const detalles = response.listar || [];
            if (!detalles.length) {
                tbody.html('<tr><td colspan="7" class="text-center text-muted py-4">No hay bienes registrados en este inventario.</td></tr>');
                return;
            }

            detalles.forEach(function (detalle) {
                const fila = `
                    <tr>
                        <td>${detalle.idInventarioDetalle || '—'}</td>
                        <td>${detalle.descripcion || detalle.bien?.descripcion || '—'}</td>
                        <td>${detalle.nombreTipo || detalle.tipo?.nombre || '—'}</td>
                        <td>${detalle.cbi || '—'}</td>
                        <td>${detalle.nombreEstado || detalle.estado?.nombre || '—'}</td>
                        <td>${detalle.nroDRELM || '—'}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarDetalle" data-id="${detalle.idInventarioDetalle}"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                `;
                tbody.append(fila);
            });
        });
    }

    function limpiarFormulario() {
        $('#idInventario').val('');
        $('#idProgramaEstudioInventario').val('');
        $('#idSalaInventario').val('');
        $('#serieInventario').val('');
        $('#numeroInventario').val('');
        $('#inventarioDRELM').prop('checked', false);
        $('#idCoordinadorAreaInventario').val('');
        $('#idAsistenteAreaT1Inventario').val('');
        $('#idAsistenteAreaT2Inventario').val('');
        $('#fechaEntregaInventario').val('');
        $('#stInventario').val('ABIERTO');
        $('#observacionInventario').val('');
        $('#btnGuardarInventario').text('Guardar');
    }

    filterEstado.on('change', listarInventarios);

    $('#frmInventario').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idInventario').val();
        const payload = {
            idProgramaEstudio: $('#idProgramaEstudioInventario').val(),
            idSala: $('#idSalaInventario').val(),
            serie: $('#serieInventario').val().trim(),
            numero: $('#numeroInventario').val().trim(),
            inventarioDRELM: $('#inventarioDRELM').is(':checked') ? 1 : 0,
            idCoordinadorArea: $('#idCoordinadorAreaInventario').val(),
            idAsistenteAreaT1: $('#idAsistenteAreaT1Inventario').val(),
            idAsistenteAreaT2: $('#idAsistenteAreaT2Inventario').val() || null,
            fechaEntrega: $('#fechaEntregaInventario').val() || null,
            st_inventario: $('#stInventario').val(),
            observacion: $('#observacionInventario').val().trim()
        };

        if (!payload.idProgramaEstudio) {
            mostrarNotyf('warning', 'Debe seleccionar un programa de estudio.');
            return;
        }

        if (!payload.idSala) {
            mostrarNotyf('warning', 'Debe seleccionar una sala.');
            return;
        }

        if (!payload.serie || payload.serie.length !== 4) {
            mostrarNotyf('warning', 'La serie debe tener 4 dígitos.');
            return;
        }

        if (!payload.numero) {
            mostrarNotyf('warning', 'El número del inventario es obligatorio.');
            return;
        }

        if (!payload.idCoordinadorArea) {
            mostrarNotyf('warning', 'Debe seleccionar un coordinador de área.');
            return;
        }

        if (!payload.idAsistenteAreaT1) {
            mostrarNotyf('warning', 'Debe seleccionar un asistente de área T1.');
            return;
        }

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                modalInventario.hide();
                limpiarFormulario();
                listarInventarios();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el inventario.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtInventario tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_inventario: id }, function (response) {
            const inventario = response.inventario;
            $('#idInventario').val(inventario.idInventario);
            $('#idProgramaEstudioInventario').val(inventario.idProgramaEstudio || '');
            $('#idSalaInventario').val(inventario.idSala || '');
            $('#serieInventario').val(inventario.serie || '');
            $('#numeroInventario').val(inventario.numero || '');
            $('#inventarioDRELM').prop('checked', !!inventario.inventarioDRELM);
            $('#idCoordinadorAreaInventario').val(inventario.idCoordinadorArea || '');
            $('#idAsistenteAreaT1Inventario').val(inventario.idAsistenteAreaT1 || '');
            $('#idAsistenteAreaT2Inventario').val(inventario.idAsistenteAreaT2 || '');
            $('#fechaEntregaInventario').val(inventario.fechaEntrega || '');
            $('#stInventario').val(inventario.st_inventario || 'ABIERTO');
            $('#observacionInventario').val(inventario.observacion || '');
            $('#btnGuardarInventario').text('Actualizar');
            modalInventario.show();
        });
    });

    $('#dtInventario tbody').on('click', '.btnDetalle', function () {
        const id = $(this).data('id');
        $('#idInventarioDetalleCabecera').val(id);
        llenarSelectBienesDetalle().then(function () {
            listarDetallesInventario(id);
            modalDetalleInventario.show();
        });
    });

    $('#dtInventario tbody').on('click', '.btnCerrar', function () {
        const id = $(this).data('id');
        cambiarEstadoInventario(id, 'CERRADO', '¿Deseas cerrar este inventario?');
    });

    $('#dtInventario tbody').on('click', '.btnReabrir', function () {
        const id = $(this).data('id');
        cambiarEstadoInventario(id, 'ABIERTO', '¿Deseas reabrir este inventario?');
    });

    $('#dtInventario tbody').on('click', '.btnAnular', function () {
        const id = $(this).data('id');
        cambiarEstadoInventario(id, 'ANULADO', '¿Deseas anular este inventario?');
    });

    $('#dtInventario tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar inventario', '¿Deseas desactivar este inventario?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_inventario: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Inventario desactivado.');
                    listarInventarios();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#frmDetalleInventario').on('submit', function (e) {
        e.preventDefault();

        const idInventario = $('#idInventarioDetalleCabecera').val();
        const idBien = $('#idBienDetalleInventario').val();
        const nroDRELM = $('#nroDRELMDetalleInventario').val().trim();
        const otrasEspecificaciones = $('#otrasEspecificacionesDetalleInventario').val().trim();

        if (!idInventario) {
            mostrarNotyf('warning', 'Primero selecciona un inventario.');
            return;
        }

        if (!idBien) {
            mostrarNotyf('warning', 'Debe seleccionar un bien para asignarlo al inventario.');
            return;
        }

        $.ajax({
            type: 'POST',
            url: window.urlAgregarDetalleInventario,
            data: {
                idInventario,
                idBien,
                nroDRELM: nroDRELM || null,
                otrasEspecificaciones: otrasEspecificaciones || null,
            },
            success: function (response) {
                mostrarNotyf('success', response.men || 'Bien agregado al inventario.');
                $('#frmDetalleInventario')[0].reset();
                listarDetallesInventario(idInventario);
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el detalle del inventario.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#tablaDetalleInventario').on('click', '.btnEliminarDetalle', function () {
        const id = $(this).data('id');
        const inventarioId = $('#idInventarioDetalleCabecera').val();

        Mconfirmar('Eliminar detalle', '¿Deseas quitar este bien del inventario?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminarDetalleInventario,
                data: { id_detalle_inventario: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Detalle eliminado.');
                    listarDetallesInventario(inventarioId);
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarInventario').on('hidden.bs.modal', limpiarFormulario);
    $('#detalleInventario').on('hidden.bs.modal', function () {
        $('#frmDetalleInventario')[0].reset();
        $('#idInventarioDetalleCabecera').val('');
        $('#tablaDetalleInventario').empty();
    });

    $.when(
        llenarSelectProgramas(),
        llenarSelectSalas(),
        llenarSelectPersonales(),
        llenarSelectBienesDetalle()
    ).then(listarInventarios);
});
