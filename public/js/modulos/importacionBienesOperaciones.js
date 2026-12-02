(function (root, factory) {
    const operaciones = factory();
    if (typeof module !== 'undefined' && module.exports) module.exports = operaciones;
    if (root) root.ImportacionBienesOperaciones = operaciones;
})(typeof window !== 'undefined' ? window : globalThis, function () {
    const camposId = {
        sala: 'idSala', tipo: 'idTipo', estado: 'idEstado',
        marca: 'idMarca', modelo: 'idModelo', grupo: 'idGrupo',
    };
    const camposSnapshot = ['idProgramaEstudio', ...Object.values(camposId), 'incluir', 'revisada', 'tipoAsignadoManualmente', 'confirmarObservaciones'];
    function crearFilaEditable(origen, programaSugerido = '') {
        return {
            ...origen,
            valores: { ...(origen.original || {}), referencias: { ...(origen.original?.referencias || {}) } },
            idProgramaEstudio: String(programaSugerido || ''),
            idSala: '', idTipo: '', idEstado: '', idMarca: '', idModelo: '', idGrupo: '',
            incluir: false, revisada: false, confirmarObservaciones: false,
        };
    }

    function serializarFila(fila, seleccionada = false) {
        return {
            incluir: fila.incluir, idProgramaEstudio: fila.idProgramaEstudio, idSala: fila.idSala,
            idTipo: fila.idTipo, idEstado: fila.idEstado, idMarca: fila.idMarca, idModelo: fila.idModelo, idGrupo: fila.idGrupo,
            seleccionada: Boolean(seleccionada), revisada: fila.revisada,
            confirmarObservaciones: Boolean(fila.confirmarObservaciones), valores: fila.valores,
        };
    }

    const crearSnapshot = fila => {
        const camposPresentes = camposSnapshot.filter(clave => Object.prototype.hasOwnProperty.call(fila, clave));
        return {
            fila,
            valores: Object.fromEntries(camposPresentes.map(clave => [clave, fila[clave]])),
            camposPresentes,
        };
    };

    function seleccionarObjetivos(filas, seleccionadas, filtradas, inicio, tamano, alcance) {
        if (alcance === 'selected') {
            const visiblesPorFiltro = new Set(filtradas.map(fila => fila.key));
            return filas.filter(fila => seleccionadas.has(fila.key) && visiblesPorFiltro.has(fila.key));
        }
        if (alcance === 'filtered') return filtradas;
        const visibles = new Set(filtradas.slice(inicio, inicio + tamano).map(fila => fila.key));
        return filas.filter(fila => visibles.has(fila.key));
    }

    function aplicar(filas, campo, valor, catalogos) {
        const camposValidos = ['programa', ...Object.keys(camposId)];
        if (!camposValidos.includes(campo)) throw new Error('Campo masivo desconocido.');
        if (!Array.isArray(filas) || !catalogos || !Array.isArray(catalogos.salas)
            || !Array.isArray(catalogos.grupos) || !Array.isArray(catalogos.modelos)) {
            throw new Error('No se pudieron validar los datos del cambio masivo.');
        }

        const anterior = filas.map(crearSnapshot);
        const cambiosPreparados = filas.map(fila => {
            const copia = { ...fila };
            if (campo === 'programa') {
                copia.idProgramaEstudio = String(valor);
                const salas = catalogos.salas.filter(sala => String(sala.idProgramaEstudio) === String(valor));
                if (!salas.some(sala => String(sala.idSala) === String(copia.idSala))) {
                    copia.idSala = '';
                    copia.idGrupo = '';
                }
            } else {
                const clave = camposId[campo];
                copia[clave] = String(valor);
                if (campo === 'tipo') copia.tipoAsignadoManualmente = true;
                if (campo === 'sala' && !catalogos.grupos.some(grupo => String(grupo.idGrupo) === String(copia.idGrupo) && String(grupo.idSala) === String(valor))) {
                    copia.idGrupo = '';
                }
                if (campo === 'marca' && copia.idModelo && !catalogos.modelos.some(modelo => String(modelo.idModelo) === String(copia.idModelo) && String(modelo.idMarca) === String(valor))) {
                    copia.idModelo = '';
                }
            }
            copia.revisada = true;
            copia.confirmarObservaciones = false;
            return copia;
        });

        cambiosPreparados.forEach((copia, indice) => Object.assign(filas[indice], copia));

        return anterior;
    }

    function excluir(filas) {
        const anterior = filas.map(crearSnapshot);
        filas.forEach(fila => { fila.incluir = false; fila.revisada = true; });
        return anterior;
    }

    function cambiarInclusion(filas, incluir) {
        const anterior = filas.map(crearSnapshot);
        filas.forEach(fila => { fila.incluir = Boolean(incluir); fila.revisada = true; });
        return anterior;
    }

    function deshacer(instantanea) {
        instantanea.forEach(({ fila, valores, camposPresentes }) => {
            camposSnapshot.filter(clave => !camposPresentes.includes(clave)).forEach(clave => delete fila[clave]);
            Object.assign(fila, valores);
        });
    }

    function seleccionarFiltradas(seleccionadas, filas, seleccionar = true) {
        filas.forEach(fila => seleccionar ? seleccionadas.add(fila.key) : seleccionadas.delete(fila.key));
    }

    function limpiarSeleccionDeFilas(seleccionadas, filas) {
        filas.forEach(fila => seleccionadas.delete(fila.key));
        return seleccionadas.size;
    }

    function normalizarCbiParaUnicidad(valor) {
        const cbi = String(valor ?? '').trim().toLocaleUpperCase();
        return cbi === '' || cbi === 'S/N' ? null : cbi;
    }

    function requiereRevisionPorDuplicado(repeticiones, consolidable) {
        return Number(repeticiones) > 1 && !Boolean(consolidable);
    }

    function valoresCompartiblesActuales(filas, campos) {
        return campos.every(campo => new Set(filas
            .map(fila => String(fila[campo] ?? '').trim())
            .filter(Boolean)).size <= 1);
    }

    function esModeloAusente(valor) {
        const texto = String(valor ?? '').trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleUpperCase().replace(/\s+/g, ' ');
        return ['', 'S/M', 'S/N', 'SIN MODELO', 'NO TIENE', 'N/A', 'NO APLICA', '-'].includes(texto);
    }

    function sugerirCatalogos(fila, catalogos) {
        const iniciales = fila.sugerenciasCatalogoInicial || {};
        const estado = campo => iniciales[campo]?.estado || 'ninguna';
        const id = campo => iniciales[campo]?.id;
        const sugerencias = { tipo: estado('tipo'), marca: estado('marca'), modelo: estado('modelo') };
        if (sugerencias.tipo === 'unica' && id('tipo')) fila.idTipo = String(id('tipo'));
        if (sugerencias.marca === 'unica' && id('marca')) fila.idMarca = String(id('marca'));
        if (sugerencias.modelo === 'unica' && id('modelo')) fila.idModelo = String(id('modelo'));
        fila.sugerenciasCatalogo = sugerencias;
        return sugerencias;
    }

    function aplicarEdicionFila(fila, cambios) {
        ['idProgramaEstudio', 'idSala', 'idTipo', 'idEstado', 'idMarca', 'idModelo', 'idGrupo'].forEach(campo => {
            if (Object.prototype.hasOwnProperty.call(cambios, campo)) fila[campo] = String(cambios[campo] || '');
        });
        Object.entries(cambios.valores || {}).forEach(([campo, valor]) => {
            if (campo.startsWith('ref_')) fila.valores.referencias[campo.slice(4)] = String(valor ?? '');
            else if (Object.prototype.hasOwnProperty.call(fila.valores, campo)) fila.valores[campo] = String(valor ?? '');
        });
        if (typeof cambios.tipoManual === 'boolean') fila.tipoAsignadoManualmente = cambios.tipoManual;
        if (cambios.sugerenciaTipo) {
            fila.sugerenciasCatalogo = fila.sugerenciasCatalogo || {};
            fila.sugerenciasCatalogo.tipo = cambios.sugerenciaTipo;
        }
        fila.revisada = true;
        fila.confirmarObservaciones = false;
        return fila;
    }

    return { crearFilaEditable, serializarFila, seleccionarObjetivos, aplicar, excluir, cambiarInclusion, deshacer, seleccionarFiltradas, limpiarSeleccionDeFilas, normalizarCbiParaUnicidad, requiereRevisionPorDuplicado, valoresCompartiblesActuales, esModeloAusente, sugerirCatalogos, aplicarEdicionFila };
});
