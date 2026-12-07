$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarGrupo').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarGrupo').text(texto);
    };
    const escaparHtml = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    };
    const modalGrupo = new bootstrap.Modal(document.getElementById('agregarGrupo'));
    const modalDetalleGrupo = new bootstrap.Modal(document.getElementById('detalleGrupo'));
    const btnNuevoGrupo = document.querySelector('[data-bs-target="#agregarGrupo"]');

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
    const detalleGrupos = crearDataTable('#dtGrupoDetalleBienes', {
        pageLength: 5,
        lengthMenu: [[5, 10, 25], [5, 10, 25]],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        language: { emptyTable: '' },
        order: [[2, 'asc']],
        columns: [
            { data: null, orderable: false, searchable: false, className: 'control-columna', render: (_valor, tipo) => tipo === 'display' ? TablaEstandar.flecha() : '' },
            { data: 'idBien', className: 'grupo-detail-id-cell text-center', render: function (valor, tipo) { const id = String(valor ?? ''); return tipo === 'display' ? `<span class="tabla-id">#${escaparHtml(id)}</span>` : id; } },
            { data: 'descripcion', className: 'grupo-detail-description-cell', render: valor => escaparHtml(valor || 'Sin descripción') },
            { data: 'cbi', className: 'grupo-detail-cbi-cell', render: valor => escaparHtml(valor || 'S/N') },
            { data: 'codigoPatrimonial', className: 'columna-codigo-patrimonial', render: valor => escaparHtml(valor || 'S/N') },
            { data: null, className: 'grupo-detail-catalog-cell', render: (_valor, _tipo, bien) => escaparHtml([bien.marca?.nombre, bien.modelo?.nombre].filter(Boolean).join(' / ') || 'Sin marca o modelo') },
            { data: 'estado.nombre', className: 'text-center', defaultContent: 'Sin estado', render: function (valor, tipo) {
                const texto = valor || 'Sin estado';
                return tipo === 'display' ? TablaEstandar.badgeEstado(texto) : texto;
            } }
        ]
    });
    TablaEstandar.plegable(detalleGrupos, document.querySelector('#dtGrupoDetalleBienes_wrapper'), [
        [5, 132, 'Marca / modelo'], [4, 108, 'Código patrimonial'], [3, 76, 'CBI'], [6, 92, 'Estado']
    ], { columnaControl: 0, escucharResizeVentana: true, adaptarAlDibujar: true, usarLayoutAuto: true, limitarPorAnchoReal: true, ajustarAnchoAlContenido: true, anchosMinimos: { 0: 44, 1: 64, 2: 136, 3: 76, 4: 108, 5: 132, 6: 92 } });
    const parametrosGrupo = new URLSearchParams(window.location.search);
    let grupoQuerySala = parametrosGrupo.get('id_sala') || '';
    const filtroGrupoActivo = $('#listaGrupos [data-card-active-filter]');
    if (grupoQuerySala) filtroGrupoActivo.prop('hidden', false).find('[data-card-active-filter-label]').text(`Filtro activo: sala #${grupoQuerySala}`);
    const listaGrupos = crearListadoTarjetas('#listaGrupos', {
        cargar: () => $.get(window.urlListar, grupoQuerySala ? { id_sala: grupoQuerySala } : {}),
        extraer: respuesta => respuesta?.listar,
        mensajeCarga: 'Cargando grupos…',
        mensajeActualizacion: 'Actualizando grupos…',
        mensajeError: 'No se pudieron cargar los grupos. Compruebe la conexión e inténtelo nuevamente.',
        mensajeErrorConDatos: 'No se pudieron actualizar los grupos. Se conservan los registros anteriores.',
        textoBusqueda: grupo => [grupo.idGrupo, grupo.nombre, grupo.observacion, grupo.sala?.nombre, grupo.st_registro ? 'activo' : 'inactivo'].join(' '),
        despuesDeCargar: grupos => {
            const $select = $('#listaGruposFiltro0');
            const seleccionado = $select.val() || grupoQuerySala;
            const salas = new Map(grupos.filter(grupo => grupo.idSala && grupo.sala?.nombre).map(grupo => [String(grupo.idSala), grupo.sala.nombre]));
            $select.empty().append($('<option>', { value: '', text: 'Todas las salas' }));
            salas.forEach((nombre, id) => $select.append($('<option>', { value: id, text: nombre })));
            if (seleccionado && !salas.has(String(seleccionado))) $select.append($('<option>', { value: seleccionado, text: 'Sala seleccionada' }));
            $select.val(seleccionado || '');
        },
        renderizar: grupo => {
            const id = Number(grupo.idGrupo);
            const activa = !!grupo.st_registro;
            const totalBienes = Number(grupo.bienes_count || 0);
            const ver = TablaEstandar.boton({ id, clase: 'btnVer', icono: 'eye', texto: `Ver detalle de ${escaparHtml(grupo.nombre)}`, variante: 'ver' });
            const acciones = !puedeEditar ? TablaEstandar.grupo([ver]) : TablaEstandar.grupo([
                ver,
                activa ? TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: `Editar grupo ${id}`, variante: 'editar' }) : '',
                TablaEstandar.boton({ id, clase: 'btnCambiarEstado', icono: activa ? 'x-circle' : 'check-circle', texto: `${activa ? 'Desactivar' : 'Reactivar'} grupo ${id}`, variante: activa ? 'desactivar' : 'activar', datos: { activo: activa ? 1 : 0 } })
            ].filter(Boolean));
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Grupo · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(grupo.nombre || 'Sin nombre')}</h5></div>${TablaEstandar.badgeEstado(activa ? 'Activo' : 'Inactivo')}</div>
                ${grupo.observacion ? `<p class="organizacion-card__description">${escaparHtml(grupo.observacion)}</p>` : ''}
                <div class="organizacion-card__details"><div class="organizacion-card__detail"><i class="bi bi-door-open" aria-hidden="true"></i><span>${escaparHtml(grupo.sala?.nombre || 'Sin sala asignada')}</span></div></div>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts"><span class="organizacion-card__count"><i class="bi bi-boxes" aria-hidden="true"></i>${totalBienes} ${totalBienes === 1 ? 'bien' : 'bienes'}</span></div><div class="organizacion-card__actions" aria-label="Acciones de grupo">${acciones}</div></div>
            </article>`;
        }
    });
    const raizListaGrupos = document.getElementById('listaGrupos');
    function actualizarLimpiezaFiltrosGrupos() {
        const activos = Boolean(grupoQuerySala)
            || Array.from(raizListaGrupos.querySelectorAll('[data-card-filter]')).some(filtro => Boolean(filtro.value));
        const boton = raizListaGrupos.querySelector('[data-card-clear-filters]');
        const ocultar = !activos;
        if (boton && boton.hidden !== ocultar) boton.hidden = ocultar;
    }
    const observadorLimpiezaGrupos = new MutationObserver(actualizarLimpiezaFiltrosGrupos);
    observadorLimpiezaGrupos.observe(raizListaGrupos.querySelector('[data-card-clear-filters]'), { attributes: true, attributeFilter: ['hidden'] });
    raizListaGrupos.addEventListener('input', evento => {
        if (evento.target.matches('[data-card-search]')) actualizarLimpiezaFiltrosGrupos();
    });
    raizListaGrupos.addEventListener('change', actualizarLimpiezaFiltrosGrupos);
    raizListaGrupos.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-card-clear-filters]');
        if (!boton) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        raizListaGrupos.querySelectorAll('[data-card-filter]').forEach(filtro => { filtro.value = ''; });
        const filtroDeRuta = raizListaGrupos.querySelector('[data-card-clear-route-filter]');
        if (filtroDeRuta && !filtroGrupoActivo[0]?.hidden) filtroDeRuta.click();
        else listaGrupos.filtrar(raizListaGrupos.querySelector('[data-card-search]')?.value || '');
        actualizarLimpiezaFiltrosGrupos();
    }, true);
    actualizarLimpiezaFiltrosGrupos();

    $('#listaGrupos [data-card-clear-route-filter]').on('click', function () {
        parametrosGrupo.delete('id_sala');
        grupoQuerySala = '';
        $('#listaGruposFiltro0').val('');
        filtroGrupoActivo.prop('hidden', true);
        history.replaceState({}, '', `${window.location.pathname}${parametrosGrupo.toString() ? '?' + parametrosGrupo.toString() : ''}`);
        actualizarLimpiezaFiltrosGrupos();
        listaGrupos.recargar();
    });

    let solicitudDetalleGrupo = 0;
    let grupoDetalleActual = null;

    function llenarSelectSalas() {
        return $.get(window.urlListarSalas, { operativas: 1 }, function (response) {
            const select = $('#idSalaGrupo');
            select.empty().append('<option value="">Seleccione una sala</option>');
            (response.listar || []).forEach(function (sala) {
                select.append($('<option>', { value: sala.idSala, text: sala.nombre }));
            });
        });
    }

    function listarGrupos() {
        listaGrupos.recargar();
    }

    function limpiarFormulario() {
        $('#idGrupo').val('');
        $('#idSalaGrupo').val('');
        $('#nombreGrupo').val('');
        $('#observacionGrupo').val('');
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarGrupoLabel').text('Nuevo grupo');
        $('#subtituloGrupoModal').text('Asocie el grupo a una sala y defina su nombre.');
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

    function estadoDetalleGrupo(estado, mensaje = '') {
        const $status = $('#detalleGrupoBienesEstado').removeClass('is-loading is-error is-empty');
        $status.prop('hidden', estado === 'loaded');
        $status.toggleClass('is-loading', estado === 'loading').toggleClass('is-error', estado === 'error').toggleClass('is-empty', estado === 'empty');
        $status.find('.organizacion-table-status__spinner').prop('hidden', estado !== 'loading');
        $status.find('[data-detail-message]').text(mensaje);
        $status.find('[data-detail-retry]').prop('hidden', estado !== 'error');
    }

    function cargarDetalleGrupo(id) {
        const solicitud = ++solicitudDetalleGrupo;
        grupoDetalleActual = id;
        estadoDetalleGrupo('loading', 'Cargando bienes del grupo…');
        $.get(window.urlObtenerId, { id_grupo: id }).done(function (response) {
            if (solicitud !== solicitudDetalleGrupo) return;
            const grupo = response.grupo || {};
            if (!Array.isArray(grupo.bienes)) {
                estadoDetalleGrupo('error', 'No se pudo interpretar la lista de bienes del grupo.');
                modalDetalleGrupo.show();
                return;
            }
            const bienes = grupo.bienes;

            $('#detalleGrupoSala').text(grupo.sala?.nombre || 'No asignada');
            $('#detalleGrupoNombre').text(grupo.nombre || 'Sin nombre');
            $('#detalleGrupoObservacion').text(grupo.observacion || 'Sin observaciones');
            const activo = grupo.st_registro === true || Number(grupo.st_registro) === 1;
            $('#detalleGrupoEstado').html(TablaEstandar.badgeEstado(activo ? 'Activo' : 'Inactivo'));
            detalleGrupos.clear().rows.add(bienes).draw();
            estadoDetalleGrupo(bienes.length ? 'loaded' : 'empty', bienes.length ? '' : 'No hay bienes activos asociados a este grupo.');
            modalDetalleGrupo.show();
        }).fail(function (xhr) {
            if (solicitud !== solicitudDetalleGrupo) return;
            estadoDetalleGrupo('error', xhr.responseJSON?.message || 'No se pudieron cargar los detalles del grupo.');
            modalDetalleGrupo.show();
        });
    }

    $('#listaGrupos').on('click', '.btnVer', function (event) {
        event.stopPropagation();
        cargarDetalleGrupo(Number($(this).data('id')));
    });
    $('#detalleGrupoBienesEstado').on('click', '[data-detail-retry]', function () {
        if (grupoDetalleActual !== null) cargarDetalleGrupo(grupoDetalleActual);
    });
    $('#detalleGrupo').on('shown.bs.modal', function () {
        requestAnimationFrame(function () {
            const elemento = document.querySelector('#dtGrupoDetalleBienes');
            if (!elemento || elemento.getClientRects().length === 0) return;

            detalleGrupos.columns.adjust();
            detalleGrupos.responsive?.recalc();
            detalleGrupos.draw(false);
        });
    }).on('hidden.bs.modal', function () {
        solicitudDetalleGrupo++;
        grupoDetalleActual = null;
    });

    $('#listaGrupos').on('click', '.btnEditar', function (event) {
        event.stopPropagation();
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
            actualizarEtiquetaGuardar('Actualizar');
            $('#agregarGrupoLabel').text('Editar grupo');
            $('#subtituloGrupoModal').text('Actualice el nombre, la sala o la observación del grupo.');
            modalGrupo.show();
        });
    });

    $('#listaGrupos').on('click', '.btnCambiarEstado', function (event) {
        event.stopPropagation();
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const estaActivo = String($(this).data('activo')) === '1';
        const desactivarGrupo = function (confirmar) {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_grupo: id, confirmar: confirmar ? 1 : 0 },
                success: function (response) {
                    mostrarNotyf('success', response.men || (estaActivo ? 'Grupo desactivado.' : 'Grupo reactivado.'));
                    listarGrupos();
                },
                error: function (xhr) {
                    const respuesta = xhr.responseJSON || {};
                    if (xhr.status === 409 && respuesta.requiere_confirmacion) {
                        const cantidad = Number(respuesta.cantidad_bienes || 0);
                        const textoBienes = cantidad === 1 ? 'Se retirará la asociación de 1 bien con este grupo.' : 'Se retirarán las asociaciones de ' + cantidad + ' bienes con este grupo.';
                        Mconfirmar(
                            'Desactivar grupo con bienes',
                            textoBienes + ' Si continúas, el grupo quedará inactivo. Los bienes y sus otras asociaciones se conservarán. ¿Deseas continuar?',
                            function () { desactivarGrupo(true); }
                        );
                        return;
                    }
                    mostrarNotyf('error', respuesta.men || 'No se pudo desactivar el grupo.');
                }
            });
        };

        if (!estaActivo) {
            Mconfirmar('Reactivar grupo', '¿Deseas reactivar este grupo? Las asociaciones retiradas no se restaurarán automáticamente.', function () {
                desactivarGrupo(false);
            });
            return;
        }

        Mconfirmar('Desactivar grupo', '¿Deseas desactivar este grupo?', function () {
            desactivarGrupo(false);
        });
    });

    $('#agregarGrupo').on('hidden.bs.modal', limpiarFormulario);
    $.when(llenarSelectSalas()).then(listarGrupos);
});
