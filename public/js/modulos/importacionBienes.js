$(function () {
    const datos = window.importacionBienes || {};
    const operacionesMasivas = window.ImportacionBienesOperaciones;
    const programas = datos.programas || [];
    const filas = (datos.filas || []).map(origen => operacionesMasivas.crearFilaEditable(origen, datos.programaSugerido));
    filas.forEach(fila => operacionesMasivas.sugerirCatalogos(fila, datos));
    const seleccionadas = new Set();
    const resoluciones = new Map();
    const paginaTamano = 50;
    let pagina = 1;
    let ultimaAccionMasiva = null;
    let filaEditada = null;
    let tipoManualEnEdicion = false;
    let sugerenciaTipoEnEdicion = 'vacio';
    const escapeHtml = valor => String(valor ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const nombrePrograma = id => (programas.find(item => String(item.idProgramaEstudio) === String(id)) || {}).nombre || '';
    const normalizarCbiParaUnicidad = operacionesMasivas.normalizarCbiParaUnicidad;
    const salasPrograma = id => (datos.salas || []).filter(item => String(item.idProgramaEstudio) === String(id));
    const gruposSala = id => (datos.grupos || []).filter(item => String(item.idSala) === String(id));
    const normalizarNombreGrupo = nombre => String(nombre || '').trim().toLocaleUpperCase();
    const aproximarNombreGrupo = nombre => normalizarNombreGrupo(nombre).replace(/\s+/g, ' ');

    function gruposDelConjunto(miembros, idSala) {
        const opciones = new Map();
        miembros.filter(f => String(f.idSala || '') === String(idSala)).forEach(fila => {
            const nombre = String(fila.grupoDetectado || '').trim();
            if (nombre) opciones.set(`nombre:${normalizarNombreGrupo(nombre)}`, { tipo: 'nombre', valor: nombre, nombre });
            const grupo = (datos.gruposParaRevision || []).find(item => String(item.idGrupo) === String(fila.idGrupo || ''));
            if (grupo && String(grupo.idSala) === String(idSala) && grupo.st_registro && !grupo.deleted_at) {
                opciones.set(`id:${grupo.idGrupo}`, { tipo: 'id', valor: Number(grupo.idGrupo), nombre: grupo.nombre });
            }
        });
        return [...opciones.values()];
    }

    function conjuntoResolucion(fila) {
        if (fila.idBienExistente || fila.conflictoBienExistente
            || !Array.isArray(fila.filasCompartidasExcel) || fila.filasCompartidasExcel.length < 2) return null;
        const claves = [...new Set(fila.filasCompartidasExcel.map(String))].sort();
        const id = claves.join('|');
        const decisionAnterior = resoluciones.get(id);
        const miembros = filas.filter(otra => claves.includes(String(otra.key)) && otra.incluir);
        if (miembros.length < 2 || !identidadFisicaCompatible(fila) || !catalogosCompartibles(fila)) return null;
        const salas = [...new Set(miembros.map(otra => String(otra.idSala || '')).filter(Boolean))];
        const grupos = [...new Set(miembros.map(otra => String(otra.grupoDetectado || '').trim()).filter(Boolean))];
        const salasDetectadas = decisionAnterior?.salasDetectadas || salas;
        const gruposPorSala = decisionAnterior?.gruposPorSala || Object.fromEntries(salas.map(sala => [sala, gruposDelConjunto(miembros, sala)]));
        const diferenciasSecundarias = diferenciasSecundariasActuales(miembros);
        const requiereSala = salasDetectadas.length > 1;
        const requiereGrupo = Object.values(gruposPorSala).some(opciones => opciones.length > 1)
            || (salas.length <= 1 && grupos.length > 1);
        if (!requiereSala && !requiereGrupo && diferenciasSecundarias.length === 0 && !decisionAnterior) return null;
        return { id, claves, miembros, salasDetectadas, gruposPorSala, requiereSala, requiereGrupo, diferenciasSecundarias };
    }

    function conjuntosResolucion() {
        const vistos = new Set();
        const conjuntos = [];
        filas.forEach(fila => {
            const conjunto = conjuntoResolucion(fila);
            if (!conjunto || vistos.has(conjunto.id)) return;
            vistos.add(conjunto.id);
            conjuntos.push(conjunto);
        });
        return conjuntos;
    }

    function conjuntosConflictoIdentidad() {
        const porId = new Map();
        filas.filter(fila => fila.incluir
            && (fila.conflictoBienExistente || catalogosConflictivos(fila).length > 0
                || conflictosIdentidadActuales(fila).length > 0)
        ).forEach(fila => {
            const claves = [...new Set((fila.filasCompartidasExcel || [fila.key]).map(String))].sort();
            const id = claves.join('|');
            const miembros = filas.filter(otra => claves.includes(String(otra.key)) && otra.incluir);
            if (miembros.length > 1 && identidadFisicaCompatible(fila) && catalogosCompartibles(fila) && !fila.conflictoBienExistente) return;
            if (!porId.has(id)) porId.set(id, { id, miembros });
        });
        return [...porId.values()];
    }

    function conjuntosFisicosCompatibles() {
        const porId = new Map();
        filas.forEach(fila => {
            if (!conjuntoIdentidadCompatibleActual(fila)) return;
            const claves = [...new Set(fila.filasCompartidasExcel.map(String))].sort();
            const id = claves.join('|');
            const miembros = filas.filter(otra => claves.includes(String(otra.key)) && otra.incluir);
            if (miembros.length > 1) porId.set(id, { id, miembros });
        });
        return [...porId.values()];
    }

    function origenesConjunto(miembros) {
        return miembros.map(fila => `${fila.hojaOrigen}, bloque ${fila.bloqueOrigen || '—'}, fila ${fila.filaOrigen}${fila.incluir ? '' : ' (excluida)'}`).join('; ');
    }
    function estadoGrupo(fila) {
        if (!fila.grupoDetectado) return { nombre: 'Sin grupo', estado: '' };
        if (!fila.idSala) return { nombre: fila.grupoDetectado, estado: 'Pendiente: seleccione sala' };
        const coincidencias = (datos.gruposParaRevision || []).filter(grupo =>
            String(grupo.idSala) === String(fila.idSala)
            && normalizarNombreGrupo(grupo.nombre) === normalizarNombreGrupo(fila.grupoDetectado));
        const aproximadas = (datos.gruposParaRevision || []).filter(grupo =>
            String(grupo.idSala) === String(fila.idSala)
            && aproximarNombreGrupo(grupo.nombre) === aproximarNombreGrupo(fila.grupoDetectado));
        if (coincidencias.length > 1) return { nombre: fila.grupoDetectado, estado: 'Revisar: coincidencias múltiples' };
        if (coincidencias.length === 1) {
            const grupo = coincidencias[0];
            if (!grupo.st_registro || grupo.deleted_at) return { nombre: fila.grupoDetectado, estado: 'No disponible: grupo inactivo o eliminado' };
            return { nombre: fila.grupoDetectado, estado: 'Se reutilizará' };
        }
        if (aproximadas.length) return { nombre: fila.grupoDetectado, estado: 'Coincidencia aproximada; se verificará al importar' };
        return { nombre: fila.grupoDetectado, estado: 'Se creará al importar' };
    }
    const option = (id, text, selected, disabled = false) => `<option value="${escapeHtml(id)}" ${String(id) === String(selected) ? 'selected' : ''} ${disabled ? 'disabled' : ''}>${escapeHtml(text)}</option>`;
    const invalidarDeshacer = () => { ultimaAccionMasiva = null; $('#deshacerMasivo').prop('disabled', true); };
    const selectHtml = (items, idField, nameField, selected, placeholder, includeBlank = true) => {
        let html = includeBlank ? option('', placeholder, selected || '') : '';
        items.forEach(item => { html += option(item[idField], item[nameField], selected); });
        return html;
    };

    function repetidosActuales(incluirExcluidas = false) {
        const counts = new Map();
        filas.filter(f => incluirExcluidas || f.incluir).forEach(f => {
            const cbi = normalizarCbiParaUnicidad(f.valores.cbi);
            if (cbi !== null) counts.set(cbi, (counts.get(cbi) || 0) + 1);
        });
        return counts;
    }

    function repetidosEn(filasAnalizadas) {
        const counts = new Map();
        filasAnalizadas.forEach(fila => {
            const cbi = normalizarCbiParaUnicidad(fila.valores.cbi);
            if (cbi !== null) counts.set(cbi, (counts.get(cbi) || 0) + 1);
        });
        return counts;
    }

    function identidadFisicaCompatible(fila) {
        if (!Array.isArray(fila.filasCompartidasExcel)) return false;
        const miembros = filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir);
        if (miembros.length < 2) return false;
        return conflictosIdentidadActuales(fila).length === 0;
    }

    function valorFisicoNormalizado(campo, valor) {
        const marcador = String(valor || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toUpperCase().trim().replace(/\s+/g, ' ');
        const ausencias = {
            serieMedida: ['', 'S/N', 'S/C', 'N/A', 'NO APLICA', '-'],
            color: ['', 'N/A', 'NO APLICA', '-'],
            otrasEspecificaciones: ['', 'N/A', 'NO APLICA'],
        };
        if ((ausencias[campo] || ['']).includes(marcador)) return null;
        return marcador.replace(/[^A-Z0-9]+/g, ' ').trim().replace(/\s+/g, ' ');
    }

    function codigoPatrimonialNormalizado(valor) {
        const normalizado = String(valor || '').trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toUpperCase().replace(/\s+/g, ' ');
        return ['', 'S/N', 'SIN NUMERO', 'N/A', 'NO APLICA'].includes(normalizado) ? null : normalizado;
    }

    function conflictosIdentidadActuales(fila) {
        if (!Array.isArray(fila.filasCompartidasExcel)) return [];
        const miembros = filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir);
        if (miembros.length < 2) return [];
        const conflictos = [];
        const cbis = new Set(miembros.map(otra => normalizarCbiParaUnicidad(otra.valores.cbi)).filter(Boolean));
        const patrimoniales = new Set(miembros.map(otra => codigoPatrimonialNormalizado(otra.valores.codigoPatrimonial)).filter(Boolean));
        if (cbis.size > 1) conflictos.push('CBI');
        if (patrimoniales.size > 1) conflictos.push('código patrimonial');
        if (cbis.size === 0 && patrimoniales.size === 0) conflictos.push('identificadores');
        for (const campo of ['descripcion', 'serieMedida', 'color']) {
            const valores = new Set(miembros.map(otra => valorFisicoNormalizado(campo, otra.valores[campo])).filter(Boolean));
            if (campo === 'descripcion' && valores.size === 2 && valores.has('GABINETE DE METAL') && valores.has('GABINETE METAL')) continue;
            if (valores.size > 1) conflictos.push(({ descripcion: 'descripción', serieMedida: 'serie/medida', color: 'color', otrasEspecificaciones: 'otras especificaciones' })[campo]);
        }
        return conflictos;
    }

    function opcionesEspecificaciones(miembros) {
        const opciones = new Map();
        miembros.forEach(fila => {
            const valor = String(fila.valores.otrasEspecificaciones || '');
            const normalizado = valorFisicoNormalizado('otrasEspecificaciones', valor);
            if (normalizado) opciones.set(normalizado, valor);
        });
        return [...opciones.values()];
    }

    function diferenciasSecundariasActuales(miembros) {
        const opciones = opcionesEspecificaciones(miembros);
        return opciones.length > 1 ? [{ campo: 'otrasEspecificaciones', etiqueta: 'Otras especificaciones', opciones }] : [];
    }

    function compartirBienValido(fila) {
        if (!identidadFisicaCompatible(fila)) return false;
        const miembros = filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir);
        return operacionesMasivas.valoresCompartiblesActuales(miembros,
            ['idProgramaEstudio', 'idSala', 'idTipo', 'idEstado', 'idMarca', 'idModelo']);
    }

    function conjuntoIdentidadCompatibleActual(fila) {
        return !fila.idBienExistente
            && !fila.conflictoBienExistente
            && Array.isArray(fila.filasCompartidasExcel)
            && fila.filasCompartidasExcel.length > 1
            && identidadFisicaCompatible(fila)
            && catalogosCompartibles(fila);
    }

    function catalogosConflictivos(fila) {
        if (!Array.isArray(fila.filasCompartidasExcel)) return [];
        const miembros = filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir);
        const nombres = { idTipo: 'tipo', idEstado: 'estado', idMarca: 'marca', idModelo: 'modelo' };
        return Object.entries(nombres)
            .filter(([campo]) => new Set(miembros.map(otra => String(otra[campo] || '')).filter(Boolean)).size > 1)
            .map(([, nombre]) => nombre);
    }

    function catalogosCompartibles(fila) {
        return catalogosConflictivos(fila).length === 0;
    }

    function valorCompartido(fila, campo) {
        if (fila[campo]) return fila[campo];
        if (!conjuntoIdentidadCompatibleActual(fila)) return '';
        const valores = [...new Set(filas
            .filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir)
            .map(otra => String(otra[campo] || '')).filter(Boolean))];
        return valores.length === 1 ? valores[0] : '';
    }

    function resumenBienCompartido(fila) {
        if (!Array.isArray(fila.filasCompartidasExcel) || fila.filasCompartidasExcel.length < 2) return '';

        const miembros = filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key));
        const grupos = [...new Set(miembros.filter(otra => otra.incluir).map(otra => String(otra.grupoDetectado || 'Sin grupo').trim()))];
        const origenes = miembros.map(otra => `${otra.hojaOrigen} fila ${otra.filaOrigen}${otra.incluir ? '' : ' (excluida)'}`).join(', ');
        const principal = String(fila.filasCompartidasExcel[0]) === String(fila.key);
        const posicion = principal ? 'Fila principal' : 'Asociación adicional';
        const salas = [...new Set(miembros.filter(otra => otra.incluir).map(otra => String(otra.idSala || '')).filter(Boolean))];
        if (salas.length > 1) {
            return `Advertencia de ubicación (${posicion}): las filas ${origenes} asignan salas distintas. Elija la misma sala en todas antes de importar.`;
        }
        if (diferenciasSecundariasActuales(miembros).length) {
            return `${posicion}: identidad confirmada; seleccione en Resolver repetidos qué otras especificaciones conservar antes de importar un bien.`;
        }
        if (compartirBienValido(fila)) {
            return `${posicion}: ${miembros.length} filas se consolidarán en un bien. Grupos: ${grupos.join(', ')}. Origen: ${origenes}.`;
        }
        return `Posible bien compartido (${posicion}); revise identificadores y características en ${origenes}. Grupos: ${grupos.join(', ')}.`;
    }

    function erroresFila(fila, duplicados = repetidosActuales()) {
        const errores = [];
        if (!fila.incluir) return errores;
        if (fila.conflictoBienExistente) errores.push('Conflicto: CBI y código patrimonial apuntan a bienes distintos; requiere revisión.');
        if (fila.idBienExistente) errores.push(`Ya registrado (Bien ID ${fila.idBienExistente}); no se importará ni modificará.`);
        const miembrosIncluidos = Array.isArray(fila.filasCompartidasExcel)
            ? filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir).length : 0;
        if (conjuntoIdentidadCompatibleActual(fila)) {
            const salasDestino = new Set(filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir)
                .map(otra => String(otra.idSala || '')).filter(Boolean));
            if (salasDestino.size > 1) errores.push('Ubicación discrepante: seleccione la misma sala para todas las filas de este bien.');
        }
        const conflictosIdentidad = conflictosIdentidadActuales(fila);
        const conflictoIdentidadActual = miembrosIncluidos > 1 && conflictosIdentidad.length > 0;
        const conflictosCatalogo = catalogosConflictivos(fila);
        if (conflictoIdentidadActual) errores.push(`Diferencias en ${conflictosIdentidad.join(', ')} entre apariciones; corrija las filas o excluya las que no correspondan.`);
        if (conflictosCatalogo.length) errores.push(`Asignaciones distintas de ${conflictosCatalogo.join(', ')} entre las apariciones; revíselas antes de consolidar.`);
        if (fila.esRotuloGrupo || fila.esRotuloMaquina) errores.push('El rótulo de grupo no es un bien individual.');
        const idPrograma = valorCompartido(fila, 'idProgramaEstudio');
        const idSala = valorCompartido(fila, 'idSala');
        if (!idPrograma || !nombrePrograma(idPrograma)) errores.push('Falta un programa autorizado.');
        if (!idSala || !salasPrograma(idPrograma).some(s => String(s.idSala) === String(idSala))) errores.push('La sala no pertenece al programa elegido.');
        if (!valorCompartido(fila, 'idTipo')) errores.push('Falta asignar tipo.');
        if (!valorCompartido(fila, 'idEstado')) errores.push('Falta asignar estado institucional al código del Excel.');
        if (!String(fila.valores.descripcion || '').trim()) errores.push('Falta descripción.');
        if (String(fila.valores.descripcion || '').length > 150) errores.push('Descripción supera 150 caracteres.');
        if (String(fila.valores.serieMedida || '').length > 100) errores.push('Serie/medida supera 100 caracteres.');
        if (String(fila.valores.color || '').length > 60) errores.push('Color supera 60 caracteres.');
        if (String(fila.valores.otrasEspecificaciones || '').length > 250) errores.push('Especificaciones superan 250 caracteres.');
        const marcaOrigen = String(fila.original.marcaOriginal || '').trim();
        const modeloOrigen = String(fila.original.modeloOriginal || '').trim();
        if (marcaOrigen && !valorCompartido(fila, 'idMarca')) errores.push('La marca del Excel necesita una relación revisada.');
        if (modeloOrigen && !valorCompartido(fila, 'idModelo')) errores.push('El modelo del Excel necesita una relación revisada.');
        const idMarca = valorCompartido(fila, 'idMarca');
        const idModelo = valorCompartido(fila, 'idModelo');
        if (idMarca && !(datos.marcas || []).some(m => String(m.idMarca) === String(idMarca))) errores.push('La marca elegida no está disponible.');
        if (idModelo && !(datos.modelos || []).some(m => String(m.idModelo) === String(idModelo) && String(m.idMarca) === String(idMarca))) errores.push('El modelo no pertenece a la marca elegida.');
        if (fila.idGrupo && !gruposSala(fila.idSala).some(g => String(g.idGrupo) === String(fila.idGrupo))) errores.push('El grupo no pertenece a la sala elegida.');
        if (fila.grupoDetectado && /^(No disponible|Revisar):/.test(estadoGrupo(fila).estado)) errores.push('El grupo detectado tiene una coincidencia inactiva o ambigua en la sala y requiere revisión.');
        const cbi = normalizarCbiParaUnicidad(fila.valores.cbi);
        const cbiOriginal = normalizarCbiParaUnicidad(fila.original.cbi);
        const eraCbiOriginal = cbi !== null && cbi === cbiOriginal;
        // posibleDuplicadoCbi también puede señalar una coincidencia en la base.
        // Las repeticiones del archivo se validan por el conteo actual; las de
        // base se presentan mediante idBienExistente, sin confundir ambos casos.
        const consolidable = compartirBienValido(fila);
        if (!fila.idBienExistente && !fila.conflictoBienExistente && !conflictoIdentidadActual && !conflictosCatalogo.length && cbi !== null
            && operacionesMasivas.requiereRevisionPorDuplicado(duplicados.get(cbi) || 0, consolidable)) {
            errores.push('CBI repetido dentro del Excel: revise la identidad o excluya la fila.');
        }
        return errores;
    }

    function observacionesFila(fila) {
        const avisos = [...(fila.avisosFormato || [])];
        if (!String(fila.original.estadoExcel || '').trim()) avisos.push('El estado original está vacío.');
        if (String(fila.original.estadoExcel || '').trim() && !/^\d+$/.test(String(fila.original.estadoExcel).trim())) avisos.push('Código de estado no numérico; requiere revisión.');
        return avisos;
    }

    function estadoFila(fila, duplicados) {
        if (!fila.incluir) return { clave: 'excluded', texto: 'Excluida', errores: [], avisos: [] };
        const errores = erroresFila(fila, duplicados);
        const avisos = observacionesFila(fila);
        const conjunto = conjuntoResolucion(fila);
        if (conjunto && !resoluciones.has(conjunto.id) && errores.length === 0) {
            return { clave: 'resolution-review', texto: 'Resolución agrupada pendiente', errores, avisos: [...avisos, 'Seleccione la sala y los grupos que conservará este bien.'] };
        }
        if (fila.idBienExistente && !fila.conflictoBienExistente) return { clave: 'registered', texto: 'Ya registrado', errores, avisos };
        if (errores.length && errores.every(error => error.startsWith('Ubicación discrepante:'))) {
            return { clave: 'location-review', texto: 'Ubicación por resolver', errores, avisos };
        }
        if (errores.length) return { clave: 'error', texto: 'Error', errores, avisos };
        if (avisos.length && !fila.confirmarObservaciones) return { clave: 'observation', texto: 'Con observaciones', errores, avisos };
        const miembrosIncluidos = Array.isArray(fila.filasCompartidasExcel)
            ? filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir) : [];
        const salas = new Set(miembrosIncluidos.map(otra => String(otra.idSala || '')).filter(Boolean));
        if (miembrosIncluidos.length > 1 && salas.size === 1 && compartirBienValido(fila)) {
            return { clave: 'ready', texto: conjunto && resoluciones.has(conjunto.id) ? 'Resuelto · un bien' : 'Se consolidará en un bien', errores, avisos };
        }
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
            const bloques = resumen.bloques || [];
            const bloqueConProblemas = bloques.some(bloque => bloque.motivoNoReconocimiento);
            const reconocida = Boolean(importable && resumen.encabezadoDetectado && rows.length && !bloqueConProblemas && !(resumen.filasNoReconocidas || 0));
            const tr = $('<tr></tr>');
            tr.append($('<td></td>').text(nombre));
            tr.append($('<td></td>').text(`${resumen.filasNumeradas || 0} numeradas · ${resumen.filasReconocidas ?? rows.length} reconocidas · ${resumen.filasNoReconocidas ?? resumen.filasSinEncabezado ?? 0} no reconocidas`));
            const detalleBloques = bloques.map(b => 'Bloque ' + b.numero + ' (fila ' + b.filaEncabezado + '): ' + b.filasReconocidas + ' reconocidas, ' + b.filasNoReconocidas + ' no reconocidas' + (b.motivoNoReconocimiento ? '. ' + b.motivoNoReconocimiento : '')).join(' · ');
            const detalle = [resumen.motivoNoReconocimiento, detalleBloques || (!resumen.encabezadoDetectado ? 'No se detectó un encabezado compatible.' : 'Encabezado detectado.')].filter(Boolean).join(' ');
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

    function valorFiltro(fila, filtro, duplicados, estadoCalculado = null) {
        const estado = estadoCalculado || estadoFila(fila, duplicados);
        if (filtro === 'typePending') return fila.incluir && !fila.idTipo;
        if (filtro === 'statePending') return fila.incluir && !fila.idEstado;
        if (filtro === 'catalogPending') return fila.incluir && ((fila.original.marcaOriginal && !fila.idMarca) || (fila.original.modeloOriginal && !fila.idModelo));
        if (filtro === 'duplicate') return fila.incluir && erroresFila(fila, duplicados).some(error => error.startsWith('CBI repetido'));
        if (filtro === 'observation') return fila.incluir && ['observation', 'location-review', 'resolution-review'].includes(estado.clave);
        return !filtro || estado.clave === filtro;
    }

    function filasFiltradas(duplicadosCalculados = null, estadosCalculados = null) {
        const texto = String($('#buscarFilaImportacion').val() || '').trim().toLocaleLowerCase();
        const hoja = String($('#filtroHoja').val() || '');
        const programa = String($('#filtroPrograma').val() || '');
        const sala = String($('#filtroSala').val() || '');
        const marca = String($('#filtroMarca').val() || '');
        const modelo = String($('#filtroModelo').val() || '');
        const estadoExcel = String($('#filtroEstadoExcel').val() || '');
        const filtro = String($('#filtroRevision').val() || '');
        const duplicados = duplicadosCalculados || repetidosActuales();
        return filas.filter(fila => {
            if (hoja && fila.hojaOrigen !== hoja) return false;
            if (programa && String(fila.idProgramaEstudio) !== programa) return false;
            if (sala && String(fila.idSala) !== sala) return false;
            if (marca && String(fila.idMarca) !== marca) return false;
            if (modelo && String(fila.idModelo) !== modelo) return false;
            if (estadoExcel && String(fila.original.estadoExcel || '') !== estadoExcel) return false;
            if (!valorFiltro(fila, filtro, duplicados, estadosCalculados?.get(fila.key))) return false;
            const cadena = [fila.hojaOrigen, fila.numeroExcel, fila.valores.descripcion, fila.valores.cbi, fila.valores.codigoPatrimonial, fila.valores.marcaOriginal, fila.valores.modeloOriginal, fila.original.estadoExcel].join(' ').toLocaleLowerCase();
            return !texto || cadena.includes(texto);
        });
    }

    function render() {
        const duplicados = repetidosActuales();
        const estados = new Map(filas.map(fila => [fila.key, estadoFila(fila, duplicados)]));
        const filtered = filasFiltradas(duplicados, estados);
        const paginas = Math.max(1, Math.ceil(filtered.length / paginaTamano));
        pagina = Math.min(pagina, paginas);
        const inicio = (pagina - 1) * paginaTamano;
        const paginaFilas = filtered.slice(inicio, inicio + paginaTamano);
        const tbody = $('#filasVistaPreviaImportacion').empty();
        paginaFilas.forEach(fila => {
            const estado = estados.get(fila.key);
            const seleccionada = seleccionadas.has(fila.key);
            const descripcion = String(fila.valores.descripcion || '');
        const errores = estado.errores.join(' ');
            const avisos = estado.avisos.join(' ');
        const tr = $('<tr></tr>').toggleClass('table-danger', estado.clave === 'error').toggleClass('table-warning', ['observation', 'location-review', 'resolution-review'].includes(estado.clave));
            tr.append(`<td><input class="form-check-input elegir-fila" type="checkbox" aria-label="Seleccionar ${escapeHtml(fila.hojaOrigen)} fila ${escapeHtml(fila.filaOrigen)}" ${seleccionada ? 'checked' : ''}></td>`);
            tr.append(`<td><input class="form-check-input incluir-fila" type="checkbox" aria-label="Incluir ${escapeHtml(fila.hojaOrigen)} fila ${escapeHtml(fila.filaOrigen)}" ${fila.incluir ? 'checked' : ''}></td>`);
            tr.append($('<td></td>').text(`${fila.hojaOrigen} · bloque ${fila.bloqueOrigen || '—'} · fila ${fila.filaOrigen}`));
            tr.append($('<td></td>').text(nombrePrograma(fila.idProgramaEstudio) || 'Sin programa'));
            tr.append($('<td></td>').text((salasPrograma(fila.idProgramaEstudio).find(s => String(s.idSala) === String(fila.idSala)) || {}).nombre || 'Sin sala'));
            const grupo = estadoGrupo(fila);
            const grupoCelda = $('<td></td>').text(grupo.estado ? `${grupo.nombre} · ${grupo.estado}` : grupo.nombre);
            const resumenCompartido = resumenBienCompartido(fila);
            if (resumenCompartido) $('<div class="small text-primary mt-1"></div>').text(resumenCompartido).appendTo(grupoCelda);
            tr.append(grupoCelda);
            tr.append($('<td class="text-nowrap"></td>').text(fila.valores.cbi || 'S/N'));
            tr.append($('<td class="text-nowrap"></td>').text(fila.valores.codigoPatrimonial || 'S/N'));
            tr.append($('<td></td>').text(descripcion.length > 70 ? `${descripcion.slice(0, 67)}…` : descripcion || 'Sin descripción'));
            tr.append($('<td></td>').text((datos.tipos || []).find(x => String(x.idTipo) === String(fila.idTipo))?.nombre || 'Pendiente'));
            tr.append($('<td></td>').text(`${fila.original.estadoExcel || '—'} / ${(datos.estados || []).find(x => String(x.idEstado) === String(fila.idEstado))?.nombre || 'Pendiente'}`));
            const marca = (datos.marcas || []).find(x => String(x.idMarca) === String(fila.idMarca))?.nombre || fila.original.marcaOriginal || 'S/M';
            const modelo = (datos.modelos || []).find(x => String(x.idModelo) === String(fila.idModelo))?.nombre || fila.original.modeloOriginal || 'S/M';
            tr.append($('<td></td>').text(`${marca} / ${modelo}`));
            const estadoCelda = $('<td class="small"></td>');
            $('<span class="badge"></span>').addClass(estado.clave === 'ready' ? 'text-bg-success' : estado.clave === 'error' ? 'text-bg-danger' : ['observation', 'location-review', 'resolution-review'].includes(estado.clave) ? 'text-bg-warning' : 'text-bg-secondary').text(estado.texto).appendTo(estadoCelda);
            $('<div class="mt-1"></div>').text(errores || avisos || 'Requiere revisión antes de importar.').appendTo(estadoCelda);
            if (estado.clave === 'observation') {
                const confirmar = $('<label class="form-check mt-2 mb-0"></label>');
                $('<input class="form-check-input confirmar-observaciones" type="checkbox">').prop('checked', Boolean(fila.confirmarObservaciones)).appendTo(confirmar);
                $('<span class="form-check-label">Confirmo que revisé esta observación</span>').appendTo(confirmar);
                estadoCelda.append(confirmar);
            } else if (estado.clave === 'ready' && fila.confirmarObservaciones) {
                $('<div class="mt-1 text-success">Observación confirmada.</div>').appendTo(estadoCelda);
            }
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
        actualizarResumen(duplicados, estados);
        actualizarBarraMasiva();
        actualizarAccesoResoluciones();
    }

    function actualizarResumen(duplicados, estados) {
        let listas = 0, observaciones = 0, errores = 0, excluidas = 0, revisadas = 0;
        filas.forEach(fila => {
            const estado = estados.get(fila.key);
            if (estado.clave === 'ready') listas++;
            else if (['observation', 'location-review', 'resolution-review'].includes(estado.clave)) observaciones++;
            else if (estado.clave === 'error') errores++;
            else excluidas++;
            if (fila.revisada) revisadas++;
        });
        const totalNumeradas = Number(datos.totalNumeradas || filas.length);
        const noLeidas = Math.max(0, totalNumeradas - filas.length);
        const erroresTotales = errores + noLeidas;
        const progreso = totalNumeradas ? Math.round(revisadas * 100 / totalNumeradas) : 0;
        let bienesUnicosListos = 0;
        let aparicionesListasConsolidadas = 0;
        const conjuntosContados = new Set();
        filas.filter(fila => estados.get(fila.key)?.clave === 'ready').forEach(fila => {
            const miembrosIncluidos = Array.isArray(fila.filasCompartidasExcel)
                ? filas.filter(otra => fila.filasCompartidasExcel.includes(otra.key) && otra.incluir) : [];
            const miembrosListos = miembrosIncluidos.filter(otra => estados.get(otra.key)?.clave === 'ready');
            const mismoDestino = new Set(miembrosListos.map(otra => String(otra.idSala || '')).filter(Boolean)).size === 1;
            const puedeConsolidar = miembrosListos.length > 1 && miembrosListos.length === miembrosIncluidos.length
                && mismoDestino && compartirBienValido(fila);
            if (puedeConsolidar) {
                const conjunto = [...new Set(fila.filasCompartidasExcel.map(String))].sort().join('|');
                if (conjuntosContados.has(conjunto)) return;
                conjuntosContados.add(conjunto);
                bienesUnicosListos++;
                aparicionesListasConsolidadas += miembrosListos.length - 1;
                return;
            }
            bienesUnicosListos++;
        });
        $('#resumenTotal').text(totalNumeradas);
        $('#resumenListas').text(listas);
        $('#resumenBienesUnicos').text(bienesUnicosListos);
        $('#resumenAparicionesConsolidadas').text(aparicionesListasConsolidadas);
        $('#resumenObservaciones').text(observaciones);
        $('#resumenErrores').text(erroresTotales);
        $('#resumenExcluidas').text(excluidas);
        $('#resumenProgreso').text(`${progreso}% (${revisadas}/${totalNumeradas})`);
        $('#barraProgreso').css('width', `${progreso}%`).attr('aria-valuenow', progreso);
        $('#alertaFilasNoLeidas').toggleClass('d-none', noLeidas === 0)
            .text(noLeidas ? `${noLeidas} filas numeradas no se pudieron leer por encabezados no reconocidos. Revise el resumen por hoja; no se importarán automáticamente.` : '');
        $('#confirmarImportacion .texto-boton').text(`Importar filas listas (${listas})`);
        $('#confirmarImportacion').prop('disabled', listas === 0);
    }

    function actualizarAccesoResoluciones() {
        const conjuntos = conjuntosResolucion();
        const conflictos = conjuntosConflictoIdentidad();
        const pendientes = conjuntos.filter(conjunto => !resoluciones.has(conjunto.id)).length + conflictos.length;
        $('#abrirResolucionConjuntos').toggleClass('d-none', conjuntos.length === 0 && conflictos.length === 0);
        $('#cantidadResoluciones').text(pendientes);
        $('#abrirResolucionConjuntos').toggleClass('btn-outline-primary', pendientes > 0).toggleClass('btn-outline-success', pendientes === 0);
    }

    function renderListaGruposResolucion(contenedor, opciones, seleccionados = []) {
        contenedor.empty();
        if (!opciones.length) {
            contenedor.append($('<div class="small text-muted"></div>').text('No hay grupos de origen asignados a esta sala. El bien puede quedar sin grupo.'));
            return;
        }
        opciones.forEach((opcion, indice) => {
            const id = `grupoResolucion_${indice}_${Math.random().toString(36).slice(2, 7)}`;
            const valor = JSON.stringify({ tipo: opcion.tipo, valor: opcion.valor });
            const input = $('<input class="form-check-input grupo-resolucion-opcion" type="checkbox">')
                .attr('id', id).attr('data-valor', valor)
                .prop('checked', seleccionados.some(item => item.tipo === opcion.tipo && String(item.valor) === String(opcion.valor)));
            const label = $('<label class="form-check-label"></label>').attr('for', id).text(opcion.nombre);
            contenedor.append($('<div class="form-check"></div>').append(input, label));
        });
    }

    function abrirModalResoluciones() {
        const conjuntos = conjuntosResolucion();
        const conflictosIdentidad = conjuntosConflictoIdentidad();
        const body = $('#listaConjuntosResolucion').empty();
        const gruposTotales = conjuntos.filter(conjunto => Object.values(conjunto.gruposPorSala).some(opciones => opciones.length > 1)).length;
        const ubicacionesTotales = conjuntos.filter(conjunto => conjunto.salasDetectadas.length > 1).length;
        const bienesConsolidados = conjuntosFisicosCompatibles().length;
        $('#resumenConjuntosResolucion').empty()
            .append($('<div class="col"></div>').text(`Bienes a consolidar: ${bienesConsolidados}`))
            .append($('<div class="col"></div>').text(`Grupos por decidir: ${gruposTotales}`))
            .append($('<div class="col"></div>').text(`Ubicaciones por decidir: ${ubicacionesTotales}`))
            .append($('<div class="col"></div>').text(`Conflictos de identidad: ${conflictosIdentidad.length}`));

        conjuntos.forEach((conjunto, indice) => {
            const anterior = resoluciones.get(conjunto.id);
            const salas = anterior?.salasDetectadas || conjunto.salasDetectadas;
            const opcionesPorSala = anterior?.gruposPorSala || conjunto.gruposPorSala;
            const card = $('<article class="border rounded p-3"></article>').attr('data-resolucion-id', conjunto.id);
            const primera = conjunto.miembros[0];
            const encabezado = $('<div class="d-flex justify-content-between align-items-start gap-2"></div>')
                .append($('<div></div>').append(
                    $('<h3 class="h6 mb-1"></h3>').text(`${primera.valores.cbi || 'S/N'} · ${primera.valores.codigoPatrimonial || 'S/N'} · ${primera.valores.descripcion || 'Sin descripción'}`),
                    $('<div class="small text-muted"></div>').text(`${conjunto.miembros.length} apariciones: ${origenesConjunto(conjunto.miembros)}`)
                ));
            const estado = resoluciones.has(conjunto.id) ? 'Resuelto' : 'Pendiente';
            encabezado.append($('<span class="badge"></span>').addClass(estado === 'Resuelto' ? 'text-bg-success' : 'text-bg-warning').text(estado));
            card.append(encabezado);

            const roomLabel = $('<label class="form-label small mt-3">Sala definitiva</label>');
            const roomSelect = $('<select class="form-select form-select-sm sala-resolucion"><option value="">Seleccione sala</option></select>');
            salas.forEach(idSala => {
                const sala = (datos.salas || []).find(item => String(item.idSala) === String(idSala));
                if (sala) roomSelect.append($('<option></option>').val(idSala).text(sala.nombre));
            });
            const salaSeleccionada = anterior?.idSala || (salas.length === 1 ? salas[0] : '');
            roomSelect.val(String(salaSeleccionada || ''));
            roomLabel.append(roomSelect);
            card.append(roomLabel);

            const groupLabel = $('<div class="form-label small mt-2 mb-1">Grupos que se asociarán (puede elegir varios o ninguno)</div>');
            const groupChoices = $('<div class="grupos-resolucion"></div>');
            const renderGroups = idSala => {
                const opciones = opcionesPorSala[String(idSala)] || [];
                const guardadas = conjunto.miembros[0]?.gruposResolucionActual || [];
                const preseleccion = anterior?.idSala && String(anterior.idSala) === String(idSala)
                    ? (anterior.grupos || [])
                    : (guardadas.length ? guardadas : (opciones.length === 1 ? [{ tipo: opciones[0].tipo, valor: opciones[0].valor }] : []));
                renderListaGruposResolucion(groupChoices, opciones, preseleccion);
            };
            if (roomSelect.val()) renderGroups(roomSelect.val());
            else groupChoices.append($('<div class="small text-muted"></div>').text('Seleccione primero la sala para ver sus grupos.'));
            roomSelect.on('change', function () { renderGroups(this.value); });
            card.append(groupLabel, groupChoices);

            conjunto.diferenciasSecundarias.forEach(diferencia => {
                const wrap = $('<div class="mt-3"></div>');
                wrap.append($('<div class="form-label small mb-1"></div>').text(`${diferencia.etiqueta}: seleccione el valor que conservará el bien.`));
                conjunto.miembros.forEach(miembro => {
                    const valor = String(miembro.valores[diferencia.campo] || '').trim() || 'Sin dato';
                    wrap.append($('<div class="small text-muted"></div>').text(`${miembro.hojaOrigen} · bloque ${miembro.bloqueOrigen || '—'} · fila ${miembro.filaOrigen}: ${valor}`));
                });
                const selector = $('<select class="form-select form-select-sm atributo-resolucion mt-2"></select>')
                    .attr('data-campo', diferencia.campo)
                    .append($('<option value="-1"></option>').text('Seleccione una opción'));
                const opciones = [...diferencia.opciones, ''];
                opciones.forEach((valor, indice) => selector.append($('<option></option>').val(indice).text(valor || 'No conservar; dejar vacío')));
                selector.data('opciones', opciones);
                const valorAnterior = anterior?.atributos?.[diferencia.campo];
                const indiceAnterior = valorAnterior === undefined ? -1 : opciones.findIndex(valor => valor === valorAnterior);
                selector.val(String(indiceAnterior));
                wrap.append(selector);
                card.append(wrap);
            });
            body.append(card);
        });
        conflictosIdentidad.forEach(conflicto => {
            const primera = conflicto.miembros[0];
            const salas = [...new Set(conflicto.miembros.map(fila =>
                (datos.salas || []).find(sala => String(sala.idSala) === String(fila.idSala))?.nombre || 'Sala por asignar'
            ))];
            const grupos = [...new Set(conflicto.miembros.map(fila => String(fila.grupoDetectado || '').trim() || 'Sin grupo'))];
            const card = $('<article class="border border-danger rounded p-3 bg-light"></article>');
            card.append($('<div class="d-flex justify-content-between align-items-start gap-2"></div>').append(
                $('<div></div>').append(
                    $('<h3 class="h6 mb-1"></h3>').text(`${primera.valores.cbi || 'S/N'} · ${primera.valores.codigoPatrimonial || 'S/N'} · ${primera.valores.descripcion || 'Sin descripción'}`),
                    $('<div class="small text-muted"></div>').text(`${conflicto.miembros.length} apariciones: ${origenesConjunto(conflicto.miembros)}`),
                    $('<div class="small"></div>').text(`Salas: ${salas.join(', ')} · Grupos: ${grupos.join(', ')}`)
                ),
                $('<span class="badge text-bg-danger"></span>').text('Requiere revisión de filas')
            ));
            card.append($('<p class="small text-danger mb-0 mt-2"></p>').text(
                primera.conflictoBienExistente
                    ? 'Los identificadores originales apuntan a bienes existentes distintos. Revise o excluya este conjunto; no se fusionará automáticamente.'
                    : catalogosConflictivos(primera).length
                        ? `Las apariciones tienen asignaciones distintas de ${catalogosConflictivos(primera).join(', ')}. Revise ese dato en las filas antes de consolidar.`
                        : `Hay diferencias en ${conflictosIdentidadActuales(primera).join(', ') || 'los identificadores o atributos'}. Corrija las filas o excluya las que no correspondan.`
            ));
            body.append(card);
        });
        $('#guardarResolucionesConjuntos').toggleClass('d-none', conjuntos.length === 0);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('resolucionConjuntosImportacion')).show();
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
        operacionesMasivas.limpiarSeleccionDeFilas(seleccionadas, objetivo);
        resoluciones.clear();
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
        $('#editarFilaTitulo').text(`${fila.hojaOrigen} · bloque ${fila.bloqueOrigen || '—'} · fila ${fila.filaOrigen}`);
        const cont = $('#camposEdicionFila').empty();
        const alertas = [];
        const sugerencias = fila.sugerenciasCatalogo || {};
        if (!tipoManualEnEdicion && sugerencias.tipo === 'ninguna') alertas.push('La descripción no coincide con un tipo activo. Puede asignarlo manualmente o agregarlo al catálogo si tiene permiso.');
        if (!tipoManualEnEdicion && sugerencias.tipo === 'ambigua') alertas.push('La descripción coincide con varios tipos normalizados; no se asignó ninguno automáticamente.');
        if (!tipoManualEnEdicion && sugerencias.tipo === 'aproximada') alertas.push('Hay un tipo parecido; selecciónelo manualmente si corresponde.');
        if (!tipoManualEnEdicion && sugerencias.tipo === 'vacio') alertas.push('La descripción está vacía; el tipo queda pendiente.');
        if (sugerencias.marca === 'ninguna') alertas.push('La marca original no coincide con el catálogo activo.');
        if (sugerencias.marca === 'ambigua') alertas.push('La marca coincide con varias opciones; no se asignó automáticamente.');
        if (sugerencias.marca === 'aproximada') alertas.push('Hay una marca parecida; selecciónela manualmente si corresponde.');
        if (sugerencias.modelo === 'ninguna') alertas.push('El modelo original no coincide con el catálogo activo de la marca seleccionada.');
        if (sugerencias.modelo === 'ambigua') alertas.push('El modelo coincide con varias opciones para la marca elegida; no se asignó automáticamente.');
        if (sugerencias.modelo === 'aproximada') alertas.push('Hay un modelo parecido; selecciónelo manualmente si corresponde.');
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
        addSelect(`Marca · origen: ${fila.original.marcaOriginalFuente || fila.original.marcaOriginal || 'S/M'}`, 'idMarca', datos.marcas || [], 'idMarca', fila.idMarca, 'Sin marca', 'marca', fila.original.marcaOriginal);
        addSelect(`Modelo · origen: ${fila.original.modeloOriginalFuente || fila.original.modeloOriginal || 'S/M'}`, 'idModelo', (datos.modelos || []).filter(m => String(m.idMarca) === String(fila.idMarca)), 'idModelo', fila.idModelo, 'Sin modelo', 'modelo', fila.original.modeloOriginal);
        if (!fila.grupoDetectado) {
            addSelect('Grupo existente', 'idGrupo', gruposSala(fila.idSala), 'idGrupo', fila.idGrupo, 'Sin grupo');
        } else {
            const grupo = estadoGrupo(fila);
            $('<div class="col-12"><div class="alert alert-info mb-0 grupo-detectado" role="status"></div></div>')
                .find('.grupo-detectado').text(`Grupo de origen: ${grupo.nombre}. ${grupo.estado}. Se resolverá en la sala seleccionada y se guardará solo si se importa al menos un bien.`)
                .end().appendTo(cont);
        }
        addInput('CBI original', 'cbi', fila.valores.cbi, 20);
        addInput('Código patrimonial', 'codigoPatrimonial', fila.valores.codigoPatrimonial, 30);
        addInput('Descripción', 'descripcion', fila.valores.descripcion, 150);
        addInput('Serie o medida', 'serieMedida', fila.valores.serieMedida, 100);
        addInput('Color', 'color', fila.valores.color, 60);
        addInput('Otras especificaciones', 'otrasEspecificaciones', fila.valores.otrasEspecificaciones, 250);
        [2025, 2024, 2023].forEach(anio => addInput(`Referencia INV ${anio}`, `ref_${anio}`, fila.valores.referencias?.[anio], 255));
        $('#editar_idTipo').on('change', function () { tipoManualEnEdicion = true; });
        $('#editar_descripcion').on('input', function () {
            sugerenciaTipoEnEdicion = 'pendiente';
            const nombre = String(this.value || '').trim();
            $('#camposEdicionFila .crear-catalogo-importacion[data-catalogo="tipo"]')
                .attr('data-nombre', nombre).prop('hidden', !nombre);
            if (!tipoManualEnEdicion) {
                $('#editar_idTipo').val('');
            }
        });
        $('#editar_idProgramaEstudio').on('change', function () {
            $('#editar_idSala').html(selectHtml(salasPrograma(this.value), 'idSala', 'nombre', '', 'Seleccione sala'));
            $('#editar_idGrupo').html(selectHtml([], 'idGrupo', 'nombre', '', 'Sin grupo'));
        });
        $('#editar_idSala').on('change', function () {
            $('#editar_idGrupo').html(selectHtml(gruposSala(this.value), 'idGrupo', 'nombre', '', 'Sin grupo'));
            if (fila.grupoDetectado) {
                const grupo = estadoGrupo({ ...fila, idSala: this.value });
                $('#camposEdicionFila .grupo-detectado').text(`Grupo de origen: ${grupo.nombre}. ${grupo.estado}. Se resolverá en la sala seleccionada y se guardará solo si se importa al menos un bien.`);
            }
        });
        $('#editar_idMarca').on('change', function () {
            $('#editar_idModelo').html(selectHtml((datos.modelos || []).filter(m => String(m.idMarca) === String(this.value)), 'idModelo', 'nombre', '', 'Sin modelo'));
            $('#camposEdicionFila .crear-catalogo-importacion[data-catalogo="modelo"]').prop('hidden', !this.value || operacionesMasivas.esModeloAusente(fila.original.modeloOriginalFuente ?? fila.original.modeloOriginal));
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
        filas.forEach(f => result[f.key] = operacionesMasivas.serializarFila(f, seleccionadas.has(f.key)));
        return JSON.stringify(result);
    }

    function serializarResoluciones() {
        return JSON.stringify(Object.fromEntries(resoluciones));
    }

    function exportar(tipo) {
        if (tipo === 'seleccionadas' && seleccionadas.size === 0) { window.alert('Seleccione al menos una fila.'); return; }
        $('#filasExportacionJson').val(serializar());
        $('#resolucionesExportacionJson').val(serializarResoluciones());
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
        resoluciones.clear();
        invalidarDeshacer();
        const sheet = this.dataset.sheet;
        const salaSelect = $(`.sala-hoja[data-sheet="${CSS.escape(sheet)}"]`);
        salaSelect.html(opcionesSalas(this.value, ''));
        filas.filter(f => f.hojaOrigen === sheet).forEach(f => { f.idProgramaEstudio = String(this.value); f.idSala = ''; f.idGrupo = ''; });
        render();
    }).on('change', '.sala-hoja', function () {
        resoluciones.clear();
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
        resoluciones.clear();
        filas.filter(f => f.hojaOrigen === sheet).forEach(f => { f.incluir = true; f.revisada = true; f.idProgramaEstudio = program; f.idSala = room; });
        $('#mensajeMasivo').text(`Se incluyeron ${filas.filter(f => f.hojaOrigen === sheet).length} filas de ${sheet}. Revise sus relaciones.`);
        render();
    });

    const filtrosImportacion = $('#filtroHoja, #filtroPrograma, #filtroSala, #filtroMarca, #filtroModelo, #filtroEstadoExcel, #filtroRevision');
    function actualizarVisibilidadLimpiarImportacion() {
        $('#limpiarFiltros').prop('hidden', !filtrosImportacion.toArray().some(filtro => Boolean(filtro.value)));
    }
    $('#buscarFilaImportacion').on('input', function () { pagina = 1; render(); });
    filtrosImportacion.on('change input', function () { pagina = 1; actualizarVisibilidadLimpiarImportacion(); render(); });
    $('#limpiarFiltros').on('click', function () {
        filtrosImportacion.val('');
        actualizarVisibilidadLimpiarImportacion();
        pagina = 1;
        render();
    });
    $('#seleccionarPagina').on('change', function () {
        const filtered = filasFiltradas().slice((pagina - 1) * paginaTamano, pagina * paginaTamano);
        filtered.forEach(f => this.checked ? seleccionadas.add(f.key) : seleccionadas.delete(f.key));
        render();
    });
    $('#filasVistaPreviaImportacion').on('change', '.confirmar-observaciones', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) { fila.confirmarObservaciones = this.checked; fila.revisada = true; render(); }
    }).on('change', '.elegir-fila', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) this.checked ? seleccionadas.add(fila.key) : seleccionadas.delete(fila.key);
        actualizarBarraMasiva();
    }).on('change', '.incluir-fila', function () {
        resoluciones.clear();
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) { invalidarDeshacer(); fila.incluir = this.checked; fila.revisada = true; render(); }
    }).on('click', '.editar-fila', function () {
        const fila = filas.find(f => f.key === $(this).closest('tr').data('key'));
        if (fila) abrirEdicion(fila);
    });

    $('#guardarEdicionFila').on('click', function () {
        if (!filaEditada) return;
        invalidarDeshacer();
        resoluciones.clear();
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
    $('#abrirResolucionConjuntos').on('click', abrirModalResoluciones);
    $('#guardarResolucionesConjuntos').on('click', function () {
        const decisiones = [];
        let invalida = false;
        $('#listaConjuntosResolucion [data-resolucion-id]').each(function () {
            const card = $(this);
            const id = String(card.attr('data-resolucion-id'));
            const conjunto = conjuntosResolucion().find(item => item.id === id);
            const idSala = String(card.find('.sala-resolucion').val() || '');
            if (!conjunto || !idSala || !conjunto.salasDetectadas.map(String).includes(idSala)) { invalida = true; return; }
            const sala = (datos.salas || []).find(item => String(item.idSala) === idSala);
            if (!sala) { invalida = true; return; }
            const gruposElegidos = [];
            card.find('.grupo-resolucion-opcion:checked').each(function () {
                try { gruposElegidos.push(JSON.parse(this.dataset.valor)); } catch (_) { invalida = true; }
            });
            const atributosElegidos = {};
            card.find('.atributo-resolucion').each(function () {
                const campo = String(this.dataset.campo || '');
                const indice = Number(this.value);
                const opciones = $(this).data('opciones') || [];
                if (!campo || !Number.isInteger(indice) || indice < 0 || indice >= opciones.length) {
                    invalida = true;
                    return;
                }
                atributosElegidos[campo] = opciones[indice];
            });
            decisiones.push({ conjunto, id, decision: {
                idSala: Number(idSala), grupos: gruposElegidos,
                atributos: atributosElegidos,
                salasDetectadas: conjunto.salasDetectadas,
                gruposPorSala: conjunto.gruposPorSala,
            }, programaId: Number(sala.idProgramaEstudio) });
        });
        if (invalida || decisiones.length !== conjuntosResolucion().length) {
            window.alert('Seleccione una sala válida para cada conjunto antes de guardar.');
            return;
        }
        decisiones.forEach(({ conjunto, id, decision, programaId }) => {
            resoluciones.set(id, decision);
            conjunto.miembros.forEach(fila => {
                fila.idSala = String(decision.idSala);
                fila.idProgramaEstudio = String(programaId);
                fila.idGrupo = '';
                fila.gruposResolucionActual = decision.grupos;
                Object.entries(decision.atributos || {}).forEach(([campo, valor]) => { fila.valores[campo] = valor; });
                fila.revisada = true;
            });
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('resolucionConjuntosImportacion')).hide();
        render();
    });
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
        try {
            aplicarMasivo(campo, valor, objetivo);
        } catch (error) {
            $('#mensajeMasivo').text('No se aplicó el cambio. Revise los datos seleccionados e inténtelo nuevamente.');
        }
    });
    $('#excluirMasivo').on('click', function () {
        const objetivo = obtenerObjetivosMasivos();
        if (!objetivo.length || !window.confirm(`Se excluirán ${objetivo.length} filas. Podrá volver a incluirlas. ¿Continuar?`)) return;
        const previous = operacionesMasivas.excluir(objetivo);
        resoluciones.clear();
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
    $('#seleccionarVisibles').on('click', function () {
        const visibles = filasFiltradas().slice((pagina - 1) * paginaTamano, pagina * paginaTamano);
        operacionesMasivas.seleccionarFiltradas(seleccionadas, visibles);
        render();
    });
    function cambiarInclusionMasiva(selector, incluir, etiqueta, base = null) {
        const duplicados = repetidosActuales();
        const estados = new Map(filas.map(fila => [fila.key, estadoFila(fila, duplicados)]));
        const candidatos = base || filasFiltradas(duplicados, estados);
        const objetivos = candidatos.filter(fila => selector(fila, duplicados, estados));
        if (!objetivos.length) { $('#mensajeMasivo').text('No hay filas que coincidan con esta acción en el filtro actual.'); return; }
        if (objetivos.length > 10 && !window.confirm(`Se ${incluir ? 'incluirán' : 'excluirán'} ${objetivos.length} filas del filtro actual (${etiqueta}). ¿Continuar?`)) return;
        ultimaAccionMasiva = operacionesMasivas.cambiarInclusion(objetivos, incluir);
        resoluciones.clear();
        $('#deshacerMasivo').prop('disabled', false);
        $('#mensajeMasivo').text(`${objetivos.length} filas ${incluir ? 'incluidas' : 'excluidas'} (${etiqueta}).`);
        render();
    }
    $('#incluirListas').on('click', function () {
        const duplicadosActuales = repetidosActuales();
        const estadosActuales = new Map(filas.map(fila => [fila.key, estadoFila(fila, duplicadosActuales)]));
        const filtradas = filasFiltradas(duplicadosActuales, estadosActuales);
        const clavesCandidatas = new Set(filtradas.map(fila => fila.key));
        const fuenteDuplicados = filas.filter(fila => fila.incluir || clavesCandidatas.has(fila.key));
        const duplicados = repetidosEn(fuenteDuplicados);
        const objetivos = filtradas.filter(fila => estadoFila({ ...fila, incluir: true }, duplicados).clave === 'ready');
        if (!objetivos.length) { $('#mensajeMasivo').text('No hay filas listas para incluir en el filtro actual.'); return; }
        if (objetivos.length > 10 && !window.confirm(`Se incluirán ${objetivos.length} filas listas del filtro actual. ¿Continuar?`)) return;
        ultimaAccionMasiva = operacionesMasivas.cambiarInclusion(objetivos, true);
        resoluciones.clear();
        $('#deshacerMasivo').prop('disabled', false);
        $('#mensajeMasivo').text(`${objetivos.length} filas listas incluidas del filtro actual.`);
        render();
    });
    $('#excluirErrores').on('click', () => cambiarInclusionMasiva((f, d, estados) => estados.get(f.key).clave === 'error', false, 'errores'));
    $('#excluirObservaciones').on('click', () => cambiarInclusionMasiva((f, d, estados) => ['observation', 'location-review', 'resolution-review'].includes(estados.get(f.key).clave), false, 'observaciones'));
    $('#excluirSeleccionadas').on('click', () => cambiarInclusionMasiva(f => seleccionadas.has(f.key), false, 'seleccionadas', filas));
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
        $('#resolucionesImportacionJson').val(serializarResoluciones());
        $('#confirmarImportacion').prop('disabled', true).find('.spinner-border').removeClass('d-none');
        $('#confirmarImportacion .texto-boton').text('Importando filas...');
        $('#estadoCargaImportacion').removeClass('d-none').text('Guardando las filas aptas y sus referencias históricas.');
    });
    $('#frmExportarBienes').on('submit', function () {
        $('#resolucionesExportacionJson').val(serializarResoluciones());
        $('#estadoCargaExportacion').removeClass('d-none').text('Preparando archivo Excel...');
        window.setTimeout(() => $('#estadoCargaExportacion').addClass('d-none'), 3000);
    });
});
