const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');

const css = fs.readFileSync('public/css/estilo.css', 'utf8');
const catalogosView = fs.readFileSync('resources/views/paginas/Mcatalogo.blade.php', 'utf8');
const catalogosJavascript = fs.readFileSync('public/js/modulos/catalogos.js', 'utf8');
const sharedDataTable = fs.readFileSync('public/js/datatable.js', 'utf8');
const modalDetalleCatalogo = fs.readFileSync('resources/views/modales/modalCatalogoDetalle.blade.php', 'utf8');

const modulos = [
    {
        nombre: 'Tipo', selector: '#dtTipo', columnas: 4, orden: "[[2, 'asc'], [0, 'desc']]",
        encabezados: ['ID', 'Nombre', 'Estado', 'Acciones'], campos: ['idTipo', 'nombre', 'st_registro', 'idTipo'],
        js: 'public/js/modulos/tipo.js', vista: 'resources/views/paginas/Mtipo.blade.php',
        retry: 'reintentarTablaTipos', message: 'No se pudieron cargar los tipos',
    },
    {
        nombre: 'Marca', selector: '#dtMarca', columnas: 4, orden: "[[2, 'asc'], [0, 'desc']]",
        encabezados: ['ID', 'Nombre', 'Estado', 'Acciones'], campos: ['idMarca', 'nombre', 'st_registro', 'idMarca'],
        js: 'public/js/modulos/marca.js', vista: 'resources/views/paginas/Mmarca.blade.php',
        retry: 'reintentarTablaMarcas', message: 'No se pudieron cargar las marcas',
    },
    {
        nombre: 'Modelo', selector: '#dtModelo', columnas: 5, orden: "[[3, 'asc'], [0, 'desc']]",
        encabezados: ['ID', 'Marca', 'Nombre', 'Estado', 'Acciones'], campos: ['idModelo', 'marca.nombre', 'nombre', 'st_registro', 'idModelo'],
        js: 'public/js/modulos/modelo.js', vista: 'resources/views/paginas/Mmodelo.blade.php',
        retry: 'reintentarTablaModelos', message: 'No se pudieron cargar los modelos',
    },
    {
        nombre: 'Estado', selector: '#dtEstado', columnas: 4, orden: "[[2, 'asc'], [0, 'desc']]",
        encabezados: ['ID', 'Nombre', 'Estado', 'Acciones'], campos: ['idEstado', 'nombre', 'st_registro', 'idEstado'],
        js: 'public/js/modulos/estado.js', vista: 'resources/views/paginas/Mestado.blade.php',
        retry: 'reintentarTablaEstados', message: 'No se pudieron cargar los estados',
    },
    {
        nombre: 'Rol', selector: '#dtRol', columnas: 5, orden: "[[3, 'asc'], [0, 'desc']]",
        encabezados: ['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'], campos: ['idRol', 'nombreRol', 'descripcion', 'st_registro', 'idRol'],
        js: 'public/js/modulos/rol.js', vista: 'resources/views/paginas/Mrol.blade.php',
        retry: 'reintentarTablaRoles', retryVariable: 'reintentarListaRoles', listFunction: 'listarRoles',
        message: 'No se pudieron cargar los roles',
    },
].map(modulo => ({
    ...modulo,
    javascript: fs.readFileSync(modulo.js, 'utf8'),
    blade: fs.readFileSync(modulo.vista, 'utf8'),
}));

for (const modulo of modulos) {
    test(`${modulo.nombre} inicializa una sola vez con crearDataTable y conserva columnas/orden sin exportar`, () => {
        const { javascript, selector, columnas, orden, blade, encabezados, campos } = modulo;
        assert.ok(javascript.includes(`crearDataTable('${selector}'`));
        assert.doesNotMatch(javascript, new RegExp(`\\$\\('${selector}'\\)\\.DataTable\\(`));
        assert.equal((javascript.match(/\{ data:/g) || []).length, columnas);
        assert.equal((blade.match(/<th\b/g) || []).length, columnas);
        const thead = blade.match(/<thead>([\s\S]*?)<\/thead>/)?.[1] || '';
        const encabezadosBlade = Array.from(thead.matchAll(/<th\b[^>]*>([\s\S]*?)<\/th>/g), coincidencia => coincidencia[1].replace(/<[^>]+>/g, '').trim());
        const columnasJs = Array.from(javascript.matchAll(/\{ data: '([^']+)'/g), coincidencia => coincidencia[1]);
        assert.deepEqual(encabezadosBlade, encabezados);
        assert.deepEqual(columnasJs, campos);
        assert.ok(javascript.includes(`order: ${orden}`));
        for (const coincidencia of orden.matchAll(/\[(\d+),/g)) {
            assert.ok(Number(coincidencia[1]) < columnas, `${modulo.nombre} ordena una columna inexistente`);
        }
        assert.match(javascript, /\{ data: '[^']+', orderable: false/);
        assert.match(javascript, /TablaEstandar\.plegable\(/);
        assert.match(javascript, /language: \{ emptyTable: '' \}/);
        assert.doesNotMatch(javascript, /buttons:|exportacion:|configurarDataTable\(/);
        assert.match(blade, new RegExp(`id="${selector.slice(1)}"[^>]*style="width: 100%"`));
        assert.match(blade, /dataTables\.bootstrap5\.min\.css/);
        assert.match(blade, /class="catalogo-datatable-shell"/);
    });

    test(`${modulo.nombre} gestiona carga, vacío, error, reintento y respuestas atrasadas`, () => {
        const { javascript, blade, retry, message } = modulo;
        assert.match(javascript, /crearControladorCargaDataTable\(/);
        assert.match(javascript, /\.iniciar\(\{ tieneFilas: tieneFilasAnteriores \}\)/);
        assert.match(javascript, /if \(!Array\.isArray\(response\?\.listar\)\)/);
        assert.match(javascript, /\.completar\(idSolicitud, filas\.length > 0\)/);
        assert.match(javascript, /if \(!controladorCarga\w+\.completar\(idSolicitud, filas\.length > 0\)\) return;/);
        assert.match(javascript, /\.fallar\(idSolicitud, \{ tieneFilas: tieneFilasAnteriores \}\)/);
        assert.match(javascript, /\.rows\.add\(filas\)\.draw\(false\)/);
        assert.match(javascript, /requestAnimationFrame\(function \(\) \{\s*table\.columns\.adjust\(\)\.draw\(false\)/);
        assert.ok(javascript.includes(`$${modulo.retryVariable || `reintentarLista${modulo.nombre}s`}.on('click', ${modulo.listFunction || `listar${modulo.nombre}s`})`));
        assert.ok(blade.includes(`id="${retry}"`));
        assert.match(blade, /role="status"[^>]*aria-live="polite"/);
        assert.ok(javascript.includes(message));
        assert.match(javascript, /conservan los datos anteriores/);
    });
}

test('los cinco módulos mantienen controles, campos del servidor, formularios, acciones y permisos', () => {
    for (const { javascript } of modulos) {
        assert.match(javascript, /window\.puedeEditar/);
        assert.match(javascript, /if \(!puedeEditar\)/);
        assert.match(javascript, /\$\.get\(window\.urlListar\)/);
        assert.match(javascript, /window\.urlAgregar/);
        assert.match(javascript, /window\.urlEditar/);
        assert.match(javascript, /window\.urlEliminar/);
        assert.match(javascript, /btnEditar/);
        assert.match(javascript, /btnEliminar/);
        assert.match(javascript, /st_registro/);
    }

    const modelo = modulos.find(modulo => modulo.nombre === 'Modelo').javascript;
    assert.match(modelo, /data: 'marca\.nombre'/);
    assert.match(modelo, /window\.urlListarMarcas/);
    assert.match(modelo, /\$\('#idMarcaModelo'\)\.val\(modelo\.idMarca\)/);
    assert.match(modelo, /const payload = \{ idMarca, nombre \}/);
    assert.match(modelo, /cargarMarcas\(\)\.always\(listarModelos\)/);

    const rol = modulos.find(modulo => modulo.nombre === 'Rol').javascript;
    const columnasRol = Array.from(rol.matchAll(/\{ data: '([^']+)'/g), coincidencia => coincidencia[1]);
    assert.deepEqual(columnasRol, ['idRol', 'nombreRol', 'descripcion', 'st_registro', 'idRol']);
    assert.match(catalogosJavascript, /puedeEditarCatalogo\(kind\)/);
    assert.match(catalogosJavascript, /data-kind="\$\{kind\}" data-id="\$\{id\}"/);
    assert.match(rol, /\$\.get\(window\.urlObtenerId, \{ id_rol: id \}/);
    assert.match(rol, /data: \{ id_rol: id \}/);
    assert.match(rol, /Mconfirmar\('Eliminar rol'/);
});

test('el diseño está aislado a las cinco tablas y no altera el catálogo unificado', () => {
    for (const { blade } of modulos) {
        assert.doesNotMatch(blade, /buttons\.html5|dt-buttons|exportacion/);
        assert.doesNotMatch(blade, /<div class="table-responsive">\s*<table id="dt/);
    }
    assert.match(css, /\.catalogo-datatable-shell \.dt-scroll\s*\{[^}]*width:\s*100%/s);
    assert.match(css, /\.catalogo-datatable-shell \.dt-scroll-body td\s*\{[^}]*overflow-wrap:\s*normal;[^}]*word-break:\s*normal;/s);
    assert.match(css, /\.catalogo-datatable-shell \.dt-scroll-body td:last-child > \.d-flex\s*\{[^}]*flex-wrap:\s*nowrap/s);
    assert.doesNotMatch(css, /(^|\n)\.dt-scroll\s*\{/);
});

test('los catálogos distinguen el orden activo real de DataTables 2 sin dibujar flechas independientes', () => {
    for (const shell of ['catalogo-datatable-shell', 'catalog-datatable-shell']) {
        assert.ok(css.includes(`.${shell} table.dataTable`));
    }
    assert.match(css, /--dt-order-arrow_color:\s*var\(--muted-foreground\)/);
    assert.match(css, /--dt-order-arrow_color-current:\s*var\(--primary\)/);
    assert.match(css, /--dt-order-arrow_opacity-current:\s*1/);
    assert.match(css, /--dt-order-arrow_opacity:\s*\.72/);
    assert.doesNotMatch(css, /\.catalog(?:o)?-datatable-shell[^}]*content:\s*["']/);
    assert.match(sharedDataTable, /ordering:\s*true/);
    for (const { javascript } of modulos) {
        assert.doesNotMatch(javascript, /ordering:\s*false/);
    }
});

test('la pantalla unificada que abre el menú Catálogos inicializa su tabla real con los controles compartidos', () => {
    assert.match(catalogosView, /id="catalogTable"/);
    assert.match(catalogosView, /id="catalogDataTableShell"/);
    assert.match(catalogosView, /dataTables\.bootstrap5\.min\.css/);
    assert.match(catalogosJavascript, /crearDataTable\('#catalogTable'/);
    assert.equal((catalogosView.match(/<th\b/g) || []).length, 5);
    assert.equal((catalogosJavascript.match(/\{ data:/g) || []).length, 5);
    assert.match(catalogosJavascript, /crearControladorCargaDataTable\(/);
    assert.match(catalogosJavascript, /table\.clear\(\)\.rows\.add\(/);
    assert.match(catalogosJavascript, /function actualizarEncabezados\(config\)/);
    assert.match(catalogosJavascript, /table\.column\(indice\)\.header\(\)/);
    assert.match(catalogosJavascript, /titulo\.textContent = texto \|\| ''/);
    assert.doesNotMatch(catalogosJavascript, /scrollX:\s*true/);
    assert.doesNotMatch(catalogosJavascript, /\$catalogShell\.find\(['"]thead/);
    assert.match(catalogosJavascript, /const columnasVisibles = \[true, true, config\.muestraRelacion === true, true, true\]/);
    assert.match(catalogosJavascript, /columnasVisibles\.forEach\(function \(visible, indice\) \{\s*table\.column\(indice\)\.visible\(visible, false\)/);
    assert.match(catalogosJavascript, /table\.columns\.adjust\(\)\.draw\(false\)/);
    assert.match(catalogosJavascript, /table\.search\(''\)\.order\(\[\[1, 'asc'\]\]\)\.page\('first'\)/);
    assert.match(catalogosJavascript, /retryCatalogTable/);
    assert.ok(catalogosView.includes("?v={{ filemtime(public_path('js/modulos/catalogos.js')) }}"));
    // El estándar usa hojas compartidas y columnas plegables, sin estilos incrustados ni scroll horizontal.
    assert.match(catalogosView, /tabla-estandar\.css/);
    assert.match(catalogosView, /class="[^"]*tabla-estandar/);
    assert.doesNotMatch(catalogosView, /<style>/);
    assert.match(catalogosJavascript, /TablaEstandar\.plegable\(/);
    assert.match(sharedDataTable, /topStart:\s*'pageLength'/);
    assert.match(sharedDataTable, /topEnd:\s*'search'/);
    assert.match(sharedDataTable, /bottomStart:\s*'info'/);
    assert.match(sharedDataTable, /bottomEnd:\s*'paging'/);
    assert.match(sharedDataTable, /search:\s*'Buscar:/);
    assert.doesNotMatch(catalogosJavascript, /\.DataTable\(\s*\{/);
    assert.doesNotMatch(catalogosJavascript, /destroy:\s*true|\.destroy\(/);
});

test('el catálogo unificado conserva cinco posiciones canónicas y asigna relaciones según la entidad', () => {
    const definiciones = {
        tipo: { encabezados: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'], relacion: false, idField: 'idTipo' },
        marca: { encabezados: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'], relacion: false, idField: 'idMarca' },
        modelo: { encabezados: ['ID', 'Nombre', 'Marca', 'Estado', 'Acciones'], relacion: true, idField: 'idModelo' },
        estado: { encabezados: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'], relacion: false, idField: 'idEstado' },
        rol: { encabezados: ['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'], relacion: true, idField: 'idRol' },
    };

    for (const [clave, definicion] of Object.entries(definiciones)) {
        const inicio = catalogosJavascript.indexOf(`        ${clave}: {`);
        const siguiente = catalogosJavascript.indexOf('\n        },', inicio);
        const bloque = catalogosJavascript.slice(inicio, siguiente < 0 ? undefined : siguiente);
        assert.ok(inicio >= 0, `Falta la definición para ${clave}`);
        assert.ok(bloque.includes(`muestraRelacion: ${definicion.relacion}`));
        assert.ok(bloque.includes(`idField: '${definicion.idField}'`));
        assert.ok(bloque.includes(`headers: [${definicion.encabezados.map(valor => `'${valor}'`).join(', ')}]`));
    }

    assert.match(catalogosJavascript, /const relacionDetalle = key === 'modelo' \? item\.marca\?\.nombre : key === 'rol' \? item\.descripcion : null/);
    assert.match(catalogosJavascript, /const relacion = relacionDetalle === null \|\| relacionDetalle === undefined \|\| relacionDetalle === '' \? 'S\/M' : String\(relacionDetalle\)/);
    assert.match(catalogosJavascript, /const nombre = key === 'rol' \? item\.nombreRol : item\.nombre/);
    assert.match(catalogosJavascript, /id: item\[config\.idField\] \?\? ''/);
    assert.match(catalogosJavascript, /activo: item\.st_registro === true \|\| item\.st_registro === 1 \|\| item\.st_registro === '1'/);
    assert.match(catalogosJavascript, /acciones: construirAccionesCatalogo\(key, item\[config\.idField\], /);
    assert.match(catalogosJavascript, /function construirAccionesCatalogo\(kind, id, activo = true\)/);
    assert.match(catalogosJavascript, /puedeEditarCatalogo\(kind\)/);
    assert.doesNotMatch(catalogosJavascript, /rowBuilder|document\.createElement\('template'\)/);
    assert.match(catalogosJavascript, /\{ data: 'id'/);
    assert.match(catalogosJavascript, /\{ data: 'nombre'/);
    assert.match(catalogosJavascript, /\{ data: 'relacion'/);
    assert.match(catalogosJavascript, /\{ data: 'activo'/);
    assert.match(catalogosJavascript, /\{ data: 'acciones', orderable: false, searchable: false/);
});

test('cambiar pestañas actualiza títulos y visibilidad por API sin reemplazar nodos de orden de DataTables 2', () => {
    const funcion = catalogosJavascript.match(/function actualizarEncabezados\(config\) \{[\s\S]*?\n    \}/);
    assert.ok(funcion, 'Debe existir la función que actualiza los encabezados del catálogo');

    const cabeceras = Array.from({ length: 5 }, (_, indice) => ({
        titulo: { textContent: 'inicial' },
        indicadorOrden: { identidad: `orden-${indice}` },
        querySelector(selector) {
            assert.equal(selector, '.dt-column-title');
            return this.titulo;
        }
    }));
    const visibilidades = [];
    const tabla = { column(indice) { return {
        header() { return cabeceras[indice]; },
        visible(visible, recalcular) { visibilidades.push([indice, visible, recalcular]); }
    }; } };
    const actualizar = new Function('table', `${funcion[0]}; return actualizarEncabezados;`)(tabla);
    const configs = [
        { muestraRelacion: false, headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'] },
        { muestraRelacion: false, headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'] },
        { muestraRelacion: true, headers: ['ID', 'Nombre', 'Marca', 'Estado', 'Acciones'] },
        { muestraRelacion: false, headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'] },
        { muestraRelacion: true, headers: ['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'] },
        { muestraRelacion: false, headers: ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'] },
    ];

    const cabecerasEsperadas = [
        ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
        ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
        ['ID', 'Nombre', 'Marca', 'Estado', 'Acciones'],
        ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
        ['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'],
        ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones'],
    ];
    const visibilidadEsperada = [
        [true, true, false, true, true],
        [true, true, false, true, true],
        [true, true, true, true, true],
        [true, true, false, true, true],
        [true, true, true, true, true],
        [true, true, false, true, true],
    ];

    configs.forEach((config, indice) => {
        const inicioVisibilidad = visibilidades.length;
        actualizar(config);
        assert.deepEqual(
            visibilidades.slice(inicioVisibilidad).map(([columna, visible]) => [columna, visible]),
            visibilidadEsperada[indice].map((visible, columna) => [columna, visible])
        );
        const etiquetas = cabeceras.map(cabecera => cabecera.titulo.textContent);
        assert.deepEqual(etiquetas, cabecerasEsperadas[indice]);
        assert.ok(etiquetas.every(etiqueta => etiqueta.trim() !== ''));
        const visibles = config.muestraRelacion ? etiquetas : etiquetas.filter((_, columna) => columna !== 2);
        assert.deepEqual(visibles, config.muestraRelacion
            ? cabecerasEsperadas[indice]
            : ['ID', 'Nombre', 'Estado', 'Acciones']);
    });
    assert.ok(visibilidades.filter(([columna]) => columna === 4).every(([, visible]) => visible), 'Acciones (índice 4) debe permanecer visible');
    assert.ok(visibilidades.every(([, , recalcular]) => recalcular === false), 'El ajuste de anchos se difiere al redibujado coordinado');
    assert.deepEqual(cabeceras.map(cabecera => cabecera.indicadorOrden.identidad), cabeceras.map((_, indice) => `orden-${indice}`));
});

test('las cabeceras iniciales del catálogo unificado describen sus cinco posiciones y no llaman Registro al estado', () => {
    const thead = catalogosView.match(/<thead>([\s\S]*?)<\/thead>/)?.[1] || '';
    const encabezados = Array.from(thead.matchAll(/<th\b[^>]*>([\s\S]*?)<\/th>/g), coincidencia => coincidencia[1].trim());

    assert.deepEqual(encabezados, ['ID', 'Nombre', 'Relación', 'Estado', 'Acciones']);
    assert.ok(!encabezados.includes('Registro'));
    assert.match(catalogosJavascript, /headers: \['ID', 'Nombre', 'Marca', 'Estado', 'Acciones'\]/);
    assert.match(catalogosJavascript, /headers: \['ID', 'Nombre', 'Descripción', 'Estado', 'Acciones'\]/);
});

test('las pestañas usan las respuestas ya disponibles y no cambian las rutas ni los permisos de roles', () => {
    for (const ruta of ['window.urlListarTipos', 'window.urlListarMarcas', 'window.urlListarModelos', 'window.urlListarEstados', 'window.urlListarRoles']) {
        assert.ok(catalogosJavascript.includes(`listUrl: ${ruta}`));
    }
    assert.match(catalogosJavascript, /if \(key === 'rol' && !puedeGestionarRoles && !esAsistente\)/);
    assert.match(catalogosJavascript, /puedeEditarCatalogo\(kind\)/);
    assert.match(catalogosJavascript, /function eliminarCatalogo\(key, id\)/);
    assert.match(catalogosJavascript, /function editarCatalogo\(key, id\)/);
    assert.match(catalogosJavascript, /if \(activeCatalog !== key\)\s*\{\s*return;/);
    assert.match(catalogosJavascript, /controladorCargaCatalogo\.completar\(solicitud, items\.length > 0\)/);
    assert.match(catalogosJavascript, /if \(!controladorCargaCatalogo\.completar\(solicitud, items\.length > 0\)\) return;[\s\S]*?\$\('#catalogMeta'\)/);
    assert.match(catalogosJavascript, /controladorCargaCatalogo\.fallar\(solicitud/);
});

test('la acción compartida abre un detalle de solo lectura con el endpoint y el identificador de cada catálogo', () => {
    const parametros = {
        tipo: ['idTipo', 'id_tipo'],
        marca: ['idMarca', 'id_marca'],
        modelo: ['idModelo', 'id_modelo'],
        estado: ['idEstado', 'id_estado'],
        rol: ['idRol', 'id_rol'],
    };

    for (const [catalogo, [campoId, parametro]] of Object.entries(parametros)) {
        const inicio = catalogosJavascript.indexOf(`        ${catalogo}: {`);
        const siguiente = catalogosJavascript.indexOf('\n        },', inicio);
        const bloque = catalogosJavascript.slice(inicio, siguiente < 0 ? undefined : siguiente);
        assert.ok(bloque.includes(`idField: '${campoId}'`));
        assert.ok(bloque.includes(`idParam: '${parametro}'`));
        assert.match(bloque, new RegExp(`getUrl: window\\.urlObtener${catalogo[0].toUpperCase()}${catalogo.slice(1)}`));
    }

    assert.match(catalogosJavascript, /btnVerDetalleCatalogo/);
    assert.match(catalogosJavascript, /title="Ver detalle" data-bs-toggle="tooltip" aria-label="Ver detalle"/);
    assert.match(catalogosJavascript, /bi bi-eye/);
    assert.match(catalogosJavascript, /btnEditarCatalogo/);
    assert.match(catalogosJavascript, /btnEliminarCatalogo/);
    assert.match(catalogosJavascript, /puedeEditarCatalogo\(kind\)/);
    assert.match(catalogosJavascript, /function cargarDetalleCatalogo\(key, id\)/);
    assert.match(catalogosJavascript, /\$\.get\(config\.getUrl, \{ \[config\.idParam\]: id \}\)/);
    assert.match(catalogosJavascript, /function \(\) \{\s*const key = \$\(this\)\.data\('kind'\);[\s\S]*?cargarDetalleCatalogo\(key, Number\(id\)\)/);
    assert.match(catalogosJavascript, /\$\('#detalleCatalogo'\)\.on\('hidden\.bs\.modal'/);
    assert.match(catalogosJavascript, /peticionDetalleCatalogo\.abort\(\)/);
    assert.match(catalogosJavascript, /xhr\.status === 404\s*\? 'El registro ya no existe o no está disponible\.'/);
    assert.match(catalogosJavascript, /\.text\(nombre \?\? ''\)/);
    assert.match(catalogosJavascript, /\$\('#detalleCatalogoNombre'\)\.text/);
    assert.match(modalDetalleCatalogo, /data-bs-dismiss="modal"/);
    assert.match(modalDetalleCatalogo, /modal-dialog-centered modal-dialog-scrollable modal-lg/);
    assert.match(modalDetalleCatalogo, /class="organizacion-detail-grid"/);
    assert.equal((modalDetalleCatalogo.match(/class="organizacion-detail-item/g) || []).length, 6);
    assert.match(modalDetalleCatalogo, /bi bi-hash/);
    assert.match(modalDetalleCatalogo, /bi bi-check-circle/);
    assert.doesNotMatch(modalDetalleCatalogo, /class="border rounded p-3|class="form-label fw-semibold/);
    assert.match(modalDetalleCatalogo, /class="organizacion-table-status"/);
    assert.match(modalDetalleCatalogo, /data-detail-field="marca" hidden/);
    assert.match(modalDetalleCatalogo, /data-detail-field="descripcion" hidden/);
    assert.match(modalDetalleCatalogo, /id="detalleCatalogoConteo" class="fs-3">0<\/strong>/);
    assert.match(modalDetalleCatalogo, /id="detalleCatalogoConteoEtiqueta">Bienes asociados<\/span>/);
    assert.match(modalDetalleCatalogo, /class="badge rounded-pill badge-suave-verde"/);
    assert.match(catalogosJavascript, /removeClass\('badge-suave-verde badge-suave-rojo'\)/);
    assert.match(catalogosJavascript, /addClass\(activo \? 'badge-suave-verde' : 'badge-suave-rojo'\)/);
    assert.match(catalogosJavascript, /const conteo = key === 'rol' \? item\.usuarios_count : item\.bienes_count/);
    assert.match(catalogosJavascript, /detalleCatalogoConteo'\)\.text\(Number\.isFinite\(Number\(conteo\)\)/);
    assert.match(catalogosJavascript, /key === 'rol' \? 'Usuarios con este rol' : 'Bienes asociados'/);
    assert.match(catalogosView, /@include\('modales\.modalCatalogoDetalle'\)/);
});
