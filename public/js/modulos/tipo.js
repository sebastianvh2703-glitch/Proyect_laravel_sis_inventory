$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalTipo = new bootstrap.Modal(document.getElementById('agregarTipo'));
    const btnNuevoTipo = document.querySelector('[data-bs-target="#agregarTipo"]');

    if (btnNuevoTipo) {
        btnNuevoTipo.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarTipo');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const $contenedorTipos = $('#tipoDataTableShell');
    const $estadoListaTipos = $('#estadoTablaTipos');
    const $mensajeListaTipos = $('#mensajeTablaTipos');
    const $reintentarListaTipos = $('#reintentarTablaTipos');

    function actualizarEstadoListaTipos(estado, contexto = {}) {
        $estadoListaTipos.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaTipos.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaTipos.prop('hidden', estado !== 'error');
        $contenedorTipos.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaTipos.addClass('is-loading');
            $mensajeListaTipos.text(contexto.tieneFilas ? 'Actualizando tipos…' : 'Cargando tipos…');
        } else if (estado === 'empty') {
            $estadoListaTipos.addClass('is-empty');
            $mensajeListaTipos.text('No hay tipos disponibles.');
        } else if (estado === 'error') {
            $estadoListaTipos.addClass('is-error');
            $mensajeListaTipos.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los tipos. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los tipos. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaTipos.prop('hidden', true);
            $mensajeListaTipos.text('');
        }
    }

    const controladorCargaTipos = crearControladorCargaDataTable(actualizarEstadoListaTipos);
    const table = crearDataTable('#dtTipo', {
        order: [[2, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
        columns: [
            { data: 'idTipo' },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idTipo', orderable: false, render: function (id) {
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

    function listarTipos() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaTipos.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaTipos.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaTipos.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaTipos.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaTipos.on('click', listarTipos);

    function limpiarFormulario() {
        $('#idTipo').val('');
        $('#nombreTipo').val('');
        $('#btnGuardarTipo').text('Guardar');
    }

    $('#frmTipo').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idTipo').val();
        const nombre = $('#nombreTipo').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del tipo es obligatorio.');
            return;
        }

        const payload = { nombre };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idTipo = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalTipo);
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
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_tipo: id }, function (response) {
            $('#idTipo').val(response.tipo.idTipo);
            $('#nombreTipo').val(response.tipo.nombre);
            $('#btnGuardarTipo').text('Actualizar');
            modalTipo.show();
        });
    });

    $('#dtTipo tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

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
