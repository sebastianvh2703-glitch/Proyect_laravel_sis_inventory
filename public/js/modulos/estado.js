$(document).ready(function () {
    const modalEstado = new bootstrap.Modal(document.getElementById('agregarEstado'));
    const table = $('#dtEstado').DataTable({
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
            { data: 'idEstado' },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idEstado', orderable: false, render: function (id) {
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function listarEstados() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idEstado').val('');
        $('#nombreEstado').val('');
        $('#btnGuardarEstado').text('Guardar');
    }

    $('#frmEstado').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idEstado').val();
        const nombre = $('#nombreEstado').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del estado es obligatorio.');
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
                modalEstado.hide();
                limpiarFormulario();
                listarEstados();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el estado.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtEstado tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_estado: id }, function (response) {
            $('#idEstado').val(response.estado.idEstado);
            $('#nombreEstado').val(response.estado.nombre);
            $('#btnGuardarEstado').text('Actualizar');
            modalEstado.show();
        });
    });

    $('#dtEstado tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar estado', '¿Deseas desactivar este estado?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_estado: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Estado desactivado.');
                    listarEstados();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarEstado').on('hidden.bs.modal', limpiarFormulario);
    listarEstados();
});
