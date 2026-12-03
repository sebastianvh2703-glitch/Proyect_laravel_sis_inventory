$(document).ready(function () {
    const puedeAdministrarInstituciones = !!window.puedeAdministrarInstituciones;
    const modalInstitucion = new bootstrap.Modal(document.getElementById('agregarInstitucion'));
    const $contenedorInstituciones = $('#institucionDataTableShell');
    const $estadoListaInstituciones = $('#estadoTablaInstituciones');
    const $mensajeListaInstituciones = $('#mensajeTablaInstituciones');
    const $reintentarListaInstituciones = $('#reintentarTablaInstituciones');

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
        order: [[4, 'asc'], [0, 'desc']],
        scrollX: true,
        language: { emptyTable: '' },
        columns: [
            { data: 'idInstitucion' },
            { data: 'ruc', render: function (data) { return data || 'Sin RUC'; } },
            { data: 'nombre' },
            { data: 'director', render: function (data) { return data || 'Sin director'; } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idInstitucion', orderable: false, render: function (id) {
                if (!puedeAdministrarInstituciones) return '';
                return `
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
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
        $('#btnGuardarInstitucion').text('Guardar');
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
            $('#btnGuardarInstitucion').text('Actualizar');
            modalInstitucion.show();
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
