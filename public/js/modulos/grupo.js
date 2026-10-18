$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const escaparHtml = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    };
    const modalGrupo = new bootstrap.Modal(document.getElementById('agregarGrupo'));
    const modalDetalleGrupo = new bootstrap.Modal(document.getElementById('detalleGrupo'));
    const btnNuevoGrupo = document.querySelector('[data-bs-target="#agregarGrupo"]');

    const formatearTexto = function (valor) {
        return escaparHtml(valor === null || valor === undefined || valor === '' ? 'S/M' : valor);
    };

    if (btnNuevoGrupo) {
        btnNuevoGrupo.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarGrupo');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const table = $('#dtGrupo').DataTable({
        order: [[3, 'desc'], [2, 'asc']],
        paging: true,
        searching: true,
        ordering: true,
        responsive: true,
        dom: '<"d-flex justify-content-between align-items-center mb-2"lBf>rtip',
        buttons: ['copy', 'excel', 'pdf'],
        columns: [
            { data: 'idGrupo', render: formatearTexto },
            { data: 'sala.nombre', render: function (data) { return formatearTexto(data || 'S/M'); } },
            { data: 'nombre', render: formatearTexto },
            { data: 'st_registro', render: function (data) {
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idGrupo', orderable: false, render: function (id, type, row) {
                const verBtn = `<button type="button" class="btn btn-sm btn-outline-info btnVer" data-id="${id}" title="Ver detalles"><i class="bi bi-eye"></i></button>`;

                if (!puedeEditar || !row.st_registro) {
                    return `<div class="d-flex justify-content-center gap-2">${verBtn}</div>`;
                }

                return `
                    <div class="d-flex justify-content-center gap-2">
                        ${verBtn}
                        <button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}"><i class="bi bi-trash"></i></button>
                    </div>`;
            } }
        ]
    });

    function llenarSelectSalas() {
        return $.get(window.urlListarSalas, function (response) {
            const select = $('#idSalaGrupo');
            select.empty().append('<option value="">Seleccione una sala</option>');
            (response.listar || []).forEach(function (sala) {
                select.append($('<option>', { value: sala.idSala, text: sala.nombre }));
            });
        });
    }

    function listarGrupos() {
        $.get(window.urlListar, function (response) {
            table.clear().rows.add(response.listar || []).draw();
        });
    }

    function limpiarFormulario() {
        $('#idGrupo').val('');
        $('#idSalaGrupo').val('');
        $('#nombreGrupo').val('');
        $('#observacionGrupo').val('');
        $('#btnGuardarGrupo').text('Guardar');
    }

    $('#frmGrupo').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idGrupo').val();
        const idSala = $('#idSalaGrupo').val();
        const nombre = $('#nombreGrupo').val().trim();
        const observacion = $('#observacionGrupo').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del grupo es obligatorio.');
            return;
        }

        const payload = { idSala, nombre, observacion };
        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalGrupo);
                limpiarFormulario();
                listarGrupos();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el grupo.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtGrupo tbody').on('click', '.btnVer', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_grupo: id }, function (response) {
            const grupo = response.grupo || {};
            const bienes = Array.isArray(grupo.bienes) ? grupo.bienes : [];

            $('#detalleGrupoSala').text(grupo.sala?.nombre || 'S/M');
            $('#detalleGrupoNombre').text(grupo.nombre || 'S/M');
            $('#detalleGrupoObservacion').text(grupo.observacion || 'S/M');
            $('#detalleGrupoBienes').empty();

            if (!bienes.length) {
                $('#detalleGrupoBienes').append('<tr><td colspan="5" class="text-muted text-center">S/M</td></tr>');
            } else {
                bienes.forEach(function (bien) {
                    const descripcion = bien.descripcion || 'S/M';
                    const cbi = bien.cbi || 'S/M';
                    const marca = bien.marca?.nombre || 'S/M';
                    const modelo = bien.modelo?.nombre || 'S/M';
                    const estado = bien.estado?.nombre || 'S/M';

                    $('#detalleGrupoBienes').append(`
                        <tr>
                            <td>${escaparHtml(bien.idBien ?? 'S/M')}</td>
                            <td>${escaparHtml(descripcion)}</td>
                            <td>${escaparHtml(cbi)}</td>
                            <td>${escaparHtml(marca)}</td>
                            <td>${escaparHtml(modelo)}</td>
                            <td>${escaparHtml(estado)}</td>
                        </tr>
                    `);
                });
            }

            modalDetalleGrupo.show();
        });
    });

    $('#dtGrupo tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_grupo: id }, function (response) {
            const grupo = response.grupo;
            $('#idGrupo').val(grupo.idGrupo);
            $('#idSalaGrupo').val(grupo.idSala || '');
            $('#nombreGrupo').val(grupo.nombre);
            $('#observacionGrupo').val(grupo.observacion || '');
            $('#btnGuardarGrupo').text('Actualizar');
            modalGrupo.show();
        });
    });

    $('#dtGrupo tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const desactivarGrupo = function (confirmar) {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_grupo: id, confirmar: confirmar ? 1 : 0 },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Grupo desactivado.');
                    listarGrupos();
                },
                error: function (xhr) {
                    const respuesta = xhr.responseJSON || {};
                    if (xhr.status === 409 && respuesta.requiere_confirmacion) {
                        const cantidad = Number(respuesta.cantidad_bienes || 0);
                        const textoBienes = cantidad === 1 ? '1 bien está asociado a este grupo.' : cantidad + ' bienes están asociados a este grupo.';
                        Mconfirmar(
                            'Desactivar grupo con bienes',
                            textoBienes + ' Si continúas, el grupo quedará inactivo y los bienes conservarán sus datos, pero pasarán a estar sin grupo. ¿Deseas continuar?',
                            function () { desactivarGrupo(true); }
                        );
                        return;
                    }
                    mostrarNotyf('error', respuesta.men || 'No se pudo desactivar el grupo.');
                }
            });
        };

        Mconfirmar('Desactivar grupo', '¿Deseas desactivar este grupo?', function () {
            desactivarGrupo(false);
        });
    });

    $('#agregarGrupo').on('hidden.bs.modal', limpiarFormulario);
    $.when(llenarSelectSalas()).then(listarGrupos);
});
