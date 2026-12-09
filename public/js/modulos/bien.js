$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarBien').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarBien').text(texto);
    };
    const btnNuevoBien = document.querySelector('[data-bs-target="#agregarBien"]');

    if (btnNuevoBien) {
        btnNuevoBien.style.display = puedeEditar ? '' : 'none';
    }
    const modalBien = new bootstrap.Modal(document.getElementById('agregarBien'));
    const modalDetalleBien = new bootstrap.Modal(document.getElementById('detalleBien'));
    let referenciasHistoricasActuales = [];
    const escaparTexto = function (valor) {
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
    const formatearTexto = function (valor, reemplazo = 'Sin dato') {
        return valor === null || valor === undefined || valor === '' ? reemplazo : escaparTexto(valor);
    };
    function insigniaEstadoBien(valor) {
        return TablaEstandar.badgeEstado(String(valor ?? '').trim() || 'Sin estado');
    }
    const botonesDisponibles = $.fn.dataTable.ext.buttons || {};
    const exportacionHTML5Disponible = ['copyHtml5', 'excelHtml5', 'pdfHtml5']
        .every(function (nombre) { return Object.prototype.hasOwnProperty.call(botonesDisponibles, nombre); });
    const exportOptionsBienes = { columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10] };
    const $contenedorBienes = $('#bienDataTableShell');
    const $estadoLista = $('#estadoTablaBienes');
    const $mensajeLista = $('#mensajeTablaBienes');
    const $reintentarLista = $('#reintentarTablaBienes');

    function actualizarEstadoLista(estado, contexto = {}) {
        $estadoLista.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoLista.find('.bien-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarLista.prop('hidden', estado !== 'error');
        $contenedorBienes.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoLista.addClass('is-loading');
            $mensajeLista.text(contexto.tieneFilas ? 'Actualizando bienes…' : 'Cargando bienes…');
        } else if (estado === 'empty') {
            $estadoLista.addClass('is-empty');
            $mensajeLista.text('No hay bienes disponibles.');
        } else if (estado === 'error') {
            $estadoLista.addClass('is-error');
            $mensajeLista.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los bienes. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los bienes. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoLista.prop('hidden', true);
            $mensajeLista.text('');
        }
    }

    const controladorCarga = crearControladorCargaDataTable(actualizarEstadoLista);
    const table = $('#dtBien').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        order: [[10, 'asc'], [0, 'desc']],
        responsive: false,
        autoWidth: false,
        layout: {
            topStart: ['pageLength', 'buttons'],
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging'
        },
        language: {
            emptyTable: ''
        },
        buttons: exportacionHTML5Disponible ? [
            { extend: 'copyHtml5', text: 'Copiar', exportOptions: exportOptionsBienes },
            { extend: 'excelHtml5', text: 'Excel', exportOptions: exportOptionsBienes },
            { extend: 'pdfHtml5', text: 'PDF', exportOptions: exportOptionsBienes }
        ] : [],
        columns: [
            { data: 'idBien', width: '4.5rem', className: 'col-centro col-id bien-col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + formatearTexto(data) + '</span>' : data;
            } },
            { data: 'sala', width: '6.875rem', className: 'bien-col-sala', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'No asignada'; } },
            { data: 'grupos', width: '6.25rem', className: 'bien-col-grupos', render: function (data) { return Array.isArray(data) && data.length ? data.map(grupo => escaparTexto(grupo.nombre)).join(', ') : 'Sin grupo'; } },
            { data: 'tipo', width: '5.625rem', className: 'bien-col-tipo', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'Sin tipo'; } },
            { data: 'estado', width: '6.25rem', className: 'bien-col-estado-fisico', render: function (data) { return data?.nombre ? escaparTexto(data.nombre) : 'Sin estado'; } },
            { data: 'cbi', width: '5rem', className: 'bien-col-cbi', render: function (data) { return formatearTexto(data, 'S/N'); } },
            { data: 'codigoPatrimonial', width: '8.5rem', className: 'bien-col-codigo columna-codigo-patrimonial', render: function (data) { return formatearTexto(data, 'S/N'); } },
            { data: 'color', width: '5rem', className: 'bien-col-color', render: function (data) { return formatearTexto(data, 'S/N'); } },
            { data: 'descripcion', width: '8rem', className: 'col-principal bien-col-descripcion', render: function (data, type) {
                if (type !== 'display') return data || '';
                return '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="tabla-texto">' + formatearTexto(data, 'Sin descripción') + '</span></span>';
            } },
            { data: 'estado_operativo.nombre', width: '8.125rem', className: 'bien-col-operativo', defaultContent: 'Pendiente de clasificación', render: function (data) { return formatearTexto(data, 'Pendiente de clasificación'); } },
            { data: 'st_registro', width: '5.625rem', className: 'col-centro col-estado bien-col-estado', render: function (data, type) {
                if (type === 'filter') return data ? 'Activo' : 'Inactivo';
                if (type !== 'display' && type !== 'filter') return data ? 0 : 1;
                return data ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idBien', width: '7.75rem', className: 'col-centro col-acciones bien-col-acciones', orderable: false, render: function (id, type, row) {
                const idSeguro = escaparTexto(id);
                const verBtn = TablaEstandar.boton({ id: idSeguro, clase: 'btnVer', icono: 'eye', texto: `Ver detalle del bien ${idSeguro}`, variante: 'ver' });
                if (!puedeEditar) {
                    return TablaEstandar.grupo([verBtn]);
                }

                const botonEstado = row.st_registro
                    ? TablaEstandar.boton({ id: idSeguro, clase: 'btnEliminar', icono: 'x-circle', texto: `Dar de baja el bien ${idSeguro}`, variante: 'desactivar' })
                    : TablaEstandar.boton({ id: idSeguro, clase: 'btnEliminar', icono: 'check-circle', texto: `Activar bien ${idSeguro}`, variante: 'activar' });
                const botonEditar = row.st_registro
                    ? TablaEstandar.boton({ id: idSeguro, clase: 'btnEditar', icono: 'pencil', texto: `Editar bien ${idSeguro}`, variante: 'editar' }) : '';
                return TablaEstandar.grupo([verBtn, botonEditar, botonEstado].filter(Boolean));
            } }
        ]
    });
    TablaEstandar.plegable(table, $contenedorBienes[0], [
        [7, 70, 'Color'], [2, 90, 'Grupos'], [3, 82, 'Tipo'], [4, 90, 'Estado físico'],
        [6, 120, 'Código patrimonial'], [5, 72, 'CBI'], [9, 120, 'Estado operativo'],
        [1, 96, 'Sala'], [10, 80, 'Estado'], [0, 64, 'ID']
    ], { escucharResizeVentana: true, adaptarAlDibujar: true, usarLayoutAuto: true, limitarPorAnchoReal: true, anchosMinimos: { 0: 72, 1: 112, 2: 112, 3: 96, 4: 104, 5: 104, 6: 128, 7: 88, 8: 168, 9: 132, 10: 92, 11: 124 } });
    window.configurarDetalleAccesibleTabla?.(table, 'bienes');
    const parametrosBienes = new URLSearchParams(window.location.search);
    let bienQuerySala = parametrosBienes.get('idSala') || '';
    let bienQueryGrupo = parametrosBienes.get('idGrupo') || '';
    let bienQueryPrograma = parametrosBienes.get('idProgramaEstudio') || '';
    function actualizarFiltrosBienes() {
        const filtroRutaActivo = Boolean(bienQuerySala || bienQueryGrupo || bienQueryPrograma);
        const filtrosLocalesActivos = $('#filtroBienPrograma, #filtroBienSala, #filtroBienGrupo, #filtroBienTipo, #filtroBienEstado, #filtroBienEstadoOperativo')
            .toArray().some(select => Boolean(select.value));
        $('#bienFiltroActivo').prop('hidden', !filtroRutaActivo);
        $('#bienFiltroActivoTexto').text(bienQueryPrograma
            ? `Filtro activo: programa #${bienQueryPrograma}`
            : (bienQuerySala ? `Filtro activo: sala #${bienQuerySala}` : (bienQueryGrupo ? `Filtro activo: grupo #${bienQueryGrupo}` : '')));
        $('#limpiarFiltrosBienes').prop('hidden', !(filtroRutaActivo || filtrosLocalesActivos));
    }
    actualizarFiltrosBienes();

    function poblarFiltroBienes(selector, opciones, placeholder, seleccion = '') {
        const $select = $(selector);
        const previo = $select.val() || seleccion;
        $select.empty().append($('<option>', { value: '', text: placeholder }));
        opciones.forEach((nombre, valor) => $select.append($('<option>', { value: valor, text: nombre })));
        if (previo && !opciones.has(previo)) $select.append($('<option>', { value: previo, text: 'Selección actual' }));
        $select.val(previo || '');
    }

    function aplicarFiltroColumnaBienes(selector, indice, obtenerValores) {
        const valor = $(selector).val() || '';
        const buscar = crearFiltroExactoDataTable(valor, obtenerValores);
        table.column(indice).search(buscar).draw();
    }
    $('#filtroBienSala').on('change', () => { aplicarFiltroColumnaBienes('#filtroBienSala', 1, bien => bien.sala?.idSala); actualizarFiltrosBienes(); });
    $('#filtroBienGrupo').on('change', () => { aplicarFiltroColumnaBienes('#filtroBienGrupo', 2, bien => (bien.grupos || []).map(grupo => grupo.idGrupo)); actualizarFiltrosBienes(); });
    $('#filtroBienTipo').on('change', () => { aplicarFiltroColumnaBienes('#filtroBienTipo', 3, bien => bien.tipo?.idTipo); actualizarFiltrosBienes(); });
    $('#filtroBienEstado').on('change', () => { aplicarFiltroColumnaBienes('#filtroBienEstado', 4, bien => bien.estado?.idEstado); actualizarFiltrosBienes(); });
    $('#filtroBienEstadoOperativo').on('change', () => { aplicarFiltroColumnaBienes('#filtroBienEstadoOperativo', 9, bien => bien.estado_operativo?.idEstadoOperativo); actualizarFiltrosBienes(); });
    $('#filtroBienPrograma').on('change', function () {
        const nuevoPrograma = String($(this).val() || '');
        if (nuevoPrograma !== bienQueryPrograma) {
            bienQuerySala = '';
            bienQueryGrupo = '';
            parametrosBienes.delete('idSala');
            parametrosBienes.delete('idGrupo');
            $('#filtroBienSala, #filtroBienGrupo').val('');
            aplicarFiltroColumnaBienes('#filtroBienSala', 1, bien => bien.sala?.idSala);
            aplicarFiltroColumnaBienes('#filtroBienGrupo', 2, bien => (bien.grupos || []).map(grupo => grupo.idGrupo));
        }
        bienQueryPrograma = nuevoPrograma;
        if (bienQueryPrograma) parametrosBienes.set('idProgramaEstudio', bienQueryPrograma);
        else parametrosBienes.delete('idProgramaEstudio');
        actualizarFiltrosBienes();
        history.replaceState({}, '', `${window.location.pathname}${parametrosBienes.toString() ? '?' + parametrosBienes.toString() : ''}`);
        listarBienes();
    });
    $('#limpiarFiltrosBienes').on('click', function () {
        $('#filtroBienPrograma, #filtroBienSala, #filtroBienGrupo, #filtroBienTipo, #filtroBienEstado, #filtroBienEstadoOperativo').val('');
        bienQuerySala = '';
        bienQueryGrupo = '';
        bienQueryPrograma = '';
        parametrosBienes.delete('idProgramaEstudio');
        parametrosBienes.delete('idSala');
        parametrosBienes.delete('idGrupo');
        history.replaceState({}, '', `${window.location.pathname}${parametrosBienes.toString() ? '?' + parametrosBienes.toString() : ''}`);
        [
            ['#filtroBienSala', 1, bien => bien.sala?.idSala],
            ['#filtroBienGrupo', 2, bien => (bien.grupos || []).map(grupo => grupo.idGrupo)],
            ['#filtroBienTipo', 3, bien => bien.tipo?.idTipo],
            ['#filtroBienEstado', 4, bien => bien.estado?.idEstado],
            ['#filtroBienEstadoOperativo', 9, bien => bien.estado_operativo?.idEstadoOperativo]
        ].forEach(([selector, indice, obtenerValores]) => aplicarFiltroColumnaBienes(selector, indice, obtenerValores));
        actualizarFiltrosBienes();
        listarBienes();
    });
    $('#quitarFiltroBien').on('click', function () {
        parametrosBienes.delete('idProgramaEstudio');
        parametrosBienes.delete('idSala');
        parametrosBienes.delete('idGrupo');
        bienQueryPrograma = '';
        bienQuerySala = '';
        bienQueryGrupo = '';
        $('#filtroBienPrograma, #filtroBienSala, #filtroBienGrupo').val('');
        aplicarFiltroColumnaBienes('#filtroBienSala', 1, bien => bien.sala?.idSala);
        aplicarFiltroColumnaBienes('#filtroBienGrupo', 2, bien => (bien.grupos || []).map(grupo => grupo.idGrupo));
        actualizarFiltrosBienes();
        history.replaceState({}, '', `${window.location.pathname}${parametrosBienes.toString() ? '?' + parametrosBienes.toString() : ''}`);
        listarBienes();
    });

    const botonesExportacion = new WeakMap();
    const controladorExportacion = crearControladorExportacionDataTable(function (procesando, tipo) {
        const nombres = { copyHtml5: 'Copiando', excelHtml5: 'Preparando Excel', pdfHtml5: 'Preparando PDF' };
        const $estadoExportacion = $('#estadoExportacionBienes');
        const $mensajeExportacion = $('#mensajeExportacionBienes');

        if (procesando) {
            $estadoExportacion.prop('hidden', false);
            $mensajeExportacion.text((nombres[tipo] || 'Procesando exportación') + '…');
            table.buttons().nodes().to$().each(function () {
                botonesExportacion.set(this, {
                    disabled: this.disabled,
                    ariaDisabled: this.getAttribute('aria-disabled')
                });
                this.disabled = true;
                this.setAttribute('aria-disabled', 'true');
            });
            return;
        }

        $estadoExportacion.prop('hidden', true);
        $mensajeExportacion.text('');
        table.buttons().nodes().to$().each(function () {
            const estadoAnterior = botonesExportacion.get(this);
            if (!estadoAnterior) return;
            this.disabled = estadoAnterior.disabled;
            if (estadoAnterior.ariaDisabled === null) this.removeAttribute('aria-disabled');
            else this.setAttribute('aria-disabled', estadoAnterior.ariaDisabled);
            botonesExportacion.delete(this);
        });
    });

    table.on('buttons-processing.dt', function (_event, procesando, _boton, _tabla, _nodo, config) {
        const tipo = config?.extend;
        if (!['copyHtml5', 'excelHtml5', 'pdfHtml5'].includes(tipo)) return;
        controladorExportacion.actualizar(!!procesando, tipo);
    });

    function poblarSelect(selector, data, valueField, labelField, placeholder) {
        const select = $(selector);
        select.empty().append($('<option>').val('').text(placeholder));
        (data || []).forEach(function (item) {
            select.append($('<option>').val(item[valueField]).text(item[labelField] ?? ''));
        });
    }

    function conservarOpcionActual(selector, relacion, idActual) {
        const select = $(selector);
        if (relacion && idActual && !select.find('option').filter(function () {
            return String(this.value) === String(idActual);
        }).length) {
            select.append($('<option>').val(idActual).text(relacion.nombre || 'Relación histórica'));
        }
        select.val(idActual || '');
    }

    let solicitudFormularioActual = 0;
    let solicitudSalasActual = 0;
    let solicitudTiposActual = 0;
    let solicitudEstadosActual = 0;
    let solicitudMarcasActual = 0;
    let solicitudGruposActual = 0;
    let solicitudModelosActual = 0;
    let gruposDisponibles = [];
    let gruposCargando = false;
    let errorCargaGrupos = false;

    function renderizarAmbitoRegistro(salas = []) {
        const contenedor = document.querySelector('#bienAmbitoRegistroInfo');
        const detalle = document.querySelector('#bienAmbitoRegistroDetalle');
        const mensaje = document.querySelector('#bienAmbitoRegistroMensaje');
        if (!contenedor || contenedor.dataset.esAdministrador === 'true' || !detalle || !mensaje) return;

        detalle.replaceChildren();
        const unidades = new Map();
        (Array.isArray(salas) ? salas : []).forEach(sala => {
            const programa = sala.programa_estudio || sala.programaEstudio;
            const dependencia = sala.dependencia;
            const unidad = programa?.nombre
                ? { tipo: 'Programa', nombre: programa.nombre }
                : dependencia?.nombre
                    ? { tipo: 'Dependencia', nombre: dependencia.nombre }
                    : { tipo: 'Ámbito autorizado', nombre: '' };
            const clave = `${unidad.tipo}:${unidad.nombre}`;
            if (!unidades.has(clave)) unidades.set(clave, { ...unidad, salas: new Set() });
            if (sala.nombre) unidades.get(clave).salas.add(String(sala.nombre));
        });

        if (unidades.size === 0) {
            mensaje.textContent = 'No hay salas activas disponibles en tus ámbitos para registrar bienes.';
            detalle.hidden = true;
            return;
        }

        mensaje.textContent = 'Estas son las salas disponibles dentro de tus ámbitos autorizados:';
        unidades.forEach(unidad => {
            const fila = document.createElement('div');
            fila.className = 'bien-ambito-info__unidad';
            const etiqueta = document.createElement('strong');
            etiqueta.textContent = unidad.nombre ? `${unidad.tipo}: ${unidad.nombre}. ` : `${unidad.tipo}: `;
            const nombresSalas = document.createElement('span');
            nombresSalas.textContent = `Salas autorizadas: ${Array.from(unidad.salas).join(', ') || 'Sin salas activas'}.`;
            fila.append(etiqueta, nombresSalas);
            detalle.append(fila);
        });
        detalle.hidden = false;
    }

    function actualizarEstadoGrupos(mensaje, tipo = 'info') {
        const estado = document.querySelector('#estadoGruposBien');
        if (!estado) return;
        estado.textContent = mensaje;
        estado.classList.toggle('text-danger', tipo === 'error');
        estado.classList.toggle('text-muted', tipo === 'info');
    }

    function actualizarSeleccionGrupos(ids) {
        const select = document.querySelector('#idGruposBien');
        if (!select) return;
        const disponibles = new Set(Array.from(select.options, opcion => String(opcion.value)));
        const seleccionados = Array.from(new Set((ids || []).map(String))).filter(id => disponibles.has(id));
        $(select).val(seleccionados);

        const seleccionVisual = document.querySelector('#gruposBienSeleccionados');
        if (!seleccionVisual) return;
        seleccionVisual.replaceChildren();
        seleccionados.forEach(id => {
            const grupo = gruposDisponibles.find(item => String(item.idGrupo) === id);
            if (!grupo) return;
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'bien-grupos-selector__chip';
            chip.dataset.idGrupo = id;
            chip.setAttribute('aria-label', `Quitar grupo ${grupo.nombre || 'seleccionado'}`);
            chip.textContent = `${grupo.nombre || 'Grupo'} ×`;
            seleccionVisual.append(chip);
        });
        seleccionVisual.hidden = seleccionados.length === 0;
    }

    function renderizarOpcionesGrupos() {
        const lista = document.querySelector('#opcionesGruposBien');
        const busqueda = document.querySelector('#buscarGruposBien');
        if (!lista || !busqueda) return;
        lista.replaceChildren();

        const aviso = texto => {
            const elemento = document.createElement('p');
            elemento.className = 'bien-grupos-selector__aviso mb-0';
            elemento.textContent = texto;
            lista.append(elemento);
        };

        if (gruposCargando) return aviso('Cargando grupos…');
        if (errorCargaGrupos) {
            aviso('No se pudieron cargar los grupos de esta sala.');
            const reintentar = document.createElement('button');
            reintentar.type = 'button';
            reintentar.className = 'btn btn-sm btn-outline-primary m-2';
            reintentar.textContent = 'Reintentar';
            reintentar.addEventListener('click', () => llenarSelectGrupos($('#idSalaBien').val(), null));
            lista.append(reintentar);
            return;
        }
        if (!$('#idSalaBien').val()) return aviso('Selecciona una sala para consultar sus grupos.');

        const termino = busqueda.value.trim().toLocaleLowerCase('es');
        const coincidencias = gruposDisponibles.filter(grupo => String(grupo.nombre || '').toLocaleLowerCase('es').includes(termino));
        if (!coincidencias.length) return aviso(termino ? 'No hay grupos que coincidan con la búsqueda.' : 'Esta sala no tiene grupos disponibles.');

        const seleccionados = new Set(($('#idGruposBien').val() || []).map(String));
        coincidencias.forEach(grupo => {
            const etiqueta = document.createElement('label');
            etiqueta.className = 'bien-grupos-selector__opcion';
            const check = document.createElement('input');
            check.type = 'checkbox';
            check.className = 'form-check-input';
            check.value = String(grupo.idGrupo);
            check.checked = seleccionados.has(String(grupo.idGrupo));
            check.addEventListener('change', function () {
                const actual = new Set(($('#idGruposBien').val() || []).map(String));
                if (this.checked) actual.add(this.value);
                else actual.delete(this.value);
                actualizarSeleccionGrupos(Array.from(actual));
                renderizarOpcionesGrupos();
            });
            const nombre = document.createElement('span');
            nombre.textContent = grupo.nombre || 'Grupo sin nombre';
            etiqueta.append(check, nombre);
            lista.append(etiqueta);
        });
    }

    function abrirMenuGrupos(abierto) {
        const menu = document.querySelector('#menuGruposBien');
        const busqueda = document.querySelector('#buscarGruposBien');
        const boton = document.querySelector('#alternarGruposBien');
        const estado = document.querySelector('#estadoGruposBien');
        if (!menu || !busqueda || !boton) return;
        const mostrar = abierto ?? menu.hidden;
        menu.hidden = !mostrar;
        if (estado) estado.hidden = mostrar;
        busqueda.setAttribute('aria-expanded', String(mostrar));
        boton.setAttribute('aria-expanded', String(mostrar));
        if (mostrar) renderizarOpcionesGrupos();
    }

    $('#buscarGruposBien').on('focus input', function () {
        abrirMenuGrupos(true);
        renderizarOpcionesGrupos();
    });
    $('#alternarGruposBien').on('click', function () {
        abrirMenuGrupos();
        if (!document.querySelector('#menuGruposBien')?.hidden) $('#buscarGruposBien').trigger('focus');
    });
    $('#gruposBienSeleccionados').on('click', '.bien-grupos-selector__chip', function () {
        const id = String(this.dataset.idGrupo || '');
        actualizarSeleccionGrupos(($('#idGruposBien').val() || []).filter(actual => String(actual) !== id));
        renderizarOpcionesGrupos();
    });
    $('#buscarGruposBien').on('keydown', function (event) {
        if (event.key === 'Escape') abrirMenuGrupos(false);
    });
    document.addEventListener('click', function (event) {
        if (!event.target.closest('.bien-grupos-selector')) abrirMenuGrupos(false);
    });

    function llenarSelectSalas(salaActual, idSalaActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudSalasActual;

        return $.get(window.urlListarSalas, { operativas: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudSalasActual) {
                return;
            }

            poblarSelect('#idSalaBien', response.listar || [], 'idSala', 'nombre', 'Seleccione una sala');
            conservarOpcionActual('#idSalaBien', salaActual, idSalaActual);
            renderizarAmbitoRegistro(response.listar || []);
        });
    }

    function llenarSelectGrupos(idSala, gruposActuales, formulario = solicitudFormularioActual) {
        const salaSolicitada = String(idSala || '');
        const salaSeleccionada = String($('#idSalaBien').val() || '');

        if (formulario !== solicitudFormularioActual || salaSolicitada !== salaSeleccionada) {
            return $.Deferred().resolve().promise();
        }

        const solicitud = ++solicitudGruposActual;
        const select = $('#idGruposBien').empty();
        gruposDisponibles = [];
        gruposCargando = false;
        errorCargaGrupos = false;
        actualizarSeleccionGrupos([]);
        $('#buscarGruposBien').val('');

        if (!salaSolicitada) {
            actualizarEstadoGrupos('Seleccione una sala para consultar sus grupos.');
            renderizarOpcionesGrupos();
            return $.Deferred().resolve().promise();
        }

        gruposCargando = true;
        actualizarEstadoGrupos('Cargando los grupos de la sala…');
        renderizarOpcionesGrupos();
        const peticion = $.get(window.urlListarGrupos, { selector: 1, id_sala: salaSolicitada });
        peticion.done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudGruposActual || String($('#idSalaBien').val() || '') !== salaSolicitada) {
                return;
            }

            const opciones = new Map((response.listar || []).map(grupo => [String(grupo.idGrupo), grupo]));
            (gruposActuales || []).forEach(grupo => {
                if (String(grupo.idSala || '') === String(idSala)) opciones.set(String(grupo.idGrupo), grupo);
            });
            select.empty();
            gruposDisponibles = Array.from(opciones.values());
            gruposDisponibles.forEach(grupo => select.append($('<option>').val(grupo.idGrupo).text(grupo.nombre || 'Grupo histórico')));
            gruposCargando = false;
            errorCargaGrupos = false;
            const idsActuales = (gruposActuales || []).filter(grupo => String(grupo.idSala || idSala) === String(idSala)).map(grupo => String(grupo.idGrupo));
            actualizarSeleccionGrupos(idsActuales);
            actualizarEstadoGrupos(gruposDisponibles.length
                ? `${gruposDisponibles.length} grupos disponibles. Busca por nombre o despliega la lista.`
                : 'Esta sala no tiene grupos disponibles.');
            renderizarOpcionesGrupos();
        });

        peticion.fail(function () {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudGruposActual || String($('#idSalaBien').val() || '') !== salaSolicitada) {
                return;
            }
            gruposCargando = false;
            errorCargaGrupos = true;
            actualizarEstadoGrupos('No se pudieron cargar los grupos de esta sala.', 'error');
            renderizarOpcionesGrupos();
        });

        return peticion;
    }

    function llenarSelectTipos(tipoActual, idTipoActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudTiposActual;

        return $.get(window.urlListarTipos, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudTiposActual) {
                return;
            }

            poblarSelect('#idTipoBien', response.listar || [], 'idTipo', 'nombre', 'Seleccione un tipo');
            conservarOpcionActual('#idTipoBien', tipoActual, idTipoActual);
        });
    }

    function llenarSelectEstados(estadoActual, idEstadoActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudEstadosActual;

        return $.get(window.urlListarEstados, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudEstadosActual) {
                return;
            }

            poblarSelect('#idEstadoBien', response.listar || [], 'idEstado', 'nombre', 'Seleccione un estado');
            conservarOpcionActual('#idEstadoBien', estadoActual, idEstadoActual);
        });
    }

    function llenarSelectMarcas(marcaActual, idMarcaActual, formulario = solicitudFormularioActual) {
        const solicitud = ++solicitudMarcasActual;

        return $.get(window.urlListarMarcas, { selector: 1 }).done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudMarcasActual) {
                return;
            }

            poblarSelect('#idMarcaBien', response.listar || [], 'idMarca', 'nombre', 'Seleccione una marca');
            conservarOpcionActual('#idMarcaBien', marcaActual, idMarcaActual);
        });
    }

    function llenarSelectModelos(idMarca, modeloActual, idModeloActual, idMarcaActual, formulario = solicitudFormularioActual) {
        const marcaSolicitada = String(idMarca || '');
        const marcaSeleccionada = String($('#idMarcaBien').val() || '');

        if (formulario !== solicitudFormularioActual || marcaSolicitada !== marcaSeleccionada) {
            return $.Deferred().resolve().promise();
        }

        const solicitud = ++solicitudModelosActual;
        poblarSelect('#idModeloBien', [], 'idModelo', 'nombre', 'Seleccione un modelo');

        if (!marcaSolicitada) {
            return $.Deferred().resolve().promise();
        }

        const peticion = $.get(window.urlListarModelos, { selector: 1, id_marca: marcaSolicitada });
        peticion.done(function (response) {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudModelosActual || String($('#idMarcaBien').val() || '') !== marcaSolicitada) {
                return;
            }

            poblarSelect('#idModeloBien', response.listar || [], 'idModelo', 'nombre', 'Seleccione un modelo');
            if (String(idMarca) === String(idMarcaActual)) {
                conservarOpcionActual('#idModeloBien', modeloActual, idModeloActual);
            }
        });

        peticion.fail(function () {
            if (formulario !== solicitudFormularioActual || solicitud !== solicitudModelosActual || String($('#idMarcaBien').val() || '') !== marcaSolicitada) {
                return;
            }
            // La carga ya no cambia el selector; se conserva el comportamiento sin aviso de error.
        });

        return peticion;
    }

    function cargarOpcionesBase() {
        const formulario = ++solicitudFormularioActual;

        return $.when(
            llenarSelectSalas(null, null, formulario),
            llenarSelectTipos(null, null, formulario),
            llenarSelectEstados(null, null, formulario),
            llenarSelectMarcas(null, null, formulario)
        ).then(function () {
            if (formulario !== solicitudFormularioActual) {
                return;
            }

            return $.when(llenarSelectGrupos('', null, formulario), llenarSelectModelos('', null, null, null, formulario));
        });
    }

    function listarBienes() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCarga.iniciar({ tieneFilas: tieneFilasAnteriores });

        const parametros = {};
        if (bienQueryPrograma) parametros.idProgramaEstudio = bienQueryPrograma;
        if (bienQuerySala) parametros.idSala = bienQuerySala;
        if (bienQueryGrupo) parametros.idGrupo = bienQueryGrupo;
        $.get(window.urlListar, parametros)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCarga.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                const salas = new Map();
                const grupos = new Map();
                const tipos = new Map();
                const estados = new Map();
                const estadosOperativos = new Map();
                filas.forEach(bien => {
                    if (bien.sala?.idSala) salas.set(String(bien.sala.idSala), bien.sala.nombre || 'Sala');
                    (bien.grupos || []).forEach(grupo => grupos.set(String(grupo.idGrupo), grupo.nombre || 'Grupo'));
                    if (bien.tipo?.idTipo) tipos.set(String(bien.tipo.idTipo), bien.tipo.nombre || 'Tipo');
                    if (bien.estado?.idEstado) estados.set(String(bien.estado.idEstado), bien.estado.nombre || 'Estado');
                    if (bien.estado_operativo?.idEstadoOperativo) estadosOperativos.set(String(bien.estado_operativo.idEstadoOperativo), bien.estado_operativo.nombre || 'Estado operativo');
                });
                poblarFiltroBienes('#filtroBienSala', salas, 'Todas las salas', bienQuerySala);
                poblarFiltroBienes('#filtroBienGrupo', grupos, 'Todos los grupos', bienQueryGrupo);
                poblarFiltroBienes('#filtroBienTipo', tipos, 'Todos los tipos');
                poblarFiltroBienes('#filtroBienEstado', estados, 'Todos los estados físicos');
                poblarFiltroBienes('#filtroBienEstadoOperativo', estadosOperativos, 'Todos los estados operativos');
                if (!controladorCarga.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                if (bienQuerySala && salas.has(bienQuerySala)) $('#filtroBienSala').val(bienQuerySala);
                if (bienQueryGrupo && grupos.has(bienQueryGrupo)) $('#filtroBienGrupo').val(bienQueryGrupo);
                if (bienQueryPrograma) $('#filtroBienPrograma').val(bienQueryPrograma);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCarga.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarLista.on('click', listarBienes);

    $.get(window.urlListarProgramas, { operativos: 1 }).done(function (response) {
        const programas = new Map((response.listar || []).map(programa => [String(programa.idProgramaEstudio), programa.nombre || 'Programa']));
        poblarFiltroBienes('#filtroBienPrograma', programas, 'Todos los programas', bienQueryPrograma);
        if (bienQueryPrograma && programas.has(String(bienQueryPrograma))) $('#filtroBienPrograma').val(String(bienQueryPrograma));
    }).fail(function () {
        // Si falla la carga del catálogo, se conserva la tabla y su filtro por ruta.
    });

    /** La sala solo se elige al crear. Después, mover un bien es un traslado (con historial). */
    function ubicarSalaSegunModo(idBien) {
        const esEdicion = Boolean(idBien);
        $('#idSalaBien').prop('disabled', esEdicion).attr('title', esEdicion ? 'Para cambiar la sala use Trasladar' : null);
        $('#bienSalaTraslado').prop('hidden', !esEdicion);
        if (esEdicion) {
            $('#enlaceTrasladarBien').attr('href', `${window.urlMovimientosBien}?bien=${encodeURIComponent(idBien)}&operacion=traslado`);
        }
    }

    function limpiarFormulario() {
        $('#idBien').val('');
        ubicarSalaSegunModo(null);
        $('#bienAmbitoRegistroInfo').prop('hidden', false);
        $('#idSalaBien').val('');
        $('#idGruposBien').val([]);
        $('#idTipoBien').val('');
        $('#idEstadoBien').val('');
        $('#idMarcaBien').val('');
        $('#idModeloBien').val('');
        $('#cbiBien').val('');
        $('#codigoPatrimonialBien').val('');
        $('#colorBien').val('');
        $('#descripcionBien').val('');
        $('#serieMedidaBien').val('');
        $('#otrasEspecificacionesBien').val('');
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarBienLabel').text('Nuevo bien');
        $('#subtituloBienModal').text('Complete la ubicación, identificación y características del bien.');
    }

    let envioEnCurso = false;

    $('#idSalaBien').on('change', function () {
        solicitudSalasActual++;
        llenarSelectGrupos($(this).val(), null);
    });

    $('#idMarcaBien').on('change', function () {
        solicitudMarcasActual++;
        llenarSelectModelos($(this).val(), null, null, null);
    });

    $('#idTipoBien').on('change', function () { solicitudTiposActual++; });
    $('#idEstadoBien').on('change', function () { solicitudEstadosActual++; });

    $('#agregarBien').on('show.bs.modal', function () {
        const esEdicion = Boolean($('#idBien').val());
        $('#bienAmbitoRegistroInfo').prop('hidden', esEdicion);
        if (!esEdicion) {
            cargarOpcionesBase();
        }
    });

    $('#frmBien').on('submit', function (e) {
        if (!puedeEditar) { e.preventDefault(); return; }
        e.preventDefault();
        if (envioEnCurso) return;

        const id = $('#idBien').val();
        const idSala = $('#idSalaBien').val() || null;
        const idGrupos = $('#idGruposBien').val() || [];
        const idTipo = $('#idTipoBien').val();
        const idEstado = $('#idEstadoBien').val();
        const idMarca = $('#idMarcaBien').val() || null;
        const idModelo = $('#idModeloBien').val() || null;
        const cbi = $('#cbiBien').val().trim();
        const codigoPatrimonial = $('#codigoPatrimonialBien').val().trim();
        const color = $('#colorBien').val().trim();
        const descripcion = $('#descripcionBien').val().trim();
        const serieMedida = $('#serieMedidaBien').val().trim();
        const otrasEspecificaciones = $('#otrasEspecificacionesBien').val().trim();

        if (!idTipo) {
            mostrarNotyf('warning', 'Debe seleccionar un tipo.');
            return;
        }

        if (!idEstado) {
            mostrarNotyf('warning', 'Debe seleccionar un estado.');
            return;
        }

        if (!descripcion) {
            mostrarNotyf('warning', 'La descripción del bien es obligatoria.');
            return;
        }

        const payload = {
            idSala,
            idGrupos,
            idTipo,
            idEstado,
            idMarca,
            idModelo,
            cbi: cbi || null,
            codigoPatrimonial: codigoPatrimonial || null,
            color: color || null,
            descripcion,
            serieMedida: serieMedida || null,
            otrasEspecificaciones: otrasEspecificaciones || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        envioEnCurso = true;
        $('#btnGuardarBien').prop('disabled', true);
        actualizarEtiquetaGuardar('Guardando...');

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalBien);
                limpiarFormulario();
                listarBienes();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el bien.');
                mostrarNotyf('error', mensaje);
            },
            complete: function () {
                envioEnCurso = false;
                $('#btnGuardarBien')
                    .prop('disabled', false);
                actualizarEtiquetaGuardar($('#idBien').val() ? 'Actualizar' : 'Guardar');
            }
        });
    });

    $('#dtBien tbody').on('click', '.btnVer', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_bien: id }, function (response) {
            const bien = response.bien || {};
            $('#detalleBienId').text(bien.idBien ?? 'Sin código');
            $('#detalleBienSala').text(bien.sala?.nombre || 'No asignada');
            $('#detalleBienUnidad').text(bien.sala?.programa_estudio?.nombre || bien.sala?.programaEstudio?.nombre || bien.sala?.dependencia?.nombre || 'Pendiente de clasificación');
            $('#detalleBienCustodio').text(bien.custodia_vigente?.personal ? `${bien.custodia_vigente.personal.nombre} ${bien.custodia_vigente.personal.apellido}` : 'Sin responsable');
            $('#detalleBienEstadoOperativo').html(insigniaEstadoBien(bien.estado_operativo?.nombre || 'Pendiente de clasificación', 'operativo'));
            $('#detalleBienMovimientos').attr('href', `${window.urlMovimientosBien}?bien=${encodeURIComponent(bien.idBien)}`);
            $('#accionesBienMovimientos [data-operacion-bien]').each(function () {
                $(this).attr('href', `${window.urlMovimientosBien}?bien=${encodeURIComponent(bien.idBien)}&operacion=${$(this).data('operacionBien')}`);
            });
            $('#detalleBienGrupo').text((bien.grupos || []).map(grupo => grupo.nombre).filter(Boolean).join(', ') || 'Sin grupo');
            $('#detalleBienTipo').text(bien.tipo?.nombre || 'Sin tipo');
            $('#detalleBienEstado').html(insigniaEstadoBien(bien.st_registro ? 'Activo' : 'Inactivo'));
            $('#detalleBienCondicionFisica').html(insigniaEstadoBien(bien.condicionFisicaActual || bien.estado?.nombre || 'No registrada'));
            $('#detalleBienCbi').text(bien.cbi || 'S/N');
            $('#detalleBienCodigoPatrimonial').text(bien.codigoPatrimonial || 'S/N');
            $('#detalleBienColor').text(bien.color || 'Sin color');
            $('#detalleBienMarca').text(bien.marca?.nombre || 'S/M');
            $('#detalleBienModelo').text(bien.modelo?.nombre || 'S/M');
            $('#detalleBienSerie').text(bien.serieMedida || 'S/N');
            $('#detalleBienDescripcion').text(bien.descripcion || 'Sin descripción');
            $('#detalleBienEspecificaciones').text(bien.otrasEspecificaciones || 'Sin especificaciones');
            $('#referenciaHistoricaIdBien').val(bien.idBien);
            renderReferenciasHistoricas(bien.referencias_historicas || bien.referenciasHistoricas || []);
            modalDetalleBien.show();
        });
    });

    const tablaReferenciasHistoricas = crearDataTable('#dtBienReferenciasHistoricas', {
        paging: true,
        pageLength: 5,
        lengthChange: false,
        searching: false,
        ordering: true,
        info: false,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        order: [[1, 'asc']],
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: 'paging' },
        language: { emptyTable: 'No hay referencias registradas.', zeroRecords: 'No hay referencias registradas.' },
        columns: [
            { data: null, orderable: false, searchable: false, className: 'control-columna', render: (_valor, tipo) => tipo === 'display' ? TablaEstandar.flecha() : '' },
            { data: null, render: (valor, tipo, referencia) => { const anio = referencia.anioReferencia ?? referencia.anio_referencia ?? ''; return tipo === 'sort' || tipo === 'type' ? Number(anio) || 0 : escaparTexto(anio); } },
            { data: null, render: (_valor, _tipo, referencia) => escaparTexto(referencia.valorOriginal ?? referencia.valor_original ?? '') },
            { data: null, render: (_valor, _tipo, referencia) => escaparTexto(referencia.hojaOrigen ?? referencia.hoja_origen ?? '') },
            { data: null, render: (_valor, _tipo, referencia) => escaparTexto(referencia.filaOrigen ?? referencia.fila_origen ?? '') }
        ]
    });
    const contenedorReferencias = document.querySelector('#dtBienReferenciasHistoricas_wrapper');
    TablaEstandar.plegable(tablaReferenciasHistoricas, contenedorReferencias, [
        [4, 72, 'Fila origen'], [3, 96, 'Hoja origen'], [2, 140, 'Valor original']
    ], { columnaControl: 0, escucharResizeVentana: true, adaptarAlDibujar: true, usarLayoutAuto: true, limitarPorAnchoReal: true, anchosMinimos: { 0: 44, 1: 64, 2: 140, 3: 96, 4: 72 } });
    $('#detalleBien').on('shown.bs.modal', function () {
        requestAnimationFrame(function () {
            tablaReferenciasHistoricas.columns.adjust();
            tablaReferenciasHistoricas.draw(false);
        });
    });

    function renderReferenciasHistoricas(referencias) {
        referenciasHistoricasActuales = Array.isArray(referencias) ? [...referencias] : [];
        tablaReferenciasHistoricas.clear().rows.add(referenciasHistoricasActuales).draw();
    }

    if (!puedeEditar) {
        $('#frmReferenciaHistoricaBien').hide();
    }

    $('#frmReferenciaHistoricaBien').on('submit', function (e) {
        e.preventDefault();
        if (!puedeEditar) return;

        const payload = {
            idBien: $('#referenciaHistoricaIdBien').val(),
            anioReferencia: $('#referenciaHistoricaAnio').val(),
            valorOriginal: $('#referenciaHistoricaValor').val(),
            hojaOrigen: $('#referenciaHistoricaHoja').val() || null,
            filaOrigen: $('#referenciaHistoricaFila').val() || null
        };

        $.ajax({
            type: 'POST',
            url: window.urlAgregarReferenciaHistorica,
            data: payload,
            success: function (response) {
                const fila = response.referencia || {};
                const referencias = [...referenciasHistoricasActuales];
                referencias.push(fila);
                referencias.sort(function (a, b) {
                    return Number(a.anioReferencia ?? a.anio_referencia) - Number(b.anioReferencia ?? b.anio_referencia);
                });
                renderReferenciasHistoricas(referencias);
                $('#referenciaHistoricaAnio, #referenciaHistoricaValor, #referenciaHistoricaHoja, #referenciaHistoricaFila').val('');
                mostrarNotyf('success', response.men || 'Referencia histórica registrada.');
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors
                    ? Object.values(xhr.responseJSON.errors).flat().join(' ')
                    : (xhr.responseJSON?.message || 'No se pudo registrar la referencia histórica.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtBien tbody').on('click', '.btnEditar', function () {
        if (!puedeEditar) return;
        const id = $(this).data('id');
        const formulario = ++solicitudFormularioActual;
        $.get(window.urlObtenerId, { id_bien: id }, function (response) {
            if (formulario !== solicitudFormularioActual) return;

            const bien = response.bien;
            $('#idBien').val(bien.idBien);
            $('#cbiBien').val(bien.cbi || '');
            $('#codigoPatrimonialBien').val(bien.codigoPatrimonial || '');
            $('#colorBien').val(bien.color || '');
            $('#descripcionBien').val(bien.descripcion || '');
            $('#serieMedidaBien').val(bien.serieMedida || '');
            $('#otrasEspecificacionesBien').val(bien.otrasEspecificaciones || '');
            actualizarEtiquetaGuardar('Actualizar');
            $('#agregarBienLabel').text('Editar bien');
            $('#subtituloBienModal').text('Revise los datos del bien y modifique los campos necesarios.');
            $.when(
                llenarSelectSalas(bien.sala, bien.idSala, formulario),
                llenarSelectTipos(bien.tipo, bien.idTipo, formulario),
                llenarSelectEstados(bien.estado, bien.idEstado, formulario),
                llenarSelectMarcas(bien.marca, bien.idMarca, formulario)
            ).then(function () {
                if (formulario !== solicitudFormularioActual) return;

                return $.when(
                    llenarSelectGrupos(bien.idSala, bien.grupos || [], formulario),
                    llenarSelectModelos(bien.idMarca, bien.modelo, bien.idModelo, bien.idMarca, formulario)
                ).then(function () {
                    if (formulario !== solicitudFormularioActual) return;
                    ubicarSalaSegunModo(bien.idBien);
                    modalBien.show();
                });
            });
        });
    });

    $('#dtBien tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) return;
        const id = $(this).data('id');
        const fila = table.row($(this).closest('tr')).data();
        const activar = fila && !fila.st_registro;
        const enviar = function (datos) {
            return $.ajax({ type: 'POST', url: window.urlEliminar, data: Object.assign({ id_bien: id }, datos) })
                .done(function (response) {
                    mostrarNotyf('success', response.men || 'Bien actualizado.');
                    listarBienes();
                })
                .fail(function (xhr) {
                    const errores = Object.values(xhr.responseJSON?.errors || {}).flat().join(' ');
                    mostrarNotyf('error', errores || xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo completar la operación.');
                });
        };
        if (activar) {
            Mconfirmar('Activar bien', '¿Deseas volver a activar este bien? Dejará de figurar como baja.', function () { enviar({}); });
            return;
        }
        const motivos = window.motivosBaja || {};
        const opciones = Object.entries(motivos).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
        window.Swal.fire({
            title: 'Dar de baja el bien',
            html: `<p class="text-start small text-muted mb-3">El bien deja de contarse en la sala, se cierra su responsable y pasa al reporte de bajas para enviarlo a la DRELM.</p>
                <label class="form-label d-block text-start fw-semibold" for="swMotivoBaja">Motivo de la baja</label>
                <select id="swMotivoBaja" class="swal2-select m-0 w-100">${opciones}</select>
                <label class="form-label d-block text-start fw-semibold mt-3" for="swDetalleBaja">Detalle <span class="fw-normal text-muted">(obligatorio si elige «Otro motivo»)</span></label>
                <textarea id="swDetalleBaja" class="swal2-textarea m-0 w-100" maxlength="250" rows="2"></textarea>`,
            showCancelButton: true,
            confirmButtonText: 'Dar de baja',
            cancelButtonText: 'Cancelar',
            focusConfirm: false,
            preConfirm: function () {
                const motivoBaja = document.getElementById('swMotivoBaja').value;
                const detalleBaja = document.getElementById('swDetalleBaja').value.trim();
                if (motivoBaja === 'OTRO' && !detalleBaja) {
                    window.Swal.showValidationMessage('Describa el motivo de la baja.');
                    return false;
                }
                return { motivoBaja, detalleBaja };
            }
        }).then(function (r) { if (r.isConfirmed) enviar(r.value); });
    });

    $('#agregarBien').on('hidden.bs.modal', function () {
        limpiarFormulario();
        cargarOpcionesBase();
    });
    cargarOpcionesBase();
    listarBienes();
});
