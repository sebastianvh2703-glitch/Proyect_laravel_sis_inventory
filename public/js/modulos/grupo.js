$(document).ready(function () {
    const modalGrupo = new bootstrap.Modal(document.getElementById('agregarGrupo'));
    const table = $('#dtGrupo').DataTable({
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
            { data: 'idGrupo' },
            { data: 'sala.nombre', render: function (data) { return data || '—'; } },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idGrupo', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function llenarSelectSalas() {
        return $.get(window.urlListarSalas, function (response) {
            const select = $('#idSalaGrupo');
            select.empty().append('<option value="">Seleccione una sala</option>');
            (response.listar || []).forEach(function (sala) {
                select.append(`<option value="${sala.idSala}">${sala.nombre}</option>`);
            });
        });
    }

    function listarGrupos() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idGrupo').val('');
        $('#idSalaGrupo').val('');
        $('#nombreGrupo').val('');
        $('#observacionGrupo').val('');
        $('#btnGuardarGrupo').text('Guardar');
    }

    $('#frmGrupo').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idGrupo').val();
        const idSala = $('#idSalaGrupo').val();
        const nombre = $('#nombreGrupo').val().trim();
        const observacion = $('#observacionGrupo').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del grupo es obligatorio.');
            return;
        }

        const payload = { idSala, nombre, observacion };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                modalGrupo.hide();
                limpiarFormulario();
                listarGrupos();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el grupo.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtGrupo tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_grupo: id }, function (response) {
            const grupo = response.grupo;
            $('#idGrupo').val(grupo.idGrupo);
            $('#idSalaGrupo').val(grupo.idSala || '');
            $('#nombreGrupo').val(grupo.nombre);
            $('#observacionGrupo').val(grupo.observacion || '');
            $('#btnGuardarGrupo').text('Actualizar');
            modalGrupo.show();
        });
    });

    $('#dtGrupo tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar grupo', '¿Deseas desactivar este grupo?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_grupo: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Grupo desactivado.');
                    listarGrupos();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarGrupo').on('hidden.bs.modal', limpiarFormulario);
    $.when(llenarSelectSalas()).then(listarGrupos);
});
