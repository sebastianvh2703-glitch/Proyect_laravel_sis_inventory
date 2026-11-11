$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalProgramaEstudio = new bootstrap.Modal(document.getElementById('agregarProgramaEstudio'));
    const btnNuevoPrograma = document.querySelector('[data-bs-target="#agregarProgramaEstudio"]');

    if (btnNuevoPrograma) {
        btnNuevoPrograma.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarProgramaEstudio');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtProgramaEstudio').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[4, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idProgramaEstudio' },
            { data: 'institucion', render: function (data, type, row) {
                return data?.nombre || row?.institucion?.nombre || row?.institucion_nombre || 'No asignada';
            } },
            { data: 'nombre' },
            { data: 'coordinadorArea', render: function (data, type, row) {
                const persona = data || row?.coordinadorArea || row?.coordinador_area;
                if (!persona) return 'No asignado';
                return `${persona.apellido || ''} ${persona.nombre || ''}`.trim() || 'No asignado';
            } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idProgramaEstudio', orderable: false, render: function (id, type, row) {
                if (!puedeEditar) {
                    return '<span class="text-muted small">Solo lectura</span>';
                }

                const btnEditar = row.st_registro
                    ? `<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}" title="Editar"><i class="bi bi-pencil"></i></button>`
                    : '';
                const btnEstado = row.st_registro
                    ? `<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}" title="Desactivar"><i class="bi bi-trash"></i></button>`
                    : `<button type="button" class="btn btn-sm btn-outline-success btnEliminar" data-id="${id}" title="Reactivar"><i class="bi bi-check-lg"></i></button>`;
                return `
                    <div class="d-flex justify-content-center gap-2">
                        ${btnEditar}
                        ${btnEstado}
                    </div>`;
            } }
        ]
    });

    function llenarSelectInstituciones() {
        return $.get(window.urlListarInstituciones, function (response) {
            const select = $('#idInstitucionProgramaEstudio');
            select.empty().append('<option value="">Seleccione una institución</option>');
            (response.listar || []).forEach(function (institucion) {
                select.append(`<option value="${institucion.idInstitucion}">${institucion.nombre}</option>`);
            });
        });
    }

    function llenarSelectPersonales(tipo, selector) {
        return $.get(window.urlListarPersonales, { tipo_responsable: tipo }, function (response) {
            const select = $(selector);
            select.empty().append('<option value="">Sin asignar</option>');
            (response.listar || []).forEach(function (persona) {
                const nombreCompleto = `${persona.apellido || ''} ${persona.nombre || ''}`.trim();
                select.append(new Option(nombreCompleto || 'Sin nombre', persona.idPersonal));
            });
        });
    }

    function conservarResponsableHistorico(selector, persona, valor) {
        if (!valor) return;

        const select = $(selector);
        if (select.find(`option[value="${valor}"]`).length) {
            select.val(String(valor));
            return;
        }

        if (!persona) return;
        const nombre = `${persona.apellido || ''} ${persona.nombre || ''}`.trim() || `Personal #${valor}`;
        const option = new Option(`${nombre} (histórico no elegible)`, valor, true, true);
        option.disabled = true;
        option.className = 'text-muted';
        select.append(option).val(String(valor));
    }

    function listarProgramasEstudio() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idProgramaEstudio').val('');
        $('#idInstitucionProgramaEstudio').val('');
        $('#nombreProgramaEstudio').val('');
        $('#descripcionProgramaEstudio').val('');
        $('#observacionProgramaEstudio').val('');
        $('#idCoordinadorArea').val('');
        $('#idAsistenteAreaT1').val('');
        $('#idAsistenteAreaT2').val('');
        $('#btnGuardarProgramaEstudio').text('Guardar');
    }

    function valorSelect(selector) {
        const select = $(selector);
        const opcion = select.find('option:selected');
        return opcion.attr('value') || select.val() || null;
    }

    $('#frmProgramaEstudio').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idProgramaEstudio').val();
        const idInstitucion = $('#idInstitucionProgramaEstudio').val();
        const nombre = $('#nombreProgramaEstudio').val().trim();
        const descripcion = $('#descripcionProgramaEstudio').val().trim();
        const observacion = $('#observacionProgramaEstudio').val().trim();
        const idCoordinadorArea = valorSelect('#idCoordinadorArea');
        const idAsistenteAreaT1 = valorSelect('#idAsistenteAreaT1');
        const idAsistenteAreaT2 = valorSelect('#idAsistenteAreaT2');

        if (!idInstitucion) {
            mostrarNotyf('warning', 'Debe seleccionar una institución.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del programa es obligatorio.');
            return;
        }

        const payload = {
            idInstitucion,
            nombre,
            descripcion,
            observacion,
            idCoordinadorArea,
            idAsistenteAreaT1,
            idAsistenteAreaT2
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalProgramaEstudio);
                limpiarFormulario();
                listarProgramasEstudio();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el programa.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtProgramaEstudio tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_programa_estudio: id }, function (response) {
            const programa = response.programa;
            $('#idProgramaEstudio').val(programa.idProgramaEstudio);
            $('#idInstitucionProgramaEstudio').val(programa.idInstitucion);
            $('#nombreProgramaEstudio').val(programa.nombre);
            $('#descripcionProgramaEstudio').val(programa.descripcion || '');
            $('#observacionProgramaEstudio').val(programa.observacion || '');
            conservarResponsableHistorico('#idCoordinadorArea', programa.coordinador_area || programa.coordinadorArea, programa.idCoordinadorArea);
            conservarResponsableHistorico('#idAsistenteAreaT1', programa.asistente_area_t1 || programa.asistenteAreaT1, programa.idAsistenteAreaT1);
            conservarResponsableHistorico('#idAsistenteAreaT2', programa.asistente_area_t2 || programa.asistenteAreaT2, programa.idAsistenteAreaT2);
            $('#btnGuardarProgramaEstudio').text('Actualizar');
            modalProgramaEstudio.show();
        });
    });

    $('#dtProgramaEstudio tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const programaActivo = table.rows().data().toArray().some(function (programa) {
            return String(programa.idProgramaEstudio) === String(id) && !!programa.st_registro;
        });
        Mconfirmar(programaActivo ? 'Desactivar programa' : 'Reactivar programa',
            programaActivo ? '¿Deseas desactivar este programa de estudio?' : '¿Deseas reactivar este programa de estudio?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_programa_estudio: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || (programaActivo ? 'Programa desactivado.' : 'Programa reactivado.'));
                    listarProgramasEstudio();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarProgramaEstudio').on('hidden.bs.modal', limpiarFormulario);

    $.when(
        llenarSelectInstituciones(),
        llenarSelectPersonales('coordinador', '#idCoordinadorArea'),
        llenarSelectPersonales('asistente', '#idAsistenteAreaT1'),
        llenarSelectPersonales('asistente', '#idAsistenteAreaT2')
    ).then(listarProgramasEstudio);
});
