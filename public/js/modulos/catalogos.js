$(document).ready(function () {
    const permisosCatalogos = window.permisosCatalogos || {};
    const puedeGestionarRoles = !!window.puedeEditar;
    const puedeEditarCatalogo = function (catalogo) { return permisosCatalogos[catalogo] === true; };
    const esAsistente = !!window.esAsistente;
    let activeCatalog = 'tipo';
    const escaparHtml = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[caracter];
        });
    };

    const formatearCatalogo = function (valor) {
        return valor === null || valor === undefined || valor === '' ? 'S/M' : escaparHtml(valor);
    };

    function aplicarAccesoCatalogo() {
        const tabRoles = $('.catalog-tab[data-catalog="rol"]');
        if (!esAsistente && !puedeGestionarRoles) {
            tabRoles.hide();
            if (activeCatalog === 'rol') {
                setActiveCatalog('tipo');
            }
            return;
        }

        tabRoles.show();
    }

    const catalogDefinitions = {
        tipo: {
            title: 'Tipos de bien',
            meta: 'registros activos',
            listUrl: window.urlListarTipos,
            addModalId: '#agregarTipo',
            formId: '#frmTipo',
            idInput: '#idTipo',
            nameInput: '#nombreTipo',
            buttonLabel: '#btnGuardarTipo',
            getUrl: window.urlObtenerTipo,
            addUrl: window.urlAgregarTipo,
            editUrl: window.urlEditarTipo,
            deleteUrl: window.urlEliminarTipo,
            headers: ['NOMBRE', 'REGISTRO', 'ACCIONES'],
            rowBuilder: function (item) {
                const acciones = puedeEditarCatalogo('tipo')
                    ? `
                        <div class="catalog-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary btnEditarCatalogo" data-kind="tipo" data-id="${item.idTipo}"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarCatalogo" data-kind="tipo" data-id="${item.idTipo}"><i class="bi bi-trash"></i></button>
                        </div>
                    `
                    : '<span class="text-muted small">Solo lectura</span>';

                return `
                    <tr>
                        <td>${formatearCatalogo(item.nombre)}</td>
                        <td>${item.st_registro ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>'}</td>
                        <td>${acciones}</td>
                    </tr>
                `;
            },
            payloadBuilder: function () {
                return { nombre: $('#nombreTipo').val().trim() };
            },
            fillForm: function (item) {
                $('#idTipo').val(item.idTipo);
                $('#nombreTipo').val(item.nombre || '');
                $('#btnGuardarTipo').text('Actualizar');
            },
            clearForm: function () {
                $('#idTipo').val('');
                $('#nombreTipo').val('');
                $('#btnGuardarTipo').text('Guardar');
            }
        },
        marca: {
            title: 'Marcas',
            meta: 'registros activos',
            listUrl: window.urlListarMarcas,
            addModalId: '#agregarMarca',
            formId: '#frmMarca',
            idInput: '#idMarca',
            nameInput: '#nombreMarca',
            buttonLabel: '#btnGuardarMarca',
            getUrl: window.urlObtenerMarca,
            addUrl: window.urlAgregarMarca,
            editUrl: window.urlEditarMarca,
            deleteUrl: window.urlEliminarMarca,
            headers: ['NOMBRE', 'REGISTRO', 'ACCIONES'],
            rowBuilder: function (item) {
                const acciones = puedeEditarCatalogo('marca')
                    ? `
                        <div class="catalog-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary btnEditarCatalogo" data-kind="marca" data-id="${item.idMarca}"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarCatalogo" data-kind="marca" data-id="${item.idMarca}"><i class="bi bi-trash"></i></button>
                        </div>
                    `
                    : '<span class="text-muted small">Solo lectura</span>';

                return `
                    <tr>
                        <td>${formatearCatalogo(item.nombre)}</td>
                        <td>${item.st_registro ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>'}</td>
                        <td>${acciones}</td>
                    </tr>
                `;
            },
            payloadBuilder: function () {
                return { nombre: $('#nombreMarca').val().trim() };
            },
            fillForm: function (item) {
                $('#idMarca').val(item.idMarca);
                $('#nombreMarca').val(item.nombre || '');
                $('#btnGuardarMarca').text('Actualizar');
            },
            clearForm: function () {
                $('#idMarca').val('');
                $('#nombreMarca').val('');
                $('#btnGuardarMarca').text('Guardar');
            }
        },
        modelo: {
            title: 'Modelos',
            meta: 'registros activos',
            listUrl: window.urlListarModelos,
            addModalId: '#agregarModelo',
            formId: '#frmModelo',
            getUrl: window.urlObtenerModelo,
            addUrl: window.urlAgregarModelo,
            editUrl: window.urlEditarModelo,
            deleteUrl: window.urlEliminarModelo,
            headers: ['NOMBRE', 'MARCA', 'REGISTRO', 'ACCIONES'],
            rowBuilder: function (item) {
                const acciones = puedeEditarCatalogo('modelo')
                    ? `
                        <div class="catalog-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary btnEditarCatalogo" data-kind="modelo" data-id="${item.idModelo}"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarCatalogo" data-kind="modelo" data-id="${item.idModelo}"><i class="bi bi-trash"></i></button>
                        </div>
                    `
                    : '<span class="text-muted small">Solo lectura</span>';

                return `
                    <tr>
                        <td>${formatearCatalogo(item.nombre)}</td>
                        <td>${formatearCatalogo(item.marca?.nombre)}</td>
                        <td>${item.st_registro ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>'}</td>
                        <td>${acciones}</td>
                    </tr>
                `;
            },
            payloadBuilder: function () {
                return {
                    idMarca: $('#idMarcaModelo').val(),
                    nombre: $('#nombreModelo').val().trim()
                };
            },
            fillForm: function (item) {
                $('#idModelo').val(item.idModelo);
                $('#idMarcaModelo').val(item.idMarca || '');
                $('#nombreModelo').val(item.nombre || '');
                $('#btnGuardarModelo').text('Actualizar');
            },
            clearForm: function () {
                $('#idModelo').val('');
                $('#idMarcaModelo').val('');
                $('#nombreModelo').val('');
                $('#btnGuardarModelo').text('Guardar');
            },
            beforeOpen: function () {
                if (!$('#idMarcaModelo').children().length > 1) {
                    $.get(window.urlListarMarcasCatalogo, function (response) {
                        const select = $('#idMarcaModelo');
                        select.empty().append('<option value="">Seleccione una marca</option>');
                        (response.listar || []).forEach(function (marca) {
                            select.append(`<option value="${escaparHtml(marca.idMarca)}">${escaparHtml(marca.nombre)}</option>`);
                        });
                    });
                }
            }
        },
        estado: {
            title: 'Estados',
            meta: 'registros activos',
            listUrl: window.urlListarEstados,
            addModalId: '#agregarEstado',
            formId: '#frmEstado',
            getUrl: window.urlObtenerEstado,
            addUrl: window.urlAgregarEstado,
            editUrl: window.urlEditarEstado,
            deleteUrl: window.urlEliminarEstado,
            headers: ['NOMBRE', 'REGISTRO', 'ACCIONES'],
            rowBuilder: function (item) {
                const acciones = puedeEditarCatalogo('estado')
                    ? `
                        <div class="catalog-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary btnEditarCatalogo" data-kind="estado" data-id="${item.idEstado}"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarCatalogo" data-kind="estado" data-id="${item.idEstado}"><i class="bi bi-trash"></i></button>
                        </div>
                    `
                    : '<span class="text-muted small">Solo lectura</span>';

                return `
                    <tr>
                        <td>${formatearCatalogo(item.nombre)}</td>
                        <td>${item.st_registro ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>'}</td>
                        <td>${acciones}</td>
                    </tr>
                `;
            },
            payloadBuilder: function () {
                return { nombre: $('#nombreEstado').val().trim() };
            },
            fillForm: function (item) {
                $('#idEstado').val(item.idEstado);
                $('#nombreEstado').val(item.nombre || '');
                $('#btnGuardarEstado').text('Actualizar');
            },
            clearForm: function () {
                $('#idEstado').val('');
                $('#nombreEstado').val('');
                $('#btnGuardarEstado').text('Guardar');
            }
        },
        rol: {
            title: 'Roles',
            meta: 'registros activos',
            listUrl: window.urlListarRoles,
            addModalId: '#agregarRol',
            formId: '#frmRol',
            getUrl: window.urlObtenerRol,
            addUrl: window.urlAgregarRol,
            editUrl: window.urlEditarRol,
            deleteUrl: window.urlEliminarRol,
            headers: ['NOMBRE', 'DESCRIPCIÓN', 'REGISTRO', 'ACCIONES'],
            rowBuilder: function (item) {
                const acciones = puedeEditarCatalogo('rol')
                    ? `
                        <div class="catalog-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary btnEditarCatalogo" data-kind="rol" data-id="${item.idRol}"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger btnEliminarCatalogo" data-kind="rol" data-id="${item.idRol}"><i class="bi bi-trash"></i></button>
                        </div>
                    `
                    : '<span class="text-muted small">Solo lectura</span>';

                return `
                    <tr>
                        <td>${formatearCatalogo(item.nombreRol)}</td>
                        <td>${formatearCatalogo(item.descripcion)}</td>
                        <td>${item.st_registro ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>'}</td>
                        <td>${acciones}</td>
                    </tr>
                `;
            },
            payloadBuilder: function () {
                return {
                    nombreRol: $('#nombreRol').val().trim(),
                    descripcion: $('#descripcionRol').val().trim()
                };
            },
            fillForm: function (item) {
                $('#idRol').val(item.idRol);
                $('#nombreRol').val(item.nombreRol || '');
                $('#descripcionRol').val(item.descripcion || '');
                $('#btnGuardarRol').text('Actualizar');
            },
            clearForm: function () {
                $('#idRol').val('');
                $('#nombreRol').val('');
                $('#descripcionRol').val('');
                $('#btnGuardarRol').text('Guardar');
            }
        }
    };

    function setActiveCatalog(key) {
        if (key === 'rol' && !puedeGestionarRoles && !esAsistente) {
            key = 'tipo';
        }

        activeCatalog = key;
        $('.catalog-tab').removeClass('active');
        $('.catalog-tab[data-catalog="' + key + '"]').addClass('active');

        const config = catalogDefinitions[key];
        $('#catalogTitle').text(config.title);
        $('#catalogAddBtn').text('+ Añadir');
        $('#catalogAddBtn').toggle(puedeEditarCatalogo(activeCatalog));
        renderHeader(config.headers);
        cargarCatalogo(key);
    }

    function renderHeader(headers) {
        $('#catalogHeaderRow').html(headers.map((header) => '<th>' + header + '</th>').join(''));
    }

    function cargarCatalogo(key) {
        const config = catalogDefinitions[key];
        const tbody = $('#catalogTableBody');
        tbody.html('<tr><td colspan="' + config.headers.length + '" class="text-center text-muted">Cargando registros...</td></tr>');

        $.get(config.listUrl)
            .done(function (response) {
                if (activeCatalog !== key) {
                    return;
                }

                const items = Array.isArray(response.listar) ? response.listar : [];
                const activos = items.filter(function (item) {
                    return item.st_registro === true || item.st_registro === 1 || item.st_registro === '1';
                }).length;

                $('#catalogMeta').text(activos + ' ' + config.meta);
                tbody.empty();

                if (items.length === 0) {
                    tbody.html('<tr><td colspan="' + config.headers.length + '" class="text-center text-muted">No hay registros para mostrar.</td></tr>');
                    return;
                }

                items.forEach(function (item) {
                    tbody.append(config.rowBuilder(item));
                });
            })
            .fail(function () {
                if (activeCatalog !== key) {
                    return;
                }

                $('#catalogMeta').text('No se pudieron cargar los registros');
                tbody.html('<tr><td colspan="' + config.headers.length + '" class="text-center text-danger">Ocurrió un error al cargar este catálogo. Actualiza la página o inténtalo nuevamente.</td></tr>');
            });
    }

    function abrirModalCatalogo(key) {
        const config = catalogDefinitions[key];
        if (typeof config.beforeOpen === 'function') {
            config.beforeOpen();
        }
        $(config.addModalId).modal('show');
    }

    function editarCatalogo(key, id) {
        const config = catalogDefinitions[key];
        $.get(config.getUrl, { [key === 'tipo' ? 'id_tipo' : key === 'marca' ? 'id_marca' : key === 'modelo' ? 'id_modelo' : key === 'estado' ? 'id_estado' : 'id_rol']: id }, function (response) {
            const item = response[key] || response.tipo || response.marca || response.modelo || response.estado || response.rol;
            config.fillForm(item);
            $(config.addModalId).modal('show');
        });
    }

    function eliminarCatalogo(key, id) {
        const config = catalogDefinitions[key];
        const label = config.title.replace('Tipos de bien', 'tipo').replace('Marcas', 'marca').replace('Modelos', 'modelo').replace('Estados', 'estado').replace('Roles', 'rol');

        Mconfirmar('Eliminar ' + label, '¿Deseas desactivar este registro?', function () {
            $.ajax({
                type: 'POST',
                url: config.deleteUrl,
                data: {
                    [key === 'tipo' ? 'id_tipo' : key === 'marca' ? 'id_marca' : key === 'modelo' ? 'id_modelo' : key === 'estado' ? 'id_estado' : 'id_rol']: id
                },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Registro eliminado.');
                    cargarCatalogo(activeCatalog);
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    }

    $('#catalogAddBtn').on('click', function () {
        if (!puedeEditarCatalogo(activeCatalog)) {
            return;
        }
        abrirModalCatalogo(activeCatalog);
    });

    $('.catalog-tab').on('click', function () {
        const key = $(this).data('catalog');
        if (key === 'rol' && !puedeGestionarRoles && !esAsistente) {
            return;
        }
        setActiveCatalog(key);
    });

    $('#catalogTableBody').on('click', '.btnEditarCatalogo', function () {
        if (!puedeEditarCatalogo($(this).data('kind'))) {
            return;
        }
        const key = $(this).data('kind');
        const id = $(this).data('id');
        editarCatalogo(key, id);
    });

    $('#catalogTableBody').on('click', '.btnEliminarCatalogo', function () {
        if (!puedeEditarCatalogo($(this).data('kind'))) {
            return;
        }
        const key = $(this).data('kind');
        const id = $(this).data('id');
        eliminarCatalogo(key, id);
    });

    const formHandlers = {
        tipo: function () {
            $('#frmTipo').on('submit', function (e) {
                e.preventDefault();
                const id = $('#idTipo').val();
                const payload = { nombre: $('#nombreTipo').val().trim() };
                if (!payload.nombre) {
                    mostrarNotyf('warning', 'El nombre del tipo es obligatorio.');
                    return;
                }
                const url = id ? window.urlEditarTipo : window.urlAgregarTipo;
                if (id) payload.idTipo = id;
                $.ajax({
                    type: 'POST',
                    url,
                    data: payload,
                    success: function (response) {
                        $('#agregarTipo').modal('hide');
                        $('#frmTipo')[0].reset();
                        $('#btnGuardarTipo').text('Guardar');
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        cargarCatalogo('tipo');
                    },
                    error: function (xhr) {
                        const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el tipo.');
                        mostrarNotyf('error', mensaje);
                    }
                });
            });
        },
        marca: function () {
            $('#frmMarca').on('submit', function (e) {
                e.preventDefault();
                const id = $('#idMarca').val();
                const payload = { nombre: $('#nombreMarca').val().trim() };
                if (!payload.nombre) {
                    mostrarNotyf('warning', 'El nombre de la marca es obligatorio.');
                    return;
                }
                const url = id ? window.urlEditarMarca : window.urlAgregarMarca;
                if (id) payload.idMarca = id;
                $.ajax({
                    type: 'POST',
                    url,
                    data: payload,
                    success: function (response) {
                        $('#agregarMarca').modal('hide');
                        $('#frmMarca')[0].reset();
                        $('#btnGuardarMarca').text('Guardar');
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        cargarCatalogo('marca');
                    },
                    error: function (xhr) {
                        const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la marca.');
                        mostrarNotyf('error', mensaje);
                    }
                });
            });
        },
        modelo: function () {
            $('#frmModelo').on('submit', function (e) {
                e.preventDefault();
                const id = $('#idModelo').val();
                const payload = {
                    idMarca: $('#idMarcaModelo').val(),
                    nombre: $('#nombreModelo').val().trim()
                };
                if (!payload.idMarca) {
                    mostrarNotyf('warning', 'Debe seleccionar una marca.');
                    return;
                }
                if (!payload.nombre) {
                    mostrarNotyf('warning', 'El nombre del modelo es obligatorio.');
                    return;
                }
                const url = id ? window.urlEditarModelo : window.urlAgregarModelo;
                if (id) payload.idModelo = id;
                $.ajax({
                    type: 'POST',
                    url,
                    data: payload,
                    success: function (response) {
                        $('#agregarModelo').modal('hide');
                        $('#frmModelo')[0].reset();
                        $('#btnGuardarModelo').text('Guardar');
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        cargarCatalogo('modelo');
                    },
                    error: function (xhr) {
                        const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el modelo.');
                        mostrarNotyf('error', mensaje);
                    }
                });
            });
            $.get(window.urlListarMarcasCatalogo, function (response) {
                const select = $('#idMarcaModelo');
                select.empty().append('<option value="">Seleccione una marca</option>');
                (response.listar || []).forEach(function (item) {
                    select.append(`<option value="${escaparHtml(item.idMarca)}">${escaparHtml(item.nombre)}</option>`);
                });
            });
        },
        estado: function () {
            $('#frmEstado').on('submit', function (e) {
                e.preventDefault();
                const id = $('#idEstado').val();
                const payload = { nombre: $('#nombreEstado').val().trim() };
                if (!payload.nombre) {
                    mostrarNotyf('warning', 'El nombre del estado es obligatorio.');
                    return;
                }
                const url = id ? window.urlEditarEstado : window.urlAgregarEstado;
                if (id) payload.idEstado = id;
                $.ajax({
                    type: 'POST',
                    url,
                    data: payload,
                    success: function (response) {
                        $('#agregarEstado').modal('hide');
                        $('#frmEstado')[0].reset();
                        $('#btnGuardarEstado').text('Guardar');
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        cargarCatalogo('estado');
                    },
                    error: function (xhr) {
                        const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el estado.');
                        mostrarNotyf('error', mensaje);
                    }
                });
            });
        },
        rol: function () {
            $('#frmRol').on('submit', function (e) {
                e.preventDefault();
                const id = $('#idRol').val();
                const payload = {
                    nombreRol: $('#nombreRol').val().trim(),
                    descripcion: $('#descripcionRol').val().trim()
                };
                if (!payload.nombreRol) {
                    mostrarNotyf('warning', 'El nombre del rol es obligatorio.');
                    return;
                }
                const url = id ? window.urlEditarRol : window.urlAgregarRol;
                if (id) payload.idRol = id;
                $.ajax({
                    type: 'POST',
                    url,
                    data: payload,
                    success: function (response) {
                        $('#agregarRol').modal('hide');
                        $('#frmRol')[0].reset();
                        $('#btnGuardarRol').text('Guardar');
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        cargarCatalogo('rol');
                    },
                    error: function (xhr) {
                        const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el rol.');
                        mostrarNotyf('error', mensaje);
                    }
                });
            });
        }
    };

    Object.keys(formHandlers).forEach(function (key) {
        formHandlers[key]();
        $('#agregar' + (key === 'tipo' ? 'Tipo' : key === 'marca' ? 'Marca' : key === 'modelo' ? 'Modelo' : key === 'estado' ? 'Estado' : 'Rol')).on('hidden.bs.modal', function () {
            catalogDefinitions[key].clearForm();
        });
    });

    aplicarAccesoCatalogo();
    setActiveCatalog('tipo');
});
