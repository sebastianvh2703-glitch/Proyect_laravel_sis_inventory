$(document).ready(function () {
    let inventarioSeleccionadoId = null;
    let solicitudSalas = 0;
    let solicitudInventarios = 0;
    let filtrosReporteCargados = false;
    let tipoReporte = 'inventario';
    let solicitudResumen = 0;
    let resumenActual = null;

    function escaparHtml(valor) {
        return String(valor ?? '').replace(/[&<>"']/g, function (caracter) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter];
        });
    }

    function formatearTexto(valor, fallback = 'Sin dato', type = 'display') {
        const texto = valor === null || valor === undefined || valor === '' ? fallback : String(valor);
        return type === 'display' ? escaparHtml(texto) : texto;
    }

    function formatearFechaHora(valor) {
        if (!valor) return 'No registrada';
        const fecha = new Date(valor);
        return Number.isNaN(fecha.getTime())
            ? 'No registrada'
            : fecha.toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' });
    }

    function actualizarVisibilidadLimpiarReporte() {
        const hayFiltros = ['#programaReporte', '#dependenciaReporte', '#salaReporte']
            .some(selector => Boolean($(selector).val()));
        $('#limpiarFiltrosReporte').prop('hidden', !hayFiltros);
    }

    const table = $('#dtReporteInventario').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        responsive: false,
        autoWidth: false,
        rowId: 'idInventario',
        layout: {
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging'
        },
        createdRow: function (row, data) {
            if (String(inventarioSeleccionadoId) === String(data.idInventario)) {
                $(row).addClass('table-active');
            }
        },
        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                className: 'text-center col-centro',
                render: function (data) {
                    const checked = String(inventarioSeleccionadoId) === String(data.idInventario) ? 'checked' : '';
                    return `<input type="radio" class="reporte-seleccion" name="reporteInventarioSeleccionado" value="${data.idInventario}" ${checked} aria-label="Seleccionar inventario ${data.idInventario}">`;
                }
            },
            { data: null, className: 'col-principal', render: function (data, type, row) {
                const serie = row.serie || '';
                const numero = row.numero || '';
                const texto = !serie && !numero ? 'Sin correlativo' : `${serie || 'Sin serie'}-${numero || 'Sin número'}`;
                return type === 'display' ? `<span class="usuario-celda">${TablaEstandar.flecha()}<span class="tabla-texto">${escaparHtml(texto)}</span></span>` : texto;
            } },
            { data: null, render: function (_data, type, row) {
                const tipo = row.tipoUnidadSnapshot === 'DEPENDENCIA' ? 'Dependencia' : row.tipoUnidadSnapshot === 'PROGRAMA' ? 'Programa' : 'Unidad pendiente';
                const texto = `${tipo}: ${row.nombreUnidadSnapshot || 'Sin unidad registrada'}`;
                return type === 'display' ? escaparHtml(texto) : texto;
            } },
            { data: null, render: function (_data, type, row) {
                const texto = row.nombreSalaSnapshot || row.sala?.nombre || 'Sin sala registrada';
                return type === 'display' ? escaparHtml(texto) : texto;
            } },
            { data: 'inventarioDRELM', render: function (data, type) {
                const texto = data === true || data === 1 || data === '1' || String(data).toLowerCase() === 'drelm' ? 'DRELM' : 'Interno';
                return type === 'display' ? escaparHtml(texto) : texto;
            } },
            { data: 'fechaEntrega', render: function (data) { return data ? new Date(data).toLocaleDateString('es-PE') : 'Sin fecha'; } },
            { data: 'fechaCierre', render: function (data) { return escaparHtml(formatearFechaHora(data)); } },
            { data: 'fechaAnulacion', render: function (data) { return escaparHtml(formatearFechaHora(data)); } },
            { data: null, render: function (data, type, row) {
                const persona = (nombre, id) => String(row[nombre] || '').trim() || (row[id] ? 'No registrado' : '');
                const coordinador = persona('nombreCoordinadorArea', 'idCoordinadorArea');
                const asistentes = [
                    persona('nombreAsistenteAreaT1', 'idAsistenteAreaT1'),
                    persona('nombreAsistenteAreaT2', 'idAsistenteAreaT2')
                ].filter(Boolean);
                const texto = [coordinador, ...asistentes].filter(Boolean).join(' / ') || 'Sin responsables asignados';
                if (type !== 'display') return texto;
                const coordinadorHtml = coordinador ? `<strong>${escaparHtml(coordinador)}</strong>` : '<strong>Coordinador no asignado</strong>';
                const asistentesHtml = asistentes.length ? asistentes.map(escaparHtml).join('<br>') : '<span>Sin asistentes asignados</span>';
                return `${coordinadorHtml}<br>${asistentesHtml}`;
            } },
            { data: 'bienes_count', render: function (data, type) { const cantidad = Number(data || 0); return type === 'display' ? escaparHtml(String(cantidad)) : cantidad; } },
            { data: 'st_inventario', render: function (data, type) {
                const valor = String(data || '').toUpperCase();
                const texto = valor === 'ABIERTO' ? 'Abierto' : valor === 'CERRADO' ? 'Cerrado' : valor || 'Sin estado';
                return type === 'display' ? escaparHtml(texto) : texto;
            } }
        ],
        language: {
            emptyTable: '',
            zeroRecords: 'No se encontraron resultados.'
        }
    });

    TablaEstandar.plegable(table, document.getElementById('reporteTablaShell'), [
        [2, 180, 'Unidad organizacional'], [3, 115, 'Sala'], [4, 75, 'Tipo'], [5, 90, 'Fecha'],
        [6, 110, 'Fecha cierre'], [7, 110, 'Fecha anulación'], [8, 190, 'Responsables'], [9, 70, 'Bienes'], [10, 90, 'Estado']
    ], { anchosMinimos: { 0: 56, 1: 130, 2: 180, 3: 115, 4: 75, 5: 90, 6: 110, 7: 110, 8: 190, 9: 70, 10: 90 } });
    window.configurarDetalleAccesibleTabla?.(table, 'reportes');

    function actualizarEstadoTablaReporte(estado, mensaje = '') {
        const $estado = $('#reporteTablaEstado');
        if (!$estado.length) return;
        const $shell = $('#reporteTablaShell');
        const mostrar = estado === 'loading' || estado === 'error' || estado === 'empty';
        $estado.prop('hidden', !mostrar).removeClass('is-loading is-loaded is-empty is-error').addClass(`is-${estado}`);
        $estado.attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $shell.attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $estado.find('.spinner-border').prop('hidden', estado !== 'loading');
        $estado.find('[data-reporte-table-message]').text(mensaje);
        $estado.find('[data-reporte-table-retry]').prop('hidden', estado !== 'error');
    }

    function cargarFiltros() {
        $.when($.get(window.urlListarProgramas), $.get(window.urlListarDependencias)).done(function (programasResult, dependenciasResult) {
            const programas = programasResult[0].listar || [];
            const dependencias = dependenciasResult[0].listar || [];
            filtrosReporteCargados = true;
            const $programa = $('#programaReporte').empty().append('<option value="">Todos los programas</option>');
            const $dependencia = $('#dependenciaReporte').empty().append('<option value="">Todas las dependencias</option>');
            programas.forEach(p => $programa.append($('<option>', { value: p.idProgramaEstudio, text: p.nombre || 'Programa sin nombre' })));
            dependencias.forEach(d => $dependencia.append($('<option>', { value: d.idDependencia, text: d.nombre || 'Dependencia sin nombre' })));
            if (programas.length === 1 && dependencias.length === 0) $programa.val(String(programas[0].idProgramaEstudio));
            if (dependencias.length === 1 && programas.length === 0) $dependencia.val(String(dependencias[0].idDependencia));
            cargarSalas($programa.val(), $dependencia.val());
            actualizarVisibilidadLimpiarReporte();
            actualizarTituloReporte();
            refrescarReporte();
        }).fail(function () {
            actualizarEstadoTablaReporte('error', 'No se pudieron cargar los filtros organizacionales.');
            mostrarNotyf('error', 'No se pudieron cargar los filtros organizacionales.');
        });
    }

    function cargarSalas(idPrograma, idDependencia) {
        const solicitud = ++solicitudSalas;
        const select = $('#salaReporte');
        select.empty().prop('disabled', false).append('<option value="">Todas las salas</option>');
        $.get(window.urlListarSalas, {
            id_programa_estudio: idPrograma || undefined,
            id_dependencia: idDependencia || undefined
        }, function (response) {
            if (solicitud !== solicitudSalas) return;
            (response.listar || []).forEach(function (sala) {
                select.append($('<option>', { value: sala.idSala, text: sala.nombre || 'Sala sin nombre' }));
            });
        }).fail(function () {
            if (solicitud !== solicitudSalas) return;
            select.empty().append($('<option>', { value: '', text: 'No se pudieron cargar las salas' }));
            mostrarNotyf('error', 'No se pudieron cargar las salas para este filtro.');
        });
    }

    function actualizarTituloReporte() {
        const programa = $('#programaReporte option:selected').text();
        const dependencia = $('#dependenciaReporte option:selected').text();
        const sala = $('#salaReporte option:selected').text();

        const programaLabel = $('#programaReporte').val() ? programa : ($('#dependenciaReporte').val() ? dependencia : 'Todas las unidades');
        const salaLabel = sala && sala !== 'Seleccione una sala' ? sala : 'Todas las salas';

        $('#reporteSubtitulo').text(`${programaLabel} · ${salaLabel}`);
    }

    function actualizarSeleccionReporte() {
        $('.reporte-seleccion').each(function () {
            const valor = $(this).val();
            $(this).prop('checked', String(inventarioSeleccionadoId) === String(valor));
        });

        $('#dtReporteInventario tbody tr').each(function () {
            const rowId = $(this).attr('id');
            $(this).toggleClass('table-active', String(inventarioSeleccionadoId) === String(rowId));
        });
    }

    function listarInventarios() {
        const solicitud = ++solicitudInventarios;
        actualizarEstadoTablaReporte('loading', table.rows().count() ? 'Actualizando inventarios…' : 'Cargando inventarios…');
        const idPrograma = $('#programaReporte').val();
        const idDependencia = $('#dependenciaReporte').val();
        const idSala = $('#salaReporte').val();

        $.get(window.urlListarInventarios, {
            id_programa_estudio: idPrograma || undefined,
            id_dependencia: idDependencia || undefined,
            id_sala: idSala || undefined
        }, function (response) {
            if (solicitud !== solicitudInventarios) return;
            if (!Array.isArray(response?.listar)) {
                actualizarEstadoTablaReporte('error', 'No se pudo interpretar la lista de inventarios.');
                mostrarNotyf('error', 'La respuesta de inventarios no tiene el formato esperado.');
                return;
            }
            const inventarios = response.listar || [];
            table.settings()[0].oLanguage.sZeroRecords = inventarios.length ? 'No se encontraron resultados.' : '';
            table.clear().rows.add(inventarios).draw();
            actualizarEstadoTablaReporte(inventarios.length ? 'loaded' : 'empty', inventarios.length ? '' : 'No hay inventarios disponibles para los filtros seleccionados.');
            if (inventarioSeleccionadoId && !inventarios.some(item => String(item.idInventario) === String(inventarioSeleccionadoId))) {
                inventarioSeleccionadoId = null;
            }
            if (!inventarioSeleccionadoId && inventarios.length > 0) {
                inventarioSeleccionadoId = String(inventarios[0].idInventario);
            }
            actualizarSeleccionReporte();
            actualizarTituloReporte();
        }).fail(function () {
            if (solicitud !== solicitudInventarios) return;
            actualizarEstadoTablaReporte('error', table.rows().count() ? 'No se pudieron actualizar los inventarios. Se conservan los resultados anteriores.' : 'No se pudieron cargar los inventarios.');
            mostrarNotyf('error', 'No se pudieron actualizar los inventarios. Se conservan los resultados anteriores.');
        });
    }

    $('[data-reporte-table-retry]').on('click', function () {
        if (!filtrosReporteCargados) cargarFiltros();
        else refrescarReporte();
    });

    $('#programaReporte').on('change', function () {
        const idPrograma = $(this).val();
        if (idPrograma) $('#dependenciaReporte').val('');
        inventarioSeleccionadoId = null;
        cargarSalas(idPrograma, $('#dependenciaReporte').val());
        actualizarVisibilidadLimpiarReporte();
        refrescarReporte();
    });

    $('#dependenciaReporte').on('change', function () {
        const idDependencia = $(this).val();
        if (idDependencia) $('#programaReporte').val('');
        inventarioSeleccionadoId = null;
        cargarSalas($('#programaReporte').val(), idDependencia);
        actualizarVisibilidadLimpiarReporte();
        refrescarReporte();
    });

    $('#salaReporte').on('change', function () {
        inventarioSeleccionadoId = null;
        actualizarVisibilidadLimpiarReporte();
        refrescarReporte();
        actualizarTituloReporte();
    });

    $('#limpiarFiltrosReporte').on('click', function () {
        $('#programaReporte').val('');
        $('#dependenciaReporte').val('');
        $('#salaReporte').val('');
        actualizarVisibilidadLimpiarReporte();
        cargarSalas('', '');
        refrescarReporte();
        actualizarTituloReporte();
    });

    $('#dtReporteInventario tbody').on('change', '.reporte-seleccion', function () {
        inventarioSeleccionadoId = $(this).val();
        actualizarSeleccionReporte();
    });

    $('#dtReporteInventario tbody').on('click', 'tr', function (event) {
        if ($(event.target).closest('input, button, a').length) return;
        const radio = $(this).find('.reporte-seleccion');
        if (radio.length) {
            radio.prop('checked', true).trigger('change');
        }
    });

    function parametrosReporte() {
        const params = new URLSearchParams();
        const idPrograma = $('#programaReporte').val();
        const idDependencia = $('#dependenciaReporte').val();
        const idSala = $('#salaReporte').val();
        if (idPrograma) params.set('id_programa_estudio', idPrograma);
        if (idDependencia) params.set('id_dependencia', idDependencia);
        if (idSala) params.set('id_sala', idSala);
        if (tipoReporte === 'inventario') {
            params.set('id_inventario', inventarioSeleccionadoId);
            return params;
        }
        params.set('tipo', tipoReporte);
        if (tipoReporte === 'bajas') {
            params.set('tramite', $('#tramiteReporte').val() || 'PENDIENTE');
            if ($('#desdeReporte').val()) params.set('desde', $('#desdeReporte').val());
            if ($('#hastaReporte').val()) params.set('hasta', $('#hastaReporte').val());
        }
        if (tipoReporte === 'responsable' && $('#personalReporte').val()) params.set('id_personal', $('#personalReporte').val());
        return params;
    }

    function reporteListo() {
        if (tipoReporte === 'inventario') {
            if (!inventarioSeleccionadoId) { mostrarNotyf('warning', 'Seleccione un inventario de la tabla.'); return false; }
            return true;
        }
        if (!unidadElegida()) { mostrarNotyf('warning', 'Elija primero el programa o la dependencia.'); return false; }
        if (resumenActual && resumenActual.total === 0) { mostrarNotyf('warning', 'Este reporte no tiene bienes con los filtros elegidos.'); return false; }
        return true;
    }

    $('#btnExportarExcel').on('click', function () {
        if (!reporteListo()) return;
        window.location.href = `${window.urlExportarExcel}?${parametrosReporte().toString()}`;
    });

    $('#btnImprimirReporte').on('click', function () {
        if (!reporteListo()) return;
        window.open(`${window.urlImprimirReporte}?${parametrosReporte().toString()}`, '_blank');
    });

    // ---- Reportes específicos (bajas, mal estado, responsable, incidencias, préstamos) ----
    function unidadElegida() {
        return Boolean($('#programaReporte').val() || $('#dependenciaReporte').val());
    }

    function refrescarReporte() {
        actualizarPanelesReporte();
        actualizarTituloReporte();
        if (tipoReporte === 'inventario') listarInventarios();
        else cargarResumen();
    }

    function actualizarPanelesReporte() {
        const especifico = tipoReporte !== 'inventario';
        const titulos = window.tiposReporte || {};
        $('#panelInventarios').prop('hidden', especifico);
        $('#panelEspecifico').prop('hidden', !especifico);
        $('#opcionesReporte').prop('hidden', !especifico || !['bajas', 'responsable'].includes(tipoReporte));
        $('.reporte-opcion').each(function () { $(this).prop('hidden', $(this).data('opcionTipo') !== tipoReporte); });
        $('#reporteTituloResultado').text(especifico ? `Revise: ${titulos[tipoReporte] || 'reporte'}` : 'Elija el inventario');
        const aviso = $('#reporteAvisoUnidad');
        if (especifico && !unidadElegida()) {
            const hayVarias = $('#programaReporte option').length + $('#dependenciaReporte option').length > 4;
            aviso.text(hayVarias
                ? 'Tiene acceso a más de una unidad: elija el programa o la dependencia del que será este reporte. Sus firmas y cargos saldrán de esa elección.'
                : 'Elija el programa o la dependencia del reporte.').prop('hidden', false);
        } else {
            aviso.prop('hidden', true);
        }
        $('#btnMarcarBajas').prop('hidden', !(especifico && tipoReporte === 'bajas' && ($('#tramiteReporte').val() || 'PENDIENTE') === 'PENDIENTE' && resumenActual && resumenActual.total > 0));
    }

    function estadoVista(modo, mensaje) {
        const $e = $('#reporteVistaEstado');
        $e.prop('hidden', modo === 'ok');
        $e.find('.spinner-border').prop('hidden', modo !== 'loading');
        $e.find('[data-vista-mensaje]').text(mensaje || '');
        $e.find('[data-vista-reintentar]').prop('hidden', modo !== 'error');
        $('#reporteVistaContenido').prop('hidden', modo !== 'ok');
    }

    function cargarResumen() {
        const solicitud = ++solicitudResumen;
        resumenActual = null;
        $('#btnMarcarBajas').prop('hidden', true);
        if (!unidadElegida()) { estadoVista('empty', 'Elija el programa o la dependencia para ver qué incluirá el reporte.'); return; }
        estadoVista('loading', 'Calculando qué bienes incluirá el reporte…');
        $.get(window.urlResumenReporte, Object.fromEntries(parametrosReporte())).done(function (r) {
            if (solicitud !== solicitudResumen) return;
            resumenActual = r;
            pintarResumen(r);
            actualizarPanelesReporte();
        }).fail(function (xhr) {
            if (solicitud !== solicitudResumen) return;
            const msg = xhr.responseJSON?.message || 'No se pudo calcular el reporte.';
            estadoVista('error', msg);
        });
    }

    function pintarResumen(r) {
        $('#vistaTotal').text(r.total);
        $('#vistaSecciones').html((r.secciones || []).map(s => `<span class="reporte-chip">${escaparHtml(s.titulo)} <b>${s.cantidad}</b></span>`).join(''));
        $('#vistaMuestra').html((r.muestra || []).map(f => `<tr>
            <td>${escaparHtml(f.seccion)}</td><td>${escaparHtml(f.cbi)}</td><td>${escaparHtml(f.descripcion)}</td><td>${escaparHtml(f.marca)}</td>
            <td>${escaparHtml(f.modelo)}</td><td>${escaparHtml(f.serie)}</td><td class="text-center">${escaparHtml(f.estado)}</td><td>${escaparHtml(f.detalle)}</td></tr>`).join(''));
        $('#vistaMas').text(r.total > (r.muestra || []).length ? `Mostrando ${r.muestra.length} de ${r.total}. El reporte impreso o en Excel incluye todos.` : '');
        if (tipoReporte === 'responsable') {
            const actual = $('#personalReporte').val();
            const $p = $('#personalReporte').empty().append('<option value="">Todos los responsables</option>');
            ((r.opciones || {}).responsables || []).forEach(x => $p.append($('<option>', { value: x.id, text: x.nombre })));
            $p.val(actual && $p.find(`option[value="${actual}"]`).length ? actual : '');
        }
        if (r.total === 0) estadoVista('empty', 'No hay bienes que cumplan estos filtros.');
        else estadoVista('ok');
    }

    $('input[name="tipoReporte"]').on('change', function () {
        tipoReporte = this.value;
        $('#personalReporte').val('');
        refrescarReporte();
    });
    $('#tramiteReporte, #desdeReporte, #hastaReporte, #personalReporte').on('change', function () {
        if (tipoReporte !== 'inventario') cargarResumen();
    });
    $('[data-vista-reintentar]').on('click', cargarResumen);

    $('#btnMarcarBajas').on('click', async function () {
        if (!resumenActual || !resumenActual.total) return;
        const r = await window.Swal.fire({
            title: 'Marcar bajas como enviadas',
            html: `<p class="text-start small text-muted mb-3">Se marcarán <strong>${resumenActual.total}</strong> baja(s) pendientes como enviadas a la DRELM. Después ya no aparecerán como pendientes y no podrán reactivarse.</p>
                <label class="form-label d-block text-start fw-semibold" for="swOficio">Número de oficio</label>
                <input id="swOficio" class="swal2-input m-0 w-100" maxlength="60" placeholder="Ej.: OF-045-2026">`,
            showCancelButton: true, confirmButtonText: 'Marcar como enviadas', cancelButtonText: 'Cancelar', focusConfirm: false,
            preConfirm: () => {
                const oficio = document.getElementById('swOficio').value.trim();
                if (!oficio) { window.Swal.showValidationMessage('Escriba el número de oficio.'); return false; }
                return oficio;
            }
        });
        if (!r.isConfirmed) return;
        const datos = Object.fromEntries(parametrosReporte());
        delete datos.tramite;
        $.post(window.urlMarcarBajas, Object.assign(datos, { oficio: r.value }))
            .done(resp => { mostrarNotyf('success', resp.men || 'Bajas marcadas como enviadas.'); cargarResumen(); })
            .fail(xhr => mostrarNotyf('error', Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || xhr.responseJSON?.message || 'No se pudo marcar el envío.'));
    });

    cargarFiltros();
});
