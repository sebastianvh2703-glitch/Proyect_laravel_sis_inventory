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
            const ver = `<button type="button" class="btn btn-outline-info btn-ver-dependencia" data-id="${id}" title="Ver detalle de ${escaparHtml(dependencia.nombre)}" data-bs-toggle="tooltip" aria-label="Ver detalle de ${escaparHtml(dependencia.nombre)}"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>`;
            const acciones = !administrar ? ver : `${ver}<button type="button" class="btn btn-outline-primary btn-editar-dependencia" data-id="${id}" title="Editar dependencia" data-bs-toggle="tooltip" aria-label="Editar dependencia"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button><button type="button" class="btn ${activa ? 'btn-outline-danger' : 'btn-outline-success'} btn-estado-dependencia" data-id="${id}" data-activa="${activa ? 1 : 0}" title="${activa ? 'Desactivar' : 'Reactivar'} dependencia" data-bs-toggle="tooltip" aria-label="${activa ? 'Desactivar' : 'Reactivar'} dependencia"><i class="fa-solid ${activa ? 'fa-ban' : 'fa-rotate-left'}" aria-hidden="true"></i></button>`;
            return `<article class="organizacion-card" role="listitem">
                <div class="organizacion-card__heading"><div><p class="organizacion-card__eyebrow">Dependencia · #${id}</p><h5 class="organizacion-card__title">${escaparHtml(dependencia.nombre || 'Sin nombre')}</h5></div><span class="badge ${activa ? 'text-bg-success' : 'text-bg-secondary'}">${activa ? 'Activa' : 'Inactiva'}</span></div>
                <p class="organizacion-card__description">${escaparHtml(dependencia.descripcion || 'Sin descripción registrada')}</p>
                <div class="organizacion-card__footer"><div class="organizacion-card__counts"><span class="organizacion-card__count"><i class="fa-solid fa-door-open" aria-hidden="true"></i>${totalSalas} ${totalSalas === 1 ? 'sala' : 'salas'}</span><span class="organizacion-card__count"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i>${totalBienes} ${totalBienes === 1 ? 'bien' : 'bienes'}</span></div><div class="organizacion-card__actions" aria-label="Acciones de dependencia">${acciones}</div></div>
            </article>`;
        }
    });

    let solicitudDetalle = 0;
    let dependenciaDetalleActual = null;

    function listar() {
        lista.recargar();
    }

    function limpiar() {
        $('#idDependencia').val('');
        $('#nombreDependencia').val('');
        $('#descripcionDependencia').val('');
        $('#tituloModalDependencia').text('Nueva dependencia');
        $('#guardarDependencia').text('Guardar').prop('disabled', false);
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
                $('#tituloModalDependencia').text('Editar dependencia');
                $('#guardarDependencia').text('Actualizar');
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
            $('#detalleDependenciaEstado').text(dependencia.st_registro ? 'Activa' : 'Inactiva');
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
