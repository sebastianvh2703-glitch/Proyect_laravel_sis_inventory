$(document).ready(function () {
    let inventarioSeleccionadoId = null;

    function formatearTexto(valor) {
        return valor === null || valor === undefined || valor === '' ? 'S/M' : valor;
    }

    const table = $('#dtReporteInventario').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        rowId: 'idInventario',
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        createdRow: function (row, data) {
            if (String(inventarioSeleccionadoId) === String(data.idInventario)) {
                $(row).addClass('table-active');
            }
        },
        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function (data) {
                    const checked = String(inventarioSeleccionadoId) === String(data.idInventario) ? 'checked' : '';
                    return `<input type="radio" class="reporte-seleccion" name="reporteInventarioSeleccionado" value="${data.idInventario}" ${checked}>`;
                }
            },
            { data: 'idInventario' },
            { data: 'programaEstudio.nombre', render: function (data) { return formatearTexto(data); } },
            { data: 'sala.nombre', render: function (data) { return formatearTexto(data); } },
            { data: 'serie', render: function (data, type, row) { return formatearTexto(`${data || ''}-${row.numero || ''}`); } },
            { data: 'fechaEntrega', render: function (data) { return data ? new Date(data).toLocaleDateString('es-PE') : 'S/M'; } },
            { data: 'st_inventario', render: function (data) { return formatearTexto(data); } },
            { data: 'coordinadorArea', render: function (data) { return formatearTexto(data ? `${data.nombre} ${data.apellido}`.trim() : ''); } }
        ],
        language: {
            emptyTable: 'No hay inventarios para este filtro.',
            zeroRecords: 'No se encontraron resultados.'
        }
    });

    function cargarProgramas() {
        $.get(window.urlListarProgramas, function (response) {
            const select = $('#programaReporte');
            select.empty().append('<option value="">Seleccione un programa</option>');

            const programas = response.listar || [];
            programas.forEach(function (programa) {
                select.append(`<option value="${programa.idProgramaEstudio}">${programa.nombre}</option>`);
            });

            if (programas.length === 1) {
                select.val(String(programas[0].idProgramaEstudio));
                cargarSalas(programas[0].idProgramaEstudio);
            } else {
                cargarSalas('');
            }

            actualizarTituloReporte();
            listarInventarios();
        });
    }

    function cargarSalas(idPrograma) {
        const select = $('#salaReporte');
        select.empty().append('<option value="">Seleccione una sala</option>');

        if (!idPrograma) {
            table.clear().draw();
            return;
        }

        $.get(window.urlListarSalas, { id_programa_estudio: idPrograma }, function (response) {
            (response.listar || []).forEach(function (sala) {
                select.append(`<option value="${sala.idSala}">${sala.nombre}</option>`);
            });
        });
    }

    function actualizarTituloReporte() {
        const programa = $('#programaReporte option:selected').text();
        const sala = $('#salaReporte option:selected').text();

        const programaLabel = programa && programa !== 'Seleccione un programa' ? programa : 'Todos los programas';
        const salaLabel = sala && sala !== 'Seleccione una sala' ? sala : 'Todas las salas';

        $('#reporteSubtitulo').text(`${programaLabel} · ${salaLabel}`);
    }

    function actualizarSeleccionReporte() {
        $('.reporte-seleccion').each(function () {
            const valor = $(this).val();
            $(this).prop('checked', String(inventarioSeleccionadoId) === String(valor));
        });

        $('#dtReporteInventario tbody tr').each(function () {
            const rowId = $(this).attr('id');
            $(this).toggleClass('table-active', String(inventarioSeleccionadoId) === String(rowId));
        });
    }

    function listarInventarios() {
        const idPrograma = $('#programaReporte').val();
        const idSala = $('#salaReporte').val();

        $.get(window.urlListarInventarios, {
            id_programa_estudio: idPrograma || undefined,
            id_sala: idSala || undefined
        }, function (response) {
            table.clear().rows.add(response.listar || []).draw();
            if (inventarioSeleccionadoId && !response.listar.some(item => String(item.idInventario) === String(inventarioSeleccionadoId))) {
                inventarioSeleccionadoId = null;
            }
            actualizarSeleccionReporte();
            actualizarTituloReporte();
        }).fail(function () {
            table.clear().draw();
            actualizarSeleccionReporte();
            actualizarTituloReporte();
        });
    }

    $('#programaReporte').on('change', function () {
        const idPrograma = $(this).val();
        inventarioSeleccionadoId = null;
        cargarSalas(idPrograma);
        listarInventarios();
    });

    $('#salaReporte').on('change', function () {
        inventarioSeleccionadoId = null;
        listarInventarios();
        actualizarTituloReporte();
    });

    $('#dtReporteInventario tbody').on('change', '.reporte-seleccion', function () {
        inventarioSeleccionadoId = $(this).val();
        actualizarSeleccionReporte();
    });

    $('#btnExportarExcel').on('click', function () {
        const idPrograma = $('#programaReporte').val();
        const idSala = $('#salaReporte').val();
        const url = new URL(window.urlExportarExcel, window.location.origin);

        if (idPrograma) url.searchParams.set('id_programa_estudio', idPrograma);
        if (idSala) url.searchParams.set('id_sala', idSala);
        if (inventarioSeleccionadoId) url.searchParams.set('id_inventario', inventarioSeleccionadoId);

        window.location.href = url.toString();
    });

    $('#btnImprimirReporte').on('click', function () {
        const idPrograma = $('#programaReporte').val();
        const idSala = $('#salaReporte').val();
        const url = new URL(window.urlImprimirReporte, window.location.origin);

        if (idPrograma) url.searchParams.set('id_programa_estudio', idPrograma);
        if (idSala) url.searchParams.set('id_sala', idSala);
        if (inventarioSeleccionadoId) url.searchParams.set('id_inventario', inventarioSeleccionadoId);

        window.open(url.toString(), '_blank');
    });

    cargarProgramas();
});
