$(function () {
    const datos = window.importacionBienes || {};
    const operacionesMasivas = window.ImportacionBienesOperaciones;
    const programas = datos.programas || [];
    const filas = (datos.filas || []).map(origen => ({
        ...origen,
        valores: { ...origen.original, referencias: { ...(origen.original?.referencias || {}) } },
        idProgramaEstudio: String(datos.programaSugerido || ''),
        idSala: '', idTipo: '', idEstado: '', idMarca: '', idModelo: '', idGrupo: '',
        incluir: false, revisada: false,
    }));
    filas.forEach(fila => operacionesMasivas.sugerirCatalogos(fila, datos));
    const seleccionadas = new Set();
    const paginaTamano = 50;
    let pagina = 1;
    let ultimaAccionMasiva = null;
    let filaEditada = null;
    let tipoManualEnEdicion = false;
    let sugerenciaTipoEnEdicion = 'vacio';
    const escapeHtml = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const nombrePrograma = id => (programas.find(item => String(item.idProgramaEstudio) === String(id)) || {}).nombre || '';
    const salasPrograma = id => (datos.salas || []).filter(item => String(item.idProgramaEstudio) === String(id));
    const gruposSala = id => (datos.grupos || []).filter(item => String(item.idSala) === String(id));
    const option = (id, text, selected, disabled = false) => `<option value="${escapeHtml(id)}" ${String(id) === String(selected) ? 'selected' : ''} ${disabled ? 'disabled' : ''}>${escapeHtml(text)}</option>`;
    const invalidarDeshacer = () => { ultimaAccionMasiva = null; $('#deshacerMasivo').prop('disabled', true); };
    const selectHtml = (items, idField, nameField, selected, placeholder, includeBlank = true) => {
        let html = includeBlank ? option('', placeholder, selected || '') : '';
        items.forEach(item => { html += option(item[idField], item[nameField], selected); });
        return html;
    };

    function repetidosActuales() {
        const counts = new Map();
        filas.filter(f => f.incluir).forEach(f => {
            const cbi = String(f.valores.cbi || '').trim().toLocaleUpperCase();
            if (cbi) counts.set(cbi, (counts.get(cbi) || 0) + 1);
        });
        return counts;
    }

    function erroresFila(fila, duplicados = repetidosActuales()) {
        const errores = [];
        if (!fila.incluir) return errores;
        if (fila.esRotuloMaquina) errores.push('El rótulo MAQUINA no es un bien individual.');
        if (!fila.idProgramaEstudio || !nombrePrograma(fila.idProgramaEstudio)) errores.push('Falta un programa autorizado.');
        if (!fila.idSala || !salasPrograma(fila.idProgramaEstudio).some(s => String(s.idSala) === String(fila.idSala))) errores.push('La sala no pertenece al programa elegido.');
        if (!fila.idTipo) errores.push('Falta asignar tipo.');
        if (!fila.idEstado) errores.push('Falta asignar estado institucional al código del Excel.');
        if (!String(fila.valores.descripcion || '').trim()) errores.push('Falta descripción.');
        if (String(fila.valores.cbi || '').length > 20) errores.push('CBI supera 20 caracteres.');
        if (String(fila.valores.codigoPatrimonial || '').length > 30) errores.push('Código patrimonial supera 30 caracteres.');
        if (String(fila.valores.descripcion || '').length > 150) errores.push('Descripción supera 150 caracteres.');
        if (String(fila.valores.serieMedida || '').length > 100) errores.push('Serie/medida supera 100 caracteres.');
        if (String(fila.valores.color || '').length > 60) errores.push('Color supera 60 caracteres.');
        if (String(fila.valores.otrasEspecificaciones || '').length > 250) errores.push('Especificaciones superan 250 caracteres.');
        const marcaOrigen = String(fila.original.marcaOriginal || '').trim();
        const modeloOrigen = String(fila.original.modeloOriginal || '').trim();
        if (marcaOrigen && !fila.idMarca) errores.push('La marca del Excel necesita una relación revisada.');
        if (modeloOrigen && !fila.idModelo) errores.push('El modelo del Excel necesita una relación revisada.');
        if (fila.idMarca && !(datos.marcas || []).some(m => String(m.idMarca) === String(fila.idMarca))) errores.push('La marca elegida no está disponible.');
        if (fila.idModelo && !(datos.modelos || []).some(m => String(m.idModelo) === String(fila.idModelo) && String(m.idMarca) === String(fila.idMarca))) errores.push('El modelo no pertenece a la marca elegida.');
        if (fila.idGrupo && !gruposSala(fila.idSala).some(g => String(g.idGrupo) === String(fila.idGrupo))) errores.push('El grupo no pertenece a la sala elegida.');
        const cbi = String(fila.valores.cbi || '').trim().toLocaleUpperCase();
        const eraCbiOriginal = cbi && cbi === String(fila.original.cbi || '').trim().toLocaleUpperCase();
        if (cbi && ((duplicados.get(cbi) || 0) > 1 || (eraCbiOriginal && fila.posibleDuplicadoCbi))) errores.push('CBI repetido: corrija con el dato aprobado o excluya la fila.');
        return errores;
    }

    function observacionesFila(fila) {
        const avisos = [...(fila.avisosFormato || [])];
        if (!String(fila.valores.cbi || '').trim()) avisos.push('CBI vacío: confirme que corresponda a un bien sin CBI.');
        if (!String(fila.original.estadoExcel || '').trim()) avisos.push('El estado original está vacío.');
        if (String(fila.original.estadoExcel || '').trim() && !/^\d+$/.test(String(fila.original.estadoExcel).trim())) avisos.push('Código de estado no numérico; requiere revisión.');
        return avisos;
    }

    function estadoFila(fila, duplicados) {
        if (!fila.incluir) return { clave: 'excluded', texto: 'Excluida', errores: [], avisos: [] };
        const errores = erroresFila(fila, duplicados);
        const avisos = observacionesFila(fila);
        if (errores.length) return { clave: 'error', texto: 'Error', errores, avisos };
        if (avisos.length) return { clave: 'observation', texto: 'Con observaciones', errores, avisos };
        return { clave: 'ready', texto: 'Lista', errores, avisos };
    }

    function opcionesSalas(programa, seleccionada) {
        return selectHtml(salasPrograma(programa), 'idSala', 'nombre', seleccionada, 'Seleccione sala');
    }

    function opcionesGrupos(sala, seleccionado) {
        return selectHtml(gruposSala(sala), 'idGrupo', 'nombre', seleccionado, 'Sin grupo');
    }

    function renderHojas() {
        const tbody = $('#resumenHojas').empty();
        const hojas = datos.hojas || {};
        Object.entries(hojas).forEach(([nombre, resumen]) => {
            const rows = filas.filter(f => f.hojaOrigen === nombre);
            const importable = resumen.importable !== false;
            const reconocida = Boolean(importable && resumen.encabezadoDetectado && rows.length);
            const tr = $('<tr></tr>');
            tr.append($('<td></td>').text(nombre));
            tr.append($('<td></td>').text(`${resumen.filasNumeradas || 0} numeradas · ${resumen.filasReconocidas ?? rows.length} reconocidas · ${resumen.filasNoReconocidas ?? resumen.filasSinEncabezado ?? 0} no reconocidas`));
            const detalle = resumen.motivoNoReconocimiento || (!resumen.encabezadoDetectado ? 'No se detectó un encabezado compatible.' : 'Encabezado detectado.');
            const motivo = !importable ? `Fuera del alcance actual; no se importa. ${detalle}` : detalle;
            tr.append($('<td></td>').text(motivo));
            const programa = $('<select class="form-select form-select-sm programa-hoja"></select>').attr('data-sheet', nombre)
                .append($('<option value=""></option>').text('Seleccione programa'));
            programas.forEach(p => programa.append($('<option></option>').val(p.idProgramaEstudio).text(p.nombre)));
            programa.val(importable ? (datos.programaSugerido || '') : '').prop('disabled', !importable);
            const sala = $('<select class="form-select form-select-sm sala-hoja"></select>').attr('data-sheet', nombre).append(opcionesSalas(programa.val(), ''));
            sala.prop('disabled', !importable);
            tr.append($('<td></td>').append(programa));
            tr.append($('<td></td>').append(sala));
            const boton = $('<button class="btn btn-sm btn-outline-primary incluir-hoja" type="button"></button>')
                .attr('data-sheet', nombre)
                .prop('disabled', !reconocida)
                .text('Incluir filas de hoja');
            tr.append($('<td></td>').append(boton));
            tbody.append(tr);
        });
    }

    function valorFiltro(fila, filtro, duplicados) {
        const estado = estadoFila(fila, duplicados);
        if (filtro === 'typePending') return fila.incluir && !fila.idTipo;
        if (filtro === 'statePending') return fila.incluir && !fila.idEstado;
        if (filtro === 'catalogPending') return fila.incluir && ((fila.original.marcaOriginal && !fila.idMarca) || (fila.original.modeloOriginal && !fila.idModelo));
        if (filtro === 'duplicate') return fila.incluir && erroresFila(fila, duplicados).some(error => error.startsWith('CBI repetido'));
        if (filtro === 'incomplete') return fila.incluir && (!String(fila.valores.descripcion || '').trim() || !String(fila.valores.cbi || '').trim());
        return !filtro || estado.clave === filtro;
    }

    function filasFiltradas() {
        const texto = String($('#buscarFilaImportacion').val() || '').trim().toLocaleLowerCase();
        const hoja = String($('#filtroHoja').val() || '');
        const programa = String($('#filtroPrograma').val() || '');
        const sala = String($('#filtroSala').val() || '');
        const marca = String($('#filtroMarca').val() || '');
        const modelo = String($('#filtroModelo').val() || '');
        const estadoExcel = String($('#filtroEstadoExcel').val() || '');
        const filtro = String($('#filtroRevision').val() || '');
        const duplicados = repetidosActuales();
        return filas.filter(fila => {
            if (hoja && fila.hojaOrigen !== hoja) return false;
            if (programa && String(fila.idProgramaEstudio) !== programa) return false;
            if (sala && String(fila.idSala) !== sala) return false;
            if (marca && String(fila.idMarca) !== marca) return false;
            if (modelo && String(fila.idModelo) !== modelo) return false;
            if (estadoExcel && String(fila.original.estadoExcel || '') !== estadoExcel) return false;
            if (!valorFiltro(fila, filtro, duplicados)) return false;
            const cadena = [fila.hojaOrigen, fila.numeroExcel, fila.valores.descripcion, fila.valores.cbi, fila.valores.codigoPatrimonial, fila.valores.marcaOriginal, fila.valores.modeloOriginal, fila.original.estadoExcel].join(' ').toLocaleLowerCase();
            return !texto || cadena.includes(texto);
        });
    }

    function render() {
        const duplicados = repetidosActuales();
        const filtered = filasFiltradas();
        const paginas = Math.max(1, Math.ceil(filtered.length / paginaTamano));
        pagina = Math.min(pagina, paginas);
        const inicio = (pagina - 1) * paginaTamano;
        const paginaFilas = filtered.slice(inicio, inicio + paginaTamano);
        const tbody = $('#filasVistaPreviaImportacion').empty();
        paginaFilas.forEach(fila => {
            const estado = estadoFila(fila, duplicados);
            const seleccionada = seleccionadas.has(fila.key);
            const descripcion = String(fila.valores.descripcion || '');
            const errores = estado.errores.join(' ');
            const avisos = estado.avisos.join(' ');
            const tr = $('<tr></tr>').toggleClass('table-danger', estado.clave === 'error').toggleClass('table-warning', estado.clave === 'observation');
            tr.append(`<td><input class="form-check-input elegir-fila" type="checkbox" aria-label="Seleccionar ${escapeHtml(fila.hojaOrigen)} fila ${escapeHtml(fila.filaOrigen)}" ${seleccionada ? 'checked' : ''}></td>`);
            tr.append(`<td><input class="form-check-input incluir-fila" type="checkbox" aria-label="Incluir ${escapeHtml(fila.hojaOrigen)} fila ${escapeHtml(fila.filaOrigen)}" ${fila.incluir ? 'checked' : ''}></td>`);
            tr.append($('<td></td>').text(`${fila.hojaOrigen} · ${fila.filaOrigen}`));
            tr.append($('<td></td>').text(nombrePrograma(fila.idProgramaEstudio) || 'Sin programa'));
            tr.append($('<td></td>').text((salasPrograma(fila.idProgramaEstudio).find(s => String(s.idSala) === String(fila.idSala)) || {}).nombre || 'Sin sala'));
            tr.append($('<td class="text-nowrap"></td>').text(fila.valores.cbi || '—'));
            tr.append($('<td class="text-nowrap"></td>').text(fila.valores.codigoPatrimonial || '—'));
            tr.append($('<td></td>').text(descripcion.length > 70 ? `${descripcion.slice(0, 67)}…` : descripcion || 'Sin descripción'));
            tr.append($('<td></td>').text((datos.tipos || []).find(x => String(x.idTipo) === String(fila.idTipo))?.nombre || 'Pendiente'));
            tr.append($('<td></td>').text(`${fila.original.estadoExcel || '—'} / ${(datos.estados || []).find(x => String(x.idEstado) === String(fila.idEstado))?.nombre || 'Pendiente'}`));
            const marca = (datos.marcas || []).find(x => String(x.idMarca) === String(fila.idMarca))?.nombre || fila.original.marcaOriginal || '—';
            const modelo = (datos.modelos || []).find(x => String(x.idModelo) === String(fila.idModelo))?.nombre || fila.original.modeloOriginal || '—';
            tr.append($('<td></td>').text(`${marca} / ${modelo}`));
            const estadoCelda = $('<td class="small"></td>');
            $('<span class="badge"></span>').addClass(estado.clave === 'ready' ? 'text-bg-success' : estado.clave === 'error' ? 'text-bg-danger' : estado.clave === 'observation' ? 'text-bg-warning' : 'text-bg-secondary').text(estado.texto).appendTo(estadoCelda);
            $('<div class="mt-1"></div>').text(errores || avisos || 'Requiere revisión antes de importar.').appendTo(estadoCelda);
            tr.append(estadoCelda);
            tr.append('<td><button class="btn btn-sm btn-outline-primary editar-fila" type="button">Revisar</button></td>');
            tr.data('key', fila.key);
            tbody.append(tr);
        });
        $('#contadorFilas').text(`${filtered.length} resultados · página ${pagina} de ${paginas}`);
        $('#paginaActual').text(`${pagina} / ${paginas}`);
        $('#paginaAnterior').prop('disabled', pagina <= 1);
        $('#paginaSiguiente').prop('disabled', pagina >= paginas);
        $('#cantidadFiltrada').text(filtered.length);
        $('#seleccionarPagina').prop('checked', paginaFilas.length > 0 && paginaFilas.every(f => seleccionadas.has(f.key)));
        actualizarResumen(duplicados);
        actualizarBarraMasiva();
    }

    function actualizarResumen(duplicados) {
        let listas = 0, observaciones = 0, errores = 0, excluidas = 0, revisadas = 0;
        filas.forEach(fila => {
            const estado = estadoFila(fila, duplicados);
            if (estado.clave === 'ready') listas++;
            else if (estado.clave === 'observation') observaciones++;
            else if (estado.clave === 'error') errores++;
            else excluidas++;
            if (fila.revisada) revisadas++;
        });
        const totalNumeradas = Number(datos.totalNumeradas || filas.length);
        const noLeidas = Math.max(0, totalNumeradas - filas.length);
        const erroresTotales = errores + noLeidas;
        const progreso = totalNumeradas ? Math.round(revisadas * 100 / totalNumeradas) : 0;
        $('#resumenTotal').text(totalNumeradas);
        $('#resumenListas').text(listas);
        $('#resumenObservaciones').text(observaciones);
        $('#resumenErrores').text(erroresTotales);
        $('#resumenExcluidas').text(excluidas);
        $('#resumenProgreso').text(`${progreso}% (${revisadas}/${totalNumeradas})`);
        $('#barraProgreso').css('width', `${progreso}%`).attr('aria-valuenow', progreso);
        $('#alertaFilasNoLeidas').toggleClass('d-none', noLeidas === 0)
            .text(noLeidas ? `${noLeidas} filas numeradas no se pudieron leer por encabezados no reconocidos. Revise el resumen por hoja; no se importarán automáticamente.` : '');
        $('#confirmarImportacion').text(`Importar filas listas (${listas})`).prop('disabled', listas === 0);
    }

    function actualizarBarraMasiva() {
        $('#barraMasiva').toggleClass('d-none', seleccionadas.size === 0);
        $('#cantidadSeleccionada').text(`${seleccionadas.size} filas seleccionadas`);
        actualizarOpcionesMasivas();
    }

    function obtenerObjetivosMasivos() {
        const tipo = $('#destinoMasivo').val();
        const filtered = filasFiltradas();
        return operacionesMasivas.seleccionarObjetivos(filas, seleccionadas, filtered, (pagina - 1) * paginaTamano, paginaTamano, tipo);
    }

    function actualizarBotonAplicarMasivo() {
        const campo = $('#campoMasivo').val();
        const valor = $('#valorMasivo').val();
        const objetivo = obtenerObjetivosMasivos();
        $('#aplicarMasivo').prop('disabled', !campo || !valor || objetivo.length === 0);
    }

    function actualizarOpcionesMasivas() {
        const campo = $('#campoMasivo').val();
        const objetivo = obtenerObjetivosMasivos();
        const selector = $('#valorMasivo').empty().prop('disabled', !campo);
        const añadir = (valor, texto) => selector.append($('<option></option>').val(valor).text(texto));
        añadir('', 'Seleccione valor');
        let elementos = [];
        if (campo === 'programa') elementos = programas;
        if (campo === 'tipo') elementos = datos.tipos || [];
        if (campo === 'estado') elementos = datos.estados || [];
        if (campo === 'marca') elementos = datos.marcas || [];
        if (campo === 'modelo') {
            const marcasObjetivo = [...new Set(objetivo.map(f => String(f.idMarca || '')))];
            if (marcasObjetivo.length === 1 && marcasObjetivo[0]) elementos = (datos.modelos || []).filter(modelo => String(modelo.idMarca) === marcasObjetivo[0]);
            else selector.find('option:first').text('Las filas deben compartir marca para asignar modelo');
        }
        if (campo === 'sala') {
            const programasObjetivo = [...new Set(objetivo.map(f => String(f.idProgramaEstudio)))];
            if (programasObjetivo.length === 1) elementos = salasPrograma(programasObjetivo[0]);
            else if (campo) selector.find('option:first').text('Las filas deben pertenecer al mismo programa');
        }
        if (campo === 'grupo') {
            const salasObjetivo = [...new Set(objetivo.map(f => String(f.idSala)))];
            if (salasObjetivo.length === 1 && salasObjetivo[0]) elementos = gruposSala(salasObjetivo[0]);
            else if (campo) selector.find('option:first').text('Las filas deben compartir sala');
        }
        const fields = { programa: ['idProgramaEstudio', 'nombre'], sala: ['idSala', 'nombre'], tipo: ['idTipo', 'nombre'], estado: ['idEstado', 'nombre'], marca: ['idMarca', 'nombre'], modelo: ['idModelo', 'nombre'], grupo: ['idGrupo', 'nombre'] };
        if (fields[campo]) elementos.forEach(item => añadir(item[fields[campo][0]], item[fields[campo][1]]));
        actualizarBotonAplicarMasivo();
    }

    function aplicarMasivo(campo, valor, objetivo) {
        const snapshots = operacionesMasivas.aplicar(objetivo, campo, valor, {
            salas: datos.salas || [], grupos: datos.grupos || [], modelos: datos.modelos || [],
        });
        ultimaAccionMasiva = snapshots;
        $('#deshacerMasivo').prop('disabled', false);
        const campoLabel = $('#campoMasivo option:selected').text();
        $('#mensajeMasivo').text(`${campoLabel} actualizado en ${objetivo.length} filas.`);
        render();
    }

    function abrirEdicion(fila) {
        filaEditada = fila;
        tipoManualEnEdicion = Boolean(fila.tipoAsignadoManualmente);
        sugerenciaTipoEnEdicion = fila.sugerenciasCatalogo?.tipo || 'vacio';
        try {
        $('#editarFilaTitulo').text(`${fila.hojaOrigen} · fila ${fila.filaOrigen}`);
        const cont = $('#camposEdicionFila').empty();
        const alertas = [];
        const sugerencias = fila.sugerenciasCatalogo || {};
        if (!tipoManualEnEdicion && sugerencias.tipo === 'ninguna') alertas.push('La descripción no coincide con un tipo activo. Puede asignarlo manualmente o agregarlo al catálogo si tiene permiso.');
        if (!tipoManualEnEdicion && sugerencias.tipo === 'ambigua') alertas.push('La descripción coincide con varios tipos normalizados; no se asignó ninguno automáticamente.');
        if (!tipoManualEnEdicion && sugerencias.tipo === 'vacio') alertas.push('La descripción está vacía; el tipo queda pendiente.');
        if (sugerencias.marca === 'ninguna') alertas.push('La marca original no coincide con el catálogo activo.');
        if (sugerencias.marca === 'ambigua') alertas.push('La marca coincide con varias opciones; no se asignó automáticamente.');
        if (sugerencias.modelo === 'ninguna') alertas.push('El modelo original no coincide con el catálogo activo de la marca seleccionada.');
        if (sugerencias.modelo === 'ambigua') alertas.push('El modelo coincide con varias opciones para la marca elegida; no se asignó automáticamente.');
        if (sugerencias.modelo === 'marca_pendiente') alertas.push('Seleccione o agregue primero una marca para sugerir el modelo.');
        $('#alertaEdicionFila').removeClass('alert-success').addClass('alert-warning').toggleClass('d-none', alertas.length === 0).text(alertas.join(' '));

        const addSelect = (label, field, items, key, selected, placeholder, catalogo = null, nombreOriginal = '') => {
            const wrap = $('<div class="col-md-6"></div>');
            const id = `editar_${field}`;
            wrap.append($('<label class="form-label"></label>').attr('for', id).text(label));
            const select = $(`<select class="form-select" id="${id}"></select>`).html(selectHtml(items, key, 'nombre', selected, placeholder));
            wrap.append(select);
            if (catalogo && datos.puedeCrearCatalogos?.[catalogo] && String(nombreOriginal || '').trim()) {
                const puedeAgregar = fila.sugerenciasCatalogo?.[catalogo] === 'ninguna';
                wrap.append($('<button type="button" class="btn btn-sm btn-outline-primary mt-2 crear-catalogo-importacion"></button>')
                    .attr({ 'data-catalogo': catalogo, 'data-nombre': String(nombreOriginal).trim() })
                    .prop('hidden', catalogo === 'modelo' ? !(fila.idMarca && puedeAgregar) : !puedeAgregar)
                    .text(`Agregar «${String(nombreOriginal).trim()}» al catálogo`));
            }
            cont.append(wrap);
        };
        const addInput = (label, field, value, max, readonly = false) => {
            const wrap = $('<div class="col-md-6"></div>'); const id = `editar_${field}`;
            wrap.append($('<label class="form-label"></label>').attr('for', id).text(label));
            const input = $('<input class="form-control">').attr({ id, maxlength: max, 'data-field': field }).val(value ?? '').prop('readonly', readonly);
            wrap.append(input); cont.append(wrap);
        };
        addSelect('Programa', 'idProgramaEstudio', programas, 'idProgramaEstudio', fila.idProgramaEstudio, 'Seleccione programa');
        addSelect('Sala', 'idSala', salasPrograma(fila.idProgramaEstudio), 'idSala', fila.idSala, 'Seleccione sala');
        addSelect('Tipo sugerido desde la descripción', 'idTipo', datos.tipos || [], 'idTipo', fila.idTipo, 'Seleccione tipo', 'tipo', fila.original.descripcion);
        addSelect(`Estado institucional · código Excel ${fila.original.estadoExcel || 'vacío'}`, 'idEstado', datos.estados || [], 'idEstado', fila.idEstado, 'Seleccione estado');
        addSelect(`Marca · origen: ${fila.original.marcaOriginal || 'vacío'}`, 'idMarca', datos.marcas || [], 'idMarca', fila.idMarca, 'Sin marca', 'marca', fila.original.marcaOriginal);
        addSelect(`Modelo · origen: ${fila.original.modeloOriginal || 'vacío'}`, 'idModelo', (datos.modelos || []).filter(m => String(m.idMarca) === String(fila.idMarca)), 'idModelo', fila.idModelo, 'Sin modelo', 'modelo', fila.original.modeloOriginal);
        addSelect('Grupo existente', 'idGrupo', gruposSala(fila.idSala), 'idGrupo', fila.idGrupo, 'Sin grupo');
        addInput('CBI original', 'cbi', fila.valores.cbi, 20);
        addInput('Código patrimonial', 'codigoPatrimonial', fila.valores.codigoPatrimonial, 30);
        addInput('Descripción', 'descripcion', fila.valores.descripcion, 150);
        addInput('Serie o medida', 'serieMedida', fila.valores.serieMedida, 100);
        addInput('Color', 'color', fila.valores.color, 60);
        addInput('Otras especificaciones', 'otrasEspecificaciones', fila.valores.otrasEspecificaciones, 250);
        [2025, 2024, 2023].forEach(anio => addInput(`Referencia INV ${anio}`, `ref_${anio}`, fila.valores.referencias?.[anio], 255));
        $('#editar_idTipo').on('change', function () { tipoManualEnEdicion = true; });
        $('#editar_descripcion').on('input', function () {
            const sugerencia = operacionesMasivas.coincidenciasCatalogo(this.value, datos.tipos || []);
            sugerenciaTipoEnEdicion = sugerencia.estado;
            if (!tipoManualEnEdicion) {
                $('#editar_idTipo').val(sugerencia.estado === 'unica' ? String(sugerencia.coincidencias[0].idTipo) : '');
            }
        });
        $('#editar_idProgramaEstudio').on('change', function () {
            $('#editar_idSala').html(selectHtml(salasPrograma(this.value), 'idSala', 'nombre', '', 'Seleccione sala'));
            $('#editar_idGrupo').html(selectHtml([], 'idGrupo', 'nombre', '', 'Sin grupo'));
        });
        $('#editar_idSala').on('change', function () { $('#editar_idGrupo').html(selectHtml(gruposSala(this.value), 'idGrupo', 'nombre', '', 'Sin grupo')); });
        $('#editar_idMarca').on('change', function () {
            $('#editar_idModelo').html(selectHtml((datos.modelos || []).filter(m => String(m.idMarca) === String(this.value)), 'idModelo', 'nombre', '', 'Sin modelo'));
            const coincidencia = operacionesMasivas.coincidenciasCatalogo(fila.original.modeloOriginal, datos.modelos || [], 'nombre', modelo => String(modelo.idMarca) === String(this.value));
            $('#camposEdicionFila .crear-catalogo-importacion[data-catalogo="modelo"]').prop('hidden', !this.value || coincidencia.estado !== 'ninguna');
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editarFilaImportacion')).show();
        } catch (error) {
            $('#alertaEdicionFila').removeClass('d-none alert-success').addClass('alert-danger')
                .text('No se pudo preparar la fila para revisión. Cierre esta ventana e inténtelo nuevamente.');
            if (window.bootstrap?.Modal) {
                try { bootstrap.Modal.getOrCreateInstance(document.getElementById('editarFilaImportacion')).show(); }
                catch (_) {
                    document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
                    document.body.classList.remove('modal-open');
                    document.body.style.removeProperty('overflow');
                    document.body.style.removeProperty('padding-right');
                    window.alert('No se pudo abrir la ventana de revisión. Recargue la página e inténtelo nuevamente.');
                }
            } else window.alert('Bootstrap no está disponible. Recargue la página e inténtelo nuevamente.');
        }
    }

    $('#camposEdicionFila').on('click', '.crear-catalogo-importacion', function () {
        const boton = $(this).prop('disabled', true);
        const catalogo = this.dataset.catalogo;
        const datosEnvio = { catalogo, nombre: this.dataset.nombre };
        if (catalogo === 'modelo') datosEnvio.idMarca = $('#editar_idMarca').val();
        $.ajax({ url: datos.urlCrearCatalogo, method: 'POST', data: datosEnvio })
            .done(respuesta => {
                const item = respuesta.item;
                const idCampo = { tipo: 'idTipo', marca: 'idMarca', modelo: 'idModelo' }[catalogo];
                const lista = datos[`${catalogo}s`];
                if (!lista.some(actual => String(actual[idCampo]) === String(item.id))) {
                    lista.push({ [idCampo]: item.id, nombre: item.nombre, ...(catalogo === 'modelo' ? { idMarca: item.idMarca } : {}) });
                }
                if (catalogo === 'marca') {
                    $('#editar_idMarca').val(String(item.id));
                    $('#editar_idModelo').html(selectHtml((datos.modelos || []).filter(modelo => String(modelo.idMarca) === String(item.id)), 'idModelo', 'nombre', '', 'Sin modelo'));
                } else {
                    const opciones = catalogo === 'modelo' ? lista.filter(actual => String(actual.idMarca) === String($('#editar_idMarca').val())) : lista;
                    $(`#editar_${idCampo}`).html(selectHtml(opciones, idCampo, 'nombre', item.id, 'Seleccione'));
                }
                $('#alertaEdicionFila').removeClass('d-none alert-warning').addClass('alert-success').text(respuesta.creado ? 'Elemento agregado al catálogo y seleccionado para esta fila.' : 'Se encontró y seleccionó la coincidencia existente.');
            })
            .fail(xhr => {
                $('#alertaEdicionFila').removeClass('d-none alert-success').addClass('alert-warning').text(xhr.responseJSON?.message || 'No se pudo agregar al catálogo. Revise permisos y datos.');
            })
            .always(() => boton.prop('disabled', false));
    });

    function serializar() {
        const result = {};
        filas.forEach(f => result[f.key] = {
            incluir: f.incluir, idProgramaEstudio: f.idProgramaEstudio, idSala: f.idSala,
            idTipo: f.idTipo, idEstado: f.idEstado, idMarca: f.idMarca, idModelo: f.idModelo, idGrupo: f.idGrupo,
            seleccionada: seleccionadas.has(f.key), revisada: f.revisada,
            valores: f.valores,
        });
        return JSON.stringify(result);
    }

    function exportar(tipo) {
        if (tipo === 'seleccionadas' && seleccionadas.size === 0) { window.alert('Seleccione al menos una fila.'); return; }
        $('#filasExportacionJson').val(serializar());
        $('#tipoExportacion').val(tipo);
        $('#frmExportarBienes').trigger('submit');
    }

    $('#filtroHoja').append(Object.keys(datos.hojas || {}).map(h => option(h, h, false)).join(''));
    $('#filtroPrograma').append(programas.map(p => option(p.idProgramaEstudio, p.nombre, false)).join(''));
    $('#filtroSala').append((datos.salas || []).map(s => option(s.idSala, s.nombre, false)).join(''));
    $('#filtroMarca').append((datos.marcas || []).map(m => option(m.idMarca, m.nombre, false)).join(''));
    $('#filtroModelo').append((datos.modelos || []).map(m => option(m.idModelo, m.nombre, false)).join(''));
    [...new Set(filas.map(f => String(f.original.estadoExcel || '')).filter(Boolean))].sort().forEach(estado => $('#filtroEstadoExcel').append(option(estado, estado, false)));
    renderHojas();
    render();

    $('#resumenHojas').on('change', '.programa-hoja', function () {
        invalidarDeshacer();
        const sheet = this.dataset.sheet;
        const salaSelect = $(`.sala-hoja[data-sheet="${CSS.escape(sheet)}"]`);
        salaSelect.html(opcionesSalas(this.value, ''));
        filas.filter(f => f.hojaOrigen === sheet).forEach(f => { f.idProgramaEstudio = String(this.value); f.idSala = ''; f.idGrupo = ''; });
        render();
    }).on('change', '.sala-hoja', function () {
        invalidarDeshacer();
        const sheet = this.dataset.sheet;
        filas.filter(f => f.hojaOrigen === sheet).forEach(f => { f.idSala = String(this.value); f.idGrupo = ''; });
        render();
    }).on('click', '.incluir-hoja', function () {
        const sheet = this.dataset.sheet;
        const program = String($(`.programa-hoja[data-sheet="${CSS.escape(sheet)}"]`).val() || '');
        const room = String($(`.sala-hoja[data-sheet="${CSS.escape(sheet)}"]`).val() || '');
        if (!program || !room) { window.alert('Seleccione el programa y la sala sugeridos antes de incluir esta hoja.'); return; }
        invalidarDeshacer();
        filas.filter(f => f.hojaOrigen === sheet).forEach(f => { f.incluir = true; f.revisada = true; f.idProgramaEstudio = program; f.idSala = room; });
        $('#mensajeMasivo').text(`Se incluyeron ${filas.filter(f => f.hojaOrigen === sheet).length} filas de ${sheet}. Revise sus relaciones.`);
        render();
    });

    $('#buscarFilaImportacion, #filtroHoja, #filtroPrograma, #filtroSala, #filtroMarca, #filtroModelo, #filtroEstadoExcel, #filtroRevision').on('input change', function () { pagina = 1; render(); });
    $('#seleccionarPagina').on('change', function () {
        const filtered = filasFiltradas().slice((pagina - 1) * paginaTamano, pagina * paginaTamano);
        filtered.forEach(f => this.checked ? seleccionadas.add(f.key) : seleccionadas.delete(f.key));
        render();
    });
    $('#filasVistaPreviaImportacion').on('change', '.elegir-fila', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) this.checked ? seleccionadas.add(fila.key) : seleccionadas.delete(fila.key);
        actualizarBarraMasiva();
    }).on('change', '.incluir-fila', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) { invalidarDeshacer(); fila.incluir = this.checked; fila.revisada = true; render(); }
    }).on('click', '.editar-fila', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) abrirEdicion(fila);
    });

    $('#guardarEdicionFila').on('click', function () {
        if (!filaEditada) return;
        invalidarDeshacer();
        const cambios = {
            idProgramaEstudio: $('#editar_idProgramaEstudio').val(),
            idSala: $('#editar_idSala').val(),
            idTipo: $('#editar_idTipo').val(),
            idEstado: $('#editar_idEstado').val(),
            idMarca: $('#editar_idMarca').val(),
            idModelo: $('#editar_idModelo').val(),
            idGrupo: $('#editar_idGrupo').val(),
            valores: {},
            tipoManual: tipoManualEnEdicion,
            sugerenciaTipo: sugerenciaTipoEnEdicion,
        };
        $('#camposEdicionFila [data-field]').each(function () {
            cambios.valores[this.dataset.field] = this.value;
        });
        operacionesMasivas.aplicarEdicionFila(filaEditada, cambios);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editarFilaImportacion')).hide();
        render();
    });

    $('#destinoMasivo, #campoMasivo').on('change', actualizarOpcionesMasivas);
    $('#valorMasivo').on('change', actualizarBotonAplicarMasivo);
    $('#aplicarMasivo').on('click', function () {
        const objetivo = obtenerObjetivosMasivos();
        const campo = $('#campoMasivo').val();
        const valor = $('#valorMasivo').val();
        if (!objetivo.length || !campo || !valor) return;
        const etiqueta = $('#campoMasivo option:selected').text();
        const destino = $('#destinoMasivo option:selected').text();
        const dependencias = campo === 'programa'
            ? ' Las salas y grupos que no correspondan se limpiarán.'
            : campo === 'sala' ? ' Los grupos que no pertenezcan a la sala se limpiarán.'
                : campo === 'marca' ? ' Los modelos que no pertenezcan a la marca se limpiarán.' : '';
        if (!window.confirm(`Se modificará ${etiqueta} en ${objetivo.length} filas (${destino}).${dependencias} ¿Continuar?`)) return;
        aplicarMasivo(campo, valor, objetivo);
    });
    $('#excluirMasivo').on('click', function () {
        const objetivo = obtenerObjetivosMasivos();
        if (!objetivo.length || !window.confirm(`Se excluirán ${objetivo.length} filas. Podrá volver a incluirlas. ¿Continuar?`)) return;
        const previous = operacionesMasivas.excluir(objetivo);
        ultimaAccionMasiva = previous; $('#deshacerMasivo').prop('disabled', false);
        $('#mensajeMasivo').text(`${objetivo.length} filas excluidas.`); render();
    });
    $('#deshacerMasivo').on('click', function () {
        if (!ultimaAccionMasiva) return;
        operacionesMasivas.deshacer(ultimaAccionMasiva);
        ultimaAccionMasiva = null; $(this).prop('disabled', true); $('#mensajeMasivo').text('Se deshizo la última operación masiva.'); render();
    });
    $('#limpiarSeleccion').on('click', function () { seleccionadas.clear(); render(); });
    $('#seleccionarFiltradas').on('click', function () { operacionesMasivas.seleccionarFiltradas(seleccionadas, filasFiltradas()); render(); });
    $('#paginaAnterior').on('click', function () { pagina--; render(); });
    $('#paginaSiguiente').on('click', function () { pagina++; render(); });
    $('#exportarTodo').on('click', () => exportar('todo'));
    $('#exportarSeleccion').on('click', () => exportar('seleccionadas'));
    $('#exportarPendientes').on('click', () => exportar('pendientes'));
    $('#exportarErrores').on('click', () => exportar('errores'));
    $('#frmImportarBienes').on('submit', function () {
        const listas = filas.filter(f => estadoFila(f, repetidosActuales()).clave === 'ready').length;
        if (!listas || !window.confirm(`Se importarán ${listas} filas listas. Las excluidas y con errores no se guardarán. ¿Continuar?`)) return false;
        $('#filasImportacionJson').val(serializar());
    });
});
