$(document).ready(function () {
    const permisosCatalogos = window.permisosCatalogos || {};
    const puedeGestionarRoles = !!window.puedeEditar;
    const puedeEditarCatalogo = function (catalogo) { return permisosCatalogos[catalogo] === true; };
    const esAsistente = !!window.esAsistente;
    let activeCatalog = 'tipo';
    let catalogoInicializado = false;
    const $catalogShell = $('#catalogDataTableShell');
    const $catalogStatus = $('#catalogTableStatus');
    const $catalogMessage = $('#catalogTableMessage');
    const $catalogRetry = $('#retryCatalogTable');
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

    function actualizarEstadoTabla(estado, contexto = {}) {
        $catalogStatus.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $catalogStatus.find('.catalog-table-status__spinner').prop('hidden', estado !== 'loading');
        $catalogRetry.prop('hidden', estado !== 'error');
        $catalogShell.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $catalogStatus.addClass('is-loading');
            $catalogMessage.text(contexto.tieneFilas ? 'Actualizando registros…' : 'Cargando registros…');
        } else if (estado === 'empty') {
            $catalogStatus.addClass('is-empty');
            $catalogMessage.text('No hay registros para mostrar.');
        } else if (estado === 'error') {
            $catalogStatus.addClass('is-error');
            $catalogMessage.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los registros. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los registros. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $catalogStatus.prop('hidden', true);
            $catalogMessage.text('');
        }
    }

    const controladorCargaCatalogo = crearControladorCargaDataTable(actualizarEstadoTabla);

    function construirAccionesCatalogo(kind, id, activo = true) {
        const ver = `<button type="button" class="btn accion-fila accion-fila--ver btnVerDetalleCatalogo" data-kind="${kind}" data-id="${id}" title="Ver detalle" data-bs-toggle="tooltip" aria-label="Ver detalle"><i class="bi bi-eye" aria-hidden="true"></i></button>`;
        const gestionar = puedeEditarCatalogo(kind)
            ? TablaEstandar.boton({ id, clase: 'btnEditarCatalogo', icono: 'pencil', texto: 'Editar', variante: 'editar', datos: { kind }, motivo: activo ? '' : 'Active el registro para editarlo' })
                + TablaEstandar.boton({ id, clase: 'btnEliminarCatalogo', icono: activo ? 'x-circle' : 'check-circle', texto: activo ? 'Desactivar' : 'Activar', variante: activo ? 'desactivar' : 'activar', datos: { kind } })
            : '';

        return '<div class="acciones-fila">' + ver + gestionar + '</div>';
    }

    const TEXTOS_CATALOGO = {
        'tipo': { nuevo: 'Nuevo tipo', ayuda: 'Los tipos agrupan los bienes (mobiliario, equipo, etc.).' },
        'marca': { nuevo: 'Nueva marca', ayuda: 'Las marcas se usan al registrar bienes y modelos.' },
        'modelo': { nuevo: 'Nuevo modelo', ayuda: 'Cada modelo pertenece a una marca.' },
        'estado': { nuevo: 'Nuevo estado', ayuda: 'Los estados describen en qué condición está un bien (bueno, regular, malo…).' },
        'rol': { nuevo: 'Nuevo rol', ayuda: 'Los roles base (Administrador, Coordinador, Asistente, Consulta) definen lo que cada persona puede hacer.' }
    };

    const catalogDefinitions = {
        tipo: {
            title: 'Tipos de bien',
            meta: 'registros activos',
            listUrl: window.urlListarTipos,
            addModalId: '#agregarTipo',
            idField: 'idTipo',
            idParam: 'id_tipo',
            getUrl: window.urlObtenerTipo,
            addUrl: window.urlAgregarTipo,
            editUrl: window.urlEditarTipo,
            deleteUrl: window.urlEliminarTipo,
            muestraRelacion: false,
            headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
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
            idField: 'idMarca',
            idParam: 'id_marca',
            getUrl: window.urlObtenerMarca,
            addUrl: window.urlAgregarMarca,
            editUrl: window.urlEditarMarca,
            deleteUrl: window.urlEliminarMarca,
            muestraRelacion: false,
            headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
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
            idField: 'idModelo',
            idParam: 'id_modelo',
            getUrl: window.urlObtenerModelo,
            addUrl: window.urlAgregarModelo,
            editUrl: window.urlEditarModelo,
            deleteUrl: window.urlEliminarModelo,
            muestraRelacion: true,
            headers: ['ID', 'Nombre', 'Marca', 'Estado', 'Acciones'],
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
            idField: 'idEstado',
            idParam: 'id_estado',
            getUrl: window.urlObtenerEstado,
            addUrl: window.urlAgregarEstado,
            editUrl: window.urlEditarEstado,
            deleteUrl: window.urlEliminarEstado,
            muestraRelacion: false,
            headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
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
            idField: 'idRol',
            idParam: 'id_rol',
            getUrl: window.urlObtenerRol,
            addUrl: window.urlAgregarRol,
            editUrl: window.urlEditarRol,
            deleteUrl: window.urlEliminarRol,
            muestraRelacion: true,
            headers: ['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'],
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

    const table = crearDataTable('#catalogTable', {
        order: [[1, 'asc']],
        autoWidth: false,
        language: { emptyTable: '' },
        initComplete: function () { document.querySelector('#catalogDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar en el catálogo'); },
        columnDefs: [{ targets: 2, visible: false }],
        columns: [
            { data: 'id', className: 'col-centro col-id', render: function (data, type) { return type === 'display' ? '<span class="tabla-id">#' + escaparHtml(data) + '</span>' : data; } },
            { data: 'nombre', className: 'col-principal', render: function (data, type) {
                return type === 'display' ? '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="tabla-texto">' + escaparHtml(data) + '</span></span>' : data;
            } },
            { data: 'relacion', render: function (data, type) { return type === 'display' ? escaparHtml(data) : data; } },
            { data: 'activo', className: 'col-centro col-estado', render: function (activo, type) {
                const etiqueta = activo ? 'Activo' : 'Inactivo';
                if (type !== 'display') return etiqueta;
                return activo
                    ? '<span class="status-pill status-pill--success">Activo</span>'
                    : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'acciones', orderable: false, searchable: false, className: 'col-centro col-acciones', render: function (data, type) { return type === 'display' ? data : ''; } }
        ]
    });
    TablaEstandar.plegable(table, document.getElementById('catalogDataTableShell'), [[0, 520, 'ID'], [3, 440, 'Estado']]);

    const filtroEstado = document.getElementById('filtroEstadoCatalogo');
    const limpiarFiltros = document.getElementById('limpiarFiltrosCatalogo');
    function aplicarFiltros() {
        table.column(3).search(crearFiltroExactoDataTable(filtroEstado.value, fila => fila.activo ? 'activo' : 'inactivo'));
        table.draw();
        limpiarFiltros.hidden = !filtroEstado.value;
    }
    filtroEstado.addEventListener('change', aplicarFiltros);
    limpiarFiltros.addEventListener('click', () => { filtroEstado.value = ''; table.search(''); aplicarFiltros(); });
    const tablaCatalogos = document.getElementById('catalogTable');
    if (tablaCatalogos && window.bootstrap?.Tooltip) {
        new window.bootstrap.Tooltip(tablaCatalogos, { selector: '[data-bs-toggle="tooltip"]' });
    }

    function actualizarEncabezados(config) {
        config.headers.forEach(function (texto, indice) {
            const encabezado = table.column(indice).header();
            const titulo = encabezado?.querySelector('.dt-column-title');
            if (titulo) titulo.textContent = texto || '';
        });

        const columnasVisibles = [true, true, config.muestraRelacion === true, true, true];
        columnasVisibles.forEach(function (visible, indice) {
            table.column(indice).visible(visible, false);
        });
    }

    function convertirFilaDataTable(key, item) {
        const config = catalogDefinitions[key];
        const nombre = key === 'rol' ? item.nombreRol : item.nombre;
        const relacionDetalle = key === 'modelo' ? item.marca?.nombre : key === 'rol' ? item.descripcion : null;
        const relacion = relacionDetalle === null || relacionDetalle === undefined || relacionDetalle === '' ? 'S/M' : String(relacionDetalle);

        return {
            id: item[config.idField] ?? '',
            nombre: nombre === null || nombre === undefined || nombre === '' ? 'S/M' : String(nombre),
            relacion,
            relacionDetalle: relacionDetalle === null || relacionDetalle === undefined || relacionDetalle === '' ? null : String(relacionDetalle),
            activo: item.st_registro === true || item.st_registro === 1 || item.st_registro === '1',
            acciones: construirAccionesCatalogo(key, item[config.idField], item.st_registro === true || item.st_registro === 1 || item.st_registro === '1')
        };
    }

    function setActiveCatalog(key, forzarCarga = false) {
        if (key === 'rol' && !puedeGestionarRoles && !esAsistente) {
            key = 'tipo';
        }

        if (catalogoInicializado && key === activeCatalog && !forzarCarga) return;

        const cambioCatalogo = key !== activeCatalog;
        activeCatalog = key;
        catalogoInicializado = true;
        $('.catalog-tab').removeClass('active');
        $('.catalog-tab[data-catalog="' + key + '"]').addClass('active');

        const config = catalogDefinitions[key];
        $('#catalogTitle').text(config.title);
        $('#catalogAddTexto').text(TEXTOS_CATALOGO[key].nuevo);
        $('#catalogAyuda').text(TEXTOS_CATALOGO[key].ayuda);
        $('.catalog-tab').attr('aria-selected', 'false');
        $('.catalog-tab[data-catalog="' + key + '"]').attr('aria-selected', 'true');
        if (cambioCatalogo) {
            const filtro = document.getElementById('filtroEstadoCatalogo');
            filtro.value = '';
            document.getElementById('limpiarFiltrosCatalogo').hidden = true;
            table.column(3).search('');
        }
        $('#catalogAddBtn').toggle(puedeEditarCatalogo(activeCatalog));
        actualizarEncabezados(config);
        table.search('').order([[1, 'asc']]).page('first');
        if (cambioCatalogo) {
            table.clear();
            $('#catalogMeta').text('Cargando registros…');
        }
        table.columns.adjust().draw(false);
        cargarCatalogo(key);
    }

    function cargarCatalogo(key) {
        const config = catalogDefinitions[key];
        const tieneFilasAnteriores = table.rows().count() > 0;
        const solicitud = controladorCargaCatalogo.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(config.listUrl)
            .done(function (response) {
                if (activeCatalog !== key) {
                    return;
                }

                if (!Array.isArray(response?.listar)) {
                    controladorCargaCatalogo.fallar(solicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const items = response.listar;
                if (!controladorCargaCatalogo.completar(solicitud, items.length > 0)) return;

                const activos = items.filter(function (item) {
                    return item.st_registro === true || item.st_registro === 1 || item.st_registro === '1';
                }).length;

                $('#catalogMeta').text(activos + ' ' + config.meta);
                table.clear().rows.add(items.map(function (item) { return convertirFilaDataTable(key, item); })).draw(false);
                window.requestAnimationFrame(function () { table.columns.adjust().draw(false); });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort' || activeCatalog !== key) return;
                controladorCargaCatalogo.fallar(solicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    const NOMBRE_SINGULAR = { tipo: 'tipo de bien', marca: 'marca', modelo: 'modelo', estado: 'estado', rol: 'rol' };

    // Mismo patrón que Usuarios: el título y el subtítulo dicen si se crea o se edita.
    function rotularModal(key, esNuevo) {
        const modal = $(catalogDefinitions[key].addModalId);
        modal.find('.modal-header h2').text((esNuevo ? 'Nuevo ' : 'Editar ') + NOMBRE_SINGULAR[key]);
        modal.find('.subtitulo-modal').text(esNuevo ? 'Complete los datos y guarde.' : 'Cambie lo necesario y guarde.');
    }

    function abrirModalCatalogo(key) {
        const config = catalogDefinitions[key];
        rotularModal(key, true);
        if (typeof config.beforeOpen === 'function') {
            config.beforeOpen();
        }
        $(config.addModalId).modal('show');
    }

    function editarCatalogo(key, id) {
        const config = catalogDefinitions[key];
        $.get(config.getUrl, { [config.idParam]: id }, function (response) {
            const item = response[key] || response.tipo || response.marca || response.modelo || response.estado || response.rol;
            config.fillForm(item);
            rotularModal(key, false);
            $(config.addModalId).modal('show');
        });
    }

    let solicitudDetalleCatalogo = 0;
    let peticionDetalleCatalogo = null;

    function cargarDetalleCatalogo(key, id) {
        const config = catalogDefinitions[key];
        const solicitud = ++solicitudDetalleCatalogo;
        if (peticionDetalleCatalogo) peticionDetalleCatalogo.abort();

        $('#detalleCatalogoTitulo').text('Detalle: ' + config.title);
        $('#detalleCatalogoEstadoCarga').prop('hidden', false);
        $('#detalleCatalogoError').prop('hidden', true).text('');
        $('#detalleCatalogoContenido').prop('hidden', true);
        $('#detalleCatalogo').modal('show');

        peticionDetalleCatalogo = $.get(config.getUrl, { [config.idParam]: id })
            .done(function (response) {
                if (solicitud !== solicitudDetalleCatalogo) return;
                const item = response?.[key];
                if (!item) {
                    $('#detalleCatalogoEstadoCarga').prop('hidden', true);
                    $('#detalleCatalogoError').text('No se encontró el registro solicitado.').prop('hidden', false);
                    return;
                }

                const nombre = key === 'rol' ? item.nombreRol : item.nombre;
                const marca = key === 'modelo' ? item.marca?.nombre : null;
                const descripcion = key === 'rol' ? item.descripcion : null;
                const tieneMarca = marca !== null && marca !== undefined && String(marca).trim() !== '';
                const tieneDescripcion = descripcion !== null && descripcion !== undefined && String(descripcion).trim() !== '';
                const activo = item.st_registro === true || item.st_registro === 1 || item.st_registro === '1';
                const conteo = key === 'rol' ? item.usuarios_count : item.bienes_count;

                $('#detalleCatalogoId').text(item[config.idField] ?? '');
                $('#detalleCatalogoNombre').text(nombre ?? '');
                $('[data-detail-field="marca"]').prop('hidden', !tieneMarca);
                $('#detalleCatalogoMarca').text(marca ?? '');
                $('[data-detail-field="descripcion"]').prop('hidden', !tieneDescripcion);
                $('#detalleCatalogoDescripcion').text(descripcion ?? '');
                $('#detalleCatalogoEstado').text(activo ? 'Activo' : 'Inactivo')
                    .removeClass('badge-suave-verde badge-suave-rojo')
                    .addClass(activo ? 'badge-suave-verde' : 'badge-suave-rojo');
                $('#detalleCatalogoConteo').text(Number.isFinite(Number(conteo)) ? Number(conteo).toLocaleString('es-PE') : '0');
                $('#detalleCatalogoConteoEtiqueta').text(key === 'rol' ? 'Usuarios con este rol' : 'Bienes asociados');

                $('#detalleCatalogoEstadoCarga').prop('hidden', true);
                $('#detalleCatalogoContenido').prop('hidden', false);
            })
            .fail(function (xhr, estado) {
                if (solicitud !== solicitudDetalleCatalogo || estado === 'abort') return;
                $('#detalleCatalogoEstadoCarga').prop('hidden', true);
                $('#detalleCatalogoError').text(xhr.status === 404
                    ? 'El registro ya no existe o no está disponible.'
                    : 'No se pudo cargar el detalle. Inténtelo nuevamente.').prop('hidden', false);
            });
    }

    $('#catalogTableBody').on('click', '.btnVerDetalleCatalogo', function () {
        const key = $(this).data('kind');
        const config = catalogDefinitions[key];
        const id = $(this).data('id');
        if (!config || !Number.isSafeInteger(Number(id)) || Number(id) < 1) return;
        cargarDetalleCatalogo(key, Number(id));
    });

    $('#detalleCatalogo').on('hidden.bs.modal', function () {
        solicitudDetalleCatalogo++;
        if (peticionDetalleCatalogo) peticionDetalleCatalogo.abort();
        peticionDetalleCatalogo = null;
    });

    function eliminarCatalogo(key, id) {
        const config = catalogDefinitions[key];
        const label = config.title.replace('Tipos de bien', 'tipo').replace('Marcas', 'marca').replace('Modelos', 'modelo').replace('Estados', 'estado').replace('Roles', 'rol');

        Mconfirmar('Eliminar ' + label, '¿Deseas desactivar este registro?', function () {
            $.ajax({
                type: 'POST',
                url: config.deleteUrl,
                data: {
                [config.idParam]: id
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

    $catalogRetry.on('click', function () { cargarCatalogo(activeCatalog); });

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
    const pestanaInicial = new URLSearchParams(window.location.search).get('tab');
    setActiveCatalog(Object.prototype.hasOwnProperty.call(catalogDefinitions, pestanaInicial) ? pestanaInicial : 'tipo');
});
