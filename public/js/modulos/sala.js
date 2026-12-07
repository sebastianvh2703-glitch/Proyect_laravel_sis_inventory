$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarSala').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarSala').text(texto);
    };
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
    const detalleSalas = crearDataTable('#dtSalaDetalleBienes', {
        pageLength: 5,
        lengthMenu: [[5, 10, 25], [5, 10, 25]],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        language: { emptyTable: '' },
        order: [[2, 'asc']],
        columns: [
            { data: null, orderable: false, searchable: false, className: 'control-columna', render: (_valor, tipo) => tipo === 'display' ? TablaEstandar.flecha() : '' },
            { data: 'idBien', className: 'sala-detail-id-cell text-center', render: function (valor, tipo) { const id = String(valor ?? ''); return tipo === 'display' ? `<span class="tabla-id">#${escaparHtml(id)}</span>` : id; } },
            { data: 'descripcion', className: 'sala-detail-description-cell', render: valor => escaparHtml(valor || 'Sin descripción') },
            { data: 'cbi', className: 'sala-detail-cbi-cell', render: valor => escaparHtml(valor || 'S/N') },
            { data: 'codigoPatrimonial', className: 'columna-codigo-patrimonial', render: valor => escaparHtml(valor || 'S/N') },
            { data: null, className: 'sala-detail-catalog-cell', render: (_valor, _tipo, bien) => escaparHtml([bien.marca?.nombre, bien.modelo?.nombre].filter(Boolean).join(' / ') || 'Sin marca o modelo') },
            { data: 'estado.nombre', className: 'text-center', defaultContent: 'Sin estado', render: function (valor, tipo) {
                const texto = valor || 'Sin estado';
                return tipo === 'display' ? TablaEstandar.badgeEstado(texto) : texto;
            } }
        ]
    });
    TablaEstandar.plegable(detalleSalas, document.querySelector('#dtSalaDetalleBienes_wrapper'), [
        [5, 132, 'Marca / modelo'], [4, 108, 'Código patrimonial'], [3, 76, 'CBI'], [6, 92, 'Estado']
    ], { columnaControl: 0, escucharResizeVentana: true, adaptarAlDibujar: true, usarLayoutAuto: true, limitarPorAnchoReal: true, ajustarAnchoAlContenido: true, anchosMinimos: { 0: 44, 1: 64, 2: 136, 3: 76, 4: 108, 5: 132, 6: 92 } });
    const detalleGruposSala = crearDataTable('#dtSalaDetalleGrupos', {
        pageLength: 5,
        lengthMenu: [[5, 10, 25], [5, 10, 25]],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        language: { emptyTable: '' },
        order: [[1, 'asc']],
        columns: [
            { data: null, orderable: false, searchable: false, className: 'control-columna', render: (_valor, tipo) => tipo === 'display' ? TablaEstandar.flecha() : '' },
            { data: 'nombre', render: valor => escaparHtml(valor || 'Sin nombre') },
            { data: 'bienes_count', render: valor => Number(valor || 0) },
            { data: 'st_registro', render: function (valor, tipo) {
                const activo = valor === true || Number(valor) === 1;
                const texto = activo ? 'Activo' : 'Inactivo';
                return tipo === 'display' ? TablaEstandar.badgeEstado(texto) : texto;
            } }
        ]
    });
    TablaEstandar.plegable(detalleGruposSala, document.querySelector('#dtSalaDetalleGrupos_wrapper'), [
        [2, 84, 'Bienes activos'], [3, 92, 'Estado']
    ], { columnaControl: 0, escucharResizeVentana: true, adaptarAlDibujar: true, usarLayoutAuto: true, limitarPorAnchoReal: true, ajustarAnchoAlContenido: true, anchosMinimos: { 0: 44, 1: 176, 2: 84, 3: 92 } });

    const parametrosSala = new URLSearchParams(window.location.search);
    let salaQueryPrograma = parametrosSala.get('id_programa_estudio') || '';
    let salaQueryDependencia = parametrosSala.get('id_dependencia') || '';
    const poblarFiltroSala = (selector, salas, campoId, nombre) => {
        const $select = $(selector);
        const seleccionado = $select.val() || (campoId === 'idProgramaEstudio' ? salaQueryPrograma : salaQueryDependencia);
        const opciones = new Map();
        salas.forEach(sala => {
            const id = sala[campoId];
            const programa = sala.programa_estudio || sala.programaEstudio;
            const label = campoId === 'idProgramaEstudio' ? programa?.nombre : sala.dependencia?.nombre;
            if (id && label) opciones.set(String(id), label);
        });
        $select.empty().append($('<option>', { value: '', text: `Todos los ${nombre}` }));
        opciones.forEach((label, id) => $select.append($('<option>', { value: id, text: label })));
        if (seleccionado && !opciones.has(String(seleccionado))) $select.append($('<option>', { value: seleccionado, text: `${nombre} seleccionado` }));
        $select.val(seleccionado || '');
    };
    const filtroSalaActivo = $('#listaSalas [data-card-active-filter]');
    if (salaQueryPrograma || salaQueryDependencia) {
        filtroSalaActivo.prop('hidden', false).find('[data-card-active-filter-label]').text(salaQueryPrograma ? `Filtro activo: programa #${salaQueryPrograma}` : `Filtro activo: dependencia #${salaQueryDependencia}`);
    }
    const listaSalas = crearListadoTarjetas('#listaSalas', {
        cargar: () => $.get(window.urlListar, {
            incluir_inactivos: 1,
            ...(salaQueryPrograma ? { id_programa_estudio: salaQueryPrograma } : {}),
            ...(salaQueryDependencia ? { id_dependencia: salaQueryDependencia } : {})
        }),
        extraer: respuesta => respuesta?.listar,
        mensajeCarga: 'Cargando salas…',
        mensajeActualizacion: 'Actualizando salas…',
        mensajeError: 'No se pudieron cargar las salas. Compruebe la conexión e inténtelo nuevamente.',
        mensajeErrorConDatos: 'No se pudieron actualizar las salas. Se conservan los datos anteriores.',
        textoBusqueda: sala => [sala.idSala, sala.nombre, sala.ubicacion, sala.observacion, (sala.programa_estudio || sala.programaEstudio)?.nombre, sala.dependencia?.nombre, sala.st_registro ? 'activa' : 'inactiva'].join(' '),
        despuesDeCargar: salas => {
            poblarFiltroSala('#listaSalasFiltro0', salas, 'idProgramaEstudio', 'programas');
            poblarFiltroSala('#listaSalasFiltro1', salas, 'idDependencia', 'dependencias');
        },
        renderizar: sala => {
            const id = Number(sala.idSala);
            const programa = sala.programa_estudio || sala.programaEstudio;
            const unidad = programa?.nombre || sala.dependencia?.nombre || 'Pendiente de clasificación';
            const tipoUnidad = sala.dependencia ? 'Dependencia administrativa' : (programa ? 'Programa' : 'Adscripción pendiente');
            const activa = !!sala.st_registro;
            const totalBienes = Number(sala.bienes_count || 0);
            const totalGrupos = Number(sala.grupos_count || 0);
            const ver = TablaEstandar.boton({ id, clase: 'btnVerSala', icono: 'eye', texto: `Ver detalle de ${escaparHtml(sala.nombre)}`, variante: 'ver' });
            const acciones = !puedeEditar ? TablaEstandar.grupo([ver]) : TablaEstandar.grupo([
                ver,
                activa ? TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: `Editar sala ${id}`, variante: 'editar' }) : '',
                TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activa ? 'x-circle' : 'check-circle', texto: `${activa ? 'Desactivar' : 'Reactivar'} sala ${id}`, variante: activa ? 'desactivar' : 'activar' })
            ].filter(Boolean));
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Sala · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(sala.nombre || 'Sin nombre')}</h5></div>${TablaEstandar.badgeEstado(activa ? 'Activa' : 'Inactiva')}</div>
                <div class="organizacion-card__details"><div class="organizacion-card__detail"><i class="bi bi-bank" aria-hidden="true"></i><span><small>${tipoUnidad}</small><br>${escaparHtml(unidad)}</span></div><div class="organizacion-card__detail"><i class="bi bi-geo-alt" aria-hidden="true"></i><span>${escaparHtml(sala.ubicacion || 'Sin ubicación registrada')}</span></div></div>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts"><span class="organizacion-card__count"><i class="bi bi-boxes" aria-hidden="true"></i>${totalBienes} ${totalBienes === 1 ? 'bien' : 'bienes'}</span><span class="organizacion-card__count"><i class="bi bi-layers" aria-hidden="true"></i>${totalGrupos} ${totalGrupos === 1 ? 'grupo' : 'grupos'}</span></div><div class="organizacion-card__actions" aria-label="Acciones de sala">${acciones}</div></div>
            </article>`;
        }
    });

    const raizListaSalas = document.getElementById('listaSalas');
    function actualizarLimpiezaFiltrosSalas() {
        const activos = Boolean(salaQueryPrograma || salaQueryDependencia)
            || Array.from(raizListaSalas.querySelectorAll('[data-card-filter]')).some(filtro => Boolean(filtro.value));
        const boton = raizListaSalas.querySelector('[data-card-clear-filters]');
        const ocultar = !activos;
        if (boton && boton.hidden !== ocultar) boton.hidden = ocultar;
    }
    const observadorLimpiezaSalas = new MutationObserver(actualizarLimpiezaFiltrosSalas);
    observadorLimpiezaSalas.observe(raizListaSalas.querySelector('[data-card-clear-filters]'), { attributes: true, attributeFilter: ['hidden'] });
    raizListaSalas.addEventListener('input', evento => {
        if (evento.target.matches('[data-card-search]')) actualizarLimpiezaFiltrosSalas();
    });
    raizListaSalas.addEventListener('change', actualizarLimpiezaFiltrosSalas);
    raizListaSalas.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-card-clear-filters]');
        if (!boton) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        raizListaSalas.querySelectorAll('[data-card-filter]').forEach(filtro => { filtro.value = ''; });
        const filtroDeRuta = raizListaSalas.querySelector('[data-card-clear-route-filter]');
        if (filtroDeRuta && !raizListaSalas.querySelector('[data-card-active-filter]')?.hidden) filtroDeRuta.click();
        else listaSalas.filtrar(raizListaSalas.querySelector('[data-card-search]')?.value || '');
        actualizarLimpiezaFiltrosSalas();
    }, true);
    actualizarLimpiezaFiltrosSalas();

    $('#listaSalas [data-card-clear-route-filter]').on('click', function () {
        parametrosSala.delete('id_programa_estudio');
        parametrosSala.delete('id_dependencia');
        salaQueryPrograma = '';
        salaQueryDependencia = '';
        $('#listaSalasFiltro0, #listaSalasFiltro1').val('');
        filtroSalaActivo.prop('hidden', true);
        history.replaceState({}, '', `${window.location.pathname}${parametrosSala.toString() ? '?' + parametrosSala.toString() : ''}`);
        actualizarLimpiezaFiltrosSalas();
        listaSalas.recargar();
    });

    let solicitudDetalleSala = 0;
    let salaDetalleActual = null;

    function llenarSelectProgramas() {
        return $.get(window.urlListarProgramas, { operativos: 1 }, function (response) {
            const select = $('#idProgramaEstudioSala');
            select.empty().append('<option value="">Seleccione un programa</option>');
            (response.listar || []).forEach(function (programa) {
                select.append($('<option>', { value: programa.idProgramaEstudio, text: programa.nombre }));
            });
        });
    }

    function llenarSelectDependencias() {
        return $.get(window.urlListarDependencias, { operativas: 1 }, function (response) {
            const select = $('#idDependenciaSala');
            select.empty().append('<option value="">Sin dependencia</option>');
            (response.listar || []).forEach(function (dependencia) {
                select.append($('<option>', { value: dependencia.idDependencia, text: dependencia.nombre }));
            });
        });
    }

    $('#idProgramaEstudioSala').on('change', function () {
        if ($(this).val()) $('#idDependenciaSala').val('');
    });
    $('#idDependenciaSala').on('change', function () {
        if ($(this).val()) $('#idProgramaEstudioSala').val('');
    });

    function listarSalas() {
        listaSalas.recargar();
    }

    function limpiarFormulario() {
        $('#idSala').val('');
        $('#idProgramaEstudioSala').val('');
        $('#idDependenciaSala').val('');
        $('#nombreSala').val('');
        $('#ubicacionSala').val('');
        $('#observacionSala').val('');
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarSalaLabel').text('Nueva sala');
        $('#subtituloSalaModal').text('Defina la adscripción y ubicación de la sala.');
    }

    $('#frmSala').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idSala').val();
        const idProgramaEstudio = $('#idProgramaEstudioSala').val();
        const idDependencia = $('#idDependenciaSala').val();
        const nombre = $('#nombreSala').val().trim();
        const ubicacion = $('#ubicacionSala').val().trim();
        const observacion = $('#observacionSala').val().trim();

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la sala es obligatorio.');
            return;
        }

        const payload = { idProgramaEstudio, idDependencia, nombre, ubicacion, observacion };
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


    function estadoDetalleSala(estado, mensaje = '', selector = '#detalleSalaBienesEstado') {
        const $status = $(selector).removeClass('is-loading is-error is-empty');
        $status.prop('hidden', estado === 'loaded');
        $status.toggleClass('is-loading', estado === 'loading').toggleClass('is-error', estado === 'error').toggleClass('is-empty', estado === 'empty');
        $status.find('.organizacion-table-status__spinner').prop('hidden', estado !== 'loading');
        $status.find('[data-detail-message]').text(mensaje);
        $status.find('[data-detail-retry]').prop('hidden', estado !== 'error');
    }

    function cargarDetalleSala(id) {
        const solicitud = ++solicitudDetalleSala;
        salaDetalleActual = id;
        estadoDetalleSala('loading', 'Cargando bienes de la sala…');
        $.get(window.urlObtenerId, { id_sala: id }).done(function (response) {
            if (solicitud !== solicitudDetalleSala) return;
            const sala = response.sala || {};
            $('#detalleSalaPrograma').text(sala.programa_estudio?.nombre || sala.programaEstudio?.nombre || 'No asignado');
            $('#detalleSalaDependencia').text(sala.dependencia?.nombre || 'No asignada');
            const historial = Array.isArray(sala.historial_adscripciones) ? sala.historial_adscripciones : [];
            $('#detalleSalaHistorial').text(historial.length
                ? historial.map(fila => `${fila.nombreUnidad} (${fila.fechaInicio || 'fecha inicial no registrada'}${fila.fechaFin ? ' – ' + fila.fechaFin : ' – actual'})`).join('; ')
                : 'Pendiente de clasificación');
            $('#detalleSalaNombre').text(sala.nombre || 'Sin nombre');
            $('#detalleSalaUbicacion').text(sala.ubicacion || 'Sin ubicación');
            $('#detalleSalaObservacion').text(sala.observacion || 'Sin observaciones');
            const salaActiva = sala.st_registro === true || Number(sala.st_registro) === 1;
            $('#detalleSalaEstado').html(TablaEstandar.badgeEstado(salaActiva ? 'Activo' : 'Inactivo'));
            if (!Array.isArray(sala.bienes) || !Array.isArray(sala.grupos)) {
                estadoDetalleSala('error', 'No se pudo interpretar la lista de bienes o grupos de la sala.', '#detalleSalaBienesEstado');
                estadoDetalleSala('error', 'No se pudo interpretar la lista de bienes o grupos de la sala.', '#detalleSalaGruposEstado');
                modalDetalleSala.show();
                return;
            }
            const bienes = sala.bienes;
            const grupos = sala.grupos;
            detalleSalas.clear().rows.add(bienes).draw();
            estadoDetalleSala(bienes.length ? 'loaded' : 'empty', bienes.length ? '' : 'No hay bienes activos registrados en esta sala.');
            detalleGruposSala.clear().rows.add(grupos).draw();
            estadoDetalleSala(grupos.length ? 'loaded' : 'empty', grupos.length ? '' : 'No hay grupos activos registrados en esta sala.', '#detalleSalaGruposEstado');
            modalDetalleSala.show();
        }).fail(function (xhr) {
            if (solicitud !== solicitudDetalleSala) return;
            estadoDetalleSala('error', xhr.responseJSON?.message || 'No se pudieron cargar los detalles de la sala.');
            modalDetalleSala.show();
        });
    }

    $('#listaSalas').on('click', '.btnVerSala', function (event) {
        event.stopPropagation();
        cargarDetalleSala(Number($(this).data('id')));
    });

    $('#detalleSalaBienesEstado').on('click', '[data-detail-retry]', function () {
        if (salaDetalleActual !== null) cargarDetalleSala(salaDetalleActual);
    });
    $('#detalleSalaGruposEstado').on('click', '[data-detail-retry]', function () {
        if (salaDetalleActual !== null) cargarDetalleSala(salaDetalleActual);
    });
    $('#detalleSalaVerBienes').on('click', function (event) {
        event.preventDefault();
        if (salaDetalleActual !== null) window.location.assign(`${window.salaNavigationUrls.bienes}?idSala=${encodeURIComponent(salaDetalleActual)}`);
    });
    $('#detalleSalaVerGrupos').on('click', function (event) {
        event.preventDefault();
        if (salaDetalleActual !== null) window.location.assign(`${window.salaNavigationUrls.grupos}?id_sala=${encodeURIComponent(salaDetalleActual)}`);
    });
    function ajustarTablaDetalleSalaVisible(tabla, selector) {
        requestAnimationFrame(function () {
            const elemento = document.querySelector(selector);
            if (!elemento || elemento.getClientRects().length === 0) return;

            tabla.columns.adjust();
            tabla.responsive?.recalc();
            tabla.draw(false);
        });
    }

    function ajustarPestanaDetalleSalaActiva() {
        if ($('#detalleSalaGruposPane').hasClass('show') && $('#detalleSalaGruposPane').hasClass('active')) {
            ajustarTablaDetalleSalaVisible(detalleGruposSala, '#dtSalaDetalleGrupos');
            return;
        }

        ajustarTablaDetalleSalaVisible(detalleSalas, '#dtSalaDetalleBienes');
    }

    $('#detalleSala').on('shown.bs.modal', ajustarPestanaDetalleSalaActiva).on('hidden.bs.modal', function () {
        solicitudDetalleSala++;
        salaDetalleActual = null;
    });
    $('#detalleSalaTabs').on('shown.bs.tab', 'button[data-bs-target]', function () {
        if (this.getAttribute('data-bs-target') === '#detalleSalaGruposPane') {
            ajustarTablaDetalleSalaVisible(detalleGruposSala, '#dtSalaDetalleGrupos');
        } else {
            ajustarTablaDetalleSalaVisible(detalleSalas, '#dtSalaDetalleBienes');
        }
    });

    $('#listaSalas').on('click', '.btnEditar', function (event) {
        event.stopPropagation();
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_sala: id }, function (response) {
            const sala = response.sala;
            $('#idSala').val(sala.idSala);
            $('#idProgramaEstudioSala').val(sala.idProgramaEstudio || '');
            $('#idDependenciaSala').val(sala.idDependencia || '');
            $('#nombreSala').val(sala.nombre);
            $('#ubicacionSala').val(sala.ubicacion || '');
            $('#observacionSala').val(sala.observacion || '');
            actualizarEtiquetaGuardar('Actualizar');
            $('#agregarSalaLabel').text('Editar sala');
            $('#subtituloSalaModal').text('Actualice los datos de la sala que necesite modificar.');
            modalSala.show();
        });
    });

    $('#listaSalas').on('click', '.btnEliminar', function (event) {
        event.stopPropagation();
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const salaActiva = listaSalas.datos().some(function (sala) {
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
    $.when(llenarSelectProgramas(), llenarSelectDependencias()).then(listarSalas);
});
