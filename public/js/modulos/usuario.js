$(document).ready(function () {
    function escaparHtml(valor) {
        return $('<div>').text(valor ?? '').html();
    }

    function normalizarRol(nombre) {
        return String(nombre || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase().replace(/\s+/g, ' ');
    }

    function rolAsignablePorCoordinador(nombre) {
        return ['ASISTENTE', 'ASISTENTE DE SALA', 'CONSULTA'].includes(normalizarRol(nombre));
    }

    function esAdministrador(nombre) {
        return normalizarRol(nombre) === 'ADMINISTRADOR';
    }

    const modalUsuario = new bootstrap.Modal(document.getElementById('agregarUsuario'));
    const $contenedorUsuarios = $('#usuarioDataTableShell');
    const $estadoListaUsuarios = $('#estadoTablaUsuarios');
    const $mensajeListaUsuarios = $('#mensajeTablaUsuarios');
    const $reintentarListaUsuarios = $('#reintentarTablaUsuarios');

    function actualizarEstadoListaUsuarios(estado, contexto = {}) {
        $estadoListaUsuarios.removeClass('is-loading is-error is-empty').prop('hidden', false);
        $estadoListaUsuarios.find('.catalogo-table-status__spinner').prop('hidden', estado !== 'loading');
        $reintentarListaUsuarios.prop('hidden', estado !== 'error');
        $contenedorUsuarios.attr('aria-busy', estado === 'loading' ? 'true' : 'false');

        if (estado === 'loading') {
            $estadoListaUsuarios.addClass('is-loading');
            $mensajeListaUsuarios.text(contexto.tieneFilas ? 'Actualizando usuarios…' : 'Cargando usuarios…');
        } else if (estado === 'empty') {
            $estadoListaUsuarios.addClass('is-empty');
            $mensajeListaUsuarios.text('No hay usuarios disponibles.');
        } else if (estado === 'error') {
            $estadoListaUsuarios.addClass('is-error');
            $mensajeListaUsuarios.text(contexto.tieneFilas
                ? 'No se pudieron actualizar los usuarios. Se conservan los datos anteriores.'
                : 'No se pudieron cargar los usuarios. Compruebe la conexión e inténtelo nuevamente.');
        } else {
            $estadoListaUsuarios.prop('hidden', true);
            $mensajeListaUsuarios.text('');
        }
    }

    const controladorCargaUsuarios = crearControladorCargaDataTable(actualizarEstadoListaUsuarios);
    const estaActivo = valor => valor === true || valor === 1 || valor === '1';

    // Siempre en el mismo orden: Editar, Permisos, Estado y (si la pidieron) Contraseña.
    // Qué se puede hacer con cada fila lo decide el servidor (row.permisos).
    function accionesUsuario(id, row) {
        const permisos = row.permisos || {};
        const activo = estaActivo(row.st_registro);
        const inactiva = activo ? '' : 'Active la cuenta para usar esta opción';
        // El Coordinador puede consultar sus accesos y ajustar los de cuentas compartidas.
        const botones = [
            TablaEstandar.boton({ id, clase: 'btnEditar', icono: 'pencil', texto: 'Editar datos', variante: 'editar', motivo: permisos.motivoEditar || inactiva }),
            TablaEstandar.boton({ id, clase: 'btnPermisos', icono: 'gear', texto: permisos.esPropio ? 'Ver accesos' : 'Accesos y permisos', variante: 'permisos', motivo: inactiva }),
            TablaEstandar.boton({ id, clase: 'btnEliminar', icono: activo ? 'person-dash' : 'person-check', texto: activo ? 'Desactivar usuario' : 'Activar usuario',
                variante: activo ? 'desactivar' : 'activar', motivo: permisos.motivoEstado })
        ];
        if (row.pidioClave) {
            botones.push(TablaEstandar.boton({ id, clase: 'btnClave', icono: 'key', texto: 'Atender pedido de contraseña', variante: 'clave' }));
        }

        return TablaEstandar.grupo(botones);
    }

    const marca = (clase, icono, texto, titulo) => '<span class="' + clase + '" title="' + titulo + '"><i class="bi bi-' + icono + '" aria-hidden="true"></i>' + texto + '</span>';

    const table = crearDataTable('#dtUsuario', {
        order: [[4, 'asc'], [0, 'desc']],
        autoWidth: false,
        language: { emptyTable: '' },
        initComplete: function () { document.querySelector('#usuarioDataTableShell .dt-search input')?.setAttribute('placeholder', 'Buscar usuario o persona'); },
        exportacion: {
            formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'],
            columnas: [0, 1, 2, 3, 4]
        },
        columns: [
            { data: 'idUsuario', className: 'col-centro col-id', render: function (data, type) {
                return type === 'display' ? '<span class="tabla-id">#' + escaparHtml(data) + '</span>' : data;
            } },
            { data: 'nickname', className: 'col-usuario', render: function (data, type, row) {
                if (type !== 'display') return escaparHtml(data);
                return '<span class="usuario-celda">' + TablaEstandar.flecha() + '<span class="usuario-avatar" aria-hidden="true">' + escaparHtml(String(data || '?').charAt(0)) + '</span><span class="tabla-texto">' + escaparHtml(data) + '</span>'
                    + (row.permisos?.esPropio ? '<span class="marca-propia">Tú</span>' : '')
                    + (row.pidioClave ? marca('marca-clave', 'key', 'Pide clave', 'Olvidó su contraseña') : '') + '</span>';
            } },
            { data: 'personal', className: 'col-personal', render: function (data) {
                if (!data) return '—';
                return escaparHtml(`${data.apellido || ''} ${data.nombre || ''}`.trim());
            } },
            { data: 'rol', className: 'col-rol', render: function (data, type, row) {
                if (!data) return '—';
                if (type !== 'display') return escaparHtml(data.nombreRol);
                const iconos = { ADMINISTRADOR: 'shield-lock', COORDINADOR: 'diagram-3', ASISTENTE: 'person-gear', CONSULTA: 'eye' };
                const icono = iconos[normalizarRol(data.nombreRol).split(' ')[0]] || 'person';
                return '<span class="rol-pill"><i class="bi bi-' + icono + '" aria-hidden="true"></i>' + escaparHtml(data.nombreRol) + '</span>'
                    + (row.sinAccesos ? marca('marca-sin-acceso', 'exclamation-triangle', 'Sin accesos', 'Asígnele programas o dependencias desde la tuerca') : '')
                    + (row.bloqueo ? marca('marca-sin-acceso', 'slash-circle', 'No puede ingresar', escaparHtml(row.bloqueo)) : '');
            } },
            { data: 'st_registro', className: 'col-centro col-estado', render: function (data, type) {
                const activo = estaActivo(data);
                if (type !== 'display' && type !== 'filter') return activo ? 0 : 1;
                return activo ? '<span class="status-pill status-pill--success">Activo</span>' : '<span class="status-pill status-pill--danger">Inactivo</span>';
            } },
            { data: 'idUsuario', orderable: false, className: 'col-centro col-acciones', render: function (id, type, row) {
                return accionesUsuario(id, row);
            } }
        ]
    });

    // Columnas que se pliegan según el ancho disponible: [índice, ancho mínimo, etiqueta].
    TablaEstandar.plegable(table, document.getElementById('usuarioDataTableShell'),
        [[2, 860, 'Personal'], [0, 700, 'ID'], [3, 600, 'Rol'], [4, 480, 'Estado']]);

    const filtroRol = document.getElementById('filtroRolUsuario');
    const filtroEstado = document.getElementById('filtroEstadoUsuario');
    const limpiarFiltros = document.getElementById('limpiarFiltrosUsuario');

    function aplicarFiltros() {
        table.column(3).search(crearFiltroExactoDataTable(filtroRol.value, fila => fila.rol?.nombreRol));
        table.column(4).search(crearFiltroExactoDataTable(filtroEstado.value, fila => estaActivo(fila.st_registro) ? 'activo' : 'inactivo'));
        table.draw();
        limpiarFiltros.hidden = !filtroRol.value && !filtroEstado.value;
    }

    function llenarFiltroRol(usuarios) {
        const elegido = filtroRol.value;
        const roles = [...new Set(usuarios.map(u => u.rol?.nombreRol).filter(Boolean))].sort();
        filtroRol.replaceChildren(new Option('Todos los roles', ''), ...roles.map(nombre => new Option(nombre, nombre)));
        filtroRol.value = roles.includes(elegido) ? elegido : '';
        aplicarFiltros();
    }

    filtroRol.addEventListener('change', aplicarFiltros);
    filtroEstado.addEventListener('change', aplicarFiltros);
    limpiarFiltros.addEventListener('click', () => {
        filtroRol.value = '';
        filtroEstado.value = '';
        table.search('');
        aplicarFiltros();
    });

    function llenarSelectPersonales() {
        return $.get(window.urlListarPersonales, { solo_activos: 1 }, function (response) {
            const select = $('#personalUsuario');
            select.empty().append($('<option>', { value: '', text: 'Seleccione un personal' }));
            (response.listar || []).forEach(function (persona) {
                const nombreCompleto = `${persona.apellido || ''} ${persona.nombre || ''}`.trim();
                select.append($('<option>', {
                    value: persona.idPersonal,
                    text: nombreCompleto || 'Sin nombre'
                }).attr('data-email', persona.email || ''));
            });
        });
    }

    function llenarSelectRoles() {
        return $.get(window.urlListarRoles, function (response) {
            const select = $('#rolUsuario');
            select.empty().append($('<option>', { value: '', text: 'Seleccione un rol' }));
            (response.listar || []).forEach(function (rol) {
                if (!(rol.st_registro === true || rol.st_registro === 1 || rol.st_registro === '1')) return;
                if (!window.usuarioPuedeAsignarRolesPrivilegiados && !rolAsignablePorCoordinador(rol.nombreRol)) return;
                select.append($('<option>', {
                    value: rol.idRol,
                    text: rol.nombreRol || 'Rol sin nombre'
                }));
            });
        });
    }

    function listarUsuarios() {
        const tieneFilasAnteriores = table.rows().count() > 0;
        const idSolicitud = controladorCargaUsuarios.iniciar({ tieneFilas: tieneFilasAnteriores });

        $.get(window.urlListar)
            .done(function (response) {
                if (!Array.isArray(response?.listar)) {
                    controladorCargaUsuarios.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
                    return;
                }

                const usuarios = response.listar;
                if (!controladorCargaUsuarios.completar(idSolicitud, usuarios.length > 0)) return;
                table.clear().rows.add(usuarios).draw(false);
                llenarFiltroRol(usuarios);
                mostrarCupo(response.cupo);
                mostrarPedidos(usuarios);
                window.requestAnimationFrame(function () {
                    table.columns.adjust().draw(false);
                });
            })
            .fail(function (_xhr, estado) {
                if (estado === 'abort') return;
                controladorCargaUsuarios.fallar(idSolicitud, { tieneFilas: tieneFilasAnteriores });
            });
    }

    $reintentarListaUsuarios.on('click', listarUsuarios);

    function mostrarCupo(cupo) {
        const chip = document.getElementById('cupoAltas');
        if (!chip) return;
        chip.hidden = !cupo;
        if (!cupo) return;
        chip.textContent = `Altas disponibles este mes: ${cupo.restantes} de ${cupo.limite}`;
        chip.classList.toggle('cupo-altas--agotado', cupo.restantes === 0);
        const nuevo = document.getElementById('btnNuevoUsuario');
        nuevo.disabled = cupo.restantes === 0;
        nuevo.title = cupo.restantes === 0 ? 'Alcanzó su límite mensual. Pida al Administrador que lo amplíe.' : '';
    }

    // ----- Pedidos de "olvidé mi contraseña" -----
    const nodoClave = document.getElementById('modalRestablecer');
    const modalClave = bootstrap.Modal.getOrCreateInstance(nodoClave);
    let pedidoActual = null;
    let pedidoEnUrl = new URLSearchParams(window.location.search).get('clave');

    function abrirRestablecer(fila) {
        pedidoActual = fila;
        $('#restablecerSubtitulo').text(fila.nickname + (fila.personal ? ` · ${fila.personal.nombre} ${fila.personal.apellido}` : ''));
        $('#claveTemporal').val(generarClave());
        $('#enviarClaveTemporal').prop('checked', true);
        modalClave.show();
    }

    function mostrarPedidos(usuarios) {
        const pendientes = usuarios.filter(u => u.pidioClave);
        $('#avisoPedidosClave').prop('hidden', !pendientes.length);
        $('#textoPedidosClave').text(pendientes.length === 1
            ? `${pendientes[0].nickname} olvidó su contraseña y espera una nueva.`
            : `${pendientes.length} cuentas olvidaron su contraseña y esperan una nueva.`);
        $('#btnAtenderPedido').off('click').on('click', () => abrirRestablecer(pendientes[0]));

        // Llegada desde la campana de notificaciones: /modulo/usuarios?clave=ID
        if (!pedidoEnUrl) return;
        const fila = pendientes.find(u => String(u.idUsuario) === pedidoEnUrl);
        pedidoEnUrl = null;
        window.history.replaceState({}, '', window.location.pathname);
        if (fila) abrirRestablecer(fila);
        else mostrarNotyf('success', 'Ese pedido de contraseña ya fue atendido.');
    }

    function resolverPedido(descartar) {
        if (!pedidoActual) return;
        const password = $('#claveTemporal').val().trim();
        if (!descartar && password.length < 8) return mostrarNotyf('warning', 'La contraseña temporal debe tener al menos 8 caracteres.');
        const botones = $('#btnRestablecer, #btnDescartarPedido').prop('disabled', true);
        const nickname = pedidoActual.nickname;

        $.ajax({
            type: 'POST',
            url: window.urlRestablecer,
            data: descartar
                ? { idUsuario: pedidoActual.idUsuario, descartar: 1 }
                : { idUsuario: pedidoActual.idUsuario, password, enviarCredenciales: $('#enviarClaveTemporal').prop('checked') ? 1 : 0 },
            success: function (response) {
                modalClave.hide();
                if (descartar || response.correo?.estado === 'enviado') {
                    mostrarNotyf('success', [response.men, textoCorreo(response.correo)].filter(Boolean).join(' '));
                } else {
                    window.Swal.fire({ icon: response.correo ? 'warning' : 'success', title: response.men,
                        text: [textoCorreo(response.correo), `Entregue a ${nickname} esta contraseña temporal: ${password}`].filter(Boolean).join(' ') });
                }
                listarUsuarios();
            },
            error: function (xhr) {
                mostrarNotyf('error', xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.message || 'No se pudo completar la operación.'));
            },
            complete: function () { botones.prop('disabled', false); }
        });
    }

    $('#btnRestablecer').on('click', () => resolverPedido(false));
    $('#btnDescartarPedido').on('click', () => resolverPedido(true));
    $('#btnOtraClave').on('click', () => $('#claveTemporal').val(generarClave()));
    nodoClave.addEventListener('hidden.bs.modal', () => { pedidoActual = null; $('#claveTemporal').val(''); });
    $('#dtUsuario tbody').on('click', '.btnClave', function () {
        const fila = table.row($(this).closest('tr')).data();
        if (fila) abrirRestablecer(fila);
    });

    let rolAlEditar = '';
    const $enviar = $('#enviarCredenciales');
    const nombreRolElegido = () => $('#rolUsuario').val() ? $('#rolUsuario option:selected').text() : '';
    const RESUMEN_ROL = {
        ADMINISTRADOR: 'Acceso institucional completo.',
        COORDINADOR: 'Gestiona solo los programas y ámbitos que le asigne.',
        ASISTENTE: 'Solo ejecuta las operaciones que se le concedan.',
        CONSULTA: 'Solo lectura dentro de sus ámbitos.'
    };

    function actualizarAyudas() {
        const rol = normalizarRol(nombreRolElegido()).split(' ')[0];
        $('#ayudaRolUsuario').text(RESUMEN_ROL[rol] || '');

        const correo = $('#personalUsuario option:selected').attr('data-email') || '';
        const esNuevo = !$('#idUsuario').val();
        const hayClave = Boolean($('#passwordUsuario').val());
        const posible = Boolean(correo) && (esNuevo || hayClave);
        const antes = $enviar.prop('disabled');
        $enviar.prop('disabled', !posible);
        if (!posible) $enviar.prop('checked', false);
        else if (antes) $enviar.prop('checked', true);

        let ayuda = 'Seleccione el personal para ver su correo.';
        if ($('#personalUsuario').val()) {
            if (!correo) ayuda = 'Este personal no tiene correo. Añádalo en el módulo Personal.';
            else if (!esNuevo && !hayClave) ayuda = 'Escriba una contraseña nueva para poder enviarla a ' + correo + '.';
            else ayuda = 'Se enviará a ' + correo + '. Deberá cambiar la contraseña al ingresar.';
        }
        $('#ayudaEnvioCorreo').text(ayuda);
    }

    function mostrarClave(visible) {
        $('#passwordUsuario').attr('type', visible ? 'text' : 'password');
        $('#btnVerClave').attr('aria-pressed', String(visible)).find('i').attr('class', 'bi ' + (visible ? 'bi-eye-slash' : 'bi-eye'));
    }

    function generarClave() {
        const grupos = ['ABCDEFGHJKMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '#$%*+-?'];
        const azar = max => window.crypto.getRandomValues(new Uint32Array(1))[0] % max;
        const letras = grupos.map(g => g[azar(g.length)]);
        const todos = grupos.join('');
        while (letras.length < 12) letras.push(todos[azar(todos.length)]);
        for (let i = letras.length - 1; i > 0; i--) {
            const j = azar(i + 1);
            [letras[i], letras[j]] = [letras[j], letras[i]];
        }
        return letras.join('');
    }

    function prepararFormulario(esNuevo) {
        $('#agregarUsuarioLabel').text(esNuevo ? 'Nuevo usuario' : 'Editar usuario');
        $('#iconoModalUsuario').attr('class', 'bi ' + (esNuevo ? 'bi-person-plus' : 'bi-pencil-square'));
        $('#subtituloUsuario').text(esNuevo ? 'Primero la cuenta; después sus accesos.' : 'Datos de la cuenta. Los accesos se cambian desde la tuerca.');
        $('#passwordUsuario').prop('required', esNuevo).attr('placeholder', esNuevo ? 'Mínimo 6 caracteres' : 'Dejar vacío para no cambiarla');
        $('#textoGuardarUsuario').text(esNuevo ? 'Crear usuario' : 'Guardar cambios');
        // Solo el Coordinador elige un ámbito inicial, para no perder de vista la cuenta.
        $('#bloqueAmbitoInicial').prop('hidden', !esNuevo);
        $('#rolUsuario').prop('disabled', false);
        $('#avisoRolPropio').prop('hidden', true);
        $enviar.prop('disabled', true).prop('checked', false);
        mostrarClave(false);
        actualizarAyudas();
    }

    function limpiarFormulario() {
        rolAlEditar = '';
        $('#idUsuario, #nicknameUsuario, #personalUsuario, #rolUsuario, #passwordUsuario').val('');
        prepararFormulario(true);
    }

    function llenarAmbitoInicial() {
        const select = $('#ambitoInicialUsuario');
        if (!select.length) return;
        return $.get(window.urlAmbitosPropios, function (response) {
            select.empty().append($('<option>', { value: '', text: 'Seleccione un ámbito' }));
            [['Programas de estudio', response.programas, 'programas', 'idProgramaEstudio'],
                ['Dependencias', response.dependencias, 'dependencias', 'idDependencia']].forEach(([titulo, lista, campo, clave]) => {
                if (!lista?.length) return;
                const grupo = $('<optgroup>', { label: titulo });
                lista.forEach(item => grupo.append($('<option>', { value: `${campo}:${item[clave]}`, text: item.nombre })));
                select.append(grupo);
            });
            const opciones = select.find('optgroup option');
            if (opciones.length === 1) select.val(opciones.val());
        }).fail(function () {
            mostrarNotyf('error', 'No se pudieron cargar sus ámbitos.');
        });
    }

    $('#rolUsuario, #personalUsuario').on('change', actualizarAyudas);
    $('#passwordUsuario').on('input', actualizarAyudas);
    $('#btnVerClave').on('click', () => mostrarClave($('#passwordUsuario').attr('type') === 'password'));
    $('#btnGenerarClave').on('click', () => {
        $('#passwordUsuario').val(generarClave());
        mostrarClave(true);
        actualizarAyudas();
    });

    function textoCorreo(correo) {
        if (!correo) return '';
        return {
            enviado: 'Las credenciales se enviaron a ' + correo.destino + '.',
            no_configurado: 'El correo del sistema aún no está configurado: entregue las credenciales personalmente.',
            fallido: 'No se pudo enviar el correo a ' + correo.destino + ': entregue las credenciales personalmente.',
            sin_correo: 'El personal no tiene correo: entregue las credenciales personalmente.'
        }[correo.estado] || '';
    }

    function despuesDeGuardar(opciones) {
        const aviso = textoCorreo(opciones.correo);
        const correoFallo = Boolean(opciones.correo) && opciones.correo.estado !== 'enviado';
        if (!opciones.ofrecer || esAdministrador(opciones.nombreRol)) {
            if (aviso) window.Swal.fire({ icon: correoFallo ? 'warning' : 'success', title: opciones.titulo, text: aviso });
            return;
        }
        window.Swal.fire({
            icon: correoFallo ? 'warning' : 'success',
            title: opciones.titulo,
            text: [aviso, '¿Desea asignar ahora los accesos de ' + opciones.usuario.nickname + '? También puede hacerlo después con la tuerca de su fila.'].filter(Boolean).join(' '),
            showCancelButton: true,
            confirmButtonText: 'Asignar accesos',
            cancelButtonText: 'Más tarde'
        }).then(function (resultado) {
            if (resultado.isConfirmed) window.abrirPermisosUsuario(opciones.usuario.idUsuario, opciones.usuario.nickname, opciones.nombreRol);
        });
    }

    $('#dtUsuario tbody').on('click', '.btnPermisos', function () {
        const fila = table.row($(this).closest('tr')).data();
        if (fila) window.abrirPermisosUsuario(fila.idUsuario, fila.nickname, fila.rol?.nombreRol);
    });
    document.addEventListener('accesos:guardados', () => listarUsuarios());

    $('#frmUsuario').on('submit', function (e) {
        e.preventDefault();
        const id = $('#idUsuario').val();
        const nickname = $('#nicknameUsuario').val().trim();
        const idPersonal = $('#personalUsuario').val();
        const idRol = $('#rolUsuario').val();
        const password = $('#passwordUsuario').val();

        if (!nickname) return mostrarNotyf('warning', 'El nombre de usuario es obligatorio.');
        if (!idRol) return mostrarNotyf('warning', 'Debe seleccionar un rol.');
        if (!idPersonal) return mostrarNotyf('warning', 'Debe seleccionar un personal.');
        if (!id && !password) return mostrarNotyf('warning', 'La contraseña es obligatoria al crear el usuario.');

        const payload = { nickname, idPersonal, idRol, enviarCredenciales: $enviar.prop('checked') ? 1 : 0 };
        if (password) payload.password = password;
        if (id) payload.id = id;

        const $ambito = $('#ambitoInicialUsuario');
        if (!id && $ambito.length) {
            const [campo, valor] = String($ambito.val() || '').split(':');
            if (!valor) return mostrarNotyf('warning', 'Seleccione el ámbito inicial.');
            payload[campo] = [Number(valor)];
        }

        const nombreRol = nombreRolElegido();
        const cambioRol = Boolean(id) && rolAlEditar !== String(idRol);
        const $guardar = $('#btnGuardarUsuario').prop('disabled', true);

        $.ajax({
            type: 'POST',
            url: id ? window.urlEditar : window.urlAgregar,
            data: payload,
            success: function (response) {
                mostrarNotyf('success', response.men || 'Operación exitosa.');
                $('#agregarUsuario').one('hidden.bs.modal', function () {
                    despuesDeGuardar({
                        usuario: response.usuario || { idUsuario: Number(id), nickname },
                        nombreRol,
                        correo: response.correo,
                        ofrecer: !id || cambioRol,
                        titulo: id ? (cambioRol ? 'Rol actualizado' : 'Usuario actualizado') : 'Cuenta creada'
                    });
                });
                cerrarModalConFoco(modalUsuario);
                limpiarFormulario();
                listarUsuarios();
            },
            error: function (xhr) {
                const mensaje = xhr.responseJSON?.errors ? Object.values(xhr.responseJSON.errors).flat().join(' ') : (xhr.responseJSON?.men || xhr.responseJSON?.message || 'No se pudo guardar el usuario.');
                mostrarNotyf('error', mensaje);
            },
            complete: function () { $guardar.prop('disabled', false); }
        });
    });

    $('#dtUsuario tbody').on('click', '.btnEditar', function () {
        const id = $(this).data('id');
        const esPropio = Boolean(table.row($(this).closest('tr')).data()?.permisos?.esPropio);
        $.get(window.urlObtenerId, { id_usuario: id }, function (response) {
            const usuario = response.usuario;
            $('#idUsuario').val(usuario.idUsuario);
            $('#nicknameUsuario').val(usuario.nickname || '');
            $('#personalUsuario').val(usuario.idPersonal || '');
            $('#rolUsuario').val(usuario.idRol || '');
            $('#passwordUsuario').val('');
            rolAlEditar = String(usuario.idRol || '');
            prepararFormulario(false);
            // Nadie cambia su propio rol.
            $('#rolUsuario').prop('disabled', esPropio);
            $('#avisoRolPropio').prop('hidden', !esPropio);
            modalUsuario.show();
        });
    });

    $('#dtUsuario tbody').on('click', '.btnEliminar', function () {
        const id = $(this).data('id');
        const fila = table.row($(this).closest('tr')).data();
        const activar = fila && !fila.st_registro;
        const quien = fila.nickname;
        const aviso = esAdministrador(fila.rol?.nombreRol) ? ' Es una cuenta de Administrador.' : '';
        Mconfirmar(activar ? 'Activar usuario' : 'Desactivar usuario', activar
            ? `${quien} podrá volver a ingresar con los accesos que tenía.`
            : `${quien} perderá el acceso de inmediato y sus pedidos pendientes se cancelarán. Su historial se conserva.${aviso}`, function () {
            $.ajax({
                type: 'POST',
                url: window.urlEliminar,
                data: { id_usuario: id },
                success: function (response) {
                    mostrarNotyf('success', response.men || 'Usuario desactivado.');
                    listarUsuarios();
                },
                error: function (xhr) {
                    mostrarNotyf('error', xhr.responseJSON?.men || xhr.responseJSON?.message || 'No se pudo cambiar el estado.');
                }
            });
        });
    });

    $('#agregarUsuario').on('hidden.bs.modal', limpiarFormulario);
    llenarSelectPersonales();
    llenarSelectRoles();
    llenarAmbitoInicial();
    listarUsuarios();
});
