$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const btnNuevoBien = document.querySelector('[data-bs-target="#agregarBien"]');

    if (btnNuevoBien) {
        btnNuevoBien.style.display = puedeEditar ? '' : 'none';
    }
    const modalBien = new bootstrap.Modal(document.getElementById('agregarBien'));
    const modalDetalleBien = new bootstrap.Modal(document.getElementById('detalleBien'));
    const escaparTexto = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[caracter];
        });
    };
    const formatearTexto = function (valor, reemplazo = 'Sin dato') {
        return valor === null || valor === undefined || valor === '' ? reemplazo : escaparTexto(valor);
    };
    const table = $('#dtBien').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        order: [[9, 'asc'], [0, 'desc']],
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        columns: [
            { data: 'idBien', render: formatearTexto },
            { data: 'sala', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'No asignada'; } },
            { data: 'grupo', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'Sin grupo'; } },
            { data: 'tipo', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'Sin tipo'; } },
            { data: 'estado', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'Sin estado'; } },
            { data: 'cbi', render: function (data) { return formatearTexto(data, 'S/N'); } },
            { data: 'codigoPatrimonial', render: function (data) { return formatearTexto(data, 'Sin código patrimonial'); } },
            { data: 'color', render: function (data) { return formatearTexto(data, 'Sin color'); } },
            { data: 'descripcion', render: function (data) { return formatearTexto(data, 'Sin descripción'); } },
            { data: 'st_registro', render: function (data, type) {
                if (type !== 'display' && type !== 'filter') return data ? 0 : 1;
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idBien', orderable: false, render: function (id, type, row) {
                const verBtn = `<button type="button" class="btn btn-sm btn-outline-info btnVer" data-id="${id}"><i class="bi bi-eye"></i></button>`;
                if (!puedeEditar) {
                    return `<div class="d-flex justify-content-center gap-2">${verBtn}</div>`;
                }

                const botonEstado = row.st_registro
                    ? '<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="' + id + '" title="Desactivar"><i class="bi bi-trash"></i></button>'
                    : '<button type="button" class="btn btn-sm btn-outline-success btnEliminar" data-id="' + id + '" title="Activar"><i class="bi bi-check-lg"></i></button>';
                const botonEditar = row.st_registro
                    ? '<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="' + id + '" title="Editar"><i class="bi bi-pencil"></i></button>' : '';
                return '<div class="d-flex justify-content-center gap-2">' + verBtn + botonEditar + botonEstado + '</div>';
            } }
        ]
    });

    function poblarSelect(selector, data, valueField, labelField, placeholder) {
        const select = $(selector);
        select.empty().append($('<option>').val('').text(placeholder));
        (data || []).forEach(function (item) {
            select.append($('<option>').val(item[valueField]).text(item[labelField] ?? ''));
        });
    }

    function conservarOpcionActual(selector, relacion, idActual) {
        const select = $(selector);
        if (relacion && idActual && !select.find('option').filter(function () {
            return String(this.value) === String(idActual);
        }).length) {
            select.append($('<option>').val(idActual).text(relacion.nombre || 'Relación histórica'));
        }
        select.val(idActual || '');
    }

    let solicitudFormularioActual = 0;
    let solicitudSalasActual = 0;
    let solicitudTiposActual = 0;
    let solicitudEstadosActual = 0;
    let solicitudMarcasActual = 0;
    let solicitudGruposActual = 0;
    let solicitudModelosActual = 0;

    function llenarSelectSalas(salaActual, idSalaActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudSalasActual;

        return $.get(window.urlListarSalas, { operativas: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudSalasActual) {
                return;
            }

            poblarSelect('#idSalaBien', response.listar || [], 'idSala', 'nombre', 'Seleccione una sala');
            conservarOpcionActual('#idSalaBien', salaActual, idSalaActual);
        });
    }

    function llenarSelectGrupos(idSala, grupoActual, idGrupoActual, formulario = solicitudFormularioActual) {
        const salaSolicitada = String(idSala || '');
        const salaSeleccionada = String($('#idSalaBien').val() || '');

        if (formulario !== solicitudFormularioActual || salaSolicitada !== salaSeleccionada) {
            return $.Deferred().resolve().promise();
        }

        const solicitud = ++solicitudGruposActual;
        poblarSelect('#idGrupoBien', [], 'idGrupo', 'nombre', 'Seleccione un grupo');

        if (!salaSolicitada) {
            return $.Deferred().resolve().promise();
        }

        const peticion = $.get(window.urlListarGrupos, { selector: 1, id_sala: salaSolicitada });
        peticion.done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudGruposActual || String($('#idSalaBien').val() || '') !== salaSolicitada) {
                return;
            }

            poblarSelect('#idGrupoBien', response.listar || [], 'idGrupo', 'nombre', 'Seleccione un grupo');
            if (String(grupoActual?.idSala || idSala) === String(idSala)) {
                conservarOpcionActual('#idGrupoBien', grupoActual, idGrupoActual);
            }
        });

        peticion.fail(function () {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudGruposActual || String($('#idSalaBien').val() || '') !== salaSolicitada) {
                return;
            }
            // La carga ya no cambia el selector; se conserva el comportamiento sin aviso de error.
        });

        return peticion;
    }

    function llenarSelectTipos(tipoActual, idTipoActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudTiposActual;

        return $.get(window.urlListarTipos, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudTiposActual) {
                return;
            }

            poblarSelect('#idTipoBien', response.listar || [], 'idTipo', 'nombre', 'Seleccione un tipo');
            conservarOpcionActual('#idTipoBien', tipoActual, idTipoActual);
        });
    }

    function llenarSelectEstados(estadoActual, idEstadoActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudEstadosActual;

        return $.get(window.urlListarEstados, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudEstadosActual) {
                return;
            }

            poblarSelect('#idEstadoBien', response.listar || [], 'idEstado', 'nombre', 'Seleccione un estado');
            conservarOpcionActual('#idEstadoBien', estadoActual, idEstadoActual);
        });
    }

    function llenarSelectMarcas(marcaActual, idMarcaActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudMarcasActual;

        return $.get(window.urlListarMarcas, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudMarcasActual) {
                return;
            }

            poblarSelect('#idMarcaBien', response.listar || [], 'idMarca', 'nombre', 'Seleccione una marca');
            conservarOpcionActual('#idMarcaBien', marcaActual, idMarcaActual);
        });
    }

    function llenarSelectModelos(idMarca, modeloActual, idModeloActual, idMarcaActual, formulario = solicitudFormularioActual) {
        const marcaSolicitada = String(idMarca || '');
        const marcaSeleccionada = String($('#idMarcaBien').val() || '');

        if (formulario !== solicitudFormularioActual || marcaSolicitada !== marcaSeleccionada) {
            return $.Deferred().resolve().promise();
        }

        const solicitud = ++solicitudModelosActual;
        poblarSelect('#idModeloBien', [], 'idModelo', 'nombre', 'Seleccione un modelo');

        if (!marcaSolicitada) {
            return $.Deferred().resolve().promise();
        }

        const peticion = $.get(window.urlListarModelos, { selector: 1, id_marca: marcaSolicitada });
        peticion.done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudModelosActual || String($('#idMarcaBien').val() || '') !== marcaSolicitada) {
                return;
            }

            poblarSelect('#idModeloBien', response.listar || [], 'idModelo', 'nombre', 'Seleccione un modelo');
            if (String(idMarca) === String(idMarcaActual)) {
                conservarOpcionActual('#idModeloBien', modeloActual, idModeloActual);
            }
        });

        peticion.fail(function () {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudModelosActual || String($('#idMarcaBien').val() || '') !== marcaSolicitada) {
                return;
            }
            // La carga ya no cambia el selector; se conserva el comportamiento sin aviso de error.
        });

        return peticion;
    }

    function cargarOpcionesBase() {
        const formulario = ++solicitudFormularioActual;

        return $.when(
            llenarSelectSalas(null, null, formulario),
            llenarSelectTipos(null, null, formulario),
            llenarSelectEstados(null, null, formulario),
            llenarSelectMarcas(null, null, formulario)
        ).then(function () {
            if (formulario !== solicitudFormularioActual) {
                return;
            }

            return $.when(llenarSelectGrupos('', null, null, formulario), llenarSelectModelos('', null, null, null, formulario));
        });
    }

    function listarBienes() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idBien').val('');
        $('#idSalaBien').val('');
        $('#idGrupoBien').val('');
        $('#idTipoBien').val('');
        $('#idEstadoBien').val('');
        $('#idMarcaBien').val('');
        $('#idModeloBien').val('');
        $('#cbiBien').val('');
        $('#codigoPatrimonialBien').val('');
        $('#colorBien').val('');
        $('#descripcionBien').val('');
        $('#serieMedidaBien').val('');
        $('#otrasEspecificacionesBien').val('');
        $('#btnGuardarBien').text('Guardar');
    }

    let envioEnCurso = false;

    $('#idSalaBien').on('change', function () {
        solicitudSalasActual++;
        llenarSelectGrupos($(this).val(), null, null);
    });

    $('#idMarcaBien').on('change', function () {
        solicitudMarcasActual++;
        llenarSelectModelos($(this).val(), null, null, null);
    });

    $('#idTipoBien').on('change', function () { solicitudTiposActual++; });
    $('#idEstadoBien').on('change', function () { solicitudEstadosActual++; });

    $('#agregarBien').on('show.bs.modal', function () {
        if (!$('#idBien').val()) {
            cargarOpcionesBase();
        }
    });

    $('#frmBien').on('submit', function (e) {
        if (!puedeEditar) { e.preventDefault(); return; }
        e.preventDefault();
        if (envioEnCurso) return;

        const id = $('#idBien').val();
        const idSala = $('#idSalaBien').val() || null;
        const idGrupo = $('#idGrupoBien').val() || null;
        const idTipo = $('#idTipoBien').val();
        const idEstado = $('#idEstadoBien').val();
        const idMarca = $('#idMarcaBien').val() || null;
        const idModelo = $('#idModeloBien').val() || null;
        const cbi = $('#cbiBien').val().trim();
        const codigoPatrimonial = $('#codigoPatrimonialBien').val().trim();
        const color = $('#colorBien').val().trim();
        const descripcion = $('#descripcionBien').val().trim();
        const serieMedida = $('#serieMedidaBien').val().trim();
        const otrasEspecificaciones = $('#otrasEspecificacionesBien').val().trim();

        if (!idTipo) {
            mostrarNotyf('warning', 'Debe seleccionar un tipo.');
            return;
        }

        if (!idEstado) {
            mostrarNotyf('warning', 'Debe seleccionar un estado.');
            return;
        }

        if (!descripcion) {
            mostrarNotyf('warning', 'La descripción del bien es obligatoria.');
            return;
        }

        const payload = {
            idSala,
            idGrupo,
            idTipo,
            idEstado,
            idMarca,
            idModelo,
            cbi: cbi || null,
            codigoPatrimonial: codigoPatrimonial || null,
            color: color || null,
            descripcion,
            serieMedida: serieMedida || null,
            otrasEspecificaciones: otrasEspecificaciones || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        envioEnCurso = true;
        $('#btnGuardarBien').prop('disabled', true).text('Guardando...');

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalBien);
                limpiarFormulario();
                listarBienes();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el bien.');
                mostrarNotyf('error', mensaje);
            },
            complete: function () {
                envioEnCurso = false;
                $('#btnGuardarBien')
                    .prop('disabled', false)
                    .text($('#idBien').val() ? 'Actualizar' : 'Guardar');
            }
        });
    });

    $('#dtBien tbody').on('click', '.btnVer', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_bien: id }, function (response) {
            const bien = response.bien || {};
            $('#detalleBienId').text(bien.idBien ?? 'Sin código');
            $('#detalleBienSala').text(bien.sala?.nombre || 'No asignada');
            $('#detalleBienGrupo').text(bien.grupo?.nombre || 'Sin grupo');
            $('#detalleBienTipo').text(bien.tipo?.nombre || 'Sin tipo');
            $('#detalleBienEstado').text(bien.estado?.nombre || 'Sin estado');
            $('#detalleBienCbi').text(bien.cbi || 'S/N');
            $('#detalleBienCodigoPatrimonial').text(bien.codigoPatrimonial || 'Sin código patrimonial');
            $('#detalleBienColor').text(bien.color || 'Sin color');
            $('#detalleBienMarca').text(bien.marca?.nombre || 'S/M');
            $('#detalleBienModelo').text(bien.modelo?.nombre || 'S/M');
            $('#detalleBienSerie').text(bien.serieMedida || 'S/N');
            $('#detalleBienDescripcion').text(bien.descripcion || 'Sin descripción');
            $('#detalleBienEspecificaciones').text(bien.otrasEspecificaciones || 'Sin especificaciones');
            $('#referenciaHistoricaIdBien').val(bien.idBien);
            renderReferenciasHistoricas(bien.referencias_historicas || bien.referenciasHistoricas || []);
            modalDetalleBien.show();
        });
    });

    function renderReferenciasHistoricas(referencias) {
        const tbody = $('#referenciasHistoricasBien').empty();
        if (!referencias.length) {
            tbody.append($('<tr>').append($('<td colspan="4">').addClass('text-muted').text('No hay referencias registradas.')));
            return;
        }

        referencias.forEach(function (referencia) {
            const fila = $('<tr>');
            fila.append($('<td>').text(referencia.anioReferencia ?? referencia.anio_referencia ?? ''));
            fila.append($('<td>').text(referencia.valorOriginal ?? referencia.valor_original ?? ''));
            fila.append($('<td>').text(referencia.hojaOrigen ?? referencia.hoja_origen ?? ''));
            fila.append($('<td>').text(referencia.filaOrigen ?? referencia.fila_origen ?? ''));
            tbody.append(fila);
        });
    }

    if (!puedeEditar) {
        $('#frmReferenciaHistoricaBien').hide();
    }

    $('#frmReferenciaHistoricaBien').on('submit', function (e) {
        e.preventDefault();
        if (!puedeEditar) return;

        const payload = {
            idBien: $('#referenciaHistoricaIdBien').val(),
            anioReferencia: $('#referenciaHistoricaAnio').val(),
            valorOriginal: $('#referenciaHistoricaValor').val(),
            hojaOrigen: $('#referenciaHistoricaHoja').val() || null,
            filaOrigen: $('#referenciaHistoricaFila').val() || null
        };

        $.ajax({
            type: 'POST',
            url: window.urlAgregarReferenciaHistorica,
            data: payload,
            success: function (response) {
                const fila = response.referencia || {};
                const referencias = $('#referenciasHistoricasBien tr').length === 1
                    && $('#referenciasHistoricasBien tr td').attr('colspan')
                    ? []
                    : $('#referenciasHistoricasBien tr').map(function () {
                        const celdas = $(this).children('td');
                        return {
                            anioReferencia: celdas.eq(0).text(),
                            valorOriginal: celdas.eq(1).text(),
                            hojaOrigen: celdas.eq(2).text(),
                            filaOrigen: celdas.eq(3).text()
                        };
                    }).get();
                referencias.push(fila);
                referencias.sort(function (a, b) {
                    return Number(a.anioReferencia ?? a.anio_referencia) - Number(b.anioReferencia ?? b.anio_referencia);
                });
                renderReferenciasHistoricas(referencias);
                $('#referenciaHistoricaAnio, #referenciaHistoricaValor, #referenciaHistoricaHoja, #referenciaHistoricaFila').val('');
                mostrarNotyf('success', response.men || 'Referencia histórica registrada.');
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors
                    ? Object.values(xhr.responseJSON.errors).flat().join(' ')
                    : (xhr.responseJSON?.message || 'No se pudo registrar la referencia histórica.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtBien tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) return;
        const id = $(this).data('id');
        const formulario = ++solicitudFormularioActual;
        $.get(window.urlObtenerId, { id_bien: id }, function (response) {
            if (formulario !== solicitudFormularioActual) return;

            const bien = response.bien;
            $('#idBien').val(bien.idBien);
            $('#cbiBien').val(bien.cbi || '');
            $('#codigoPatrimonialBien').val(bien.codigoPatrimonial || '');
            $('#colorBien').val(bien.color || '');
            $('#descripcionBien').val(bien.descripcion || '');
            $('#serieMedidaBien').val(bien.serieMedida || '');
            $('#otrasEspecificacionesBien').val(bien.otrasEspecificaciones || '');
            $('#btnGuardarBien').text('Actualizar');
            $.when(
                llenarSelectSalas(bien.sala, bien.idSala, formulario),
                llenarSelectTipos(bien.tipo, bien.idTipo, formulario),
                llenarSelectEstados(bien.estado, bien.idEstado, formulario),
                llenarSelectMarcas(bien.marca, bien.idMarca, formulario)
            ).then(function () {
                if (formulario !== solicitudFormularioActual) return;

                return $.when(
                    llenarSelectGrupos(bien.idSala, bien.grupo, bien.idGrupo, formulario),
                    llenarSelectModelos(bien.idMarca, bien.modelo, bien.idModelo, bien.idMarca, formulario)
                ).then(function () {
                    if (formulario === solicitudFormularioActual) modalBien.show();
                });
            });
        });
    });

    $('#dtBien tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) return;
        const id = $(this).data('id');
        const fila = table.row($(this).closest('tr')).data();
        const activar = fila && !fila.st_registro;
        Mconfirmar(activar ? 'Activar bien' : 'Desactivar bien', activar ? '¿Deseas volver a activar este bien?' : '¿Deseas desactivar este bien?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_bien: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Bien desactivado.');
                    listarBienes();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarBien').on('hidden.bs.modal', function () {
        limpiarFormulario();
        cargarOpcionesBase();
    });
    $.when(cargarOpcionesBase()).then(listarBienes);
});
