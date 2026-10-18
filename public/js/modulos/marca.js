$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalMarca = new bootstrap.Modal(document.getElementById('agregarMarca'));
    const btnNuevoMarca = document.querySelector('[data-bs-target="#agregarMarca"]');

    if (btnNuevoMarca) {
        btnNuevoMarca.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarMarca');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtMarca').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[2, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idMarca' },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idMarca', orderable: false, render: function (id) {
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

    function listarMarcas() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idMarca').val('');
        $('#nombreMarca').val('');
        $('#btnGuardarMarca').text('Guardar');
    }

    $('#frmMarca').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idMarca').val();
        const nombre = $('#nombreMarca').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la marca es obligatorio.');
            return;
        }

        const payload = { nombre };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idMarca = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalMarca);
                limpiarFormulario();
                listarMarcas();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la marca.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtMarca tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_marca: id }, function (response) {
            $('#idMarca').val(response.marca.idMarca);
            $('#nombreMarca').val(response.marca.nombre);
            $('#btnGuardarMarca').text('Actualizar');
            modalMarca.show();
        });
    });

    $('#dtMarca tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        Mconfirmar('Eliminar marca', '¿Deseas desactivar esta marca?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_marca: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Marca desactivada.');
                    listarMarcas();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarMarca').on('hidden.bs.modal', limpiarFormulario);
    listarMarcas();
});
