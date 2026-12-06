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

    const estaActivo = valor => valor === true || valor === 1 || valor === '1';
    const esc = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const controladorCargaMarcas = crearControladorCargaDataTable(actualizarEstadoListaMarcas);
    const table = crearDataTable('#dtMarca', {
        order: [[2, 'asc'], [0, 'desc']],
        autoWidth: false,
        initComplete: function () { document.querySelector('#marcaDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar marca'); },
        language: { emptyTable: '' },
        columns: [
            { data: 'idMarca', className: 'col-centro col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + esc(data) + '</span>' : data;
            } },
            { data: 'nombre', className: 'col-principal', render: function (data, type) {
                return type === 'display' ? '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="tabla-texto">' + esc(data) + '</span></span>' : esc(data);
            } },
            { data: 'st_registro', className: 'col-centro col-estado', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idMarca', orderable: false, className: 'col-centro col-acciones', render: function (id, type, row) {
                if (!puedeEditar) return '<span class="texto-suave">Solo lectura</span>';
                const activo = estaActivo(row.st_registro);
                return TablaEstandar.grupo([
                    TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: 'Editar', variante: 'editar', motivo: activo ? '' : 'Active el registro para editarlo' }),
                    TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activo ? 'x-circle' : 'check-circle', texto: activo ? 'Desactivar' : 'Activar', variante: activo ? 'desactivar' : 'activar' })
                ]);
            } }
        ]
    });

    TablaEstandar.plegable(table, document.getElementById('marcaDataTableShell'), [[0, 520, 'ID'], [2, 440, 'Estado']]);

    const filtroEstado = document.getElementById('filtroEstadoMarca');
    const limpiarFiltros = document.getElementById('limpiarFiltrosMarca');
    function aplicarFiltros() {
        table.column(2).search(crearFiltroExactoDataTable(filtroEstado.value, fila => estaActivo(fila.st_registro) ? 'activo' : 'inactivo'));
        table.draw();
        limpiarFiltros.hidden = !filtroEstado.value;
    }
    filtroEstado.addEventListener('change', aplicarFiltros);
    limpiarFiltros.addEventListener('click', () => { filtroEstado.value = ''; table.search(''); aplicarFiltros(); });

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
