$(document).ready(function () {
    const table = $('#dtReporteInventario').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        columns: [
            { data: 'idInventario' },
            { data: 'programaEstudio.nombre', render: function (data) { return data || '—'; } },
            { data: 'sala.nombre', render: function (data) { return data || '—'; } },
            { data: 'serie', render: function (data, type, row) { return `${data || ''}-${row.numero || ''}`; } },
            { data: 'fechaEntrega', render: function (data) { return data ? new Date(data).toLocaleDateString('es-PE') : '—'; } },
            { data: 'st_inventario', render: function (data) { return data || '—'; } },
            { data: 'coordinadorArea', render: function (data) { return data ? `${data.nombre} ${data.apellido}`.trim() : '—'; } }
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

    function listarInventarios() {
        const idPrograma = $('#programaReporte').val();
        const idSala = $('#salaReporte').val();

        $.get(window.urlListarInventarios, {
            id_programa_estudio: idPrograma || undefined,
            id_sala: idSala || undefined
        }, function (response) {
            table.clear().rows.add(response.listar || []).draw();
            actualizarTituloReporte();
        }).fail(function () {
            table.clear().draw();
            actualizarTituloReporte();
        });
    }

    $('#programaReporte').on('change', function () {
        const idPrograma = $(this).val();
        cargarSalas(idPrograma);
        listarInventarios();
    });

    $('#salaReporte').on('change', function () {
        listarInventarios();
        actualizarTituloReporte();
    });

    $('#btnExportarExcel').on('click', function () {
        const idPrograma = $('#programaReporte').val();
        const idSala = $('#salaReporte').val();
        const url = new URL(window.urlExportarExcel, window.location.origin);

        if (idPrograma) url.searchParams.set('id_programa_estudio', idPrograma);
        if (idSala) url.searchParams.set('id_sala', idSala);

        window.location.href = url.toString();
    });

    $('#btnImprimirReporte').on('click', function () {
        window.print();
    });

    cargarProgramas();
});
