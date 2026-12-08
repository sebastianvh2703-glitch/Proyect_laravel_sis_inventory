$(document).ready(function () {
    const puedeAdministrarInstituciones = !!window.puedeAdministrarInstituciones;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarInstitucion').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarInstitucion').text(texto);
    };
    const modalInstitucion = new bootstrap.Modal(document.getElementById('agregarInstitucion'));
    const modalDetalleInstitucion = new bootstrap.Modal(document.getElementById('detalleInstitucion'));
    const raizLista = document.getElementById('listaInstituciones');

    function escaparHtml(valor) {
        const elemento = document.createElement('span');
        elemento.textContent = valor == null ? '' : String(valor);
        return elemento.innerHTML;
    }
    const estaActiva = institucion => institucion.st_registro === true || institucion.st_registro === 1 || institucion.st_registro === '1';

    const listaInstituciones = crearListadoTarjetas('#listaInstituciones', {
        cargar: () => $.get(window.urlListar),
        extraer: respuesta => respuesta?.listar,
        mensajeCarga: 'Cargando instituciones…',
        mensajeActualizacion: 'Actualizando instituciones…',
        mensajeError: 'No se pudieron cargar las instituciones. Compruebe la conexión e inténtelo nuevamente.',
        mensajeErrorConDatos: 'No se pudieron actualizar las instituciones. Se conservan los registros anteriores.',
        textoBusqueda: i => [i.idInstitucion, i.nombre, i.ruc, i.director, i.telefono, i.email, i.direccion,
            estaActiva(i) ? 'activo' : 'inactivo', i.esPredeterminada ? 'predeterminada' : ''].join(' '),
        despuesDeCargar: () => {
            const filtro = $('#listaInstitucionesFiltro0');
            const seleccionado = filtro.val() || '';
            filtro.empty()
                .append($('<option>', { value: '', text: 'Todos los estados' }))
                .append($('<option>', { value: 'true', text: 'Activas' }))
                .append($('<option>', { value: 'false', text: 'Inactivas' }))
                .val(seleccionado);
        },
        renderizar: institucion => {
            const id = Number(institucion.idInstitucion);
            const activa = estaActiva(institucion);
            const total = Number(institucion.programa_estudios_count || 0);
            const ver = TablaEstandar.boton({ id, clase: 'btnVerInstitucion', icono: 'eye', texto: `Ver detalle de la institución ${id}`, variante: 'ver' });
            const predeterminar = institucion.esPredeterminada
                ? TablaEstandar.boton({ id, clase: 'btnQuitarPredeterminada', icono: 'star-fill', texto: `Quitar institución ${id} como predeterminada`, variante: 'predeterminar' })
                : TablaEstandar.boton({ id, clase: 'btnPredeterminar', icono: 'star', texto: `Usar institución ${id} como predeterminada`, variante: 'predeterminar', motivo: activa ? '' : 'Reactive la institución para poder predeterminarla' });
            const admin = puedeAdministrarInstituciones ? [
                activa ? TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: `Editar institución ${id}`, variante: 'editar' }) : '',
                TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activa ? 'x-circle' : 'check-circle', texto: `${activa ? 'Desactivar' : 'Reactivar'} institución ${id}`, variante: activa ? 'desactivar' : 'activar', datos: { activo: activa ? 1 : 0 } })
            ].filter(Boolean) : [];
            const contacto = [institucion.telefono, institucion.email].filter(Boolean).join(' · ');
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Institución · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(institucion.nombre || 'Sin nombre')}</h5></div><div class="organizacion-card__estados">${institucion.esPredeterminada ? '<span class="pill-predeterminada"><i class="bi bi-star-fill" aria-hidden="true"></i>Predeterminada</span>' : ''}${TablaEstandar.badgeEstado(activa ? 'Activo' : 'Inactivo')}</div></div>
                <div class="organizacion-card__details">
                    <div class="organizacion-card__detail"><i class="bi bi-card-text" aria-hidden="true"></i><span><small>RUC</small><br>${escaparHtml(institucion.ruc || 'Sin RUC')}</span></div>
                    <div class="organizacion-card__detail"><i class="bi bi-person-badge" aria-hidden="true"></i><span><small>Director</small><br>${escaparHtml(institucion.director || 'Sin director')}</span></div>
                    <div class="organizacion-card__detail"><i class="bi bi-telephone" aria-hidden="true"></i><span><small>Contacto</small><br>${escaparHtml(contacto || 'Sin datos de contacto')}</span></div>
                </div>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts" aria-label="Recursos relacionados de la institución"><span class="organizacion-card__count"><i class="bi bi-mortarboard" aria-hidden="true"></i>${total} ${total === 1 ? 'programa' : 'programas'}</span></div><div class="organizacion-card__actions" aria-label="Acciones de la institución">${TablaEstandar.grupo([ver, predeterminar, ...admin])}</div></div>
            </article>`;
        }
    });

    // "Limpiar" solo aparece cuando hay un filtro o una búsqueda activa (igual que en Programas).
    function actualizarLimpieza() {
        const filtros = Array.from(raizLista.querySelectorAll('[data-card-filter]')).some(filtro => Boolean(filtro.value));
        const boton = raizLista.querySelector('[data-card-clear-filters]');
        if (boton) boton.hidden = !filtros;
    }
    raizLista.addEventListener('change', actualizarLimpieza);
    raizLista.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-card-clear-filters]');
        if (!boton) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        raizLista.querySelectorAll('[data-card-filter]').forEach(filtro => { filtro.value = ''; });
        listaInstituciones.filtrar(raizLista.querySelector('[data-card-search]')?.value || '');
        actualizarLimpieza();
    }, true);
    actualizarLimpieza();

    const listarInstituciones = () => listaInstituciones.recargar();

    // --- Consulta controlada de RUC ---
    const $btnBuscarRuc = $('#btnBuscarRucInstitucion');
    const $btnSincronizarRuc = $('#btnSincronizarRucInstitucion');
    const $estadoRuc = $('#estadoConsultaRuc');
    const $vistaPreviaRuc = $('#vistaPreviaRuc');
    let consultaRucXhr = null;
    let versionConsultaRuc = 0;
    let sugerenciaRuc = null;
    let edicionRuc = false;
    let botonConsultaRucActual = null;
    let htmlOriginalConsultaRuc = null;
    let verificacionRucXhr = null;
    let verificacionRucTimer = null;
    let verificacionRucVersion = 0;
    let verificacionRucClave = null;
    let resultadoVerificacionRuc = null;
    let idInstitucionDuplicada = null;

    function actualizarAyudaRuc(editando = edicionRuc) {
        edicionRuc = !!editando;
        const disponible = !!window.consultaRucDisponible;
        const valido = /^\d{11}$/.test($('#rucInstitucion').val().trim());
        const pendiente = !!consultaRucXhr || !!verificacionRucXhr;
        const duplicado = resultadoVerificacionRuc?.clave === claveRucLocal()
            && resultadoVerificacionRuc?.respuesta?.estado === 'registro_existente';
        const verificacionNoConcluida = valido && resultadoVerificacionRuc?.clave !== claveRucLocal();
        const verificacionFallida = resultadoVerificacionRuc?.clave === claveRucLocal()
            && resultadoVerificacionRuc?.respuesta?.estado !== 'no_registrado';
        const deshabilitado = !disponible || !valido || pendiente || !puedeAdministrarInstituciones || duplicado || verificacionNoConcluida || verificacionFallida;
        $btnBuscarRuc.prop('hidden', edicionRuc).prop('disabled', deshabilitado);
        $btnSincronizarRuc.prop('hidden', !edicionRuc).prop('disabled', deshabilitado);
        $('#textoAyudaRucInstitucion').text(disponible
            ? 'Consulte la información registral disponible. Revísela y corríjala antes de guardar.'
            : 'La consulta automática no está configurada. Complete los datos institucionales manualmente.');
        if (!disponible) $estadoRuc.text('La consulta por RUC no está disponible; puede registrar o editar la institución manualmente.');
    }

    function claveRucLocal() {
        return [$('#rucInstitucion').val().trim(), $('#idInstitucion').val() || ''].join('|');
    }

    function ocultarDuplicadoRuc() {
        idInstitucionDuplicada = null;
        $('#duplicadoRucInstitucion').prop('hidden', true);
        $('#abrirInstitucionDuplicada').prop('hidden', true).removeData('id');
    }

    function presentarDuplicadoRuc(respuesta) {
        const registro = respuesta?.registro;
        idInstitucionDuplicada = registro?.idInstitucion || null;
        $('#mensajeDuplicadoRucInstitucion').text(registro?.nombre
            ? `${respuesta.mensaje} Institución: ${registro.nombre}.`
            : (respuesta?.mensaje || 'Este RUC ya está asociado a un registro.'));
        $('#abrirInstitucionDuplicada')
            .prop('hidden', !idInstitucionDuplicada || !puedeAdministrarInstituciones)
            .data('id', idInstitucionDuplicada || '');
        $('#duplicadoRucInstitucion').prop('hidden', false);
        $vistaPreviaRuc.prop('hidden', true);
        $('#btnAplicarDatosRuc').prop('hidden', true);
        sugerenciaRuc = null;
        $estadoRuc.text('');
    }

    function comprobarRucLocal({ forzar = false, silencioso = false } = {}) {
        const ruc = $('#rucInstitucion').val().trim();
        if (!/^\d{11}$/.test(ruc) || !window.urlComprobarRucInstitucion) {
            verificacionRucVersion++;
            if (verificacionRucTimer) window.clearTimeout(verificacionRucTimer);
            verificacionRucXhr?.abort();
            verificacionRucXhr = null;
            verificacionRucClave = null;
            resultadoVerificacionRuc = null;
            ocultarDuplicadoRuc();
            actualizarAyudaRuc(edicionRuc);
            return $.Deferred().resolve({ estado: 'ruc_invalido' }).promise();
        }

        const clave = claveRucLocal();
        if (!forzar && resultadoVerificacionRuc?.clave === clave) {
            return $.Deferred().resolve(resultadoVerificacionRuc.respuesta).promise();
        }
        if (verificacionRucXhr && verificacionRucClave === clave) return verificacionRucXhr;

        verificacionRucXhr?.abort();
        const version = ++verificacionRucVersion;
        verificacionRucClave = clave;
        resultadoVerificacionRuc = null;
        ocultarDuplicadoRuc();
        if (!silencioso) $estadoRuc.text('Comprobando el RUC en los registros locales…');
        actualizarAyudaRuc(edicionRuc);
        const datos = { ruc };
        if ($('#idInstitucion').val()) datos.idInstitucion = $('#idInstitucion').val();

        const xhr = $.ajax({
            type: 'POST',
            url: window.urlComprobarRucInstitucion,
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            data: datos
        }).done(function (respuesta) {
            if (version !== verificacionRucVersion || clave !== claveRucLocal()) return;
            resultadoVerificacionRuc = { clave, respuesta };
            if (respuesta?.estado === 'registro_existente') presentarDuplicadoRuc(respuesta);
            else if (!silencioso) $estadoRuc.text('RUC disponible para continuar.');
        }).fail(function (xhr, estado) {
            if (estado === 'abort' || version !== verificacionRucVersion) return;
            resultadoVerificacionRuc = { clave, respuesta: { estado: 'error' } };
            if (!silencioso) $estadoRuc.text(xhr.responseJSON?.message || 'No se pudo verificar el RUC localmente. La consulta externa no se iniciará.');
        }).always(function () {
            if (version !== verificacionRucVersion) return;
            verificacionRucXhr = null;
            actualizarAyudaRuc(edicionRuc);
        });
        verificacionRucXhr = xhr;
        actualizarAyudaRuc(edicionRuc);
        return xhr;
    }

    function programarComprobacionRucLocal() {
        if (verificacionRucTimer) window.clearTimeout(verificacionRucTimer);
        if (!/^\d{11}$/.test($('#rucInstitucion').val().trim())) {
            comprobarRucLocal({ silencioso: true });
            return;
        }
        verificacionRucTimer = window.setTimeout(() => comprobarRucLocal({ silencioso: true }), 300);
    }

    function pintarConsumoRuc(consumo) {
        if (!consumo) return '';
        const total = Number(consumo.consultas_proveedor || 0);
        if (consumo.limite_interno > 0) {
            const aviso = consumo.advertencia ? ' Se está acercando al límite interno configurado.' : '';
            return ` Uso interno: ${total} intentos enviados al proveedor este mes; quedan ${Number(consumo.restantes_internos || 0)} del límite interno configurado.${aviso}`;
        }
        return ` Uso interno: ${total} intentos enviados al proveedor este mes.`;
    }

    function mostrarDatoRuc(selector, valor) {
        const $dato = $(selector);
        const disponible = typeof valor === 'boolean'
            || (valor !== null && valor !== undefined && String(valor).trim() !== '');
        const texto = typeof valor === 'boolean' ? (valor ? 'Sí' : 'No') : (disponible ? String(valor).trim() : '');
        $dato.text(texto).closest('[data-ruc-field]').prop('hidden', !disponible);
        return disponible;
    }

    function ocultarSeccionesRucVacias() {
        document.querySelectorAll('#vistaPreviaRuc .ruc-preview__section').forEach(seccion => {
            const tieneDatos = seccion.querySelector(':scope > .ruc-preview__items .ruc-preview__item:not([hidden])')
                || seccion.querySelector(':scope > .ruc-preview__details:not([hidden])');
            seccion.hidden = !tieneDatos;
        });
    }

    function limpiarEstadoRuc(cancelar = true) {
        versionConsultaRuc++;
        if (verificacionRucTimer) window.clearTimeout(verificacionRucTimer);
        verificacionRucVersion++;
        if (cancelar && verificacionRucXhr) verificacionRucXhr.abort();
        verificacionRucXhr = null;
        verificacionRucClave = null;
        resultadoVerificacionRuc = null;
        ocultarDuplicadoRuc();
        if (botonConsultaRucActual && htmlOriginalConsultaRuc !== null) botonConsultaRucActual.html(htmlOriginalConsultaRuc);
        if (cancelar && consultaRucXhr) consultaRucXhr.abort();
        consultaRucXhr = null;
        botonConsultaRucActual = null;
        htmlOriginalConsultaRuc = null;
        sugerenciaRuc = null;
        $estadoRuc.text('');
        $vistaPreviaRuc.prop('hidden', true);
        $('#btnAplicarDatosRuc').prop('hidden', true);
        $('#detalleDireccionDesglosadaRuc').prop('hidden', true).prop('open', false);
        $('#detalleLocalesAnexosRuc').prop('hidden', true);
        $('#datosLocalesAnexosRuc').text('');
        actualizarAyudaRuc(edicionRuc);
    }

    function aplicarDatosRuc(datos, { sobrescribir = false } = {}) {
        const campos = { nombre: '#nombreInstitucion', direccion: '#direccionInstitucion' };
        Object.entries(campos).forEach(([clave, selector]) => {
            const valor = datos?.[clave];
            if (typeof valor !== 'string' || !valor.trim()) return;
            const campo = $(selector);
            if (sobrescribir || !campo.val().trim()) campo.val(valor);
        });
    }
    window.aplicarDatosRucInstitucion = aplicarDatosRuc;

    function consultarRuc(forzar = false) {
        if (!puedeAdministrarInstituciones || !window.consultaRucDisponible || consultaRucXhr) return;
        const ruc = $('#rucInstitucion').val().trim();
        if (!/^\d{11}$/.test(ruc)) {
            $estadoRuc.text('Ingrese un RUC de 11 dígitos para habilitar la consulta.');
            actualizarAyudaRuc(edicionRuc);
            return;
        }

        const version = ++versionConsultaRuc;
        sugerenciaRuc = null;
        $vistaPreviaRuc.prop('hidden', true);
        $('#btnAplicarDatosRuc').prop('hidden', true);
        $('#detalleLocalesAnexosRuc').prop('hidden', true);
        $estadoRuc.text('Consultando RUC…');
        $btnBuscarRuc.prop('disabled', true);
        $btnSincronizarRuc.prop('disabled', true);
        const boton = edicionRuc ? $btnSincronizarRuc : $btnBuscarRuc;
        const htmlOriginal = boton.html();
        botonConsultaRucActual = boton;
        htmlOriginalConsultaRuc = htmlOriginal;
        boton.html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Consultando…');

        consultaRucXhr = $.ajax({
            type: 'POST',
            url: window.urlConsultarRucInstitucion,
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            data: {
                ruc,
                forzar_actualizacion: forzar ? 1 : 0,
                ...(edicionRuc && $('#idInstitucion').val() ? { idInstitucion: $('#idInstitucion').val() } : {})
            }
        }).done(function (respuesta) {
            if (version !== versionConsultaRuc) return;
            if (respuesta?.estado === 'registro_existente') {
                resultadoVerificacionRuc = { clave: claveRucLocal(), respuesta };
                presentarDuplicadoRuc(respuesta);
                return;
            }
            if (respuesta?.estado !== 'encontrado' || !respuesta.datos) {
                $estadoRuc.text(`${respuesta?.mensaje || 'No se encontraron datos para este RUC.'}${pintarConsumoRuc(respuesta?.consumo)}`);
                return;
            }

            sugerenciaRuc = respuesta.datos;
            const datos = sugerenciaRuc;
            ocultarDuplicadoRuc();
            mostrarDatoRuc('#datoRucConsultado', datos.ruc || $('#rucInstitucion').val().trim());
            mostrarDatoRuc('#datoRazonSocialRuc', datos.nombre);
            mostrarDatoRuc('#datoTipoRuc', datos.tipo);
            mostrarDatoRuc('#datoEstadoRuc', datos.estado);
            mostrarDatoRuc('#datoCondicionRuc', datos.condicion);
            mostrarDatoRuc('#datoAgenteRetencionRuc', datos.esAgenteRetencion);
            mostrarDatoRuc('#datoBuenContribuyenteRuc', datos.esBuenContribuyente);
            mostrarDatoRuc('#datoDireccionRuc', datos.direccion);
            mostrarDatoRuc('#datoUbicacionRuc', [datos.distrito, datos.provincia, datos.departamento].filter(Boolean).join(', '));
            mostrarDatoRuc('#datoActividadEconomicaRuc', datos.actividadEconomica);
            mostrarDatoRuc('#datoNumeroTrabajadoresRuc', datos.numeroTrabajadores);
            mostrarDatoRuc('#datoTipoFacturacionRuc', datos.tipoFacturacion);
            mostrarDatoRuc('#datoTipoContabilidadRuc', datos.tipoContabilidad);
            mostrarDatoRuc('#datoComercioExteriorRuc', datos.comercioExterior);
            const camposDireccion = {
                ubigeo: '#datoUbigeoRuc', viaTipo: '#datoViaTipoRuc', viaNombre: '#datoViaNombreRuc',
                zonaCodigo: '#datoZonaCodigoRuc', zonaTipo: '#datoZonaTipoRuc', numero: '#datoNumeroRuc',
                interior: '#datoInteriorRuc', lote: '#datoLoteRuc', dpto: '#datoDptoRuc',
                manzana: '#datoManzanaRuc', kilometro: '#datoKilometroRuc'
            };
            const hayDetalleDireccion = Object.entries(camposDireccion)
                .map(([campo, selector]) => mostrarDatoRuc(selector, datos[campo]))
                .some(Boolean);
            $('#detalleDireccionDesglosadaRuc')
                .prop('hidden', !hayDetalleDireccion)
                .prop('open', false);
            const locales = Array.isArray(datos.localesAnexos) ? datos.localesAnexos : null;
            $('#detalleLocalesAnexosRuc').prop('hidden', !locales || locales.length === 0);
            if (locales && locales.length > 0) {
                $('#resumenLocalesAnexosRuc').text(`Locales anexos (${locales.length})`);
                $('#datosLocalesAnexosRuc').text(JSON.stringify(locales, null, 2));
            }
            ocultarSeccionesRucVacias();
            $vistaPreviaRuc.prop('hidden', false);
            const conflictos = ['nombre', 'direccion'].some(campo => {
                const actual = $(`#${campo}Institucion`).val()?.trim() || '';
                const nuevo = typeof datos[campo] === 'string' ? datos[campo].trim() : '';
                return !!actual && !!nuevo && actual !== nuevo;
            });
            $('#btnAplicarDatosRuc').prop('hidden', false);
            $estadoRuc.text(`${conflictos ? 'La consulta encontró datos distintos a los del formulario. Revise y confirme antes de reemplazarlos.' : 'Revise la vista previa y acepte aplicar nombre y dirección si desea usarlos.'}${pintarConsumoRuc(respuesta.consumo)}`);
        }).fail(function (xhr, estado) {
            if (estado === 'abort' || version !== versionConsultaRuc) return;
            const respuesta = xhr.responseJSON || {};
            const mensajes = {
                401: 'La sesión no está habilitada. Inicie sesión nuevamente.',
                403: 'No está autorizado para consultar este RUC.',
                419: 'La solicitud expiró. Recargue la página e inténtelo de nuevo.',
                422: 'Revise que el RUC tenga exactamente 11 dígitos.',
                429: 'Se alcanzó un límite de consultas. Puede continuar manualmente.',
                502: 'El servicio devolvió información incompleta. Puede continuar manualmente.',
                503: 'El servicio no está disponible o no está configurado. Puede continuar manualmente.',
                500: 'No se pudo completar la consulta. Puede continuar manualmente.'
            };
            $estadoRuc.text(`${respuesta.mensaje || mensajes[xhr.status] || 'No se pudo consultar el RUC. Puede continuar manualmente.'}${pintarConsumoRuc(respuesta.consumo)}`);
        }).always(function () {
            if (version !== versionConsultaRuc) return;
            consultaRucXhr = null;
            boton.html(htmlOriginal);
            botonConsultaRucActual = null;
            htmlOriginalConsultaRuc = null;
            actualizarAyudaRuc(edicionRuc);
        });
    }

    function iniciarConsultaRuc(forzar = false) {
        comprobarRucLocal({ forzar: true }).done(function (comprobacion) {
            if (comprobacion?.estado === 'registro_existente') {
                presentarDuplicadoRuc(comprobacion);
                return;
            }
            if (comprobacion?.estado !== 'no_registrado') return;
            consultarRuc(forzar);
        });
    }

    $btnBuscarRuc.on('click', () => iniciarConsultaRuc(!!sugerenciaRuc));
    $btnSincronizarRuc.on('click', () => iniciarConsultaRuc(true));

    $('#abrirInstitucionDuplicada').on('click', function () {
        const id = $(this).data('id');
        if (!id || !puedeAdministrarInstituciones) return;
        const hayCambios = ['#nombreInstitucion', '#direccionInstitucion', '#directorInstitucion', '#telefonoInstitucion', '#emailInstitucion', '#sitioWebInstitucion']
            .some(selector => $(selector).val().trim() !== '');
        if (hayCambios && !window.confirm('Se abrirá la institución existente. Se descartarán los datos ingresados en este formulario. ¿Desea continuar?')) return;
        abrirEdicionInstitucion(id);
    });
    $('#btnAplicarDatosRuc').on('click', function () {
        if (!sugerenciaRuc) return;
        const conflictos = ['nombre', 'direccion'].some(campo => {
            const actual = $(`#${campo}Institucion`).val()?.trim() || '';
            const nuevo = typeof sugerenciaRuc[campo] === 'string' ? sugerenciaRuc[campo].trim() : '';
            return !!actual && !!nuevo && actual !== nuevo;
        });
        if (conflictos && !window.confirm('Los campos con información distinta se reemplazarán por los datos consultados. ¿Desea continuar?')) return;
        aplicarDatosRuc(sugerenciaRuc, { sobrescribir: true });
        $(this).prop('hidden', true);
        $estadoRuc.text('Se aplicaron los datos consultados. Revise el formulario antes de guardar.');
    });

    $('#rucInstitucion').on('input', function () {
        const valor = this.value.replace(/\D/g, '').slice(0, 11);
        if (this.value !== valor) this.value = valor;
        limpiarEstadoRuc();
        programarComprobacionRucLocal();
    });
    function limpiarFormulario() {
        edicionRuc = false;
        limpiarEstadoRuc();
        actualizarAyudaRuc(false);
        $('#idInstitucion').val('');
        $('#rucInstitucion').val('');
        $('#nombreInstitucion').val('');
        $('#fundadoEnInstitucion').val('');
        $('#directorInstitucion').val('');
        $('#telefonoInstitucion').val('');
        $('#emailInstitucion').val('');
        $('#direccionInstitucion').val('');
        $('#sitioWebInstitucion').val('');
        actualizarAyudaRuc(false);
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarInstitucionLabel').text('Nueva institución');
        $('#subtituloInstitucionModal').text('Registre la identificación y los datos de contacto institucionales.');
    }

    $('#frmInstitucion').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idInstitucion').val();
        if (!puedeAdministrarInstituciones) {
            mostrarNotyf('error', 'Solo el Administrador puede modificar instituciones.');
            return;
        }
        const ruc = $('#rucInstitucion').val().trim();
        const nombre = $('#nombreInstitucion').val().trim();
        const fundadoEn = $('#fundadoEnInstitucion').val();
        const director = $('#directorInstitucion').val().trim();
        const telefono = $('#telefonoInstitucion').val().trim();
        const email = $('#emailInstitucion').val().trim();
        const direccion = $('#direccionInstitucion').val().trim();
        const sitioWeb = $('#sitioWebInstitucion').val().trim();

        if (!/^\d{11}$/.test(ruc)) {
            mostrarNotyf('warning', 'El RUC debe tener 11 dígitos.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre de la institución es obligatorio.');
            return;
        }

        const payload = {
            ruc,
            nombre,
            fundadoEn: fundadoEn || null,
            director: director || null,
            telefono: telefono || null,
            email: email || null,
            direccion: direccion || null,
            sitioWeb: sitioWeb || null,
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalInstitucion);
                limpiarFormulario();
                listarInstituciones();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar la institución.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    function abrirEdicionInstitucion(id) {
        if (!puedeAdministrarInstituciones || !id) return;
        $.get(window.urlObtenerId, { id_institucion: id }, function (response) {
            const institucion = response.institucion;
            edicionRuc = true;
            limpiarEstadoRuc();
            $('#idInstitucion').val(institucion.idInstitucion);
            $('#rucInstitucion').val(institucion.ruc || '');
            $('#nombreInstitucion').val(institucion.nombre || '');
            $('#fundadoEnInstitucion').val(institucion.fundadoEn || '');
            $('#directorInstitucion').val(institucion.director || '');
            $('#telefonoInstitucion').val(institucion.telefono || '');
            $('#emailInstitucion').val(institucion.email || '');
            $('#direccionInstitucion').val(institucion.direccion || '');
            $('#sitioWebInstitucion').val(institucion.sitioWeb || '');
            actualizarEtiquetaGuardar('Actualizar');
            actualizarAyudaRuc(true);
            $('#agregarInstitucionLabel').text('Editar institución');
            $('#subtituloInstitucionModal').text('Revise y actualice los datos institucionales.');
            modalInstitucion.show();
            programarComprobacionRucLocal();
        }).fail(function () {
            mostrarNotyf('error', 'No se pudo abrir la institución para actualizarla.');
        });
    }

    $('#listaInstituciones').on('click', '.btnEditar', function () { abrirEdicionInstitucion($(this).data('id')); });

    $('#listaInstituciones').on('click', '.btnVerInstitucion', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_institucion: id })
            .done(function (response) {
                const institucion = response?.institucion;
                if (!institucion) {
                    mostrarNotyf('error', 'No se pudo consultar el detalle de la institución.');
                    return;
                }
                const mostrar = (selector, valor) => $(selector).text(valor == null || valor === '' ? '—' : valor);
                mostrar('#detalleInstitucionNombre', institucion.nombre);
                mostrar('#detalleInstitucionRuc', institucion.ruc);
                mostrar('#detalleInstitucionFundacion', institucion.fundadoEn);
                mostrar('#detalleInstitucionDirector', institucion.director);
                mostrar('#detalleInstitucionTelefono', institucion.telefono);
                mostrar('#detalleInstitucionEmail', institucion.email);
                mostrar('#detalleInstitucionDireccion', institucion.direccion);
                mostrar('#detalleInstitucionWeb', institucion.sitioWeb);
                $('#detalleInstitucionEstado').html(TablaEstandar.badgeEstado(institucion.st_registro === true || institucion.st_registro === 1 || institucion.st_registro === '1' ? 'Activo' : 'Inactivo'));
                modalDetalleInstitucion.show();
            })
            .fail(function () {
                mostrarNotyf('error', 'No se pudo consultar el detalle de la institución.');
            });
    });

    $('#listaInstituciones').on('click', '.btnEliminar', function () {
        if (!puedeAdministrarInstituciones) return;
        const id = $(this).data('id');
        const activa = Number($(this).data('activo')) === 1;
        Mconfirmar(
            activa ? 'Desactivar institución' : 'Reactivar institución',
            activa ? '¿Deseas desactivar esta institución? Si era tu predeterminada, dejará de serlo.' : '¿Deseas reactivar esta institución?',
            function () {
                $.ajax({
                    type: 'POST',
                    url: window.urlEliminar,
                    data: { id_institucion: id, activar: activa ? 0 : 1 },
                    success: function (response) {
                        mostrarNotyf('success', response.men || 'Operación exitosa.');
                        listarInstituciones();
                    },
                    error: function (xhr) {
                        mostrarNotyf('error', xhr.responseJSON?.men || xhr.responseJSON?.message || 'No se pudo completar la operación.');
                    }
                });
            }
        );
    });

    function guardarPredeterminada(idInstitucion) {
        $.ajax({
            type: 'POST',
            url: window.urlPredeterminarInstitucion,
            data: { id_institucion: idInstitucion },
            success: function (response) {
                mostrarNotyf('success', response.men || 'Preferencia guardada.');
                listarInstituciones();
            },
            error: function (xhr) {
                mostrarNotyf('error', xhr.responseJSON?.message || xhr.responseJSON?.men || 'No se pudo guardar la preferencia.');
            }
        });
    }
    $('#listaInstituciones').on('click', '.btnPredeterminar', function () { guardarPredeterminada($(this).data('id')); });
    $('#listaInstituciones').on('click', '.btnQuitarPredeterminada', function () { guardarPredeterminada(''); });

    $('#agregarInstitucion').on('hidden.bs.modal', limpiarFormulario);
    actualizarAyudaRuc(false);
    listarInstituciones();
});
