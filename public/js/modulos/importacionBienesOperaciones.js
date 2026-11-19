(function (root, factory) {
    const operaciones = factory();
    if (typeof module !== 'undefined' && module.exports) module.exports = operaciones;
    if (root) root.ImportacionBienesOperaciones = operaciones;
})(typeof window !== 'undefined' ? window : globalThis, function () {
    const camposId = {
        sala: 'idSala', tipo: 'idTipo', estado: 'idEstado',
        marca: 'idMarca', modelo: 'idModelo', grupo: 'idGrupo',
    };
    const camposSnapshot = ['idProgramaEstudio', ...Object.values(camposId), 'incluir', 'revisada', 'tipoAsignadoManualmente'];
    const crearSnapshot = fila => {
        const camposPresentes = camposSnapshot.filter(clave => Object.prototype.hasOwnProperty.call(fila, clave));
        return {
            fila,
            valores: Object.fromEntries(camposPresentes.map(clave => [clave, fila[clave]])),
            camposPresentes,
        };
    };

    function seleccionarObjetivos(filas, seleccionadas, filtradas, inicio, tamano, alcance) {
        if (alcance === 'selected') return filas.filter(fila => seleccionadas.has(fila.key));
        if (alcance === 'filtered') return filtradas;
        const visibles = new Set(filtradas.slice(inicio, inicio + tamano).map(fila => fila.key));
        return filas.filter(fila => visibles.has(fila.key));
    }

    function aplicar(filas, campo, valor, catalogos) {
        const anterior = filas.map(crearSnapshot);
        filas.forEach(fila => {
            if (campo === 'programa') {
                fila.idProgramaEstudio = String(valor);
                const salas = catalogos.salas.filter(sala => String(sala.idProgramaEstudio) === String(valor));
                if (!salas.some(sala => String(sala.idSala) === String(fila.idSala))) {
                    fila.idSala = '';
                    fila.idGrupo = '';
                }
            } else {
                const clave = camposId[campo];
                if (!clave) throw new Error('Campo masivo desconocido.');
                fila[clave] = String(valor);
                if (campo === 'tipo') fila.tipoAsignadoManualmente = true;
                if (campo === 'sala' && !catalogos.grupos.some(grupo => String(grupo.idGrupo) === String(fila.idGrupo) && String(grupo.idSala) === String(valor))) {
                    fila.idGrupo = '';
                }
                if (campo === 'marca' && fila.idModelo && !catalogos.modelos.some(modelo => String(modelo.idModelo) === String(fila.idModelo) && String(modelo.idMarca) === String(valor))) {
                    fila.idModelo = '';
                }
            }
            fila.revisada = true;
        });

        return anterior;
    }

    function excluir(filas) {
        const anterior = filas.map(crearSnapshot);
        filas.forEach(fila => { fila.incluir = false; fila.revisada = true; });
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

    function normalizarNombre(valor) {
        return String(valor ?? '').trim().replace(/\s+/g, ' ').toLocaleLowerCase();
    }

    function coincidenciasCatalogo(nombre, catalogo, campoNombre = 'nombre', filtro = () => true) {
        const normalizado = normalizarNombre(nombre);
        if (!normalizado) return { estado: 'vacio', coincidencias: [] };
        const coincidencias = (catalogo || []).filter(item => filtro(item)
            && normalizarNombre(item[campoNombre]) === normalizado);
        return {
            estado: coincidencias.length === 1 ? 'unica' : coincidencias.length === 0 ? 'ninguna' : 'ambigua',
            coincidencias,
        };
    }

    function sugerirCatalogos(fila, catalogos) {
        const tipo = sugerirTipo(fila, fila.original?.descripcion, catalogos.tipos || []);
        const marca = coincidenciasCatalogo(fila.original?.marcaOriginal, catalogos.marcas || []);
        const sugerencias = { tipo: tipo.estado, marca: marca.estado, modelo: 'vacio' };
        if (marca.estado === 'unica') fila.idMarca = String(marca.coincidencias[0].idMarca);
        if (String(fila.original?.modeloOriginal || '').trim()) {
            if (!fila.idMarca) sugerencias.modelo = 'marca_pendiente';
            else {
                const modelo = coincidenciasCatalogo(fila.original.modeloOriginal, catalogos.modelos || [], 'nombre', item => String(item.idMarca) === String(fila.idMarca));
                sugerencias.modelo = modelo.estado;
                if (modelo.estado === 'unica') fila.idModelo = String(modelo.coincidencias[0].idModelo);
            }
        }
        fila.sugerenciasCatalogo = sugerencias;
        return sugerencias;
    }

    function sugerirTipo(fila, descripcion, tipos) {
        const resultado = coincidenciasCatalogo(descripcion, tipos || []);
        fila.sugerenciasCatalogo = fila.sugerenciasCatalogo || {};
        fila.sugerenciasCatalogo.tipo = resultado.estado;
        if (!fila.tipoAsignadoManualmente) {
            fila.idTipo = resultado.estado === 'unica' ? String(resultado.coincidencias[0].idTipo) : '';
        }
        return resultado;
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
        return fila;
    }

    return { seleccionarObjetivos, aplicar, excluir, deshacer, seleccionarFiltradas, normalizarNombre, coincidenciasCatalogo, sugerirCatalogos, sugerirTipo, aplicarEdicionFila };
});
