$(document).ready(function () {
    function escaparHtml(valor) {
        return $('<div>').text(valor ?? '').html();
    }

    const puedeEditar = !!window.puedeEditar;
    const modalPersonal = new bootstrap.Modal(document.getElementById('agregarPersonal'));
    const btnNuevoPersonal = document.querySelector('[data-bs-target="#agregarPersonal"]');
    const $btnConsultarIdentidad = $('#btnConsultarIdentidad');
    const $btnSincronizarIdentidad = $('#btnSincronizarIdentidad');
    const $estadoConsultaIdentidad = $('#estadoConsultaIdentidad');
    const $sugerenciaIdentidad = $('#sugerenciaIdentidad');
    const $btnEditarIdentidad = $('#btnEditarIdentidad');
    const $badgeDatosConsultados = $('#badgeDatosConsultados');
    const $estadoProteccionIdentidad = $('#estadoProteccionIdentidad');
    let sugerenciaPendiente = null;
    let flujoConsultaIdentidad = null;
    let botonConsultaEnCurso = null;
    let identidadConsultada = false;
    let sugerenciaAplicada = false;
    let forzarActualizacionIdentidad = false;
    let codigoDocumentoAnterior = null;
    let verificacionDocumentoXhr = null;
    let verificacionDocumentoTimer = null;
    let verificacionDocumentoVersion = 0;
    let verificacionDocumentoClave = null;
    let resultadoVerificacionDocumento = null;
    let idRegistroDuplicadoPersonal = null;

    if (($btnConsultarIdentidad.length || $btnSincronizarIdentidad.length)
        && window.consultaIdentidadDisponible
        && window.crearFlujoConsultaIdentidad) {
        flujoConsultaIdentidad = window.crearFlujoConsultaIdentidad({
            solicitar: function (datos) {
                return $.ajax({
                    type: 'POST',
                    url: window.urlConsultarIdentidad,
                    dataType: 'json',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    data: datos
                });
            },
            alCambiarEstado: function (estado) {
                const $boton = botonConsultaEnCurso === 'sincronizar' ? $btnSincronizarIdentidad : $btnConsultarIdentidad;
                const $spinner = $boton.find('.spinner-border');
                const $icono = $boton.find('[data-consulta-icon]');
                const $etiqueta = $boton.find('[data-consulta-label]');
                if (estado.tipo === 'cargando') {
                    $boton.prop('disabled', true);
                    $spinner.prop('hidden', false);
                    $icono.prop('hidden', true);
                    $etiqueta.text('Consultando…');
                    $boton.attr('aria-label', 'Consultando documento');
                    $estadoConsultaIdentidad.text(documentoEnModoSimulado() ? 'Ejecutando simulación local…' : 'Consultando proveedor…');
                    return;
                }

                if (estado.tipo === 'respuesta') {
                    const respuesta = estado.respuesta || {};
                    actualizarAvisoConsumoIdentidad(respuesta.consumo);
                    if (respuesta.estado === 'sugerencia_disponible' && respuesta.sugerencia) {
                        ocultarDuplicadoDocumento();
                        sugerenciaPendiente = respuesta.sugerencia;
                        forzarActualizacionIdentidad = true;
                        $('#documentoSugeridoIdentidad').text($('#numeroDocumentoPersonal').val().trim());
                        $('#textoSugerenciaIdentidad').text(sugerenciaPendiente.nombre || '—');
                        $('#apellidosSugeridosIdentidad').text(sugerenciaPendiente.apellido || '—');
                        $('#etiquetaSugerenciaIdentidad').text(documentoEnModoSimulado()
                            ? 'Sugerencia ficticia (simulación local): '
                            : 'Sugerencia de Decolecta: ');
                        $sugerenciaIdentidad.prop('hidden', false);
                        $estadoConsultaIdentidad.text('Revise los datos antes de aplicarlos. No se guardarán hasta que envíe el formulario.');
                    } else if (respuesta.estado === 'documento_existente') {
                        resultadoVerificacionDocumento = { clave: claveDocumentoLocal(), respuesta };
                        presentarDuplicadoDocumento(respuesta);
                    } else {
                        sugerenciaPendiente = null;
                        $sugerenciaIdentidad.prop('hidden', true);
                        $estadoConsultaIdentidad.text(respuesta.mensaje || 'No hay una sugerencia disponible. Puede continuar manualmente.');
                    }
                } else if (estado.tipo === 'error') {
                    sugerenciaPendiente = null;
                    $sugerenciaIdentidad.prop('hidden', true);
                    const xhr = estado.error;
                    const respuesta = xhr?.responseJSON || {};
                    actualizarAvisoConsumoIdentidad(respuesta.consumo);
                    const status = xhr?.status;
                    const mensajes = {
                        401: 'La sesión ya no está habilitada. Inicie sesión nuevamente.',
                        403: 'No está autorizado para realizar esta consulta.',
                        422: 'Revise el documento y el contexto del programa. Puede continuar manualmente.',
                        429: 'Se alcanzó el límite de consultas. Puede continuar manualmente.',
                        500: 'No se pudo completar la consulta. Puede continuar manualmente.',
                        502: 'El servicio devolvió información incompleta. Puede continuar manualmente.',
                        503: 'El servicio no está disponible o no está configurado. Puede continuar manualmente.'
                    };
                    $estadoConsultaIdentidad.text(respuesta.mensaje || mensajes[status] || 'No se pudo consultar. Puede continuar manualmente.');
                } else if (estado.tipo === 'invalidada') {
                    sugerenciaPendiente = null;
                    $sugerenciaIdentidad.prop('hidden', true);
                    $estadoConsultaIdentidad.text('');
                }

                if (estado.tipo === 'finalizada' || estado.tipo === 'invalidada') {
                    const sincronizando = botonConsultaEnCurso === 'sincronizar';
                    $spinner.prop('hidden', true);
                    $icono.prop('hidden', false);
                    $etiqueta.text(sincronizando ? 'Sincronizar' : 'Buscar');
                    $boton.attr('aria-label', sincronizando ? 'Sincronizar identidad' : 'Consultar documento');
                    botonConsultaEnCurso = null;
                    actualizarBotonesConsultaIdentidad();
                }
            }
        });
    }

    function datosDocumentoValidos() {
        const tipo = $('#tipoDocumentoPersonal').val();
        const numero = $('#numeroDocumentoPersonal').val().trim().toUpperCase();
        if (!tipo || !numero || !/^[A-Z0-9][A-Z0-9.\/-]{0,29}$/.test(numero)) return false;
        const codigo = $('#tipoDocumentoPersonal option:selected').data('codigo');
        if (!Array.isArray(window.codigosConsultaIdentidad) || !window.codigosConsultaIdentidad.includes(codigo)) return false;
        return codigo !== 'DNI' || /^[0-9]{8}$/.test(numero);
    }

    function documentoLocalValido() {
        const codigo = $('#tipoDocumentoPersonal option:selected').data('codigo');
        const numero = $('#numeroDocumentoPersonal').val().trim().toUpperCase();
        if (!codigo || !numero) return false;
        return codigo === 'DNI' ? /^[0-9]{8}$/.test(numero) : /^[A-Z0-9][A-Z0-9.\/-]{0,29}$/.test(numero);
    }

    function claveDocumentoLocal() {
        return [$('#tipoDocumentoPersonal').val(), $('#numeroDocumentoPersonal').val().trim().toUpperCase(), $('#idPersonal').val() || ''].join('|');
    }

    function ocultarDuplicadoDocumento() {
        idRegistroDuplicadoPersonal = null;
        $('#duplicadoDocumentoPersonal').prop('hidden', true);
        $('#abrirRegistroDuplicadoPersonal').prop('hidden', true).removeData('id');
    }

    function presentarDuplicadoDocumento(respuesta) {
        const registro = respuesta?.registro;
        idRegistroDuplicadoPersonal = registro?.idPersonal || null;
        $('#mensajeDuplicadoDocumentoPersonal').text(registro?.etiqueta
            ? `${respuesta.mensaje} Registro: ${registro.etiqueta}.`
            : (respuesta?.mensaje || 'Este documento ya está registrado.'));
        $('#abrirRegistroDuplicadoPersonal')
            .prop('hidden', !idRegistroDuplicadoPersonal || !window.puedeEditarIdentidad)
            .data('id', idRegistroDuplicadoPersonal || '');
        $('#duplicadoDocumentoPersonal').prop('hidden', false);
        $estadoConsultaIdentidad.text('');
        $sugerenciaIdentidad.prop('hidden', true);
        sugerenciaPendiente = null;
    }

    function comprobarDocumentoLocal({ forzar = false, silencioso = false } = {}) {
        if (!documentoLocalValido() || !window.urlComprobarDocumentoPersonal) {
            verificacionDocumentoVersion++;
            if (verificacionDocumentoTimer) window.clearTimeout(verificacionDocumentoTimer);
            verificacionDocumentoXhr?.abort();
            verificacionDocumentoXhr = null;
            verificacionDocumentoClave = null;
            resultadoVerificacionDocumento = null;
            ocultarDuplicadoDocumento();
            actualizarBotonesConsultaIdentidad();
            return $.Deferred().resolve({ estado: 'documento_invalido' }).promise();
        }

        const clave = claveDocumentoLocal();
        if (!forzar && resultadoVerificacionDocumento?.clave === clave) {
            return $.Deferred().resolve(resultadoVerificacionDocumento.respuesta).promise();
        }
        if (verificacionDocumentoXhr && verificacionDocumentoClave === clave) return verificacionDocumentoXhr;

        verificacionDocumentoXhr?.abort();
        const version = ++verificacionDocumentoVersion;
        verificacionDocumentoClave = clave;
        resultadoVerificacionDocumento = null;
        ocultarDuplicadoDocumento();
        if (!silencioso) $estadoConsultaIdentidad.text('Comprobando el documento en los registros locales…');
        actualizarBotonesConsultaIdentidad();

        const datos = {
            idTipoDocumento: $('#tipoDocumentoPersonal').val(),
            numeroDocumento: $('#numeroDocumentoPersonal').val().trim().toUpperCase()
        };
        if ($('#idPersonal').val() && window.puedeEditarIdentidad) datos.idPersonal = $('#idPersonal').val();

        const xhr = $.ajax({
            type: 'POST',
            url: window.urlComprobarDocumentoPersonal,
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            data: datos
        }).done(function (respuesta) {
            if (version !== verificacionDocumentoVersion || clave !== claveDocumentoLocal()) return;
            resultadoVerificacionDocumento = { clave, respuesta };
            if (respuesta?.estado === 'documento_existente') presentarDuplicadoDocumento(respuesta);
            else if (!silencioso) $estadoConsultaIdentidad.text('Documento disponible para continuar.');
        }).fail(function (xhr, estado) {
            if (estado === 'abort' || version !== verificacionDocumentoVersion) return;
            resultadoVerificacionDocumento = { clave, respuesta: { estado: 'error' } };
            if (!silencioso) $estadoConsultaIdentidad.text(xhr.responseJSON?.message || 'No se pudo verificar el documento localmente. La consulta externa no se iniciará.');
        }).always(function () {
            if (version !== verificacionDocumentoVersion) return;
            verificacionDocumentoXhr = null;
            actualizarBotonesConsultaIdentidad();
        });
        verificacionDocumentoXhr = xhr;
        return xhr;
    }

    function programarComprobacionDocumentoLocal() {
        if (verificacionDocumentoTimer) window.clearTimeout(verificacionDocumentoTimer);
        if (!documentoLocalValido()) {
            comprobarDocumentoLocal({ silencioso: true });
            return;
        }
        verificacionDocumentoTimer = window.setTimeout(() => comprobarDocumentoLocal({ silencioso: true }), 300);
    }

    function documentoEnModoSimulado() {
        const codigo = $('#tipoDocumentoPersonal option:selected').data('codigo');
        return !!window.modosConsultaIdentidad?.[codigo];
    }

    function programaConsultaSeleccionado() {
        if (!window.esCoordinadorPersonal) return null;
        const $selector = $('#programaConsultaIdentidad');
        if ($selector.length) return $selector.val() || null;
        const programas = Array.isArray(window.programasConsultaIdentidad) ? window.programasConsultaIdentidad : [];
        return programas.length === 1 ? String(programas[0].id) : null;
    }

    function establecerIdentidadBloqueada(bloqueada, consultada = false) {
        $('#nombrePersonal, #apellidoPersonal, #numeroDocumentoPersonal').prop('readonly', bloqueada);
        $('#tipoDocumentoPersonal').prop('disabled', bloqueada);
        identidadConsultada = bloqueada && consultada;
        $badgeDatosConsultados.prop('hidden', !identidadConsultada);

        const esAlta = !$('#idPersonal').val();
        const puedeDesbloquear = esAlta
            ? !!window.puedeCrearPersonal
            : !!window.puedeEditarIdentidad;
        $btnEditarIdentidad.prop('hidden', !bloqueada || !puedeDesbloquear);
        $estadoProteccionIdentidad.text(bloqueada ? 'Identidad protegida. Use “Editar identidad” para modificarla.' : '');
    }

    function actualizarBotonesConsultaIdentidad() {
        const esAlta = !$('#idPersonal').val();
        const tieneContexto = !window.esCoordinadorPersonal || !!programaConsultaSeleccionado();
        const disponibleAlta = !!window.consultaIdentidadDisponible && esAlta;
        const disponibleEdicion = !!window.puedeSincronizarIdentidad && !esAlta;
        const consultaPendiente = !!flujoConsultaIdentidad?.estaPendiente();
        const esDni = $('#tipoDocumentoPersonal option:selected').data('codigo') === 'DNI';
        const verificacionPendiente = !!verificacionDocumentoXhr;
        const duplicado = resultadoVerificacionDocumento?.clave === claveDocumentoLocal()
            && resultadoVerificacionDocumento?.respuesta?.estado === 'documento_existente';
        const verificacionNoConcluida = documentoLocalValido()
            && resultadoVerificacionDocumento?.clave !== claveDocumentoLocal();
        const verificacionFallida = resultadoVerificacionDocumento?.clave === claveDocumentoLocal()
            && resultadoVerificacionDocumento?.respuesta?.estado !== 'no_registrado';

        $('#consultaIdentidadPanel').prop('hidden', !disponibleAlta && !disponibleEdicion);
        $('#avisoSimulacionIdentidad').prop('hidden', !disponibleAlta || !documentoEnModoSimulado());
        $btnConsultarIdentidad.prop('hidden', !disponibleAlta || !esDni);
        $btnConsultarIdentidad.prop('disabled', !disponibleAlta || !esDni || !tieneContexto || !datosDocumentoValidos() || consultaPendiente || verificacionPendiente || duplicado || verificacionNoConcluida || verificacionFallida);
        $btnSincronizarIdentidad.prop('hidden', !disponibleEdicion || !esDni);
        $btnSincronizarIdentidad.prop('disabled', !disponibleEdicion || !esDni || !datosDocumentoValidos() || consultaPendiente || verificacionPendiente || duplicado || verificacionNoConcluida || verificacionFallida);

        const accionVisible = [$btnConsultarIdentidad, $btnSincronizarIdentidad]
            .some($boton => $boton.length > 0 && !$boton.prop('hidden'));
        $('#numeroDocumentoPersonal').closest('.input-group')
            .toggleClass('campo-icono--consulta-visible', accionVisible);
    }

    function actualizarAvisoConsumoIdentidad(consumo) {
        const $aviso = $('#estadoConsumoConsulta');
        if (!consumo) {
            $aviso.text('');
            return;
        }

        const llamadas = Number(consumo.consultas_proveedor || 0);
        if (consumo.limite_interno > 0) {
            const advertencia = consumo.advertencia ? ' Se está acercando al límite interno configurado.' : '';
            $aviso.text(`Uso interno: ${llamadas} intentos enviados al proveedor este mes; quedan ${Number(consumo.restantes_internos || 0)} del límite interno configurado.${advertencia}`);
        } else {
            $aviso.text(`Uso interno: ${llamadas} intentos enviados al proveedor este mes.`);
        }
    }

    function actualizarAyudaTipoDocumento() {
        const $tipo = $('#tipoDocumentoPersonal option:selected');
        const codigo = $tipo.data('codigo') || null;
        const $numero = $('#numeroDocumentoPersonal');
        const $aviso = $('#avisoDocumentoManual');

        if (codigoDocumentoAnterior !== null && codigo !== codigoDocumentoAnterior && sugerenciaAplicada) {
            $('#nombrePersonal, #apellidoPersonal').val('');
            sugerenciaAplicada = false;
            establecerIdentidadBloqueada(false);
            $badgeDatosConsultados.prop('hidden', true);
            $estadoConsultaIdentidad.text('Cambió el tipo de documento. Ingrese nuevamente los datos de identidad.');
        }
        codigoDocumentoAnterior = codigo;

        const esDni = codigo === 'DNI';
        $numero.attr('inputmode', esDni ? 'numeric' : 'text').attr('maxlength', esDni ? '8' : '30');
        $numero.attr('placeholder', esDni ? '8 dígitos' : 'Documento');
        const ayudaFormato = codigo === 'DNI'
            ? 'DNI: exactamente 8 dígitos numéricos.'
            : ['CE', 'PASAPORTE'].includes(codigo)
                ? `${String($tipo.text() || 'Documento').trim()}: 1–30 caracteres; A–Z y 0–9, empezando con letra o número; admite punto, guion o barra.`
                : 'Seleccione un tipo de documento para ver el formato admitido.';
        $('#ayudaFormatoDocumentoPersonal').text(ayudaFormato);
        if (esDni) {
            const soloDigitos = $numero.val().replace(/\D/g, '').slice(0, 8);
            if ($numero.val() !== soloDigitos) $numero.val(soloDigitos);
        }

        const simulado = documentoEnModoSimulado();
        const consultaDisponible = !!window.consultaIdentidadDisponible;
        if (codigo && (!esDni || !consultaDisponible) && !simulado) {
            const nombreTipo = String($tipo.text() || 'este documento').trim();
            $aviso.text(esDni
                ? 'La consulta automática de DNI no está disponible ahora. Ingrese los nombres y apellidos manualmente.'
                : `No hay consulta automática para ${nombreTipo}. Complete los datos de identidad manualmente.`);
            $aviso.prop('hidden', false);
        } else {
            $aviso.text('').prop('hidden', true);
        }

        actualizarBotonesConsultaIdentidad();
        programarComprobacionDocumentoLocal();
    }

    if (btnNuevoPersonal) {
        btnNuevoPersonal.style.display = puedeEditar ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarPersonal');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const $contenedorPersonal = $('#personalDataTableShell');
    const $estadoListaPersonal = $('#estadoTablaPersonal');
    const $mensajeListaPersonal = $('#mensajeTablaPersonal');
    const $reintentarListaPersonal = $('#reintentarTablaPersonal');

    function actualizarEstadoListaPersonal(estado, contexto = {}) {
        $estadoListaPersonal.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaPersonal.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaPersonal.prop('hidden', estado !== 'error');
        $contenedorPersonal.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaPersonal.addClass('is-loading');
            $mensajeListaPersonal.text(contexto.tieneFilas ? 'Actualizando personal…' : 'Cargando personal…');
        } else if (estado === 'empty') {
            $estadoListaPersonal.addClass('is-empty');
            $mensajeListaPersonal.text('No hay registros de personal disponibles.');
        } else if (estado === 'error') {
            $estadoListaPersonal.addClass('is-error');
            $mensajeListaPersonal.text(contexto.tieneFilas
                ? 'No se pudo actualizar el personal. Se conservan los datos anteriores.'
                : 'No se pudo cargar el personal. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaPersonal.prop('hidden', true);
            $mensajeListaPersonal.text('');
        }
    }

    const estaActivo = valor => valor === true || valor === 1 || valor === '1';
    const controladorCargaPersonal = crearControladorCargaDataTable(actualizarEstadoListaPersonal);
    const table = crearDataTable('#dtPersonal', {
        order: [[4, 'asc'], [0, 'desc']],
        autoWidth: false,
        initComplete: function () { document.querySelector('#personalDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar personal'); },
        language: { emptyTable: '' },
        exportacion: {
            formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'],
            columnas: [0, 1, 2, 3, 4]
        },
        columns: [
            { data: 'idPersonal', className: 'col-centro col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + escaparHtml(data) + '</span>' : data;
            } },
            { data: 'apellido', className: 'col-principal', render: function (data, type, row) {
                const nombreCompleto = `${row.apellido || ''} ${row.nombre || ''}`.trim() || 'Sin nombre';
                if (type !== 'display') return escaparHtml(nombreCompleto);
                return '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="usuario-avatar" aria-hidden="true">' + escaparHtml(nombreCompleto.charAt(0)) + '</span><span class="tabla-texto">' + escaparHtml(nombreCompleto) + '</span></span>';
            } },
            { data: 'documento', className: 'col-documento', render: function (data) {
                if (!data) return '<span class="texto-suave">Sin documento</span>';
                return escaparHtml(`${data.nombre || data.codigo}: ${data.numero || ''}`);
            } },
            { data: 'email', className: 'col-email', render: function (data) { return data ? escaparHtml(data) : '<span class="texto-suave">Sin correo</span>'; } },
            { data: 'st_registro', className: 'col-centro col-estado', render: function (data, type) {
                const activo = estaActivo(data);
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idPersonal', orderable: false, className: 'col-centro col-acciones', render: function (id, type, row) {
                const activo = estaActivo(row.st_registro);
                const botones = [TablaEstandar.boton({ id, clase: 'btnDetalle', icono: 'eye', texto: 'Ver detalle', variante: 'ver' })];
                if (!puedeEditar) return TablaEstandar.grupo(botones);

                botones.push(TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: 'Editar', variante: 'editar',
                    motivo: row.puede_editar !== true ? 'No tiene permiso para editar a esta persona' : (activo ? '' : 'Active el registro para editarlo') }));
                botones.push(TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activo ? 'x-circle' : 'check-circle', texto: activo ? 'Desactivar' : 'Activar',
                    variante: activo ? 'desactivar' : 'activar', motivo: row.puede_desactivar !== true ? 'No tiene permiso para cambiar su estado' : '' }));

                return TablaEstandar.grupo(botones);
            } }
        ]
    });
    TablaEstandar.plegable(table, document.getElementById('personalDataTableShell'),
        [[3, 900, 'Email'], [2, 760, 'Documento'], [0, 640, 'ID'], [4, 480, 'Estado']]);

    const filtroDocumento = document.getElementById('filtroDocumentoPersonal');
    const filtroEstado = document.getElementById('filtroEstadoPersonal');
    const limpiarFiltros = document.getElementById('limpiarFiltrosPersonal');
    const tipoDeDocumento = fila => fila.documento ? (fila.documento.nombre || fila.documento.codigo) : 'Sin documento';

    function aplicarFiltros() {
        table.column(2).search(crearFiltroExactoDataTable(filtroDocumento.value, tipoDeDocumento));
        table.column(4).search(crearFiltroExactoDataTable(filtroEstado.value, fila => estaActivo(fila.st_registro) ? 'activo' : 'inactivo'));
        table.draw();
        limpiarFiltros.hidden = !filtroDocumento.value && !filtroEstado.value;
    }

    function llenarFiltroDocumento(personal) {
        const elegido = filtroDocumento.value;
        const tipos = [...new Set(personal.map(tipoDeDocumento))].sort();
        filtroDocumento.replaceChildren(new Option('Todos los documentos', ''), ...tipos.map(nombre => new Option(nombre, nombre)));
        filtroDocumento.value = tipos.includes(elegido) ? elegido : '';
        aplicarFiltros();
    }

    filtroDocumento.addEventListener('change', aplicarFiltros);
    filtroEstado.addEventListener('change', aplicarFiltros);
    limpiarFiltros.addEventListener('click', () => { filtroDocumento.value = ''; filtroEstado.value = ''; table.search(''); aplicarFiltros(); });

    function listarPersonales() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaPersonal.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaPersonal.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const filas = response.listar;
                if (!controladorCargaPersonal.completar(idSolicitud, filas.length > 0)) return;
                table.clear().rows.add(filas).draw(false);
                llenarFiltroDocumento(filas);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaPersonal.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaPersonal.on('click', listarPersonales);

    // Mismo patrón que Usuarios: el título dice si se crea o se edita.
    function rotularPersonal(esNuevo) {
        $('#agregarPersonalLabel').text(esNuevo ? 'Nuevo personal' : 'Editar personal');
        $('#subtituloPersonal').text(esNuevo ? 'Identidad y contacto de la persona.' : 'Cambie lo necesario y guarde.');
        $('#iconoModalPersonal').attr('class', 'bi ' + (esNuevo ? 'bi-person-plus' : 'bi-pencil-square'));
        $('#textoGuardarPersonal').text(esNuevo ? 'Guardar' : 'Guardar cambios');
    }

    function abrirEdicionPersonal(id) {
        if (!window.puedeEditarIdentidad || !id) return;
        $.get(window.urlObtenerId, { id_personal: id }, function (response) {
            const personal = response.personal;
            flujoConsultaIdentidad?.cerrar();
            verificacionDocumentoXhr?.abort();
            resultadoVerificacionDocumento = null;
            verificacionDocumentoClave = null;
            ocultarDuplicadoDocumento();
            $('#idPersonal').val(personal.idPersonal);
            $('#apellidoPersonal').val(personal.apellido || '');
            $('#nombrePersonal').val(personal.nombre || '');
            $('#tipoDocumentoPersonal').val(personal.documento?.idTipoDocumento || '');
            $('#numeroDocumentoPersonal').val(personal.documento?.numero || '');
            $('#telefonoPersonal').val(personal.telefono || '');
            $('#emailPersonal').val(personal.email || '');
            $('#direccionPersonal').val(personal.direccion || '');
            rotularPersonal(false);
            establecerIdentidadBloqueada(true);
            actualizarAyudaTipoDocumento();
            actualizarBotonesConsultaIdentidad();
            modalPersonal.show();
        }).fail(function (xhr) {
            const mensaje = xhr.responseJSON?.message || 'No se pudieron cargar los datos para editar este personal.';
            mostrarNotyf('error', mensaje);
        });
    }

    function limpiarFormulario() {
        flujoConsultaIdentidad?.cerrar();
        if (verificacionDocumentoTimer) window.clearTimeout(verificacionDocumentoTimer);
        verificacionDocumentoXhr?.abort();
        verificacionDocumentoXhr = null;
        verificacionDocumentoVersion++;
        verificacionDocumentoClave = null;
        resultadoVerificacionDocumento = null;
        ocultarDuplicadoDocumento();
        $('#idPersonal').val('');
        $('#apellidoPersonal').val('');
        $('#nombrePersonal').val('');
        $('#tipoDocumentoPersonal').val('');
        $('#numeroDocumentoPersonal').val('');
        $('#telefonoPersonal').val('');
        $('#emailPersonal').val('');
        $('#direccionPersonal').val('');
        rotularPersonal(true);
        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        $estadoConsultaIdentidad.text('');
        actualizarAvisoConsumoIdentidad(null);
        sugerenciaAplicada = false;
        forzarActualizacionIdentidad = false;
        codigoDocumentoAnterior = null;
        establecerIdentidadBloqueada(false);
        actualizarAyudaTipoDocumento();
    }

    $('#tipoDocumentoPersonal').on('change', function () {
        flujoConsultaIdentidad?.invalidar();
        forzarActualizacionIdentidad = false;
        actualizarAyudaTipoDocumento();
    });

    $('#numeroDocumentoPersonal').on('input change', function () {
        if ($('#tipoDocumentoPersonal option:selected').data('codigo') === 'DNI') {
            this.value = this.value.replace(/\D/g, '').slice(0, 8);
        }
        flujoConsultaIdentidad?.invalidar();
        forzarActualizacionIdentidad = false;
        actualizarBotonesConsultaIdentidad();
        programarComprobacionDocumentoLocal();
    });

    $('#programaConsultaIdentidad').on('input change', function () {
        flujoConsultaIdentidad?.invalidar();
        actualizarBotonesConsultaIdentidad();
    });

    $('#agregarPersonal').on('show.bs.modal', function () {
        flujoConsultaIdentidad?.abrir();
        actualizarAyudaTipoDocumento();
    });

    $btnConsultarIdentidad.on('click', function () {
        if (!flujoConsultaIdentidad || $('#idPersonal').val() || !datosDocumentoValidos()) return;
        comprobarDocumentoLocal({ forzar: true }).done(function (comprobacion) {
            if (comprobacion?.estado !== 'no_registrado') {
                if (comprobacion?.estado === 'documento_existente') presentarDuplicadoDocumento(comprobacion);
                return;
            }
            const datos = {
                idTipoDocumento: $('#tipoDocumentoPersonal').val(),
                numeroDocumento: $('#numeroDocumentoPersonal').val().trim().toUpperCase(),
                forzar_actualizacion: forzarActualizacionIdentidad ? 1 : 0
            };
            if (window.esCoordinadorPersonal) {
                const idProgramaEstudio = programaConsultaSeleccionado();
                if (!idProgramaEstudio) return;
                datos.idProgramaEstudio = idProgramaEstudio;
            }
            botonConsultaEnCurso = 'alta';
            flujoConsultaIdentidad.consultar(datos);
        });
    });

    $btnSincronizarIdentidad.on('click', function () {
        if (!flujoConsultaIdentidad || !window.puedeSincronizarIdentidad || !$('#idPersonal').val() || !datosDocumentoValidos()) return;
        comprobarDocumentoLocal({ forzar: true }).done(function (comprobacion) {
            if (comprobacion?.estado !== 'no_registrado') {
                if (comprobacion?.estado === 'documento_existente') presentarDuplicadoDocumento(comprobacion);
                return;
            }
            botonConsultaEnCurso = 'sincronizar';
            flujoConsultaIdentidad.consultar({
                idPersonal: $('#idPersonal').val(),
                idTipoDocumento: $('#tipoDocumentoPersonal').val(),
                numeroDocumento: $('#numeroDocumentoPersonal').val().trim().toUpperCase(),
                forzar_actualizacion: 1
            });
        });
    });

    $('#abrirRegistroDuplicadoPersonal').on('click', function () {
        const id = $(this).data('id');
        if (!id || !window.puedeEditarIdentidad) return;
        const hayCambios = ['#apellidoPersonal', '#nombrePersonal', '#telefonoPersonal', '#emailPersonal', '#direccionPersonal']
            .some(selector => $(selector).val().trim() !== '');
        if (hayCambios && !window.confirm('Se abrirá el registro existente. Se descartarán los datos ingresados en este formulario. ¿Desea continuar?')) return;
        abrirEdicionPersonal(id);
    });

    $btnEditarIdentidad.on('click', function () {
        const esAlta = !$('#idPersonal').val();
        if (esAlta ? !window.puedeCrearPersonal : !window.puedeEditarIdentidad) return;
        if (!window.confirm('Se desbloquearán tipo y número de documento, nombres y apellidos para editarlos. ¿Desea continuar?')) return;

        establecerIdentidadBloqueada(false);
        $estadoConsultaIdentidad.text('Puede editar la identidad. Revise los datos antes de guardar.');
        actualizarBotonesConsultaIdentidad();
    });

    $('#btnAplicarSugerenciaIdentidad').on('click', function () {
        if (!sugerenciaPendiente) return;
        const aplicada = window.crearFlujoConsultaIdentidad.aplicarSugerencia(
            sugerenciaPendiente,
            {
                nombre: $('#nombrePersonal').val(),
                apellido: $('#apellidoPersonal').val(),
            },
            function (datos) {
                return window.confirm(
                    `La sugerencia reemplazará los nombres actuales (${datos.nombreActual || 'vacío'}; ${datos.apellidoActual || 'vacío'}) `
                    + `por (${datos.nombreSugerido}; ${datos.apellidoSugerido}). ¿Desea reemplazarlos?`
                );
            },
            function (datos) {
                $('#nombrePersonal').val(datos.nombre);
                $('#apellidoPersonal').val(datos.apellido);
            }
        );
        if (!aplicada) return;

        sugerenciaAplicada = true;
        forzarActualizacionIdentidad = true;
        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        establecerIdentidadBloqueada(true, true);
        $estadoConsultaIdentidad.text('Sugerencia aplicada al formulario. Revise los datos antes de guardar.');
        actualizarBotonesConsultaIdentidad();
    });

    $('#btnDescartarSugerenciaIdentidad').on('click', function () {
        sugerenciaPendiente = null;
        $sugerenciaIdentidad.prop('hidden', true);
        $estadoConsultaIdentidad.text('Sugerencia descartada. Puede continuar manualmente.');
    });

    $('#frmPersonal').on('submit', function (e) {
        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        e.preventDefault();
        const id = $('#idPersonal').val();
        if (id && !window.puedeEditarIdentidad) {
            mostrarNotyf('error', 'Solo AdministraciÃ³n puede editar registros de Personal.');
            return;
        }
        const apellido = $('#apellidoPersonal').val().trim();
        const nombre = $('#nombrePersonal').val().trim();
        const idTipoDocumento = $('#tipoDocumentoPersonal').val();
        const numeroDocumento = $('#numeroDocumentoPersonal').val().trim();
        const telefono = $('#telefonoPersonal').val().trim();
        const email = $('#emailPersonal').val().trim();
        const direccion = $('#direccionPersonal').val().trim();

        if (!apellido) {
            mostrarNotyf('warning', 'El apellido es obligatorio.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre es obligatorio.');
            return;
        }

        if ((idTipoDocumento && !numeroDocumento) || (!idTipoDocumento && numeroDocumento)) {
            mostrarNotyf('warning', 'Seleccione el tipo e ingrese el número, o deje ambos campos vacíos.');
            return;
        }

        const codigoDocumento = $('#tipoDocumentoPersonal option:selected').data('codigo');
        if (codigoDocumento === 'DNI' && !/^[0-9]{8}$/.test(numeroDocumento)) {
            mostrarNotyf('warning', 'El DNI debe contener exactamente 8 dígitos.');
            return;
        }

        const payload = {
            apellido,
            nombre,
            idTipoDocumento: idTipoDocumento || null,
            numeroDocumento: numeroDocumento || null,
            telefono: telefono || null,
            email: email || null,
            direccion: direccion || null
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalPersonal);
                limpiarFormulario();
                listarPersonales();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el personal.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#dtPersonal tbody').on('click', '.btnDetalle', function () {
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_personal: id }, function (response) {
            const personal = response.personal || {};
            $('#detallePersonalNombre').text([personal.apellido, personal.nombre].filter(Boolean).join(' ') || 'Sin nombre');
            const documento = personal.documento;
            $('#detallePersonalDocumento').text(documento ? `${documento.nombre || documento.codigo}: ${documento.numero}` : 'Sin documento');
            $('#detallePersonalEmail').text(personal.email || 'Sin correo');
            $('#detallePersonalTelefono').text(personal.telefono || 'Sin teléfono');
            $('#detallePersonalDireccion').text(personal.direccion || 'Sin dirección');
            $('#detallePersonalEstado').text(personal.st_registro ? 'Activo' : 'Inactivo')
                .removeClass('status-pill--success status-pill--danger').addClass(personal.st_registro ? 'status-pill--success' : 'status-pill--danger');
            new bootstrap.Modal(document.getElementById('detallePersonal')).show();
        }).fail(function () {
            mostrarNotyf('error', 'No se pudieron cargar los detalles del personal.');
        });
    });

    $('#dtPersonal tbody').on('click', '.btnEditar', function () { abrirEdicionPersonal($(this).data('id')); });

    $('#dtPersonal tbody').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        Mconfirmar('Cambiar estado del personal', '¿Deseas cambiar el estado de este registro? Si lo desactivas, también se desactivará su usuario vinculado.', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_personal: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Estado del personal actualizado.');
                    listarPersonales();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarPersonal').on('show.bs.modal', function () { rotularPersonal(!$('#idPersonal').val()); });
    $('#agregarPersonal').on('hidden.bs.modal', limpiarFormulario);
    listarPersonales();
    actualizarBotonesConsultaIdentidad();
});
