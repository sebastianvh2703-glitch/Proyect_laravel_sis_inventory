$(document).ready(function () {
    const puedeAdministrarInstituciones = !!window.puedeAdministrarInstituciones;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarInstitucion').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarInstitucion').text(texto);
    };
    const modalInstitucion = new bootstrap.Modal(document.getElementById('agregarInstitucion'));
    const modalDetalleInstitucion = new bootstrap.Modal(document.getElementById('detalleInstitucion'));
    const $contenedorInstituciones = $('#institucionDataTableShell');
    const $estadoListaInstituciones = $('#estadoTablaInstituciones');
    const $mensajeListaInstituciones = $('#mensajeTablaInstituciones');
    const $reintentarListaInstituciones = $('#reintentarTablaInstituciones');
    const $filtroEstadoInstitucion = $('#filtroEstadoInstitucion');
    const $limpiarFiltroInstitucion = $('#limpiarFiltroInstitucion');

    function escaparHtml(valor) {
        const elemento = document.createElement('span');
        elemento.textContent = valor == null ? '' : String(valor);
        return elemento.innerHTML;
    }

    function actualizarEstadoListaInstituciones(estado, contexto = {}) {
        $estadoListaInstituciones.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaInstituciones.find('.estructura-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaInstituciones.prop('hidden', estado !== 'error');
        $contenedorInstituciones.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaInstituciones.addClass('is-loading');
            $mensajeListaInstituciones.text(contexto.tieneFilas ? 'Actualizando instituciones…' : 'Cargando instituciones…');
        } else if (estado === 'empty') {
            $estadoListaInstituciones.addClass('is-empty');
            $mensajeListaInstituciones.text('No hay instituciones disponibles.');
        } else if (estado === 'error') {
            $estadoListaInstituciones.addClass('is-error');
            $mensajeListaInstituciones.text(contexto.tieneFilas
                ? 'No se pudieron actualizar las instituciones. Se conservan los datos anteriores.'
                : 'No se pudieron cargar las instituciones. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaInstituciones.prop('hidden', true);
            $mensajeListaInstituciones.text('');
        }
    }

    const controladorCargaInstituciones = crearControladorCargaDataTable(actualizarEstadoListaInstituciones);
    const table = crearDataTable('#dtInstitucion', {
        autoWidth: false,
        order: [[4, 'asc'], [0, 'desc']],
        language: { emptyTable: '' },
        columns: [
            { data: 'idInstitucion', className: 'col-centro col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + escaparHtml(data) + '</span>' : data;
            } },
            { data: 'ruc', render: function (data) { return escaparHtml(data || 'Sin RUC'); } },
            { data: 'nombre', className: 'col-principal', render: function (data, type) {
                if (type !== 'display') return data || '';
                return '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="tabla-texto">' + escaparHtml(data || 'Sin nombre') + '</span></span>';
            } },
            { data: 'director', render: function (data) { return escaparHtml(data || 'Sin director'); } },
            { data: 'st_registro', className: 'col-centro col-estado', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type === 'filter') return activo ? 'Activo' : 'Inactivo';
                if (type !== 'display') return activo ? 0 : 1;
                return TablaEstandar.badgeEstado(activo ? 'Activo' : 'Inactivo');
            } },
            { data: 'idInstitucion', className: 'col-centro col-acciones', orderable: false, render: function (id) {
                if (!puedeAdministrarInstituciones) return '';
                return `
                    <div class="acciones-fila">
                        <button type="button" class="btn accion-fila accion-fila--ver btnVerInstitucion" data-id="${escaparHtml(id)}" title="Ver detalle" aria-label="Ver detalle de institución ${escaparHtml(id)}"><i class="bi bi-eye" aria-hidden="true"></i></button>
                        <button type="button" class="btn accion-fila accion-fila--editar btnEditar" data-id="${escaparHtml(id)}" title="Editar" aria-label="Editar institución ${escaparHtml(id)}"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="btn accion-fila accion-fila--desactivar btnEliminar" data-id="${escaparHtml(id)}" title="Desactivar" aria-label="Desactivar institución ${escaparHtml(id)}"><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                    </div>`;
            } }
        ]
    });

    TablaEstandar.plegable(table, $contenedorInstituciones[0], [
        [0, 70, 'ID'], [1, 105, 'RUC'], [3, 125, 'Director'], [4, 88, 'Estado']
    ], { anchosMinimos: { 2: 180, 5: 110 } });
    window.configurarDetalleAccesibleTabla?.(table, 'instituciones');

    $filtroEstadoInstitucion.on('change', function () {
        const valor = $(this).val();
        const filtro = valor ? '^' + $.fn.dataTable.util.escapeRegex(valor) + '$' : '';
        table.column(4).search(filtro, true, false).draw();
        $limpiarFiltroInstitucion.prop('hidden', !$(this).val());
    });

    $limpiarFiltroInstitucion.on('click', function () {
        $filtroEstadoInstitucion.val('');
        table.column(4).search('').draw();
        $(this).prop('hidden', true);
    });

    function listarInstituciones() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaInstituciones.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaInstituciones.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaInstituciones.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaInstituciones.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaInstituciones.on('click', listarInstituciones);

    function limpiarFormulario() {
        $('#idInstitucion').val('');
        $('#rucInstitucion').val('');
        $('#nombreInstitucion').val('');
        $('#fundadoEnInstitucion').val('');
        $('#directorInstitucion').val('');
        $('#telefonoInstitucion').val('');
        $('#emailInstitucion').val('');
        $('#direccionInstitucion').val('');
        $('#sitioWebInstitucion').val('');
        $('#misionInstitucion').val('');
        $('#visionInstitucion').val('');
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarInstitucionLabel').text('Nueva institución');
        $('#subtituloInstitucionModal').text('Registre la identificación y los datos de contacto institucionales.');
    }

    $('#frmInstitucion').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idInstitucion').val();
        if (!puedeAdministrarInstituciones) {
            mostrarNotyf('error', 'Solo el Administrador puede modificar instituciones.');
            return;
        }
        const ruc = $('#rucInstitucion').val().trim();
        const nombre = $('#nombreInstitucion').val().trim();
        const fundadoEn = $('#fundadoEnInstitucion').val();
        const director = $('#directorInstitucion').val().trim();
        const telefono = $('#telefonoInstitucion').val().trim();
        const email = $('#emailInstitucion').val().trim();
        const direccion = $('#direccionInstitucion').val().trim();
        const sitioWeb = $('#sitioWebInstitucion').val().trim();
        const mision = $('#misionInstitucion').val().trim();
        const vision = $('#visionInstitucion').val().trim();

        if (!ruc) {
            mostrarNotyf('warning', 'El RUC es obligatorio.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la institución es obligatorio.');
            return;
        }

        const payload = {
            ruc,
            nombre,
            fundadoEn: fundadoEn || null,
            director: director || null,
            telefono: telefono || null,
            email: email || null,
            direccion: direccion || null,
            sitioWeb: sitioWeb || null,
            mision: mision || null,
            vision: vision || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalInstitucion);
                limpiarFormulario();
                listarInstituciones();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la institución.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtInstitucion tbody').on('click', '.btnEditar', function () {
        if (!puedeAdministrarInstituciones) return;
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_institucion: id }, function (response) {
            const institucion = response.institucion;
            $('#idInstitucion').val(institucion.idInstitucion);
            $('#rucInstitucion').val(institucion.ruc || '');
            $('#nombreInstitucion').val(institucion.nombre || '');
            $('#fundadoEnInstitucion').val(institucion.fundadoEn || '');
            $('#directorInstitucion').val(institucion.director || '');
            $('#telefonoInstitucion').val(institucion.telefono || '');
            $('#emailInstitucion').val(institucion.email || '');
            $('#direccionInstitucion').val(institucion.direccion || '');
            $('#sitioWebInstitucion').val(institucion.sitioWeb || '');
            $('#misionInstitucion').val(institucion.mision || '');
            $('#visionInstitucion').val(institucion.vision || '');
            actualizarEtiquetaGuardar('Actualizar');
            $('#agregarInstitucionLabel').text('Editar institución');
            $('#subtituloInstitucionModal').text('Revise y actualice los datos institucionales.');
            modalInstitucion.show();
        });
    });

    $('#dtInstitucion tbody').on('click', '.btnVerInstitucion', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_institucion: id })
            .done(function (response) {
                const institucion = response?.institucion;
                if (!institucion) {
                    mostrarNotyf('error', 'No se pudo consultar el detalle de la institución.');
                    return;
                }
                const mostrar = (selector, valor) => $(selector).text(valor == null || valor === '' ? '—' : valor);
                mostrar('#detalleInstitucionNombre', institucion.nombre);
                mostrar('#detalleInstitucionRuc', institucion.ruc);
                mostrar('#detalleInstitucionFundacion', institucion.fundadoEn);
                mostrar('#detalleInstitucionDirector', institucion.director);
                mostrar('#detalleInstitucionTelefono', institucion.telefono);
                mostrar('#detalleInstitucionEmail', institucion.email);
                mostrar('#detalleInstitucionDireccion', institucion.direccion);
                mostrar('#detalleInstitucionWeb', institucion.sitioWeb);
                mostrar('#detalleInstitucionMision', institucion.mision);
                mostrar('#detalleInstitucionVision', institucion.vision);
                $('#detalleInstitucionEstado').html(TablaEstandar.badgeEstado(institucion.st_registro === true || institucion.st_registro === 1 || institucion.st_registro === '1' ? 'Activo' : 'Inactivo'));
                modalDetalleInstitucion.show();
            })
            .fail(function () {
                mostrarNotyf('error', 'No se pudo consultar el detalle de la institución.');
            });
    });

    $('#dtInstitucion tbody').on('click', '.btnEliminar', function () {
        if (!puedeAdministrarInstituciones) return;
        const id = $(this).data('id');
        Mconfirmar('Eliminar institución', '¿Deseas desactivar esta institución?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_institucion: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Institución desactivada.');
                    listarInstituciones();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarInstitucion').on('hidden.bs.modal', limpiarFormulario);
    listarInstituciones();
});
