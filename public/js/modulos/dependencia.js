$(function () {
    const administrar = !!window.dependenciaPuedeAdministrar;
    const escaparHtml = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, caracter => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caracter]);
    };
    const modalDetalle = bootstrap.Modal.getOrCreateInstance('#detalleDependencia');
    const lista = crearListadoTarjetas('#listaDependencias', {
        cargar: () => $.get(window.dependenciaUrls.listar, { incluir_inactivos: administrar ? 1 : 0 }),
        extraer: respuesta => respuesta?.listar,
        mensajeCarga: 'Cargando dependencias…',
        mensajeActualizacion: 'Actualizando dependencias…',
        mensajeError: 'No se pudieron cargar las dependencias. Compruebe la conexión e inténtelo nuevamente.',
        mensajeErrorConDatos: 'No se pudieron actualizar las dependencias. Se conservan los registros anteriores.',
        textoBusqueda: dependencia => [dependencia.idDependencia, dependencia.nombre, dependencia.descripcion, dependencia.st_registro ? 'activa' : 'inactiva'].join(' '),
        despuesDeCargar: () => {
            const filtroEstado = $('#listaDependenciasFiltro0');
            if (!filtroEstado.length) return;
            const seleccionado = filtroEstado.val() || '';
            filtroEstado.empty()
                .append($('<option>', { value: '', text: 'Todos los estados' }))
                .append($('<option>', { value: 'true', text: 'Activas' }))
                .append($('<option>', { value: 'false', text: 'Inactivas' }))
                .val(seleccionado);
        },
        renderizar: dependencia => {
            const id = Number(dependencia.idDependencia);
            const activa = !!dependencia.st_registro;
            const totalSalas = Number(dependencia.salas_count || 0);
            const totalBienes = Number(dependencia.bienes_count || 0);
            const nombre = escaparHtml(dependencia.nombre);
            const ver = TablaEstandar.boton({ id, clase: 'btn-ver-dependencia', icono: 'eye', texto: 'Ver detalle de ' + nombre, variante: 'ver' });
            const acciones = !administrar ? ver : ver
                + TablaEstandar.boton({ id, clase: 'btn-editar-dependencia', icono: 'pencil', texto: 'Editar dependencia', variante: 'editar' })
                + TablaEstandar.boton({ id, clase: 'btn-estado-dependencia', icono: activa ? 'x-circle' : 'check-circle', texto: activa ? 'Desactivar dependencia' : 'Reactivar dependencia', variante: activa ? 'desactivar' : 'activar', datos: { activa: activa ? 1 : 0 } });
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Dependencia · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(dependencia.nombre || 'Sin nombre')}</h5></div><span class="status-pill ${activa ? 'status-pill--success' : 'status-pill--danger'}">${activa ? 'Activa' : 'Inactiva'}</span></div>
                <p class="organizacion-card__description">${escaparHtml(dependencia.descripcion || 'Sin descripción registrada')}</p>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts"><span class="organizacion-card__count"><i class="bi bi-door-open" aria-hidden="true"></i>${totalSalas} ${totalSalas === 1 ? 'sala' : 'salas'}</span><span class="organizacion-card__count"><i class="bi bi-boxes" aria-hidden="true"></i>${totalBienes} ${totalBienes === 1 ? 'bien' : 'bienes'}</span></div><div class="organizacion-card__actions" aria-label="Acciones de dependencia">${acciones}</div></div>
            </article>`;
        }
    });

    let solicitudDetalle = 0;
    let dependenciaDetalleActual = null;

    function listar() {
        lista.recargar();
    }

    // Mismo patrón que Usuarios: el título dice si se crea o se edita.
    function rotular(esNuevo) {
        $('#tituloModalDependencia').text(esNuevo ? 'Nueva dependencia' : 'Editar dependencia');
        $('#subtituloDependencia').text(esNuevo ? 'Una unidad administrativa de la institución.' : 'Cambie lo necesario y guarde.');
        $('#iconoModalDependencia').attr('class', 'bi ' + (esNuevo ? 'bi-building-add' : 'bi-pencil-square'));
        $('#textoGuardarDependencia').text(esNuevo ? 'Guardar' : 'Guardar cambios');
    }

    function limpiar() {
        $('#idDependencia').val('');
        $('#nombreDependencia').val('');
        $('#descripcionDependencia').val('');
        rotular(true);
        $('#guardarDependencia').prop('disabled', false);
    }

    if (administrar) {
        $('#frmDependencia').on('submit', function (event) {
            event.preventDefault();
            const id = $('#idDependencia').val();
            const $boton = $('#guardarDependencia').prop('disabled', true);
            $.ajax({
                url: id ? window.dependenciaUrls.editar : window.dependenciaUrls.agregar,
                type: 'POST',
                data: { idDependencia: id, nombre: $('#nombreDependencia').val(), descripcion: $('#descripcionDependencia').val() }
            }).done(respuesta => {
                mostrarNotyf('success', respuesta.men || 'Dependencia guardada.');
                bootstrap.Modal.getOrCreateInstance('#modalDependencia').hide();
                limpiar();
                listar();
            }).fail(xhr => {
                const errores = xhr.responseJSON?.errors;
                mostrarNotyf('error', errores ? Object.values(errores).flat().join(' ') : (xhr.responseJSON?.message || 'No se pudo guardar la dependencia.'));
            }).always(() => $boton.prop('disabled', false));
        });

        $('#listaDependencias').on('click', '.btn-editar-dependencia', function (event) {
            event.stopPropagation();
            $.get(window.dependenciaUrls.obtener, { idDependencia: $(this).data('id') }).done(respuesta => {
                $('#idDependencia').val(respuesta.dependencia.idDependencia);
                $('#nombreDependencia').val(respuesta.dependencia.nombre);
                $('#descripcionDependencia').val(respuesta.dependencia.descripcion || '');
                rotular(false);
                bootstrap.Modal.getOrCreateInstance('#modalDependencia').show();
            }).fail(() => mostrarNotyf('error', 'No se pudo cargar la dependencia.'));
        });

        $('#listaDependencias').on('click', '.btn-estado-dependencia', function (event) {
            event.stopPropagation();
            const id = $(this).data('id');
            const activa = String($(this).data('activa')) === '1';
            Mconfirmar(activa ? 'Desactivar dependencia' : 'Reactivar dependencia', activa ? '¿Deseas desactivar esta dependencia?' : '¿Deseas reactivar esta dependencia?', function () {
                $.post(window.dependenciaUrls.estado, { idDependencia: id }).done(respuesta => {
                    mostrarNotyf('success', respuesta.men || 'Estado actualizado.');
                    listar();
                }).fail(xhr => mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudo cambiar el estado.'));
            });
        });
        $('#modalDependencia').on('hidden.bs.modal', limpiar);
    }

    function cargarDetalle(id) {
        const solicitud = ++solicitudDetalle;
        dependenciaDetalleActual = id;
        $.get(window.dependenciaUrls.obtener, { idDependencia: id }).done(respuesta => {
            if (solicitud !== solicitudDetalle) return;
            const dependencia = respuesta.dependencia || {};
            $('#detalleDependenciaNombre').text(dependencia.nombre || 'Sin nombre');
            $('#detalleDependenciaDescripcion').text(dependencia.descripcion || 'Sin descripción');
            $('#detalleDependenciaEstado').text(dependencia.st_registro ? 'Activa' : 'Inactiva')
                .removeClass('status-pill--success status-pill--danger').addClass(dependencia.st_registro ? 'status-pill--success' : 'status-pill--danger');
            $('#detalleDependenciaSalas').text(Number(dependencia.salas_count || 0));
            $('#detalleDependenciaBienes').text(Number(dependencia.bienes_count || 0));
            $('#detalleDependenciaVerSalas').attr('href', `${window.dependenciaUrls.salas}?id_dependencia=${encodeURIComponent(id)}`);
            modalDetalle.show();
        }).fail(xhr => {
            if (solicitud === solicitudDetalle) mostrarNotyf('error', xhr.responseJSON?.message || 'No se pudo cargar el detalle de la dependencia.');
        });
    }
    $('#listaDependencias').on('click', '.btn-ver-dependencia', function (event) {
        event.stopPropagation();
        cargarDetalle(Number($(this).data('id')));
    });
    $('#detalleDependencia').on('hidden.bs.modal', function () {
        solicitudDetalle++;
        dependenciaDetalleActual = null;
    });
    $('#detalleDependenciaVerSalas').on('click', function (event) {
        event.preventDefault();
        if (dependenciaDetalleActual !== null) window.location.assign(`${window.dependenciaUrls.salas}?id_dependencia=${encodeURIComponent(dependenciaDetalleActual)}`);
    });
    listar();
});
