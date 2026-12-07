$(document).ready(function () {
    const puedeEditar = !!window.puedeEditar;
    const puedeCrearPrograma = !!window.puedeCrearPrograma;
    const actualizarEtiquetaGuardar = texto => {
        const etiqueta = $('#btnGuardarProgramaEstudio').find('[data-submit-label]');
        if (etiqueta.length) etiqueta.text(texto);
        else $('#btnGuardarProgramaEstudio').text(texto);
    };
    const modalProgramaEstudio = new bootstrap.Modal(document.getElementById('agregarProgramaEstudio'));
    const modalDetallePrograma = bootstrap.Modal.getOrCreateInstance('#detallePrograma');
    const btnNuevoPrograma = document.querySelector('[data-bs-target="#agregarProgramaEstudio"]');

    if (btnNuevoPrograma) {
        btnNuevoPrograma.style.display = puedeCrearPrograma ? '' : 'none';
    }

    if (!puedeEditar) {
        const modalEl = document.getElementById('agregarProgramaEstudio');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function (event) {
                event.preventDefault();
                mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            });
        }
    }
    const escaparHtml = valor => String(valor ?? '').replace(/[&<>"']/g, caracter => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter]);
    const listaProgramas = crearListadoTarjetas('#listaProgramasEstudio', {
        cargar: () => $.get(window.urlListar),
        extraer: respuesta => respuesta?.listar,
        mensajeCarga: 'Cargando programas de estudio…',
        mensajeActualizacion: 'Actualizando programas…',
        mensajeError: 'No se pudieron cargar los programas. Compruebe la conexión e inténtelo nuevamente.',
        mensajeErrorConDatos: 'No se pudieron actualizar los programas. Se conservan los registros anteriores.',
        textoBusqueda: programa => [
            programa.idProgramaEstudio, programa.nombre, programa.institucion?.nombre,
            programa.coordinadorArea?.nombre, programa.coordinadorArea?.apellido,
            programa.asistenteAreaT1?.nombre, programa.asistenteAreaT1?.apellido,
            programa.asistenteAreaT2?.nombre, programa.asistenteAreaT2?.apellido,
            ...(programa.salas || []).flatMap(sala => [sala.nombre, ...(sala.bienes || []).map(bien => bien.descripcion)]),
            programa.st_registro ? 'activo' : 'inactivo'
        ].join(' '),
        despuesDeCargar: programas => {
            const filtroInstitucion = $('#listaProgramasEstudioFiltro0');
            const seleccionada = filtroInstitucion.val() || '';
            const instituciones = new Map(programas
                .filter(programa => programa.institucion?.idInstitucion && programa.institucion?.nombre)
                .map(programa => [String(programa.institucion.idInstitucion), programa.institucion.nombre]));
            filtroInstitucion.empty().append($('<option>', { value: '', text: 'Todas las instituciones' }));
            instituciones.forEach((nombre, id) => filtroInstitucion.append($('<option>', { value: id, text: nombre })));
            if (seleccionada && !instituciones.has(String(seleccionada))) {
                filtroInstitucion.append($('<option>', { value: seleccionada, text: 'Institución seleccionada' }));
            }
            filtroInstitucion.val(seleccionada);

            const filtroEstado = $('#listaProgramasEstudioFiltro1');
            const estadoSeleccionado = filtroEstado.val() || '';
            filtroEstado.empty()
                .append($('<option>', { value: '', text: 'Todos los estados' }))
                .append($('<option>', { value: 'true', text: 'Activos' }))
                .append($('<option>', { value: 'false', text: 'Inactivos' }))
                .val(estadoSeleccionado);
        },
        renderizar: programa => {
            const id = Number(programa.idProgramaEstudio);
            const activo = programa.st_registro === true || programa.st_registro === 1 || programa.st_registro === '1';
            const coordinador = programa.coordinadorArea || programa.coordinador_area;
            const asistenteT1 = programa.asistenteAreaT1 || programa.asistente_area_t1;
            const asistenteT2 = programa.asistenteAreaT2 || programa.asistente_area_t2;
            const nombrePersona = persona => persona ? `${persona.apellido || ''} ${persona.nombre || ''}`.trim() || 'Sin asignar' : 'Sin asignar';
            const totalSalas = Number(programa.salas_count || 0);
            const totalBienes = Number(programa.bienes_count || 0);
            const ver = TablaEstandar.boton({ id, clase: 'btnVerPrograma', icono: 'eye', texto: `Ver detalle del programa ${id}`, variante: 'ver' });
            const acciones = !puedeEditar ? TablaEstandar.grupo([ver]) : TablaEstandar.grupo([
                ver,
                activo ? TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: `Editar programa ${id}`, variante: 'editar' }) : '',
                TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activo ? 'x-circle' : 'check-circle', texto: `${activo ? 'Desactivar' : 'Reactivar'} programa ${id}`, variante: activo ? 'desactivar' : 'activar', datos: { activo: activo ? 1 : 0 } })
            ].filter(Boolean));
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Programa · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(programa.nombre || 'Sin nombre')}</h5></div>${TablaEstandar.badgeEstado(activo ? 'Activo' : 'Inactivo')}</div>
                <div class="organizacion-card__details">
                    <div class="organizacion-card__detail"><i class="bi bi-bank" aria-hidden="true"></i><span><small>Institución</small><br>${escaparHtml(programa.institucion?.nombre || 'No asignada')}</span></div>
                    <div class="organizacion-card__detail"><i class="bi bi-person-badge" aria-hidden="true"></i><span><small>Coordinador</small><br>${escaparHtml(nombrePersona(coordinador))}</span></div>
                    <div class="organizacion-card__detail"><i class="bi bi-people" aria-hidden="true"></i><span><small>Asistentes T1 / T2</small><br>${escaparHtml(nombrePersona(asistenteT1))} / ${escaparHtml(nombrePersona(asistenteT2))}</span></div>
                </div>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts" aria-label="Recursos relacionados del programa"><span class="organizacion-card__count"><i class="bi bi-door-open" aria-hidden="true"></i>${totalSalas} ${totalSalas === 1 ? 'sala' : 'salas'}</span><span class="organizacion-card__count"><i class="bi bi-boxes" aria-hidden="true"></i>${totalBienes} ${totalBienes === 1 ? 'bien' : 'bienes'}</span></div><div class="organizacion-card__actions" aria-label="Acciones del programa">${acciones}</div></div>
            </article>`;
        }
    });
    const $listaProgramas = $('#listaProgramasEstudio');
    const raizListaProgramas = document.getElementById('listaProgramasEstudio');
    function actualizarLimpiezaFiltrosProgramas() {
        const activos = Array.from(raizListaProgramas.querySelectorAll('[data-card-filter]')).some(filtro => Boolean(filtro.value));
        const boton = raizListaProgramas.querySelector('[data-card-clear-filters]');
        if (boton) boton.hidden = !activos;
    }
    raizListaProgramas.addEventListener('input', evento => {
        if (evento.target.matches('[data-card-search]')) actualizarLimpiezaFiltrosProgramas();
    });
    raizListaProgramas.addEventListener('change', actualizarLimpiezaFiltrosProgramas);
    raizListaProgramas.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-card-clear-filters]');
        if (!boton) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
        raizListaProgramas.querySelectorAll('[data-card-filter]').forEach(filtro => { filtro.value = ''; });
        listaProgramas.filtrar(raizListaProgramas.querySelector('[data-card-search]')?.value || '');
        actualizarLimpiezaFiltrosProgramas();
    }, true);
    actualizarLimpiezaFiltrosProgramas();
    let solicitudDetallePrograma = 0;
    let programaDetalleActual = null;
    function cargarDetallePrograma(id) {
        const solicitud = ++solicitudDetallePrograma;
        programaDetalleActual = id;
        $('#detalleProgramaEstadoCarga').prop('hidden', false).find('[data-detail-message]').text('Cargando información del programa…');
        $('#detalleProgramaEstadoCarga [data-detail-retry]').prop('hidden', true);
        modalDetallePrograma.show();
        $.get(window.urlObtenerId, { id_programa_estudio: id }).done(function (response) {
            if (solicitud !== solicitudDetallePrograma) return;
            const programa = response.programa || {};
            const nombrePersona = persona => persona ? `${persona.apellido || ''} ${persona.nombre || ''}`.trim() || 'Sin asignar' : 'Sin asignar';
            $('#detalleProgramaNombre').text(programa.nombre || 'Sin nombre');
            $('#detalleProgramaInstitucion').text(programa.institucion?.nombre || 'Sin institución');
            const programaActivo = programa.st_registro === true || Number(programa.st_registro) === 1;
            $('#detalleProgramaEstado').html(TablaEstandar.badgeEstado(programaActivo ? 'Activo' : 'Inactivo'));
            $('#detalleProgramaSalas').text(Number(programa.salas_count || 0));
            $('#detalleProgramaBienes').text(Number(programa.bienes_count || 0));
            $('#detalleProgramaCoordinador').text(nombrePersona(programa.coordinador_area || programa.coordinadorArea));
            $('#detalleProgramaAsistenteT1').text(nombrePersona(programa.asistente_area_t1 || programa.asistenteAreaT1));
            $('#detalleProgramaAsistenteT2').text(nombrePersona(programa.asistente_area_t2 || programa.asistenteAreaT2));
            $('#detalleProgramaDescripcion').text(programa.descripcion || 'Sin descripción registrada');
            $('#detalleProgramaEstadoCarga').prop('hidden', true);
            $('#detalleProgramaVerSalas').attr('href', `${window.urlSalasPrograma}?id_programa_estudio=${encodeURIComponent(id)}`);
        }).fail(function () {
            if (solicitud !== solicitudDetallePrograma) return;
            $('#detalleProgramaEstadoCarga').prop('hidden', false).find('[data-detail-message]').text('No se pudo cargar el detalle del programa.');
            $('#detalleProgramaEstadoCarga [data-detail-retry]').prop('hidden', false);
        });
    }
    $('#listaProgramasEstudio').on('click', '.btnVerPrograma', function () {
        cargarDetallePrograma(Number($(this).data('id')));
    });
    $('#detalleProgramaEstadoCarga').on('click', '[data-detail-retry]', function () {
        if (programaDetalleActual !== null) cargarDetallePrograma(programaDetalleActual);
    });
    $('#detallePrograma').on('hidden.bs.modal', function () {
        solicitudDetallePrograma++;
        programaDetalleActual = null;
    });

    // Un programa nuevo nace con la institución predeterminada del usuario (si existe y está en la lista).
    function institucionPredeterminada() {
        const id = String(window.idInstitucionPredeterminada || '');
        return id && $('#idInstitucionProgramaEstudio option').toArray().some(o => o.value === id) ? id : '';
    }

    function llenarSelectInstituciones() {
        return $.get(window.urlListarInstituciones, function (response) {
            const select = $('#idInstitucionProgramaEstudio');
            select.empty().append('<option value="">Seleccione una institución</option>');
            (response.listar || []).forEach(function (institucion) {
                select.append(`<option value="${institucion.idInstitucion}">${institucion.nombre}</option>`);
            });
            if (!$('#idProgramaEstudio').val()) select.val(institucionPredeterminada());
        });
    }

    function llenarSelectPersonales(tipo, selector) {
        return $.get(window.urlListarPersonales, { tipo_responsable: tipo }, function (response) {
            const select = $(selector);
            select.empty().append('<option value="">Sin asignar</option>');
            (response.listar || []).forEach(function (persona) {
                const nombreCompleto = `${persona.apellido || ''} ${persona.nombre || ''}`.trim();
                select.append(new Option(nombreCompleto || 'Sin nombre', persona.idPersonal));
            });
        });
    }

    function conservarResponsableHistorico(selector, persona, valor) {
        if (!valor) return;

        const select = $(selector);
        if (select.find(`option[value="${valor}"]`).length) {
            select.val(String(valor));
            return;
        }

        if (!persona) return;
        const nombre = `${persona.apellido || ''} ${persona.nombre || ''}`.trim() || `Personal #${valor}`;
        const option = new Option(`${nombre} (histórico no elegible)`, valor, true, true);
        option.disabled = true;
        option.className = 'text-muted';
        select.append(option).val(String(valor));
    }

    function listarProgramasEstudio() {
        listaProgramas.recargar();
    }

    function limpiarFormulario() {
        $('#idProgramaEstudio').val('');
        $('#idInstitucionProgramaEstudio').val(institucionPredeterminada());
        $('#nombreProgramaEstudio').val('');
        $('#descripcionProgramaEstudio').val('');
        $('#observacionProgramaEstudio').val('');
        $('#idCoordinadorArea').val('');
        $('#idAsistenteAreaT1').val('');
        $('#idAsistenteAreaT2').val('');
        actualizarEtiquetaGuardar('Guardar');
        $('#agregarProgramaEstudioLabel').text('Nuevo programa');
        $('#subtituloProgramaEstudioModal').text('Registre la institución, descripción y responsables del programa.');
    }

    function valorSelect(selector) {
        const select = $(selector);
        const opcion = select.find('option:selected');
        return opcion.attr('value') || select.val() || null;
    }

    $('#frmProgramaEstudio').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idProgramaEstudio').val();

        if (id ? !puedeEditar : !puedeCrearPrograma) {
            mostrarNotyf('error', 'No tienes permisos para realizar esta operaciÃ³n.');
            return;
        }

        if (!puedeEditar) {
            mostrarNotyf('error', 'No tienes permisos para editar este módulo.');
            return;
        }

        const idInstitucion = $('#idInstitucionProgramaEstudio').val();
        const nombre = $('#nombreProgramaEstudio').val().trim();
        const descripcion = $('#descripcionProgramaEstudio').val().trim();
        const observacion = $('#observacionProgramaEstudio').val().trim();
        const idCoordinadorArea = valorSelect('#idCoordinadorArea');
        const idAsistenteAreaT1 = valorSelect('#idAsistenteAreaT1');
        const idAsistenteAreaT2 = valorSelect('#idAsistenteAreaT2');

        if (!idInstitucion) {
            mostrarNotyf('warning', 'Debe seleccionar una institución.');
            return;
        }

        if (!nombre) {
            mostrarNotyf('warning', 'El nombre del programa es obligatorio.');
            return;
        }

        const payload = {
            idInstitucion,
            nombre,
            descripcion,
            observacion,
            idCoordinadorArea,
            idAsistenteAreaT1,
            idAsistenteAreaT2
        };

        const url = id ? window.urlEditar : window.urlAgregar;
        if (id) payload.id = id;

        $.ajax({
            type: 'POST',
            url,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                cerrarModalConFoco(modalProgramaEstudio);
                limpiarFormulario();
                listarProgramasEstudio();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || 'No se pudo guardar el programa.');
                mostrarNotyf('error', mensaje);
            }
        });
    });

    $('#listaProgramasEstudio').on('click', '.btnEditar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_programa_estudio: id }, function (response) {
            const programa = response.programa;
            $('#idProgramaEstudio').val(programa.idProgramaEstudio);
            $('#idInstitucionProgramaEstudio').val(programa.idInstitucion);
            $('#nombreProgramaEstudio').val(programa.nombre);
            $('#descripcionProgramaEstudio').val(programa.descripcion || '');
            $('#observacionProgramaEstudio').val(programa.observacion || '');
            conservarResponsableHistorico('#idCoordinadorArea', programa.coordinador_area || programa.coordinadorArea, programa.idCoordinadorArea);
            conservarResponsableHistorico('#idAsistenteAreaT1', programa.asistente_area_t1 || programa.asistenteAreaT1, programa.idAsistenteAreaT1);
            conservarResponsableHistorico('#idAsistenteAreaT2', programa.asistente_area_t2 || programa.asistenteAreaT2, programa.idAsistenteAreaT2);
            actualizarEtiquetaGuardar('Actualizar');
            $('#agregarProgramaEstudioLabel').text('Editar programa');
            $('#subtituloProgramaEstudioModal').text('Revise la institución, descripción y responsables del programa.');
            modalProgramaEstudio.show();
        });
    });

    $('#listaProgramasEstudio').on('click', '.btnEliminar', function () {
        if (!puedeEditar) {
            return;
        }

        const id = $(this).data('id');
        const programaActivo = String($(this).data('activo')) === '1';
        Mconfirmar(programaActivo ? 'Desactivar programa' : 'Reactivar programa',
            programaActivo ? '¿Deseas desactivar este programa de estudio?' : '¿Deseas reactivar este programa de estudio?', function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_programa_estudio: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || (programaActivo ? 'Programa desactivado.' : 'Programa reactivado.'));
                    listarProgramasEstudio();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || 'No se pudo eliminar.');
                }
            });
        });
    });

    $('#agregarProgramaEstudio').on('hidden.bs.modal', limpiarFormulario);

    $.when(
        llenarSelectInstituciones(),
        llenarSelectPersonales('coordinador', '#idCoordinadorArea'),
        llenarSelectPersonales('asistente', '#idAsistenteAreaT1'),
        llenarSelectPersonales('asistente', '#idAsistenteAreaT2')
    ).then(listarProgramasEstudio);
});
