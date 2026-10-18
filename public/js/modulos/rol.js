$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalRol = new bootstrap.Modal(document.getElementById('agregarRol'));
    const btnNuevoRol = document.querySelector('[data-bs-target="#agregarRol"]');

    if (btnNuevoRol) {
        btnNuevoRol.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarRol');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtRol').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[3, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idRol' },
            { data: 'nombreRol' },
            { data: 'descripcion', render: function (data) {
                return data || 'Sin descripción';
            } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idRol', orderable: false, render: function (id) {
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

    function listarRoles() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idRol').val('');
        $('#nombreRol').val('');
        $('#descripcionRol').val('');
        $('#btnGuardarRol').text('Guardar');
    }

    $('#frmRol').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idRol').val();
        const nombreRol = $('#nombreRol').val().trim();
        const descripcion = $('#descripcionRol').val().trim();

        if (!nombreRol) {
            mostrarNotyf('warning', 'El nombre del rol es obligatorio.');
            return;
        }

        const payload = { nombreRol, descripcion };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idRol = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalRol);
                limpiarFormulario();
                listarRoles();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el rol.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtRol tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_rol: id }, function (response) {
            const rol = response.rol;
            $('#idRol').val(rol.idRol);
            $('#nombreRol').val(rol.nombreRol);
            $('#descripcionRol').val(rol.descripcion || '');
            $('#btnGuardarRol').text('Actualizar');
            modalRol.show();
        });
    });

    $('#dtRol tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        Mconfirmar('Eliminar rol', '¿Deseas desactivar este rol?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_rol: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Rol desactivado.');
                    listarRoles();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarRol').on('hidden.bs.modal', limpiarFormulario);
    listarRoles();
});
