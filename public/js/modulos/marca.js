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
    const $contenedorMarcas = $('#marcaDataTableShell');
    const $estadoListaMarcas = $('#estadoTablaMarcas');
    const $mensajeListaMarcas = $('#mensajeTablaMarcas');
    const $reintentarListaMarcas = $('#reintentarTablaMarcas');

    function actualizarEstadoListaMarcas(estado, contexto = {}) {
        $estadoListaMarcas.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaMarcas.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaMarcas.prop('hidden', estado !== 'error');
        $contenedorMarcas.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaMarcas.addClass('is-loading');
            $mensajeListaMarcas.text(contexto.tieneFilas ? 'Actualizando marcas…' : 'Cargando marcas…');
        } else if (estado === 'empty') {
            $estadoListaMarcas.addClass('is-empty');
            $mensajeListaMarcas.text('No hay marcas disponibles.');
        } else if (estado === 'error') {
            $estadoListaMarcas.addClass('is-error');
            $mensajeListaMarcas.text(contexto.tieneFilas
                ? 'No se pudieron actualizar las marcas. Se conservan los datos anteriores.'
                : 'No se pudieron cargar las marcas. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaMarcas.prop('hidden', true);
            $mensajeListaMarcas.text('');
        }
    }

    const controladorCargaMarcas = crearControladorCargaDataTable(actualizarEstadoListaMarcas);
    const table = crearDataTable('#dtMarca', {
        order: [[2, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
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
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaMarcas.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaMarcas.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaMarcas.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaMarcas.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaMarcas.on('click', listarMarcas);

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
