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
    const $contenedorRoles = $('#rolDataTableShell');
    const $estadoListaRoles = $('#estadoTablaRoles');
    const $mensajeListaRoles = $('#mensajeTablaRoles');
    const $reintentarListaRoles = $('#reintentarTablaRoles');

    function actualizarEstadoListaRoles(estado, contexto = {}) {
        $estadoListaRoles.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaRoles.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaRoles.prop('hidden', estado !== 'error');
        $contenedorRoles.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaRoles.addClass('is-loading');
            $mensajeListaRoles.text(contexto.tieneFilas ? 'Actualizando roles…' : 'Cargando roles…');
        } else if (estado === 'empty') {
            $estadoListaRoles.addClass('is-empty');
            $mensajeListaRoles.text('No hay roles disponibles.');
        } else if (estado === 'error') {
            $estadoListaRoles.addClass('is-error');
            $mensajeListaRoles.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los roles. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los roles. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaRoles.prop('hidden', true);
            $mensajeListaRoles.text('');
        }
    }

    const estaActivo = valor => valor === true || valor === 1 || valor === '1';
    const esc = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const controladorCargaRoles = crearControladorCargaDataTable(actualizarEstadoListaRoles);
    const table = crearDataTable('#dtRol', {
        order: [[3, 'asc'], [0, 'desc']],
        autoWidth: false,
        initComplete: function () { document.querySelector('#rolDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar rol'); },
        language: { emptyTable: '' },
        columns: [
            { data: 'idRol', className: 'col-centro col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + esc(data) + '</span>' : data;
            } },
            { data: 'nombreRol', className: 'col-principal', render: function (data, type) {
                return type === 'display' ? '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="tabla-texto">' + esc(data) + '</span></span>' : esc(data);
            } },
            { data: 'descripcion', render: function (data) {
                return data || 'Sin descripción';
            } },
            { data: 'st_registro', className: 'col-centro col-estado', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idRol', orderable: false, className: 'col-centro col-acciones', render: function (id, type, row) {
                if (!puedeEditar) return '<span class="texto-suave">Solo lectura</span>';
                const activo = estaActivo(row.st_registro);
                return TablaEstandar.grupo([
                    TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: 'Editar', variante: 'editar', motivo: activo ? '' : 'Active el registro para editarlo' }),
                    TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activo ? 'x-circle' : 'check-circle', texto: activo ? 'Desactivar' : 'Activar', variante: activo ? 'desactivar' : 'activar' })
                ]);
            } }
        ]
    });

    TablaEstandar.plegable(table, document.getElementById('rolDataTableShell'), [[2, 720, 'Descripción'], [0, 560, 'ID'], [3, 440, 'Estado']]);

    const filtroEstado = document.getElementById('filtroEstadoRol');
    const limpiarFiltros = document.getElementById('limpiarFiltrosRol');
    function aplicarFiltros() {
        table.column(3).search(crearFiltroExactoDataTable(filtroEstado.value, fila => estaActivo(fila.st_registro) ? 'activo' : 'inactivo'));
        table.draw();
        limpiarFiltros.hidden = !filtroEstado.value;
    }
    filtroEstado.addEventListener('change', aplicarFiltros);
    limpiarFiltros.addEventListener('click', () => { filtroEstado.value = ''; table.search(''); aplicarFiltros(); });

    function listarRoles() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaRoles.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaRoles.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaRoles.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaRoles.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaRoles.on('click', listarRoles);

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
