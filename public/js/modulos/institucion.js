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

    // --- Búsqueda por RUC (preparada) ---
    // Mientras no haya proveedor conectado, los botones quedan desactivados y todo se ingresa a mano.
    // Cuando se conecte, basta con definir window.consultaRucDisponible y llamar a aplicarDatosRuc(datos).
    const $btnBuscarRuc = $('#btnBuscarRucInstitucion');
    const $btnSincronizarRuc = $('#btnSincronizarRucInstitucion');
    function actualizarAyudaRuc(editando) {
        const disponible = !!window.consultaRucDisponible;
        $btnBuscarRuc.prop('disabled', !disponible || editando);
        $btnSincronizarRuc.prop('hidden', !editando).prop('disabled', !disponible);
        $('#textoAyudaRucInstitucion').text(disponible
            ? 'Escriba el RUC y use Buscar para completar los datos; podrá corregirlos antes de guardar.'
            : 'La búsqueda por RUC estará disponible próximamente y completará los datos por usted. Mientras tanto, ingréselos manualmente.');
    }
    // Rellena solo campos vacíos (o todos al sincronizar) y deja todo editable.
    function aplicarDatosRuc(datos, { sobrescribir = false } = {}) {
        const campos = { nombre: '#nombreInstitucion', direccion: '#direccionInstitucion', telefono: '#telefonoInstitucion', email: '#emailInstitucion' };
        Object.entries(campos).forEach(([clave, selector]) => {
            const valor = datos?.[clave];
            if (!valor) return;
            if (sobrescribir || !$(selector).val().trim()) $(selector).val(valor);
        });
    }
    window.aplicarDatosRucInstitucion = aplicarDatosRuc;
    $('#rucInstitucion').on('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 11);
    });

    function limpiarFormulario() {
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

    $('#listaInstituciones').on('click', '.btnEditar', function () {
        if (!puedeAdministrarInstituciones) return;
        const id = $(this).data('id');
        $.get(window.urlObtenerId, { id_institucion: id }, function (response) {
            const institucion = response.institucion;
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
        });
    });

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
