$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalEstado = new bootstrap.Modal(document.getElementById('agregarEstado'));
    const btnNuevoEstado = document.querySelector('[data-bs-target="#agregarEstado"]');

    if (btnNuevoEstado) {
        btnNuevoEstado.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarEstado');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtEstado').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[2, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idEstado' },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idEstado', orderable: false, render: function (id) {
                if (!puedeEditar) {
                    return '<span class="text-muted small">Solo lectura</span>';
                }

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
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idEstado').val();
        const nombre = $('#nombreEstado').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del estado es obligatorio.');
            return;
        }

        const payload = { nombre };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idEstado = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalEstado);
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
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_estado: id }, function (response) {
            $('#idEstado').val(response.estado.idEstado);
            $('#nombreEstado').val(response.estado.nombre);
            $('#btnGuardarEstado').text('Actualizar');
            modalEstado.show();
        });
    });

    $('#dtEstado tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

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
