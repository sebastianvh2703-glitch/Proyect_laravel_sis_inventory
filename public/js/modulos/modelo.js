$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const modalModelo = new bootstrap.Modal(document.getElementById('agregarModelo'));
    const btnNuevoModelo = document.querySelector('[data-bs-target="#agregarModelo"]');

    if (btnNuevoModelo) {
        btnNuevoModelo.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarModelo');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const $contenedorModelos = $('#modeloDataTableShell');
    const $estadoListaModelos = $('#estadoTablaModelos');
    const $mensajeListaModelos = $('#mensajeTablaModelos');
    const $reintentarListaModelos = $('#reintentarTablaModelos');

    function actualizarEstadoListaModelos(estado, contexto = {}) {
        $estadoListaModelos.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaModelos.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaModelos.prop('hidden', estado !== 'error');
        $contenedorModelos.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaModelos.addClass('is-loading');
            $mensajeListaModelos.text(contexto.tieneFilas ? 'Actualizando modelos…' : 'Cargando modelos…');
        } else if (estado === 'empty') {
            $estadoListaModelos.addClass('is-empty');
            $mensajeListaModelos.text('No hay modelos disponibles.');
        } else if (estado === 'error') {
            $estadoListaModelos.addClass('is-error');
            $mensajeListaModelos.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los modelos. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los modelos. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaModelos.prop('hidden', true);
            $mensajeListaModelos.text('');
        }
    }

    const controladorCargaModelos = crearControladorCargaDataTable(actualizarEstadoListaModelos);
    const table = crearDataTable('#dtModelo', {
        order: [[3, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
        columns: [
            { data: 'idModelo' },
            { data: 'marca.nombre', render: function (data) {
                return data || 'S/M';
            } },
            { data: 'nombre' },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idModelo', orderable: false, render: function (id) {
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

    function cargarMarcas() {
        return $.get(window.urlListarMarcas, function (response) {
            const select = $('#idMarcaModelo');
            select.empty().append('<option value="">Seleccione una marca</option>');
            (response.listar || []).forEach(function (marca) {
                select.append(`<option value="${marca.idMarca}">${marca.nombre}</option>`);
            });
        });
    }

    function listarModelos() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaModelos.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaModelos.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaModelos.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaModelos.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaModelos.on('click', listarModelos);

    function limpiarFormulario() {
        $('#idModelo').val('');
        $('#idMarcaModelo').val('');
        $('#nombreModelo').val('');
        $('#btnGuardarModelo').text('Guardar');
    }

    $('#frmModelo').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idModelo').val();
        const idMarca = $('#idMarcaModelo').val();
        const nombre = $('#nombreModelo').val().trim();

        if (!idMarca) {
            mostrarNotyf('warning', 'Debe seleccionar una marca.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del modelo es obligatorio.');
            return;
        }

        const payload = { idMarca, nombre };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idModelo = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalModelo);
                limpiarFormulario();
                listarModelos();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el modelo.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtModelo tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_modelo: id }, function (response) {
            const modelo = response.modelo;
            $('#idModelo').val(modelo.idModelo);
            $('#idMarcaModelo').val(modelo.idMarca);
            $('#nombreModelo').val(modelo.nombre);
            $('#btnGuardarModelo').text('Actualizar');
            modalModelo.show();
        });
    });

    $('#dtModelo tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        Mconfirmar('Eliminar modelo', '¿Deseas desactivar este modelo?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_modelo: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Modelo desactivado.');
                    listarModelos();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarModelo').on('hidden.bs.modal', limpiarFormulario);
    cargarMarcas().always(listarModelos);
});
