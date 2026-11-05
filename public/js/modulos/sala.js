$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const escaparHtml = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    };
    const modalSala = new bootstrap.Modal(document.getElementById('agregarSala'));
    const modalDetalleSala = new bootstrap.Modal(document.getElementById('detalleSala'));
    const btnNuevaSala = document.querySelector('[data-bs-target="#agregarSala"]');

    if (btnNuevaSala) {
        btnNuevaSala.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarSala');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtSala').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        order: [[4, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idSala' },
            { data: 'programaEstudio', render: function (data, type, row) {
                const programa = data?.nombre || row?.programaEstudio?.nombre || row?.programa_estudio?.nombre || row?.programaEstudioNombre || 'No asignado';
                return escaparHtml(programa);
            } },
            { data: 'nombre', render: function (data) { return escaparHtml(data || 'Sin nombre'); } },
            { data: 'ubicacion', render: function (data) { return escaparHtml(data || 'Sin ubicación'); } },
            { data: 'st_registro', render: function (data, type) {
                const activo = data === true || data === 1 || data === '1';
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idSala', orderable: false, render: function (id, type, row) {
                const verBtn = `<button type="button" class="btn btn-sm btn-outline-info btnVerSala" data-id="${id}" title="Ver detalles"><i class="bi bi-eye"></i></button>`;

                if (!puedeEditar) {
                    return `<div class="d-flex justify-content-center gap-2">${verBtn}</div>`;
                }

                const btnEditar = row.st_registro
                    ? `<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}" title="Editar"><i class="bi bi-pencil"></i></button>`
                    : '';
                const btnEstado = row.st_registro
                    ? `<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}" title="Desactivar"><i class="bi bi-trash"></i></button>`
                    : `<button type="button" class="btn btn-sm btn-outline-success btnEliminar" data-id="${id}" title="Reactivar"><i class="bi bi-check-lg"></i></button>`;

                return `
                    <div class="d-flex justify-content-center gap-2">
                        ${verBtn}
                        ${btnEditar}
                        ${btnEstado}
                    </div>`;
            } }
        ]
    });

    function llenarSelectProgramas() {
        return $.get(window.urlListarProgramas, { operativos: 1 }, function (response) {
            const select = $('#idProgramaEstudioSala');
            select.empty().append('<option value="">Seleccione un programa</option>');
            (response.listar || []).forEach(function (programa) {
                select.append($('<option>', { value: programa.idProgramaEstudio, text: programa.nombre }));
            });
        });
    }

    function listarSalas() {
        $.get(window.urlListar, { incluir_inactivos: 1 }, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idSala').val('');
        $('#idProgramaEstudioSala').val('');
        $('#nombreSala').val('');
        $('#ubicacionSala').val('');
        $('#observacionSala').val('');
        $('#btnGuardarSala').text('Guardar');
    }

    $('#frmSala').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idSala').val();
        const idProgramaEstudio = $('#idProgramaEstudioSala').val();
        const nombre = $('#nombreSala').val().trim();
        const ubicacion = $('#ubicacionSala').val().trim();
        const observacion = $('#observacionSala').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la sala es obligatorio.');
            return;
        }

        const payload = { idProgramaEstudio, nombre, ubicacion, observacion };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalSala);
                limpiarFormulario();
                listarSalas();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la sala.');
                mostrarNotyf('error', mensaje);
            }
        });
    });


    $('#dtSala tbody').on('click', '.btnVerSala', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_sala: id }, function (response) {
            const sala = response.sala || {};
            $('#detalleSalaPrograma').text(sala.programa_estudio?.nombre || sala.programaEstudio?.nombre || 'No asignado');
            $('#detalleSalaNombre').text(sala.nombre || 'Sin nombre');
            $('#detalleSalaUbicacion').text(sala.ubicacion || 'Sin ubicación');
            $('#detalleSalaObservacion').text(sala.observacion || 'Sin observaciones');
            $('#detalleSalaEstado').text(sala.st_registro ? 'Activo' : 'Inactivo');
            modalDetalleSala.show();
        }).fail(function (xhr) {
            mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudieron cargar los detalles de la sala.');
        });
    });

    $('#dtSala tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_sala: id }, function (response) {
            const sala = response.sala;
            $('#idSala').val(sala.idSala);
            $('#idProgramaEstudioSala').val(sala.idProgramaEstudio || '');
            $('#nombreSala').val(sala.nombre);
            $('#ubicacionSala').val(sala.ubicacion || '');
            $('#observacionSala').val(sala.observacion || '');
            $('#btnGuardarSala').text('Actualizar');
            modalSala.show();
        });
    });

    $('#dtSala tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const salaActiva = table.rows().data().toArray().some(function (sala) {
            return String(sala.idSala) === String(id) && !!sala.st_registro;
        });
        Mconfirmar(salaActiva ? 'Desactivar sala' : 'Reactivar sala', salaActiva ? '¿Deseas desactivar esta sala?' : '¿Deseas reactivar esta sala?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_sala: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || (salaActiva ? 'Sala desactivada.' : 'Sala reactivada.'));
                    listarSalas();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarSala').on('hidden.bs.modal', limpiarFormulario);
    $.when(llenarSelectProgramas()).then(listarSalas);
});
