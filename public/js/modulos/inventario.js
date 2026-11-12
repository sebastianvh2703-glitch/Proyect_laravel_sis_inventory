$(document).ready(function () {
    const modalInventario = new bootstrap.Modal(document.getElementById('agregarInventario'));
    const modalDetalleInventario = new bootstrap.Modal(document.getElementById('detalleInventario'));
    const filterEstado = $('#filtroEstadoInventario');
    const filterPrograma = $('#filtroProgramaInventario');
    const filterSala = $('#filtroSalaInventario');
    const filterTipo = $('#filtroTipoInventario');
    const filterPeriodo = $('#filtroPeriodoInventario');
    const filterSerie = $('#filtroSerieInventario');
    const filterNumero = $('#filtroNumeroInventario');
    const mostrarAnuladosSwitch = $('#mostrarAnuladosInventario');
    const puedeEditar = !!window.puedeEditar;
    mostrarAnuladosSwitch.prop('checked', !!window.mostrarAnuladosInventario);

    function escaparHtml(valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    }

    function estadoBadge(estado) {
        const value = estado || 'ABIERTO';
        const map = {
            ABIERTO: 'bg-success-subtle text-success',
            CERRADO: 'bg-primary-subtle text-primary',
            ANULADO: 'bg-danger-subtle text-danger'
        };

        return `<span class="badge ${map[value] || 'bg-secondary-subtle text-secondary'}">${escaparHtml(value)}</span>`;
    }

    function nombreResponsableSnapshot(inventario, campoNombre, campoId) {
        const nombre = String(inventario[campoNombre] || '').trim();
        return nombre || (inventario[campoId] ? 'No registrado' : '');
    }

    function parsearFecha(fecha) {
        if (!fecha) {
            return null;
        }

        const valor = typeof fecha === 'string' ? fecha.trim() : fecha;
        if (!valor) {
            return null;
        }

        let fechaBase = valor;

        if (/^\d{4}-\d{2}-\d{2}(T|\s)/.test(valor)) {
            fechaBase = valor.slice(0, 10);
        }

        if (/^\d{4}-\d{2}-\d{2}$/.test(fechaBase)) {
            const [anio, mes, dia] = fechaBase.split('-').map(Number);
            return new Date(anio, mes - 1, dia, 12, 0, 0);
        }

        const fechaDate = new Date(valor);
        return Number.isNaN(fechaDate.getTime()) ? null : fechaDate;
    }

    function formatoLocalFecha(date) {
        const anio = date.getFullYear();
        const mes = String(date.getMonth() + 1).padStart(2, '0');
        const dia = String(date.getDate()).padStart(2, '0');
        return `${anio}-${mes}-${dia}`;
    }

    function formatearFechaInput(fecha) {
        const valor = parsearFecha(fecha);
        if (!valor) {
            return formatoLocalFecha(new Date());
        }

        return formatoLocalFecha(valor);
    }

    function formatearFechaLista(fecha) {
        const valor = parsearFecha(fecha);
        if (!valor) {
            return 'Sin fecha';
        }

        return valor.toLocaleDateString('es-PE');
    }

    function formatearFechaHoraLista(fecha) {
        if (!fecha) return 'No registrada';
        const valor = new Date(fecha);
        return Number.isNaN(valor.getTime())
            ? 'No registrada'
            : valor.toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' });
    }

    const table = $('#dtInventario').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: [
            'copy',
            {
                extend: 'excel',
                exportOptions: {
                    rows: function (index, data) {
                        return data?.st_inventario !== 'ANULADO';
                    }
                }
            },
            'pdf'
        ],
        order: [[9, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idInventario' },
            { data: null, render: function (data, type, row) { const nombre = row.programa_estudio?.nombre || row.programaEstudio?.nombre; return escaparHtml(nombre || 'No asignado'); } },
            { data: null, render: function (data, type, row) { const nombre = row.sala?.nombre; return escaparHtml(nombre || 'No asignada'); } },
            { data: 'serie', render: function (data, type, row) { return escaparHtml(`${data || 'Sin serie'}-${row.numero || 'Sin número'}`); } },
            { data: null, render: function (data, type, row) { return escaparHtml(nombreResponsableSnapshot(row, 'nombreCoordinadorArea', 'idCoordinadorArea') || 'No asignado'); } },
            { data: 'fechaEntrega', render: function (data) { return formatearFechaLista(data); } },
            { data: 'fechaCierre', render: function (data) { return escaparHtml(formatearFechaHoraLista(data)); } },
            { data: 'fechaAnulacion', render: function (data) { return escaparHtml(formatearFechaHoraLista(data)); } },
            { data: 'st_inventario', render: function (data, type, row) { return row.st_registro ? estadoBadge(data) : '<span class="badge bg-secondary">Desactivado · ' + escaparHtml(data || 'Sin estado') + '</span>'; } },
            { data: null, visible: false, searchable: false, orderable: true, render: function (data, type, row) { if (type === 'display') return ''; if (!row.st_registro) return 3; if (row.st_inventario === 'ANULADO') return 2; if (row.st_inventario === 'CERRADO') return 1; return 0; } },
            { data: 'idInventario', orderable: false, render: function (id, type, row) {
                const btnDetalle = `<button type="button" class="btn btn-sm btn-outline-info btnDetalle" data-id="${id}" title="Detalle"><i class="bi bi-list-ul"></i></button>`;
                if (!row.st_registro) {
                    return '<span class="text-muted small">Sin acciones</span>';
                }
                if (!puedeEditar) {
                    return `<div class="d-flex justify-content-center gap-2 flex-wrap">${btnDetalle}</div>`;
                }

                const btnEditar = row.st_inventario === 'ABIERTO'
                    ? `<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}" title="Editar"><i class="bi bi-pencil"></i></button>`
                    : '';

                const btnEstado = row.st_inventario === 'CERRADO'
                    ? `<button type="button" class="btn btn-sm btn-outline-success btnReabrir" data-id="${id}" title="Reabrir"><i class="bi bi-arrow-counterclockwise"></i></button>`
                    : row.st_inventario === 'ABIERTO'
                        ? `<button type="button" class="btn btn-sm btn-outline-primary btnCerrar" data-id="${id}" title="Cerrar"><i class="bi bi-check2-circle"></i></button>`
                        : '';

                const btnAnular = row.st_inventario !== 'ANULADO'
                    ? `<button type="button" class="btn btn-sm btn-outline-danger btnAnular" data-id="${id}" title="Anular"><i class="bi bi-slash-circle"></i></button>`
                    : '';

                return `
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        ${btnDetalle}
                        ${btnEditar}
                        ${btnEstado}
                        ${btnAnular}
                        ${row.st_inventario !== 'ANULADO' ? `<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}" title="Desactivar"><i class="bi bi-trash"></i></button>` : ''}
                    </div>`;
            } }
        ]
    });

    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable.id !== 'dtInventario' || mostrarAnuladosSwitch.is(':checked')) {
            return true;
        }

        return settings.aoData[dataIndex]?._aData?.st_inventario !== 'ANULADO';
    });

    function poblarSelect(selector, data, valueField, labelField, placeholder) {
        const select = $(selector);
        select.empty().append($('<option>', { value: '', text: placeholder }));
        (data || []).forEach(function (item) {
            const label = `${item.nombre || ''} ${item.apellido || ''}`.trim() || item.nombre || item.descripcion || item.codigo || item.numero || 'Registro';
            select.append($('<option>', { value: item[valueField], text: label }));
        });
    }

    function llenarSelectProgramas() {
        return $.get(window.urlListarProgramas, function (response) {
            const programas = response.listar || [];
            poblarSelect('#filtroProgramaInventario', programas, 'idProgramaEstudio', 'nombre', 'Todos los programas autorizados');
            poblarSelect('#idProgramaEstudioInventario', programas.filter(programa => programa.st_registro), 'idProgramaEstudio', 'nombre', 'Seleccione un programa');
        });
    }

    let solicitudSalasFiltro = 0;
    function llenarFiltroSalas(idProgramaEstudio = '') {
        const solicitudActual = ++solicitudSalasFiltro;
        const params = { incluir_inactivos: 1 };
        if (idProgramaEstudio) params.id_programa_estudio = idProgramaEstudio;

        return $.get(window.urlListarSalas, params, function (response) {
            if (solicitudActual !== solicitudSalasFiltro) return;
            poblarSelect('#filtroSalaInventario', response.listar || [], 'idSala', 'nombre', 'Todas las salas autorizadas');
        });
    }

    function llenarSelectSalasPorPrograma(idProgramaEstudio) {
        const select = $('#idSalaInventario');
        select.empty().append('<option value="">Seleccione una sala</option>');

        if (!idProgramaEstudio) {
            return;
        }

        return $.get(window.urlListarSalas, { id_programa_estudio: idProgramaEstudio, operativas: 1 }, function (response) {
            const salas = response.listar || [];
            salas.forEach(function (sala) {
                select.append($('<option>', { value: sala.idSala, text: sala.nombre || 'Sala' }));
            });
        });
    }

    function cargarCorrelativoInventario() {
        const idProgramaEstudio = $('#idProgramaEstudioInventario').val();
        const idSala = $('#idSalaInventario').val();

        if (!idProgramaEstudio || !idSala) {
            return;
        }

        $.ajax({
            type: 'POST',
            url: window.urlCorrelativoInventario,
            data: {
                idProgramaEstudio: idProgramaEstudio,
                idSala: idSala
            },
            success: function (response) {
                $('#serieInventario').val(response.serie || '');
                $('#numeroInventario').val(response.numero || '');
            }
        });
    }

    function llenarSelectSalas() {
        return $.get(window.urlListarSalas, { operativas: 1 }, function (response) {
            poblarSelect('#idSalaInventario', response.listar || [], 'idSala', 'nombre', 'Seleccione una sala');
        });
    }

    function llenarSelectPersonales(idProgramaEstudio) {
        const params = {};
        if (idProgramaEstudio) {
            params.id_programa_estudio = idProgramaEstudio;
        }

        return $.get(window.urlListarPersonalesInventario, params, function (response) {
            const personal = response.listar || [];
            poblarSelect('#idCoordinadorAreaInventario', response.coordinadores || personal, 'idPersonal', 'nombre', 'Seleccione un coordinador');
            poblarSelect('#idAsistenteAreaT1Inventario', response.asistentesT1 || personal, 'idPersonal', 'nombre', 'Seleccione un asistente T1');
            poblarSelect('#idAsistenteAreaT2Inventario', response.asistentesT2 || personal, 'idPersonal', 'nombre', 'Seleccione un asistente T2');
        });
    }

    function llenarSelectBienesDetalle() {
        return $.get(window.urlListarBienes, function (response) {
            const bienes = response.listar || [];
            const select = $('#idBienDetalleInventario');
            select.empty().append('<option value="">Seleccione un bien</option>');
            bienes.forEach(function (bien) {
                const label = `${bien.descripcion || 'Sin descripción'}${bien.cbi ? ' | ' + bien.cbi : ''}`;
                select.append($('<option>', { value: bien.idBien, text: label }));
            });
        });
    }

    let solicitudListado = 0;
    function listarInventarios() {
        const solicitudActual = ++solicitudListado;
        const filtros = {
            id_programa_estudio: filterPrograma.val() || undefined,
            id_sala: filterSala.val() || undefined,
            estado: filterEstado.val() || undefined,
            tipo: filterTipo.val() || undefined,
            periodo: filterPeriodo.val().trim() || undefined,
            serie: filterSerie.val().trim() || undefined,
            numero: filterNumero.val().trim() || undefined
        };

        $.get(window.urlListar, filtros, function (response) {
            if (solicitudActual !== solicitudListado) return;
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    let temporizadorFiltros = null;
    function listarInventariosConDemora() {
        window.clearTimeout(temporizadorFiltros);
        temporizadorFiltros = window.setTimeout(listarInventarios, 250);
    }

    function cambiarEstadoInventario(idInventario, nuevoEstado, mensaje, motivoReapertura = null, motivoAnulacion = null) {
        Mconfirmar('Actualizar estado', mensaje, function () {
            $.ajax({
                type: 'POST',
                url: window.urlCambiarEstado,
                data: {
                    id_inventario: idInventario,
                    st_inventario: nuevoEstado,
                    motivo_reapertura: motivoReapertura,
                    motivo_anulacion: motivoAnulacion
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

        $.get(window.urlObtenerId, { id_inventario: idInventario }, function (inventarioResponse) {
            const inventario = inventarioResponse.inventario || {};
            const correlativo = [inventario.serie, inventario.numero].filter(Boolean).join('-') || 'Sin correlativo';
            $('#detalleInventarioTitulo').text('Acta ' + correlativo);
            const programa = inventario.programa_estudio || inventario.programaEstudio;
            const sala = inventario.sala;
            $('#detalleInventarioPrograma').text(programa?.nombre || 'No asignado');
            $('#detalleInventarioSala').text(sala?.nombre || 'No asignada');
            $('#detalleInventarioCoordinador').text(nombreResponsableSnapshot(inventario, 'nombreCoordinadorArea', 'idCoordinadorArea') || 'No asignado');

            const asistentes = [
                nombreResponsableSnapshot(inventario, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1'),
                nombreResponsableSnapshot(inventario, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2')
            ].filter(Boolean);
            $('#detalleInventarioAsistentes').text(asistentes.join(' / ') || 'No asignados');
            $('#detalleInventarioFechaEntrega').text(formatearFechaLista(inventario.fechaEntrega));
            $('#detalleInventarioFechaCierre').text(formatearFechaHoraLista(inventario.fechaCierre));
            $('#detalleInventarioFechaAnulacion').text(formatearFechaHoraLista(inventario.fechaAnulacion));
            $('#detalleInventarioObservacion').text(inventario.observacion || 'Sin observaciones');
            $('#detalleInventarioEstado').html(estadoBadge(inventario.st_inventario || 'ABIERTO'));

            $.get(window.urlListarDetallesInventario, { id_inventario: idInventario }, function (response) {
                const detalles = response.listar || [];

                if (!detalles.length) {
                    tbody.html('<tr><td colspan="4" class="text-center text-muted py-4">No hay bienes registrados en este inventario.</td></tr>');
                    return;
                }

                detalles.forEach(function (detalle) {
                    const marcaModelo = [detalle.nombreMarca, detalle.nombreModelo].filter(Boolean).join(' / ') || 'S/M';
                    const estado = detalle.nombreEstado || 'No registrado';
                    const estadoBadgeHtml = estado === 'Bueno'
                        ? '<span class="badge bg-success-subtle text-success">Bueno</span>'
                        : estado === 'Malo'
                            ? '<span class="badge bg-danger-subtle text-danger">Malo</span>'
                            : '<span class="badge bg-secondary-subtle text-secondary">' + escaparHtml(estado) + '</span>';

                    const fila = $('<tr>');
                    fila.append($('<td>').text(detalle.cbi || 'S/N'));
                    fila.append($('<td>').text(detalle.descripcion || 'Sin descripción'));
                    fila.append($('<td>').text(marcaModelo));
                    fila.append($('<td>').html(estadoBadgeHtml));
                    tbody.append(fila);
                });
            }).fail(function () {
                mostrarNotyf('error', 'No se pudieron cargar los bienes del inventario.');
            });
        }).fail(function (xhr) {
            mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudieron cargar los datos del inventario.');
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
        $('#fechaEntregaInventario').val(formatearFechaInput());
        $('#stInventario').val('ABIERTO');
        $('#observacionInventario').val('');
        $('#btnGuardarInventario').text('Guardar');
    }

    $('#agregarInventario').on('show.bs.modal', function () {
        $('#stInventario').prop('disabled', true);
        if (!$('#idInventario').val()) {
            $('#fechaEntregaInventario').val(formatearFechaInput());
            $('#stInventario').val('ABIERTO');
        }
    });

    filterPrograma.on('change', function () {
        filterSala.val('');
        llenarFiltroSalas($(this).val()).then(listarInventarios);
    });
    filterSala.add(filterEstado).add(filterTipo).on('change', listarInventarios);
    filterPeriodo.add(filterSerie).add(filterNumero).on('input', listarInventariosConDemora);
    $('#btnLimpiarFiltrosInventario').on('click', function () {
        filterPrograma.val('');
        filterSala.val('');
        filterEstado.val('');
        filterTipo.val('');
        filterPeriodo.val('');
        filterSerie.val('');
        filterNumero.val('');
        table.search('').draw();
        llenarFiltroSalas().then(listarInventarios);
    });

    mostrarAnuladosSwitch.on('change', function () {
        const mostrarAnulados = $(this).is(':checked');
        $.ajax({
            type: 'POST',
            url: window.urlPreferenciaAnulados,
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { mostrar_anulados: mostrarAnulados ? 1 : 0 },
            success: function () {
                table.draw();
            },
            error: function (xhr) {
                mostrarAnuladosSwitch.prop('checked', !mostrarAnulados);
                mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudo guardar la preferencia.');
            }
        });
    });

    $('#idProgramaEstudioInventario').on('change', function () {
        const idProgramaEstudio = $(this).val();
        llenarSelectSalasPorPrograma(idProgramaEstudio);
        llenarSelectPersonales(idProgramaEstudio);
    });

    $('#idSalaInventario').on('change', function () {
        cargarCorrelativoInventario();
    });

    $('#frmInventario').on('submit', function (e) {
        if (!puedeEditar) {
            e.preventDefault();
            mostrarNotyf('warning', 'No tienes permisos para modificar inventarios.');
            return;
        }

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

        if (!payload.serie || !/^\d{4}-(I|II)$/.test(payload.serie)) {
            mostrarNotyf('warning', 'La serie debe tener el formato YYYY-I o YYYY-II.');
            return;
        }

        if (!payload.numero || !/^\d{8}$/.test(payload.numero)) {
            mostrarNotyf('warning', 'El número del inventario es obligatorio y debe tener 8 dígitos.');
            return;
        }

        if (!payload.idCoordinadorArea && !payload.idAsistenteAreaT1 && !payload.idAsistenteAreaT2) {
            mostrarNotyf('warning', 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.');
            return;
        }

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idInventario = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalInventario);
                limpiarFormulario();
                listarInventarios();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors
                    ? Object.values(xhr.responseJSON.errors).flat().join(' ')
                    : (xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo guardar el inventario.');

                console.error('Inventario save failed:', xhr.responseJSON ?? xhr.responseText ?? xhr.statusText);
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

            llenarSelectPersonales(inventario.idProgramaEstudio || '').then(function () {
                $('#idCoordinadorAreaInventario').val(inventario.idCoordinadorArea || '');
                $('#idAsistenteAreaT1Inventario').val(inventario.idAsistenteAreaT1 || '');
                $('#idAsistenteAreaT2Inventario').val(inventario.idAsistenteAreaT2 || '');
            });

            $('#fechaEntregaInventario').val(formatearFechaInput(inventario.fechaEntrega));
            $('#stInventario').val(inventario.st_inventario || 'ABIERTO');
            $('#observacionInventario').val(inventario.observacion || '');
            $('#btnGuardarInventario').text('Actualizar');
            modalInventario.show();
        });
    });

    $('#dtInventario tbody').on('click', '.btnDetalle', function () {
        const id = $(this).data('id');
        listarDetallesInventario(id);
        modalDetalleInventario.show();
    });

    $('#dtInventario tbody').on('click', '.btnCerrar', function () {
        const id = $(this).data('id');
        cambiarEstadoInventario(id, 'CERRADO', '¿Deseas cerrar este inventario?');
    });

    $('#dtInventario tbody').on('click', '.btnReabrir', function () {
        const id = $(this).data('id');
        const motivo = window.prompt('Indica el motivo de la reapertura (mínimo 10 caracteres):');

        if (motivo === null) {
            return;
        }

        const motivoLimpio = motivo.trim();
        if (motivoLimpio.length < 10) {
            mostrarNotyf('warning', 'El motivo debe tener al menos 10 caracteres.');
            return;
        }

        cambiarEstadoInventario(id, 'ABIERTO', '¿Confirmas la reapertura del inventario? Se guardará el motivo en el historial.', motivoLimpio);
    });

    $('#dtInventario tbody').on('click', '.btnAnular', function () {
        const id = $(this).data('id');
        const motivo = window.prompt('Indica el motivo de la anulación (mínimo 5 caracteres):');

        if (motivo === null) {
            return;
        }

        const motivoLimpio = motivo.trim();
        if (motivoLimpio.length < 5) {
            mostrarNotyf('warning', 'El motivo de anulación debe tener al menos 5 caracteres.');
            return;
        }

        cambiarEstadoInventario(
            id,
            'ANULADO',
            '¿Confirmas la anulación del inventario? Esta acción no se puede deshacer.',
            null,
            motivoLimpio
        );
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

    $('#agregarInventario').on('hidden.bs.modal', limpiarFormulario);
    $('#detalleInventario').on('hidden.bs.modal', function () {
        $('#tablaDetalleInventario').empty();
    });

    $.when(
        llenarSelectProgramas(),
        llenarSelectSalas(),
        llenarSelectPersonales(),
        llenarFiltroSalas()
    ).then(listarInventarios);
});
