$(document).ready(function () {
    const modalInventario = new bootstrap.Modal(document.getElementById('agregarInventario'));
    const modalDetalleInventario = new bootstrap.Modal(document.getElementById('detalleInventario'));
    const filterEstado = $('#filtroEstadoInventario');
    const filterPrograma = $('#filtroProgramaInventario');
    const filterDependencia = $('#filtroDependenciaInventario');
    const filterSala = $('#filtroSalaInventario');
    const filterTipo = $('#filtroTipoInventario');
    const filterPeriodo = $('#filtroPeriodoInventario');
    const filterSerie = $('#filtroSerieInventario');
    const filterNumero = $('#filtroNumeroInventario');
    const mostrarAnuladosSwitch = $('#mostrarAnuladosInventario');
    const puedeEditar = !!window.puedeEditar && !!window.puedeInventariar;
    mostrarAnuladosSwitch.prop('checked', !!window.mostrarAnuladosInventario);
    let solicitudProgramas = 0;
    let solicitudDependencias = 0;
    let solicitudSalasFormulario = 0;
    let solicitudPersonales = 0;
    let solicitudDetalleInventario = 0;
    let tablaDetalleBienes = null;

    function escaparHtml(valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    }

    function estadoBadge(estado, registroActivo = true) {
        const value = String(estado ?? '').trim() || 'Sin estado';
        const presentaciones = {
            ABIERTO: { clase: 'abierto', icono: 'fa-clock' },
            CERRADO: { clase: 'cerrado', icono: 'fa-circle-check' },
            ANULADO: { clase: 'anulado', icono: 'fa-circle-xmark' }
        };
        const presentacion = registroActivo
            ? (presentaciones[value] || { clase: 'neutral', icono: 'fa-circle-info' })
            : { clase: 'neutral', icono: 'fa-circle-minus' };
        const texto = registroActivo ? value : `Desactivado · ${value}`;

        return `<span class="inventario-status-badge inventario-status-badge--${presentacion.clase}"><i class="fa-solid ${presentacion.icono}" aria-hidden="true"></i><span>${escaparHtml(texto)}</span></span>`;
    }

    function nombreResponsableSnapshot(inventario, campoNombre, campoId) {
        const nombre = String(inventario[campoNombre] || '').trim();
        return nombre || (inventario[campoId] ? 'No registrado' : '');
    }

    function celdaResumenInventario(principal, secundario = '', etiqueta = '') {
        const titulo = [principal, secundario].filter(Boolean).join(' · ');
        return `<span class="inventario-cell-summary"${titulo ? ` title="${escaparHtml(titulo)}"` : ''}>${principal ? `<strong class="inventario-cell-summary__primary">${escaparHtml(principal)}</strong>` : ''}${secundario ? `<span class="inventario-cell-summary__secondary">${etiqueta ? `${escaparHtml(etiqueta)} · ` : ''}${escaparHtml(secundario)}</span>` : ''}</span>`;
    }

    function textoResponsablesInventario(row) {
        return [
            ['Coordinador', nombreResponsableSnapshot(row, 'nombreCoordinadorArea', 'idCoordinadorArea') || 'No asignado'],
            ['Asistente T1', nombreResponsableSnapshot(row, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1') || 'No asignado'],
            ['Asistente T2', nombreResponsableSnapshot(row, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2') || 'No asignado']
        ].map(([rol, nombre]) => `${rol}: ${nombre}`).join(' · ');
    }

    function celdaResponsablesInventario(row) {
        const coordinador = nombreResponsableSnapshot(row, 'nombreCoordinadorArea', 'idCoordinadorArea') || 'No asignado';
        const asistentes = [
            { etiqueta: 'Asistente T1', nombre: nombreResponsableSnapshot(row, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1') || 'No asignado' },
            { etiqueta: 'Asistente T2', nombre: nombreResponsableSnapshot(row, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2') || 'No asignado' }
        ];
        const titulo = escaparHtml(textoResponsablesInventario(row));
        const secundarios = asistentes.map(({ etiqueta, nombre }) =>
            `<span class="inventario-cell-summary__secondary"><span class="inventario-cell-summary__label">${escaparHtml(etiqueta)} · </span>${escaparHtml(nombre)}</span>`
        ).join('');

        return `<span class="inventario-cell-summary" title="${titulo}"><strong class="inventario-cell-summary__primary">${escaparHtml(coordinador)}</strong>${secundarios}</span>`;
    }

    function parsearFecha(fecha) {
        if (!fecha) {
            return null;
        }

        const valor = typeof fecha === 'string' ? fecha.trim() : fecha;
        if (!valor) {
            return null;
        }

        let fechaBase = valor;

        if (/^\d{4}-\d{2}-\d{2}(T|\s)/.test(valor)) {
            fechaBase = valor.slice(0, 10);
        }

        if (/^\d{4}-\d{2}-\d{2}$/.test(fechaBase)) {
            const [anio, mes, dia] = fechaBase.split('-').map(Number);
            return new Date(anio, mes - 1, dia, 12, 0, 0);
        }

        const fechaDate = new Date(valor);
        return Number.isNaN(fechaDate.getTime()) ? null : fechaDate;
    }

    function formatoLocalFecha(date) {
        const anio = date.getFullYear();
        const mes = String(date.getMonth() + 1).padStart(2, '0');
        const dia = String(date.getDate()).padStart(2, '0');
        return `${anio}-${mes}-${dia}`;
    }

    function formatearFechaInput(fecha) {
        const valor = parsearFecha(fecha);
        if (!valor) {
            return formatoLocalFecha(new Date());
        }

        return formatoLocalFecha(valor);
    }

    function formatearFechaLista(fecha) {
        const valor = parsearFecha(fecha);
        if (!valor) {
            return 'Sin fecha';
        }

        return valor.toLocaleDateString('es-PE');
    }

    function formatearFechaHoraLista(fecha) {
        if (!fecha) return 'No registrada';
        const valor = new Date(fecha);
        return Number.isNaN(valor.getTime())
            ? 'No registrada'
            : valor.toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' });
    }

    const table = $('#dtInventario').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: false,
        scrollX: true,
        scrollY: 'min(62vh, 42rem)',
        scrollCollapse: true,
        autoWidth: false,
        layout: {
            topStart: ['pageLength', 'buttons'],
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging'
        },
        language: {
            search: '',
            searchPlaceholder: 'Buscar inventarios',
            emptyTable: '',
            zeroRecords: 'No se encontraron inventarios para los filtros aplicados.'
        },
        initComplete: function () {
            this.api().table().container().querySelector('.dt-search input, .dataTables_filter input')
                ?.setAttribute('aria-label', 'Buscar inventarios');
        },
        buttons: [
            'copy',
            {
                extend: 'excel',
                exportOptions: {
                    rows: function (index, data) {
                        return data?.st_inventario !== 'ANULADO';
                    }
                }
            },
            'pdf'
        ],
        order: [[9, 'asc'], [0, 'desc']],
        columns: [
            { data: 'idInventario', width: '4.5rem', className: 'inventario-col-id', render: function (id, type) { return type === 'display' ? `<span class="inventario-id">#${escaparHtml(id)}</span>` : id; } },
            { data: null, width: '12rem', className: 'inventario-col-unidad', render: function (data, type, row) {
                const nombre = row.nombreUnidadSnapshot || row.dependencia?.nombre || row.programa_estudio?.nombre || row.programaEstudio?.nombre || 'Pendiente de clasificación';
                const tipoUnidad = row.tipoUnidadSnapshot === 'DEPENDENCIA'
                    ? 'Dependencia'
                    : row.tipoUnidadSnapshot === 'PROGRAMA'
                        ? 'Programa'
                        : row.idDependencia
                            ? 'Dependencia'
                            : row.idProgramaEstudio
                                ? 'Programa'
                                : 'Unidad sin clasificar';
                if (type === 'sort' || type === 'type') return nombre;
                if (type === 'filter') return `${nombre} ${tipoUnidad}`;
                return type === 'display' ? celdaResumenInventario(nombre, tipoUnidad) : `${nombre} · ${tipoUnidad}`;
            } },
            { data: null, width: '9.5rem', className: 'inventario-col-sala', render: function (data, type, row) {
                const nombre = row.sala?.nombre || row.nombreSalaSnapshot || 'No asignada';
                return type === 'display' ? celdaResumenInventario(nombre) : nombre;
            } },
            { data: 'serie', width: '8.5rem', className: 'inventario-col-correlativo', render: function (data, type, row) {
                const serie = data || 'Sin serie';
                const numero = row.numero || 'Sin número';
                if (type !== 'display') return `${serie}-${numero}`;
                return celdaResumenInventario(numero === 'Sin número' ? numero : `N.º ${numero}`, serie === 'Sin serie' ? '' : serie, serie === 'Sin serie' ? '' : 'Serie');
            } },
            { data: null, width: '16rem', className: 'inventario-col-responsables', render: function (data, type, row) {
                const coordinador = nombreResponsableSnapshot(row, 'nombreCoordinadorArea', 'idCoordinadorArea');
                if (type === 'display') return celdaResponsablesInventario(row);
                if (type === 'sort' || type === 'type') return coordinador || 'No asignado';
                if (type === 'filter') return textoResponsablesInventario(row);
                return textoResponsablesInventario(row);
            } },
            { data: 'fechaEntrega', width: '7rem', className: 'inventario-col-fecha', render: function (data, type) { if (type === 'sort' || type === 'type') return data || ''; const texto = formatearFechaLista(data); return type === 'display' ? `<time class="inventario-date" datetime="${escaparHtml(data || '')}">${escaparHtml(texto)}</time>` : texto; } },
            { data: 'fechaCierre', width: '8.5rem', className: 'inventario-col-fecha', render: function (data, type) { if (type === 'sort' || type === 'type') return data || ''; const texto = formatearFechaHoraLista(data); return type === 'display' ? `<time class="inventario-date" datetime="${escaparHtml(data || '')}">${escaparHtml(texto)}</time>` : texto; } },
            { data: 'fechaAnulacion', width: '8.5rem', className: 'inventario-col-fecha', render: function (data, type) { if (type === 'sort' || type === 'type') return data || ''; const texto = formatearFechaHoraLista(data); return type === 'display' ? `<time class="inventario-date" datetime="${escaparHtml(data || '')}">${escaparHtml(texto)}</time>` : texto; } },
            { data: 'st_inventario', width: '7.5rem', className: 'inventario-col-estado', render: function (data, type, row) {
                const estado = data || 'ABIERTO';
                const texto = row.st_registro ? estado : `Desactivado · ${estado}`;
                if (type === 'sort' || type === 'type' || type === 'filter') return texto;
                return estadoBadge(estado, !!row.st_registro);
            } },
            { data: null, width: '1px', visible: false, searchable: false, orderable: true, render: function (data, type, row) { if (type === 'display') return ''; if (!row.st_registro) return 3; if (row.st_inventario === 'ANULADO') return 2; if (row.st_inventario === 'CERRADO') return 1; return 0; } },
            { data: 'idInventario', width: '8rem', className: 'inventario-col-acciones', orderable: false, render: function (id, type, row) {
                const btnDetalle = `<button type="button" class="btn btn-sm btn-outline-info btnDetalle" data-id="${id}" title="Detalle" aria-label="Ver detalle del inventario ${id}"><i class="bi bi-list-ul" aria-hidden="true"></i></button>`;
                if (!row.st_registro) {
                    return '<span class="text-muted small">Sin acciones</span>';
                }
                if (!puedeEditar) {
                    return `<div class="d-flex justify-content-center gap-2 flex-wrap">${btnDetalle}</div>`;
                }

                const btnEditar = row.st_inventario === 'ABIERTO'
                    ? `<button type="button" class="btn btn-sm btn-outline-primary btnEditar" data-id="${id}" title="Editar" aria-label="Editar inventario ${id}"><i class="bi bi-pencil" aria-hidden="true"></i></button>`
                    : '';

                const salaInactiva = row.sala?.st_registro === false;
                const puedeReabrir = puedeEditar && !!row.sala && (!salaInactiva || !!window.esAdministradorInventarios);
                const btnEstado = row.st_inventario === 'CERRADO' && puedeReabrir
                    ? `<button type="button" class="btn btn-sm btn-outline-success btnReabrir" data-id="${id}" title="${salaInactiva ? 'Reapertura administrativa excepcional' : 'Reabrir'}" aria-label="Reabrir inventario ${id}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>`
                    : row.st_inventario === 'ABIERTO'
                        ? `<button type="button" class="btn btn-sm btn-outline-primary btnCerrar" data-id="${id}" title="Cerrar" aria-label="Cerrar inventario ${id}"><i class="bi bi-check2-circle" aria-hidden="true"></i></button>`
                        : '';

                const btnAnular = row.st_inventario !== 'ANULADO'
                    ? `<button type="button" class="btn btn-sm btn-outline-danger btnAnular" data-id="${id}" title="Anular" aria-label="Anular inventario ${id}"><i class="bi bi-slash-circle" aria-hidden="true"></i></button>`
                    : '';

                return `
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        ${btnDetalle}
                        ${btnEditar}
                        ${btnEstado}
                        ${btnAnular}
                        ${row.st_inventario !== 'ANULADO' ? `<button type="button" class="btn btn-sm btn-outline-danger btnEliminar" data-id="${id}" title="Desactivar" aria-label="Desactivar inventario ${id}"><i class="bi bi-trash" aria-hidden="true"></i></button>` : ''}
                    </div>`;
            } }
        ]
    });

    const contenedorTablaInventario = document.querySelector('.inventario-table-shell');
    let cuadroAjusteColumnas = 0;
    let anchoContenedorTabla = contenedorTablaInventario?.getBoundingClientRect().width || 0;
    let observerContenedorTabla;

    function programarAjusteColumnasInventario() {
        if (cuadroAjusteColumnas || !contenedorTablaInventario) return;

        cuadroAjusteColumnas = window.requestAnimationFrame(function () {
            cuadroAjusteColumnas = 0;
            if (!contenedorTablaInventario.isConnected || contenedorTablaInventario.getBoundingClientRect().width === 0) return;
            table.columns.adjust();
        });
    }

    if (contenedorTablaInventario && typeof ResizeObserver === 'function') {
        observerContenedorTabla = new ResizeObserver(function (entradas) {
            const nuevoAncho = entradas[0]?.contentRect.width ?? contenedorTablaInventario.getBoundingClientRect().width;
            if (Math.abs(nuevoAncho - anchoContenedorTabla) < 1) return;
            anchoContenedorTabla = nuevoAncho;
            programarAjusteColumnasInventario();
        });
        observerContenedorTabla.observe(contenedorTablaInventario);
    } else {
        window.addEventListener('resize', programarAjusteColumnasInventario, { passive: true });
    }

    window.addEventListener('pagehide', function () {
        observerContenedorTabla?.disconnect();
        if (cuadroAjusteColumnas) window.cancelAnimationFrame(cuadroAjusteColumnas);
    }, { once: true });
    window.addEventListener('pageshow', function (evento) {
        if (!evento.persisted) return;
        observerContenedorTabla?.observe(contenedorTablaInventario);
        programarAjusteColumnasInventario();
    });

    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable.id !== 'dtInventario' || mostrarAnuladosSwitch.is(':checked')) {
            return true;
        }

        return settings.aoData[dataIndex]?._aData?.st_inventario !== 'ANULADO';
    });

    function poblarSelect(selector, data, valueField, labelField, placeholder) {
        const select = $(selector);
        select.empty().append($('<option>', { value: '', text: placeholder }));
        (data || []).forEach(function (item) {
            const label = `${item.nombre || ''} ${item.apellido || ''}`.trim() || item.nombre || item.descripcion || item.codigo || item.numero || 'Registro';
            select.append($('<option>', { value: item[valueField], text: label }));
        });
    }

    function llenarSelectProgramas() {
        const solicitudActual = ++solicitudProgramas;
        return $.get(window.urlListarProgramas, function (response) {
            if (solicitudActual !== solicitudProgramas) return;
            const programas = response.listar || [];
            poblarSelect('#filtroProgramaInventario', programas, 'idProgramaEstudio', 'nombre', 'Todos los programas autorizados');
            poblarSelect('#idProgramaEstudioInventario', programas.filter(programa => programa.st_registro), 'idProgramaEstudio', 'nombre', 'Seleccione un programa');
        }).fail(() => {
            if (solicitudActual !== solicitudProgramas) return;
            $('#filtroProgramaInventario, #idProgramaEstudioInventario').empty().append($('<option>', { value: '', text: 'No se pudieron cargar los programas' }));
            mostrarNotyf('error', 'No se pudieron cargar los programas. Puedes volver a intentarlo recargando la vista.');
        });
    }

    function llenarSelectDependencias() {
        const solicitudActual = ++solicitudDependencias;
        return $.get(window.urlListarDependencias).done(response => {
            if (solicitudActual !== solicitudDependencias) return;
            const dependencias = response.listar || [];
            poblarSelect('#idDependenciaInventario', dependencias.filter(d => d.st_registro), 'idDependencia', 'nombre', 'Seleccione una dependencia');
            poblarSelect('#filtroDependenciaInventario', dependencias.filter(d => d.st_registro), 'idDependencia', 'nombre', 'Todas las dependencias autorizadas');
        }).fail(() => {
            if (solicitudActual !== solicitudDependencias) return;
            $('#filtroDependenciaInventario, #idDependenciaInventario').empty().append($('<option>', { value: '', text: 'No se pudieron cargar las dependencias' }));
            mostrarNotyf('error', 'No se pudieron cargar las dependencias. Puedes volver a intentarlo recargando la vista.');
        });
    }

    let solicitudSalasFiltro = 0;
    function llenarFiltroSalas(idProgramaEstudio = '') {
        const solicitudActual = ++solicitudSalasFiltro;
        const params = { incluir_inactivos: 1 };
        if (idProgramaEstudio) params.id_programa_estudio = idProgramaEstudio;

        return $.get(window.urlListarSalas, params, function (response) {
            if (solicitudActual !== solicitudSalasFiltro) return;
            poblarSelect('#filtroSalaInventario', response.listar || [], 'idSala', 'nombre', 'Todas las salas autorizadas');
        }).fail(function (_xhr, estado) {
            if (estado === 'abort' || solicitudActual !== solicitudSalasFiltro) return;
            $('#filtroSalaInventario').empty().append($('<option>', { value: '', text: 'No se pudieron cargar las salas' }));
            mostrarNotyf('error', 'No se pudieron cargar las salas para filtrar.');
        });
    }

    function llenarSelectSalasPorUnidad(tipoUnidad, idUnidad) {
        const solicitudActual = ++solicitudSalasFormulario;
        const select = $('#idSalaInventario');
        select.empty().append('<option value="">Seleccione una sala</option>');
        if (!idUnidad) return $.Deferred().resolve().promise();
        const params = { operativas: 1 };
        if (tipoUnidad === 'DEPENDENCIA') params.id_dependencia = idUnidad;
        else params.id_programa_estudio = idUnidad;
        return $.get(window.urlListarSalas, params, function (response) {
            if (solicitudActual !== solicitudSalasFormulario) return;
            const salas = response.listar || [];
            salas.forEach(function (sala) {
                select.append($('<option>', { value: sala.idSala, text: sala.nombre || 'Sala' }));
            });
        }).fail(function (_xhr, estado) {
            if (estado === 'abort' || solicitudActual !== solicitudSalasFormulario) return;
            select.empty().append($('<option>', { value: '', text: 'No se pudieron cargar las salas' }));
            mostrarNotyf('error', 'No se pudieron cargar las salas de la unidad seleccionada.');
        });
    }

    function cargarCorrelativoInventario() {
        const idSala = $('#idSalaInventario').val();
        if (!idSala || $('#idInventario').val()) return;

        $.ajax({
            type: 'POST',
            url: window.urlCorrelativoInventario,
            data: {
                idSala: idSala
            },
            success: function (response) {
                $('#serieInventario').val(response.serie || '');
                $('#numeroInventario').val(response.numero || '');
            }
        });
    }

    function llenarSelectSalas() {
        const solicitudActual = ++solicitudSalasFormulario;
        return $.get(window.urlListarSalas, { operativas: 1 }, function (response) {
            if (solicitudActual !== solicitudSalasFormulario) return;
            poblarSelect('#idSalaInventario', response.listar || [], 'idSala', 'nombre', 'Seleccione una sala');
        }).fail(function (_xhr, estado) {
            if (estado === 'abort' || solicitudActual !== solicitudSalasFormulario) return;
            $('#idSalaInventario').empty().append($('<option>', { value: '', text: 'No se pudieron cargar las salas' }));
            mostrarNotyf('error', 'No se pudieron cargar las salas disponibles.');
        });
    }

    function llenarSelectPersonales(idProgramaEstudio, idSala) {
        const solicitudActual = ++solicitudPersonales;
        const params = idSala ? { id_sala: idSala } : (idProgramaEstudio ? { id_programa_estudio: idProgramaEstudio } : {});

        return $.get(window.urlListarPersonalesInventario, params, function (response) {
            if (solicitudActual !== solicitudPersonales) return;
            const personal = response.listar || [];
            poblarSelect('#idCoordinadorAreaInventario', response.coordinadores || personal, 'idPersonal', 'nombre', 'Seleccione un coordinador');
            poblarSelect('#idAsistenteAreaT1Inventario', response.asistentesT1 || personal, 'idPersonal', 'nombre', 'Seleccione un asistente T1');
            poblarSelect('#idAsistenteAreaT2Inventario', response.asistentesT2 || personal, 'idPersonal', 'nombre', 'Seleccione un asistente T2');
        }).fail(function (_xhr, estado) {
            if (estado === 'abort' || solicitudActual !== solicitudPersonales) return;
            ['#idCoordinadorAreaInventario', '#idAsistenteAreaT1Inventario', '#idAsistenteAreaT2Inventario'].forEach(selector => {
                $(selector).empty().append($('<option>', { value: '', text: 'No se pudieron cargar responsables' }));
            });
            mostrarNotyf('error', 'No se pudieron cargar los responsables para el ámbito seleccionado.');
        });
    }

    function llenarSelectBienesDetalle() {
        return $.get(window.urlListarBienes, function (response) {
            const bienes = response.listar || [];
            const select = $('#idBienDetalleInventario');
            select.empty().append('<option value="">Seleccione un bien</option>');
            bienes.forEach(function (bien) {
                const grupos = Array.isArray(bien.grupos) ? bien.grupos.map(grupo => grupo.nombre).filter(Boolean).join(', ') : '';
                const label = `${bien.descripcion || 'Sin descripción'} | ${bien.cbi || 'S/N'}${grupos ? ' | ' + grupos : ''}`;
                select.append($('<option>', { value: bien.idBien, text: label }));
            });
        });
    }

    let solicitudListado = 0;
    let detalleContextualAbierto = false;
    function actualizarEstadoTablaInventarios(estado, mensaje = '') {
        const elemento = document.getElementById('inventarioTableStatus');
        if (!elemento) return;
        const $estado = $(elemento);
        const tieneFilas = table.rows().count() > 0;
        const mostrar = estado === 'loading' || estado === 'error' || (estado === 'empty' && !tieneFilas);
        $estado.prop('hidden', !mostrar).removeClass('is-loading is-loaded is-empty is-error').addClass(`is-${estado}`);
        $estado.attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $('.inventario-table-shell').attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $estado.find('.spinner-border').prop('hidden', estado !== 'loading');
        $estado.find('[data-inventario-table-message]').text(mensaje);
        $estado.find('[data-inventario-table-retry]').prop('hidden', estado !== 'error');
    }

    function listarInventarios() {
        const solicitudActual = ++solicitudListado;
        actualizarEstadoTablaInventarios('loading', table.rows().count() ? 'Actualizando inventarios…' : 'Cargando inventarios…');
        const filtros = {
            id_programa_estudio: filterPrograma.val() || undefined,
            id_dependencia: filterDependencia.val() || undefined,
            id_sala: filterSala.val() || undefined,
            estado: filterEstado.val() || undefined,
            tipo: filterTipo.val() || undefined,
            periodo: filterPeriodo.val().trim() || undefined,
            serie: filterSerie.val().trim() || undefined,
            numero: filterNumero.val().trim() || undefined
        };
        if (window.idInventarioContextual) filtros.id_inventario = window.idInventarioContextual;

        $.get(window.urlListar, filtros, function (response) {
            if (solicitudActual !== solicitudListado) return;
            if (!Array.isArray(response?.listar)) {
                actualizarEstadoTablaInventarios('error', 'No se pudieron cargar los inventarios.');
                mostrarNotyf('error', 'La respuesta de inventarios no tiene el formato esperado.');
                return;
            }
            table.settings()[0].oLanguage.sZeroRecords = response.listar.length
                ? 'No se encontraron inventarios para los filtros aplicados.'
                : '';
            table.clear().rows.add(response.listar);
            table.page('first').draw();
            actualizarEstadoTablaInventarios(response.listar.length ? 'loaded' : 'empty', response.listar.length ? '' : 'No hay inventarios que coincidan con los filtros seleccionados.');
            const contextual = Number(window.idInventarioContextual || 0);
            if (contextual > 0 && !detalleContextualAbierto) {
                const inventario = response.listar.find(item => Number(item.idInventario) === contextual);
                if (inventario) {
                    detalleContextualAbierto = true;
                    table.rows().every(function () {
                        if (Number(this.data()?.idInventario) === contextual) {
                            $(this.node()).addClass('inventario-contextual-focus');
                        }
                    });
                    $('#inventarioContextualStatus').prop('hidden', true);
                    $('#detalleInventarioContexto').prop('hidden', false);
                    listarDetallesInventario(contextual);
                    modalDetalleInventario.show();
                    // El contexto identifica la llegada inicial; deja de limitar los filtros
                    // una vez abierto el inventario exacto para permitir continuar navegando.
                    window.idInventarioContextual = null;
                } else {
                    $('#inventarioContextualStatus').prop('hidden', false);
                    mostrarNotyf('warning', 'El registro ya no está disponible para tu ámbito.');
                    window.idInventarioContextual = null;
                }
            }
        }).fail(function (_xhr, estado) {
            if (estado === 'abort' || solicitudActual !== solicitudListado) return;
            actualizarEstadoTablaInventarios('error', table.rows().count() ? 'No se pudieron actualizar los inventarios. Se conservan los resultados anteriores.' : 'No se pudieron cargar los inventarios.');
            if (window.idInventarioContextual) {
                $('#inventarioContextualStatus').prop('hidden', false);
                mostrarNotyf('warning', 'El registro ya no está disponible para tu ámbito.');
                window.idInventarioContextual = null;
                return;
            }
            mostrarNotyf('error', 'No se pudieron actualizar los inventarios. Se conservan los resultados anteriores.');
        });
    }

    $('[data-inventario-table-retry]').on('click', listarInventarios);

    let temporizadorFiltros = null;
    function listarInventariosConDemora() {
        window.clearTimeout(temporizadorFiltros);
        temporizadorFiltros = window.setTimeout(listarInventarios, 250);
    }

    function cambiarEstadoInventario(idInventario, nuevoEstado, mensaje, motivoReapertura = null, motivoAnulacion = null) {
        Mconfirmar('Actualizar estado', mensaje, function () {
            $.ajax({
                type: 'POST',
                url: window.urlCambiarEstado,
                data: {
                    id_inventario: idInventario,
                    st_inventario: nuevoEstado,
                    motivo_reapertura: motivoReapertura,
                    motivo_anulacion: motivoAnulacion
                },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Estado actualizado.');
                    listarInventarios();
                },
                error: function (xhr) {
                    const mensaje = xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo cambiar el estado.';
                    mostrarNotyf('error', mensaje);
                }
            });
        });
    }

    function limpiarDetalleInventario() {
        [
            '#detalleInventarioTitulo', '#detalleInventarioId', '#detalleInventarioTipo',
            '#detalleInventarioUnidadLabel', '#detalleInventarioPrograma',
            '#detalleInventarioSala', '#detalleInventarioCoordinador', '#detalleInventarioAsistenteT1',
            '#detalleInventarioAsistenteT2', '#detalleInventarioFechaEntrega', '#detalleInventarioFechaCreacion',
            '#detalleInventarioFechaCierre', '#detalleInventarioFechaAnulacion', '#detalleInventarioObservacion'
        ].forEach(selector => $(selector).text('—'));
        $('#detalleInventarioEstado').empty();
        $('#detalleInventarioTablaPanel').prop('hidden', true);
        $('#buscarBienesDetalle').val('');
        $('#limpiarBusquedaBienesDetalle').prop('disabled', true);
        if (tablaDetalleBienes) {
            tablaDetalleBienes.search('').order([]).clear().draw();
        }
    }

    function mostrarEstadoBienesDetalle(mensaje, tipo = 'loading') {
        const presentaciones = {
            loading: { icono: 'fa-spinner fa-spin', rol: 'status' },
            empty: { icono: 'fa-box-open', rol: 'status' },
            error: { icono: 'fa-circle-exclamation', rol: 'alert' }
        };
        const presentacion = presentaciones[tipo] || presentaciones.loading;
        $('#detalleInventarioBienesEstado')
            .attr('role', presentacion.rol)
            .attr('aria-live', tipo === 'error' ? 'assertive' : 'polite')
            .removeClass('detalle-inventario-bienes-status--empty detalle-inventario-bienes-status--error')
            .toggleClass('detalle-inventario-bienes-status--empty', tipo === 'empty')
            .toggleClass('detalle-inventario-bienes-status--error', tipo === 'error')
            .empty()
            .append($('<i>', { class: `fa-solid ${presentacion.icono}`, 'aria-hidden': 'true' }))
            .append($('<span>').text(mensaje))
            .prop('hidden', false);
        $('#detalleInventarioTablaPanel').prop('hidden', true);
    }

    function valorDetalleBien(valor, alternativo = 'No asignado') {
        const texto = String(valor ?? '').trim();
        return texto || alternativo;
    }

    function gruposDetalleBien(detalle) {
        const snapshots = Array.isArray(detalle.grupos_snapshot)
            ? detalle.grupos_snapshot
            : (Array.isArray(detalle.gruposSnapshot) ? detalle.gruposSnapshot : []);
        const nombres = snapshots.map(grupo => String(grupo?.nombreGrupo ?? '').trim()).filter(Boolean);
        if (nombres.length) return [...new Set(nombres)].join(', ');
        return valorDetalleBien(detalle.nombreGrupo);
    }

    function textoBusquedaDetalleBien(detalle) {
        return [
            detalle.idBien,
            detalle.cbi,
            detalle.codigoPatrimonial,
            detalle.nroDRELM,
            detalle.descripcion,
            detalle.nombreTipo,
            detalle.nombreMarca,
            detalle.nombreModelo,
            detalle.serieMedida,
            detalle.color,
            detalle.nombreEstado,
            detalle.condicionFisicaSnapshot,
            detalle.nombreSalaSnapshot,
            detalle.nombreUnidadSnapshot,
            detalle.nombreCustodioSnapshot,
            detalle.nombreEstadoOperativoSnapshot,
            gruposDetalleBien(detalle),
            detalle.otrasEspecificaciones
        ].filter(valor => valor !== null && valor !== undefined).join(' ');
    }

    function campoFichaBien(etiqueta, valor, alternativo = 'No asignado', ancho = '') {
        return `<div class="inventario-detail-field${ancho ? ` ${ancho}` : ''}"><dt>${escaparHtml(etiqueta)}</dt><dd>${escaparHtml(valorDetalleBien(valor, alternativo))}</dd></div>`;
    }

    function fichaExpandidaBien(detalle) {
        const idDetalle = `detalleBien-${escaparHtml(detalle?.idBien ?? '')}`;
        const campos = [
            campoFichaBien('ID del bien', detalle.idBien, 'No disponible'),
            campoFichaBien('Código patrimonial', detalle.codigoPatrimonial, 'No registrado'),
            campoFichaBien('Número DRELM', detalle.nroDRELM, 'No registrado'),
            campoFichaBien('Tipo', detalle.nombreTipo, 'No registrado'),
            campoFichaBien('Serie', detalle.serieMedida, 'No registrada'),
            campoFichaBien('Color', detalle.color, 'No registrado'),
            campoFichaBien('Unidad organizacional', detalle.nombreUnidadSnapshot, 'No asignada'),
            campoFichaBien('Sala', detalle.nombreSalaSnapshot, 'No asignada'),
            campoFichaBien('Grupo(s)', gruposDetalleBien(detalle)),
            campoFichaBien('Estado operativo', detalle.nombreEstadoOperativoSnapshot, 'No registrado'),
            campoFichaBien('Custodio', detalle.nombreCustodioSnapshot, 'No asignado'),
            campoFichaBien('Otras especificaciones', detalle.otrasEspecificaciones, 'Sin especificaciones adicionales', 'inventario-detail-field--wide')
        ].join('');

        return `<div id="${idDetalle}" class="inventario-detail-sheet" role="group" aria-label="Información adicional del bien"><dl>${campos}</dl></div>`;
    }

    function insigniaEstadoBien(valor) {
        const texto = valorDetalleBien(valor, 'No registrado');
        const normalizado = texto.toLocaleUpperCase('es');
        const estado = normalizado === 'BUENO'
            ? { clase: 'inventario-detail-state--bueno', icono: 'fa-circle-check' }
            : normalizado === 'MALO'
                ? { clase: 'inventario-detail-state--malo', icono: 'fa-circle-xmark' }
                : { clase: 'inventario-detail-state--neutral', icono: 'fa-circle-info' };
        return `<span class="inventario-detail-state ${estado.clase}"><i class="fa-solid ${estado.icono}" aria-hidden="true"></i><span>${escaparHtml(texto)}</span></span>`;
    }

    function inicializarTablaDetalleBienes() {
        if (tablaDetalleBienes) return tablaDetalleBienes;
        activarTooltipEncabezadoDetalleBienes();

        tablaDetalleBienes = crearDataTable('#dtDetalleInventario', {
            pageLength: 10,
            lengthMenu: [[10, 25, 50], [10, 25, 50]],
            paging: true,
            searching: true,
            ordering: true,
            info: true,
            order: [],
            autoWidth: false,
            responsive: false,
            scrollX: false,
            layout: {
                topStart: 'pageLength',
                topEnd: null,
                bottomStart: 'info',
                bottomEnd: 'paging'
            },
            language: {
                lengthMenu: 'Mostrar _MENU_ bienes',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ bienes',
                infoEmpty: 'Mostrando 0 a 0 de 0 bienes',
                infoFiltered: '(filtrado de _MAX_ bienes en total)',
                emptyTable: '',
                zeroRecords: '<span class="inventario-detail-table-empty" role="status">No se encontraron bienes que coincidan con la búsqueda.</span>'
            },
            columns: [
                {
                    data: null,
                    className: 'inventario-detail-expand-cell',
                    orderable: false,
                    searchable: false,
                    width: '2.8rem',
                    render: function (_data, tipo, fila) {
                        if (tipo !== 'display') return '';
                        const idBien = escaparHtml(fila?.idBien ?? '');
                        return `<button type="button" class="btn btn-sm btn-outline-secondary inventario-detail-expand" aria-expanded="false" aria-controls="detalleBien-${idBien}" aria-label="Ver detalle del bien ${idBien}" title="Ver detalle"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>`;
                    }
                },
                {
                    data: 'cbi',
                    className: 'inventario-detail-cbi-cell',
                    width: '8rem',
                    render: function (valor, tipo) {
                        const cbi = valorDetalleBien(valor, 'S/N');
                        return tipo === 'display' ? `<span class="inventario-detail-cbi">${escaparHtml(cbi)}</span>` : cbi;
                    }
                },
                {
                    data: 'descripcion',
                    className: 'inventario-detail-description-cell',
                    render: function (valor, tipo, fila) {
                        if (tipo === 'filter') return textoBusquedaDetalleBien(fila);
                        const descripcion = valorDetalleBien(valor, 'Sin descripción');
                        return tipo === 'display' ? `<span class="inventario-detail-description">${escaparHtml(descripcion)}</span>` : descripcion;
                    }
                },
                {
                    data: null,
                    className: 'inventario-detail-catalog-cell',
                    width: '14rem',
                    render: function (_valor, tipo, fila) {
                        const catalogo = [fila.nombreMarca, fila.nombreModelo].map(valor => String(valor ?? '').trim()).filter(Boolean).join(' / ') || 'S/M';
                        return tipo === 'display' ? escaparHtml(catalogo) : catalogo;
                    }
                },
                {
                    data: null,
                    className: 'inventario-detail-state-cell',
                    width: '9rem',
                    render: function (_valor, tipo, fila) {
                        const estado = fila.condicionFisicaSnapshot || fila.nombreEstado;
                        return tipo === 'display' ? insigniaEstadoBien(estado) : valorDetalleBien(estado, 'No registrado');
                    }
                }
            ],
            initComplete: function () {
                const contenedor = this.api().table().container();
                // Bootstrap 5 (integración activa de DataTables) genera filas .row,
                // no .dt-layout-row. Mover el buscador personalizado a esa barra real.
                const barra = contenedor.querySelector(':scope > .row:first-child');
                const celdaInicio = barra?.querySelector(':scope > .dt-layout-start');
                if (barra && celdaInicio) {
                    let celdaFin = barra.querySelector(':scope > .dt-layout-end');
                    if (!celdaFin) {
                        celdaFin = document.createElement('div');
                        celdaFin.className = 'dt-layout-end';
                        barra.append(celdaFin);
                    }
                    const toolbar = document.querySelector('#detalleInventarioTablaPanel .detalle-inventario-table-toolbar');
                    if (toolbar && !celdaFin.contains(toolbar)) celdaFin.append(toolbar);
                }
                contenedor.setAttribute('aria-label', 'Tabla de bienes incluidos en el inventario');
                contenedor.querySelector('.dt-length select, .dataTables_length select')
                    ?.setAttribute('aria-label', 'Cantidad de bienes por página');
            }
        });

        return tablaDetalleBienes;
    }

    function activarTooltipEncabezadoDetalleBienes() {
        const raiz = document.getElementById('detalleInventario');
        if (!raiz || !window.bootstrap?.Tooltip || raiz.dataset.detalleBienesTooltip === 'true') return;

        new window.bootstrap.Tooltip(raiz, {
            selector: '[data-bs-toggle="tooltip"]',
            trigger: 'hover focus click',
            container: 'body'
        });
        raiz.dataset.detalleBienesTooltip = 'true';
    }

    $('#buscarBienesDetalle').on('input', function () {
        const termino = this.value;
        $('#limpiarBusquedaBienesDetalle').prop('disabled', !termino);
        if (tablaDetalleBienes) tablaDetalleBienes.search(termino).draw();
    });

    $('#limpiarBusquedaBienesDetalle').on('click', function () {
        $('#buscarBienesDetalle').val('').trigger('input').trigger('focus');
    });

    $('#dtDetalleInventario tbody').on('click', '.inventario-detail-expand', function () {
        if (!tablaDetalleBienes) return;
        const fila = tablaDetalleBienes.row($(this).closest('tr'));
        const boton = $(this);
        if (fila.child.isShown()) {
            fila.child.hide();
            boton.attr('aria-expanded', 'false')
                .attr('aria-label', `Ver detalle del bien ${fila.data()?.idBien ?? ''}`)
                .attr('title', 'Ver detalle')
                .find('i').removeClass('fa-chevron-up').addClass('fa-chevron-down');
            return;
        }

        fila.child(fichaExpandidaBien(fila.data()), 'inventario-detail-child').show();
        boton.attr('aria-expanded', 'true')
            .attr('aria-label', `Ocultar detalle del bien ${fila.data()?.idBien ?? ''}`)
            .attr('title', 'Ocultar detalle')
            .find('i').removeClass('fa-chevron-down').addClass('fa-chevron-up');
    });

    function listarDetallesInventario(idInventario) {
        const solicitudActual = ++solicitudDetalleInventario;
        const modal = $('#detalleInventario');
        limpiarDetalleInventario();
        modal.attr('aria-busy', 'true');
        $('#detalleInventarioCargando').prop('hidden', false);
        $('#detalleInventarioError').prop('hidden', true);
        $('#detalleInventarioContenido').prop('hidden', true);
        mostrarEstadoBienesDetalle('Cargando bienes del inventario...', 'loading');

        $.get(window.urlObtenerId, { id_inventario: idInventario }, function (inventarioResponse) {
            if (solicitudActual !== solicitudDetalleInventario) return;
            const inventario = inventarioResponse?.inventario || {};
            if (Number(inventario.idInventario) !== Number(idInventario)) {
                $('#detalleInventarioCargando').prop('hidden', true);
                $('#detalleInventarioErrorMensaje').text('No se pudo confirmar el inventario solicitado.');
                $('#detalleInventarioError').prop('hidden', false);
                modal.attr('aria-busy', 'false');
                return;
            }

            const partesCorrelativo = [inventario.serie, inventario.numero]
                .map(valor => String(valor ?? '').trim())
                .filter(Boolean);
            const correlativo = partesCorrelativo.join('-') || 'No registrado';
            const programa = inventario.programa_estudio || inventario.programaEstudio;
            const sala = inventario.sala;
            const unidad = inventario.nombreUnidadSnapshot || inventario.dependencia?.nombre || programa?.nombre;
            const tieneUnidad = Boolean(inventario.idDependencia || inventario.idProgramaEstudio);
            const coordinador = nombreResponsableSnapshot(inventario, 'nombreCoordinadorArea', 'idCoordinadorArea');
            const asistenteT1 = nombreResponsableSnapshot(inventario, 'nombreAsistenteAreaT1', 'idAsistenteAreaT1');
            const asistenteT2 = nombreResponsableSnapshot(inventario, 'nombreAsistenteAreaT2', 'idAsistenteAreaT2');
            const esDrelm = inventario.inventarioDRELM === true || Number(inventario.inventarioDRELM) === 1;
            const observacion = String(inventario.observacion ?? '');

            $('#detalleInventarioTitulo').text('Acta ' + correlativo);
            $('#detalleInventarioId').text('ID ' + inventario.idInventario);
            $('#detalleInventarioTipo').text(esDrelm ? 'DRELM' : 'Interno');
            $('#detalleInventarioUnidadLabel').text(inventario.idDependencia ? 'Dependencia' : 'Programa de estudios');
            $('#detalleInventarioPrograma').text(unidad || (tieneUnidad ? 'No disponible' : 'No asignada'));
            $('#detalleInventarioSala').text(sala?.nombre || (inventario.idSala ? 'No disponible' : 'No asignada'));
            $('#detalleInventarioCoordinador').text(coordinador || 'No asignado');
            $('#detalleInventarioAsistenteT1').text(asistenteT1 || 'No asignado');
            $('#detalleInventarioAsistenteT2').text(asistenteT2 || 'No asignado');
            $('#detalleInventarioFechaEntrega').text(inventario.fechaEntrega ? formatearFechaLista(inventario.fechaEntrega) : 'No registrada');
            $('#detalleInventarioFechaCreacion').text(formatearFechaHoraLista(inventario.fechaCrea));
            $('#detalleInventarioFechaCierre').text(formatearFechaHoraLista(inventario.fechaCierre));
            $('#detalleInventarioFechaAnulacion').text(formatearFechaHoraLista(inventario.fechaAnulacion));
            $('#detalleInventarioObservacion').text(observacion.trim() ? observacion : 'Sin observaciones');
            $('#detalleInventarioEstado').html(estadoBadge(inventario.st_inventario));
            $('#detalleInventarioCargando').prop('hidden', true);
            $('#detalleInventarioContenido').prop('hidden', false);
            mostrarEstadoBienesDetalle('Cargando bienes asociados...', 'loading');

            $.get(window.urlListarDetallesInventario, { id_inventario: idInventario }, function (response) {
                if (solicitudActual !== solicitudDetalleInventario) return;
                if (!Array.isArray(response?.listar)) {
                    mostrarEstadoBienesDetalle('No se pudo cargar la lista de bienes.', 'error');
                    modal.attr('aria-busy', 'false');
                    return;
                }
                const detalles = response.listar;

                if (!detalles.length) {
                    mostrarEstadoBienesDetalle('Este inventario no tiene bienes asociados.', 'empty');
                    modal.attr('aria-busy', 'false');
                    return;
                }

                $('#detalleInventarioBienesEstado').prop('hidden', true);
                $('#detalleInventarioTablaPanel').prop('hidden', false);
                const tabla = inicializarTablaDetalleBienes();
                tabla.search('').order([]).clear().rows.add(detalles).draw();
                tabla.columns.adjust();
                modal.attr('aria-busy', 'false');
            }).fail(function (xhr) {
                if (solicitudActual !== solicitudDetalleInventario) return;
                const mensaje = xhr.status === 404 || xhr.status === 403
                    ? 'El inventario no está disponible para esta cuenta.'
                    : 'No se pudieron cargar los bienes del inventario.';
                mostrarEstadoBienesDetalle(mensaje, 'error');
                modal.attr('aria-busy', 'false');
            });
        }).fail(function (xhr) {
            if (solicitudActual !== solicitudDetalleInventario) return;
            const mensaje = xhr.status === 404 || xhr.status === 403
                ? 'El inventario no está disponible para esta cuenta.'
                : 'No se pudieron cargar los datos del inventario.';
            $('#detalleInventarioCargando').prop('hidden', true);
            $('#detalleInventarioErrorMensaje').text(mensaje);
            $('#detalleInventarioError').prop('hidden', false);
            modal.attr('aria-busy', 'false');
        });
    }

    function limpiarFormulario() {
        limpiarErroresInventario();
        $('#idInventario').val('');
        $('#tipoUnidadInventario').val('PROGRAMA').trigger('change');
        $('#idProgramaEstudioInventario').val('');
        $('#idDependenciaInventario').val('');
        $('#idSalaInventario').val('');
        $('#serieInventario').val('');
        $('#numeroInventario').val('');
        $('#inventarioDRELM').prop('checked', false);
        $('#inventarioInterno').prop('checked', true);
        $('#idCoordinadorAreaInventario').val('');
        $('#idAsistenteAreaT1Inventario').val('');
        $('#idAsistenteAreaT2Inventario').val('');
        $('#fechaEntregaInventario').val(formatearFechaInput());
        $('#stInventario').val('ABIERTO');
        $('#estadoInventarioTexto').text('Abierto');
        $('#observacionInventario').val('');
        $('#btnGuardarInventario').text('Guardar');
        $('#btnGuardarInventario').html('<i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>Guardar inventario');
        $('#agregarInventarioLabel').text('Nuevo inventario');
    }

    $('#agregarInventario').on('show.bs.modal', function () {
        if (!$('#idInventario').val()) {
            $('#fechaEntregaInventario').val(formatearFechaInput());
            $('#stInventario').val('ABIERTO');
            $('#estadoInventarioTexto').text('Abierto');
        }
    });

    filterPrograma.on('change', function () {
        filterDependencia.val('');
        filterSala.val('');
        llenarFiltroSalas($(this).val()).always(listarInventarios);
    });
    filterDependencia.on('change', function () {
        filterPrograma.val('');
        filterSala.val('');
        llenarFiltroSalas().always(listarInventarios);
    });
    filterSala.add(filterEstado).add(filterTipo).on('change', listarInventarios);
    filterPeriodo.add(filterSerie).add(filterNumero).on('input', listarInventariosConDemora);

    mostrarAnuladosSwitch.on('change', function () {
        const mostrarAnulados = $(this).is(':checked');
        $.ajax({
            type: 'POST',
            url: window.urlPreferenciaAnulados,
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { mostrar_anulados: mostrarAnulados ? 1 : 0 },
            success: function () {
                table.draw();
            },
            error: function (xhr) {
                mostrarAnuladosSwitch.prop('checked', !mostrarAnulados);
                mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudo guardar la preferencia.');
            }
        });
    });

    $('#idProgramaEstudioInventario').on('change', function () {
        llenarSelectSalasPorUnidad('PROGRAMA', $(this).val());
        llenarSelectPersonales($(this).val(), null);
    });

    $('#tipoUnidadInventario').on('change', function () {
        const administrativo = $(this).val() === 'DEPENDENCIA';
        $('.campo-programa-inventario').prop('hidden', administrativo);
        $('.campo-dependencia-inventario').prop('hidden', !administrativo);
        $('#idProgramaEstudioInventario').prop('required', !administrativo);
        $('#idDependenciaInventario').prop('required', administrativo);
        $('#idProgramaEstudioInventario, #idDependenciaInventario').val('');
        $('#idSalaInventario').empty().append('<option value="">Seleccione una sala</option>');
        llenarSelectPersonales(null, null);
    });

    $('#idDependenciaInventario').on('change', function () {
        llenarSelectSalasPorUnidad('DEPENDENCIA', $(this).val());
        llenarSelectPersonales(null, null);
    });

    $('#idSalaInventario').on('change', function () {
        cargarCorrelativoInventario();
        const tipoUnidad = $('#tipoUnidadInventario').val();
        const idPrograma = tipoUnidad === 'PROGRAMA' ? $('#idProgramaEstudioInventario').val() : null;
        llenarSelectPersonales(idPrograma, $(this).val());
    });

    const selectoresCamposInventario = {
        idProgramaEstudio: '#idProgramaEstudioInventario',
        idSala: '#idSalaInventario',
        serie: '#serieInventario',
        numero: '#numeroInventario',
        idCoordinadorArea: '#idCoordinadorAreaInventario',
        idAsistenteAreaT1: '#idAsistenteAreaT1Inventario',
        idAsistenteAreaT2: '#idAsistenteAreaT2Inventario',
        fechaEntrega: '#fechaEntregaInventario',
        st_inventario: '#estadoInventarioDisplay',
        observacion: '#observacionInventario'
    };

    function limpiarErroresInventario() {
        $('#frmInventario .is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
        $('#frmInventario .field-validation-error').remove();
    }

    function mostrarErrorCampoInventario(selector, mensaje) {
        const campo = $(selector);
        campo.addClass('is-invalid').attr('aria-invalid', 'true');
        campo.siblings('.field-validation-error').remove();
        campo.after($('<div>', {
            class: 'invalid-feedback d-block field-validation-error',
            role: 'alert'
        }).text(mensaje));
    }

    function mostrarErroresInventario(errores) {
        Object.entries(errores || {}).forEach(([campo, mensajes]) => {
            const selector = selectoresCamposInventario[campo];
            if (!selector) return;
            const mensaje = Array.isArray(mensajes) ? mensajes.join(' ') : String(mensajes || 'Revisa este campo.');
            mostrarErrorCampoInventario(selector, mensaje);
        });
    }

    $('#frmInventario').on('input change', 'input, select, textarea', function () {
        $(this).removeClass('is-invalid').removeAttr('aria-invalid')
            .siblings('.field-validation-error').remove();
    });

    let guardandoInventario = false;
    $('#frmInventario').on('submit', function (e) {
        if (!puedeEditar) {
            e.preventDefault();
            mostrarNotyf('warning', 'No tienes permisos para modificar inventarios.');
            return;
        }

        e.preventDefault();
        if (guardandoInventario) return;
        limpiarErroresInventario();
        const id = $('#idInventario').val();
        const payload = {
            idProgramaEstudio: $('#tipoUnidadInventario').val() === 'PROGRAMA' ? $('#idProgramaEstudioInventario').val() : null,
            idSala: $('#idSalaInventario').val(),
            serie: $('#serieInventario').val().trim(),
            numero: $('#numeroInventario').val().trim(),
            inventarioDRELM: $('#inventarioDRELM').is(':checked') ? 1 : 0,
            idCoordinadorArea: $('#idCoordinadorAreaInventario').val(),
            idAsistenteAreaT1: $('#idAsistenteAreaT1Inventario').val(),
            idAsistenteAreaT2: $('#idAsistenteAreaT2Inventario').val() || null,
            fechaEntrega: $('#fechaEntregaInventario').val() || null,
            st_inventario: $('#stInventario').val(),
            observacion: $('#observacionInventario').val().trim()
        };

        if (!payload.idSala) {
            mostrarErrorCampoInventario('#idSalaInventario', 'Seleccione una sala.');
            mostrarNotyf('warning', 'Debe seleccionar una sala.');
            return;
        }

        if (!payload.serie || !/^\d{4}-(I|II)$/.test(payload.serie)) {
            mostrarErrorCampoInventario('#serieInventario', 'Use el formato YYYY-I o YYYY-II.');
            mostrarNotyf('warning', 'La serie debe tener el formato YYYY-I o YYYY-II.');
            return;
        }

        if (!payload.numero || !/^\d{8}$/.test(payload.numero)) {
            mostrarErrorCampoInventario('#numeroInventario', 'Ingrese los 8 digitos del numero de inventario.');
            mostrarNotyf('warning', 'El número del inventario es obligatorio y debe tener 8 dígitos.');
            return;
        }

        if (!payload.idCoordinadorArea && !payload.idAsistenteAreaT1 && !payload.idAsistenteAreaT2) {
            mostrarErrorCampoInventario('#idCoordinadorAreaInventario', 'Seleccione al menos un responsable.');
            mostrarNotyf('warning', 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.');
            return;
        }

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.idInventario = id;
        guardandoInventario = true;
        const botonGuardar = $('#btnGuardarInventario');
        const contenidoBoton = botonGuardar.html();
        botonGuardar.prop('disabled', true).attr('aria-busy', 'true')
            .html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Guardando…');
        let guardadoCorrectamente = false;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                guardadoCorrectamente = true;
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalInventario);
                limpiarFormulario();
                listarInventarios();
            },
            error: function (xhr) {
                if (xhr.responseJSON?.errors) mostrarErroresInventario(xhr.responseJSON.errors);
                const mensaje = xhr.responseJSON?.errors
                    ? Object.values(xhr.responseJSON.errors).flat().join(' ')
                    : (xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo guardar el inventario.');

                mostrarNotyf('error', mensaje);
            }
        }).always(function () {
            guardandoInventario = false;
            botonGuardar.prop('disabled', false).removeAttr('aria-busy')
                .html(guardadoCorrectamente
                    ? '<i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>Guardar inventario'
                    : contenidoBoton);
        });
    });

    $('#dtInventario tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_inventario: id }, function (response) {
            const inventario = response.inventario;
            $('#idInventario').val(inventario.idInventario);
            const tipoUnidad = inventario.idDependencia ? 'DEPENDENCIA' : 'PROGRAMA';
            $('#tipoUnidadInventario').val(tipoUnidad).trigger('change');
            $('.campo-programa-inventario').prop('hidden', tipoUnidad !== 'PROGRAMA');
            $('.campo-dependencia-inventario').prop('hidden', tipoUnidad !== 'DEPENDENCIA');
            $('#idProgramaEstudioInventario').val(inventario.idProgramaEstudio || '');
            $('#serieInventario').val(inventario.serie || '');
            $('#numeroInventario').val(inventario.numero || '');
            $('#inventarioDRELM').prop('checked', !!inventario.inventarioDRELM);
            $('#inventarioInterno').prop('checked', !inventario.inventarioDRELM);

            $('#idDependenciaInventario').val(inventario.idDependencia || '');
            const idUnidad = tipoUnidad === 'DEPENDENCIA' ? inventario.idDependencia : inventario.idProgramaEstudio;
            llenarSelectSalasPorUnidad(tipoUnidad, idUnidad).then(function () {
                $('#idSalaInventario').val(inventario.idSala || '');
                return llenarSelectPersonales(inventario.idProgramaEstudio || null, inventario.idSala);
            }).then(function () {
                $('#idCoordinadorAreaInventario').val(inventario.idCoordinadorArea || '');
                $('#idAsistenteAreaT1Inventario').val(inventario.idAsistenteAreaT1 || '');
                $('#idAsistenteAreaT2Inventario').val(inventario.idAsistenteAreaT2 || '');
            });

            $('#fechaEntregaInventario').val(formatearFechaInput(inventario.fechaEntrega));
        const estadoInventario = inventario.st_inventario || 'ABIERTO';
        $('#stInventario').val(estadoInventario);
        $('#estadoInventarioTexto').text(({ ABIERTO: 'Abierto', CERRADO: 'Cerrado', ANULADO: 'Anulado' })[estadoInventario] || estadoInventario);
            $('#observacionInventario').val(inventario.observacion || '');
            $('#btnGuardarInventario').html('<i class="fa-solid fa-floppy-disk me-1" aria-hidden="true"></i>Actualizar inventario');
            $('#agregarInventarioLabel').text('Editar inventario');
            modalInventario.show();
        });
    });

    $('#dtInventario tbody').on('click', '.btnDetalle', function () {
        const id = $(this).data('id');
        listarDetallesInventario(id);
        modalDetalleInventario.show();
    });

    $('#dtInventario tbody').on('click', '.btnCerrar', function () {
        const id = $(this).data('id');
        cambiarEstadoInventario(id, 'CERRADO', '¿Deseas cerrar este inventario?');
    });

    $('#dtInventario tbody').on('click', '.btnReabrir', function () {
        const id = $(this).data('id');
        const motivo = window.prompt('Indica el motivo de la reapertura (mínimo 10 caracteres):');

        if (motivo === null) {
            return;
        }

        const motivoLimpio = motivo.trim();
        if (motivoLimpio.length < 10) {
            mostrarNotyf('warning', 'El motivo debe tener al menos 10 caracteres.');
            return;
        }

        cambiarEstadoInventario(id, 'ABIERTO', '¿Confirmas la reapertura del inventario? Se guardará el motivo en el historial.', motivoLimpio);
    });

    $('#dtInventario tbody').on('click', '.btnAnular', function () {
        const id = $(this).data('id');
        const motivo = window.prompt('Indica el motivo de la anulación (mínimo 5 caracteres):');

        if (motivo === null) {
            return;
        }

        const motivoLimpio = motivo.trim();
        if (motivoLimpio.length < 5) {
            mostrarNotyf('warning', 'El motivo de anulación debe tener al menos 5 caracteres.');
            return;
        }

        cambiarEstadoInventario(
            id,
            'ANULADO',
            '¿Confirmas la anulación del inventario? Esta acción no se puede deshacer.',
            null,
            motivoLimpio
        );
    });

    $('#dtInventario tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        Mconfirmar('Eliminar inventario', '¿Deseas desactivar este inventario?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_inventario: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Inventario desactivado.');
                    listarInventarios();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarInventario').on('hidden.bs.modal', limpiarFormulario);
    $('#detalleInventario').on('shown.bs.modal', function () {
        if (tablaDetalleBienes) tablaDetalleBienes.columns.adjust();
    });
    $('#detalleInventario').on('hidden.bs.modal', function () {
        solicitudDetalleInventario++;
        $(this).attr('aria-busy', 'false');
        $('#detalleInventarioCargando').prop('hidden', true);
        $('#detalleInventarioError').prop('hidden', true);
        $('#detalleInventarioContenido').prop('hidden', true);
        $('#detalleInventarioContexto').prop('hidden', true);
        $('#detalleInventarioBienesEstado').prop('hidden', true);
        limpiarDetalleInventario();
    });

    function volverAlListadoCompleto() {
        filterPrograma.val('');
        filterDependencia.val('');
        filterSala.val('');
        filterEstado.val('');
        filterTipo.val('');
        filterPeriodo.val('');
        filterSerie.val('');
        filterNumero.val('');
        table.search('').draw();
        llenarFiltroSalas().always(listarInventarios);
    }

    $('#btnLimpiarFiltrosInventario').on('click', volverAlListadoCompleto);
    $('#btnVolverListadoInventarios').on('click', function () {
        cerrarModalConFoco(modalDetalleInventario);
        volverAlListadoCompleto();
    });

    llenarSelectProgramas();
    llenarSelectDependencias();
    llenarSelectSalas();
    llenarSelectPersonales();
    llenarFiltroSalas();
    listarInventarios();
});
