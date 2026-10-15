$(document).ready(function () {
    const modalTipo = new bootstrap.Modal(document.getElementById('agregarTipo'));
    const table = $('#dtTipo').DataTable({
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
            { data: 'idTipo' },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idTipo', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function listarTipos() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idTipo').val('');
        $('#nombreTipo').val('');
        $('#btnGuardarTipo').text('Guardar');
    }

    $('#frmTipo').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idTipo').val();
        const nombre = $('#nombreTipo').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del tipo es obligatorio.');
            return;
        }

        const payload = { nombre };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                modalTipo.hide();
                limpiarFormulario();
                listarTipos();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el tipo.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtTipo tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_tipo: id }, function (response) {
            $('#idTipo').val(response.tipo.idTipo);
            $('#nombreTipo').val(response.tipo.nombre);
            $('#btnGuardarTipo').text('Actualizar');
            modalTipo.show();
        });
    });

    $('#dtTipo tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar tipo', '¿Deseas desactivar este tipo?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_tipo: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Tipo desactivado.');
                    listarTipos();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarTipo').on('hidden.bs.modal', limpiarFormulario);
    listarTipos();
});
