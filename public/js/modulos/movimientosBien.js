function escaparTextoMovimiento(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

function renderTextoMovimiento(valor, tipo) {
    if (tipo === 'display') return escaparTextoMovimiento(valor);
    if (tipo === 'sort' || tipo === 'type') return normalizarTextoOrdenMovimiento(valor);
    return String(valor ?? '');
}

function normalizarTextoOrdenMovimiento(valor) {
    return String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim()
        .toLocaleLowerCase('es');
}

function etiquetaTipoMovimiento(valor) {
    return ({
        ENTREGA: 'Entrega', TRASLADO: 'Traslado', CAMBIO_RESPONSABLE: 'Cambio de responsable',
        PRESTAMO: 'Préstamo', DEVOLUCION: 'Devolución', CORRECCION: 'Corrección', CAMBIO_ESTADO_OPERATIVO: 'Estado operativo'
    })[String(valor ?? '').toUpperCase()] || String(valor ?? 'Sin tipo registrado');
}

const rotuloCbi = cbi => (/^\s*CBI\b/i.test(String(cbi)) ? String(cbi).trim() : `CBI ${cbi}`);
function renderTipoMovimiento(valor, tipo) {
    const codigo = String(valor ?? '').toUpperCase();
    const iconos = {
        ENTREGA: 'fa-box-open', TRASLADO: 'fa-right-left', CAMBIO_RESPONSABLE: 'fa-user-gear',
        PRESTAMO: 'fa-arrow-up-from-bracket', DEVOLUCION: 'fa-arrow-down-to-bracket', CORRECCION: 'fa-rotate-left', CAMBIO_ESTADO_OPERATIVO: 'fa-screwdriver-wrench'
    };
    const etiqueta = etiquetaTipoMovimiento(valor);
    if (tipo === 'sort' || tipo === 'type') return normalizarTextoOrdenMovimiento(valor);
    if (tipo !== 'display') return etiqueta;
    return `<span class="movimiento-badge movimiento-badge--${escaparTextoMovimiento(codigo.toLowerCase())}"><i class="fa-solid ${iconos[codigo] || 'fa-circle-info'}" aria-hidden="true"></i>${escaparTextoMovimiento(etiqueta)}</span>`;
}

function formatearFechaMovimiento(valor) {
    const texto = String(valor ?? '');
    const isoConZona = texto.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2})(?:\.(\d+))?)?(Z|[+-]\d{2}:\d{2})$/i);
    if (isoConZona) {
        const [, anio, mes, dia, hora, minuto, segundo = '00', fraccion = '', zona] = isoConZona;
        const [anioNumero, mesNumero, diaNumero, horaNumero, minutoNumero, segundoNumero] = [anio, mes, dia, hora, minuto, segundo].map(Number);
        const milisegundo = Number(fraccion.padEnd(3, '0').slice(0, 3) || 0);
        const calendario = new Date(0);
        calendario.setUTCFullYear(anioNumero, mesNumero - 1, diaNumero);
        calendario.setUTCHours(horaNumero, minutoNumero, segundoNumero, milisegundo);
        const fecha = new Date(texto);
        const offset = zona.toUpperCase() === 'Z' ? null : zona.match(/[+-](\d{2}):(\d{2})$/);
        const offsetInvalido = offset && (Number(offset[1]) > 23 || Number(offset[2]) > 59);
        const calendarioInvalido = calendario.getUTCFullYear() !== anioNumero
            || calendario.getUTCMonth() !== mesNumero - 1
            || calendario.getUTCDate() !== diaNumero
            || horaNumero > 23
            || minutoNumero > 59
            || segundoNumero > 59;
        if (!Number.isFinite(fecha.getTime()) || calendarioInvalido || offsetInvalido) return texto;

        const dosDigitos = numero => String(numero).padStart(2, '0');
        return `${dosDigitos(fecha.getDate())}/${dosDigitos(fecha.getMonth() + 1)}/${fecha.getFullYear()} · ${dosDigitos(fecha.getHours())}:${dosDigitos(fecha.getMinutes())}`;
    }
    if (/^\d{4}-\d{2}-\d{2}T.*(?:Z|[+-].*)$/i.test(texto)) return texto;

    const coincidencia = texto.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
    if (!coincidencia) return texto || 'Sin fecha registrada';
    const [, anio, mes, dia, hora, minuto] = coincidencia;
    return `${dia}/${mes}/${anio}${hora ? ` · ${hora}:${minuto}` : ''}`;
}

function renderFechaMovimiento(valor, tipo) {
    if (tipo !== 'display') return valor ?? '';
    return `<time class="movimiento-fecha" datetime="${escaparTextoMovimiento(valor)}">${escaparTextoMovimiento(formatearFechaMovimiento(valor))}</time>`;
}

function renderReferenciaMovimiento(valor, tipo) {
    const texto = String(valor ?? '').trim() || 'Sin referencia documental';
    if (tipo !== 'display') return tipo === 'sort' || tipo === 'type' ? normalizarTextoOrdenMovimiento(texto) : texto;
    const visible = texto.length > 38 ? `${texto.slice(0, 35)}…` : texto;
    return `<span class="movimiento-reference" title="${escaparTextoMovimiento(texto)}">${escaparTextoMovimiento(visible)}</span>`;
}

function renderResumenMovimiento(filas, tipo, construir, etiqueta) {
    const elementos = (Array.isArray(filas) ? filas : []).map(construir);
    const completo = elementos.map(elemento => elemento.texto).join(' | ') || 'Sin registros';
    const orden = elementos.map(elemento => elemento.orden ?? elemento.texto).join(' | ') || 'Sin registros';
    if (tipo !== 'display') return tipo === 'sort' || tipo === 'type' ? normalizarTextoOrdenMovimiento(orden) : completo;
    if (!elementos.length) return '<span class="movimiento-empty-value">Sin registros asociados</span>';
    const primero = elementos[0];
    const secundario = primero.secundario ?? (primero.principal ? primero.texto.slice(primero.principal.length).replace(/^\s*[·|]\s*/, '') : '');
    const secundarioVisible = secundario.length > 68 ? `${secundario.slice(0, 65)}…` : secundario;
    const vista = primero.principal
        ? `<strong class="movimiento-summary__identifier">${escaparTextoMovimiento(primero.principal)}</strong>${secundarioVisible ? `<span class="movimiento-summary__secondary">${escaparTextoMovimiento(secundarioVisible)}</span>` : ''}`
        : escaparTextoMovimiento(primero.texto.length > 76 ? `${primero.texto.slice(0, 73)}…` : primero.texto);
    const adicional = elementos.length > 1 ? `<span class="movimiento-summary__count">${elementos.length} ${escaparTextoMovimiento(etiqueta)}</span>` : '';
    return `<span class="movimiento-summary"><span class="movimiento-summary__text" title="${escaparTextoMovimiento(completo)}">${vista}</span>${adicional}</span>`;
}

function renderBienesMovimiento(filas, tipo) {
    return renderResumenMovimiento(filas, tipo, detalle => {
        const id = detalle.idBien ?? '—';
        const identificador = `Bien #${id}`;
        const descripcion = detalle.bien?.descripcion || 'Sin descripción registrada';
        const cbi = detalle.bien?.cbi ? rotuloCbi(detalle.bien.cbi) : '';
        const secundario = [cbi, descripcion].filter(Boolean).join(' · ');
        return { texto: `${identificador} · ${secundario}`, principal: identificador, secundario, orden: `${String(id).padStart(12, '0')} ${secundario}` };
    }, 'bienes');
}

function renderUbicacionMovimiento(filas, tipo) {
    return renderResumenMovimiento(filas, tipo, detalle => {
        const origen = detalle.nombreSalaOrigen || 'Sin ubicación registrada';
        const destino = detalle.nombreSalaDestino || 'Sin ubicación registrada';
        return { texto: `${origen} → ${destino}` };
    }, 'ubicaciones');
}

function ladosSnapshotGrupos(detalle) {
    if (Array.isArray(detalle?.grupos_snapshot_lados_visibles)) {
        return detalle.grupos_snapshot_lados_visibles.filter(lado => lado === 'origen' || lado === 'destino');
    }
    return detalle?.grupos_snapshot_completo ? ['origen', 'destino'] : [];
}

function textoGruposSnapshot(detalle, lado, ladosVisibles) {
    if (!ladosVisibles.includes(lado)) return 'No disponible en este \u00e1mbito';
    const nombres = (Array.isArray(detalle?.grupos_snapshot) ? detalle.grupos_snapshot : [])
        .filter(grupo => grupo.lado === lado)
        .map(grupo => grupo.nombreGrupo)
        .filter(Boolean);
    return nombres.length ? nombres.join(', ') : 'Sin grupo asociado';
}

function renderGruposMovimiento(filas, tipo) {
    return renderResumenMovimiento(filas, tipo, detalle => {
        const lados = ladosSnapshotGrupos(detalle);
        if (!lados.length) return { texto: 'Snapshot hist\u00f3rico no disponible' };
        return {
            texto: `${textoGruposSnapshot(detalle, 'origen', lados)} \u2192 ${textoGruposSnapshot(detalle, 'destino', lados)}`,
        };
    }, 'cambios');
}
function renderResponsablesMovimiento(filas, tipo) {
    return renderResumenMovimiento(filas, tipo, detalle => {
        if (!detalle.nombrePersonalAnterior && !detalle.nombrePersonalNuevo) return { texto: 'Sin responsable' };
        const anterior = detalle.nombrePersonalAnterior || 'Sin responsable';
        const nuevo = detalle.nombrePersonalNuevo || 'Sin responsable';
        return { texto: `${anterior} → ${nuevo}` };
    }, 'responsables');
}

function botonDetalleMovimiento(id, tipo, abierto = false) {
    const idSeguro = escaparTextoMovimiento(id);
    const panelId = `detalle-${tipo}-${idSeguro}`;
    const etiqueta = abierto ? 'Ocultar detalle' : 'Ver detalle';
    return `<button type="button" class="btn btn-sm btn-outline-secondary movimiento-detail-toggle" data-tipo-detalle="${tipo}" aria-expanded="${abierto}" aria-controls="${panelId}" aria-label="${etiqueta} del registro ${idSeguro}" title="${etiqueta}"><i class="fa-solid ${abierto ? 'fa-chevron-up' : 'fa-chevron-down'}" aria-hidden="true"></i></button>`;
}

function detalleCampoMovimiento(etiqueta, valor) {
    if (valor === null || valor === undefined || String(valor).trim() === '') return '';
    return `<div class="movimiento-detail__field"><dt>${escaparTextoMovimiento(etiqueta)}</dt><dd>${escaparTextoMovimiento(valor)}</dd></div>`;
}

function alternarDetalleMovimiento(fila, boton, contenido, id, tipo) {
    if (fila.child.isShown()) {
        fila.child.hide();
        boton.attr({ 'aria-expanded': 'false', 'aria-label': `Ver detalle del ${tipo} ${id}`, title: 'Ver detalle' })
            .find('i').removeClass('fa-chevron-up').addClass('fa-chevron-down');
        return false;
    }
    fila.child(contenido, 'movimiento-detail-row').show();
    boton.attr({ 'aria-expanded': 'true', 'aria-label': `Ocultar detalle del ${tipo} ${id}`, title: 'Ocultar detalle' })
        .find('i').removeClass('fa-chevron-down').addClass('fa-chevron-up');
    return true;
}

function activarTooltipsCabeceraMovimientos(selector) {
    const raiz = document.querySelector(`${selector}_wrapper .dt-scroll-head`);
    if (!raiz || !window.bootstrap?.Tooltip || raiz.dataset.movimientoDetalleTooltip === 'true') return;
    new window.bootstrap.Tooltip(raiz, {
        selector: '[data-bs-toggle="tooltip"]',
        trigger: 'hover focus click',
        container: 'body',
    });
    raiz.dataset.movimientoDetalleTooltip = 'true';
}

function gruposDetalleMovimiento(detalle, lado) {
    const lados = ladosSnapshotGrupos(detalle);
    if (!lados.length) return 'Snapshot hist\u00f3rico no disponible';
    return textoGruposSnapshot(detalle, lado, lados);
}
function botonCorregirMovimiento(movimiento) {
    const corregible = ['TRASLADO', 'ENTREGA', 'CAMBIO_RESPONSABLE'].includes(String(movimiento?.tipo ?? '').toUpperCase());
    if (!corregible || !(typeof window !== 'undefined' && window.movimientosAcciones || []).includes('corregir')) return '';
    return `<button type="button" class="btn btn-sm btn-outline-danger btn-corregir-movimiento ms-auto" data-id="${escaparTextoMovimiento(movimiento.idMovimientoBien)}" title="Registra un evento nuevo que deshace este; el original se conserva"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Corregir</button>`;
}
function renderDetalleMovimiento(movimiento) {
    const detalles = Array.isArray(movimiento?.detalles) ? movimiento.detalles : [];
    const bienes = detalles.length ? detalles.map(detalle => `
        <article class="movimiento-detail__asset">
            <h4>Bien #${escaparTextoMovimiento(detalle.idBien ?? '—')}</h4>
            <p>${escaparTextoMovimiento(detalle.bien?.descripcion || 'Sin descripción registrada')}</p>
            <dl class="movimiento-detail__fields">
                ${detalleCampoMovimiento('Ubicación de origen', detalle.nombreSalaOrigen || 'Sin ubicación registrada')}
                ${detalleCampoMovimiento('Ubicación de destino', detalle.nombreSalaDestino || 'Sin ubicación registrada')}
                ${detalleCampoMovimiento('Grupos anteriores', gruposDetalleMovimiento(detalle, 'origen'))}
                ${detalleCampoMovimiento('Grupos nuevos', gruposDetalleMovimiento(detalle, 'destino'))}
                ${detalleCampoMovimiento('Responsable anterior', detalle.nombrePersonalAnterior || 'Sin responsable registrado')}
                ${detalleCampoMovimiento('Responsable nuevo', detalle.nombrePersonalNuevo || 'Sin responsable registrado')}
            </dl>
        </article>`).join('') : '<p class="movimiento-empty-value">No hay bienes asociados.</p>';
    return `<div class="movimiento-detail" id="detalle-movimiento-${escaparTextoMovimiento(movimiento?.idMovimientoBien)}">
        <div class="movimiento-detail__heading"><strong>Detalle del movimiento #${escaparTextoMovimiento(movimiento?.idMovimientoBien)}</strong><span class="movimiento-badge movimiento-badge--neutral">${escaparTextoMovimiento(etiquetaTipoMovimiento(movimiento?.tipo))}</span>${botonCorregirMovimiento(movimiento)}</div>
        <dl class="movimiento-detail__fields movimiento-detail__metadata">
            ${detalleCampoMovimiento('Fecha', formatearFechaMovimiento(movimiento?.fechaMovimiento))}
            ${detalleCampoMovimiento('Registrado por', movimiento?.nombreUsuario || 'Usuario no disponible')}
            ${detalleCampoMovimiento('Referencia', movimiento?.referenciaDocumental || 'Sin referencia documental')}
            ${detalleCampoMovimiento('Observaciones', movimiento?.observaciones)}
        </dl>
        <div class="movimiento-detail__assets">${bienes}</div>
    </div>`;
}

function destinatarioPrestamo(prestamo) {
    return prestamo?.tipoDestinatario === 'EXTERNO'
        ? [prestamo.nombreDestinatarioExterno, prestamo.entidadExterna].filter(Boolean).join(' · ') || 'Sin destinatario registrado'
        : prestamo?.destinatario_personal
            ? `${prestamo.destinatario_personal.nombre} ${prestamo.destinatario_personal.apellido}`.trim()
            : 'Personal institucional';
}

function renderDetallePrestamo(prestamo) {
    const detalles = Array.isArray(prestamo?.detalles) ? prestamo.detalles : [];
    const bienes = detalles.length ? detalles.map(detalle => `
        <article class="movimiento-detail__asset">
            <h4>${escaparTextoMovimiento(`Bien #${detalle.idBien ?? '—'}`)}</h4>
            ${detalle.bien?.cbi ? `<p class="movimiento-detail__identifier-secondary">${escaparTextoMovimiento(rotuloCbi(detalle.bien.cbi))}</p>` : ''}
            <p>${escaparTextoMovimiento(detalle.bien?.descripcion || 'Sin descripción registrada')}</p>
            <span class="movimiento-badge movimiento-badge--${detalle.devolucion ? 'success' : 'warning'}">${detalle.devolucion ? 'Devuelto' : 'Pendiente de devolución'}</span>
        </article>`).join('') : '<p class="movimiento-empty-value">No hay bienes asociados.</p>';
    return `<div class="movimiento-detail" id="detalle-prestamo-${escaparTextoMovimiento(prestamo?.idPrestamoBien)}">
        <div class="movimiento-detail__heading"><strong>Detalle del préstamo #${escaparTextoMovimiento(prestamo?.idPrestamoBien)}</strong></div>
        <dl class="movimiento-detail__fields movimiento-detail__metadata">
            ${detalleCampoMovimiento('Tipo de destinatario', prestamo?.tipoDestinatario === 'EXTERNO' ? 'Externo' : prestamo?.tipoDestinatario === 'INTERNO' ? 'Institucional' : 'No especificado')}
            ${detalleCampoMovimiento('Destinatario', destinatarioPrestamo(prestamo))}
            ${prestamo?.tipoDestinatario === 'EXTERNO' ? detalleCampoMovimiento('Entidad receptora', prestamo.entidadExterna || 'Sin entidad registrada') : ''}
            ${detalleCampoMovimiento('Fecha de préstamo', formatearFechaMovimiento(prestamo?.fechaPrestamo))}
            ${detalleCampoMovimiento('Retorno previsto', formatearFechaMovimiento(prestamo?.fechaPrevistaRetorno))}
            ${detalleCampoMovimiento('Estado', prestamo?.estado || 'Sin estado registrado')}
        </dl>
        <div class="movimiento-detail__assets">${bienes}</div>
    </div>`;
}

function columnasHistorialMovimiento(escapar) {
    return [
        { data: 'idMovimientoBien', width: '50px', className: 'text-center movimiento-col-detalle', orderable: false, searchable: false, render: (v, type) => type === 'display' ? botonDetalleMovimiento(v, 'movimiento') : '' },
        { data: 'idMovimientoBien', width: '72px', className: 'text-center movimiento-col-id', orderable: true, searchable: true, render: (v, type) => type === 'display' ? `<span class="tabla-id">#${escapar(v)}</span>` : (v ?? '') },
        { data: 'fechaMovimiento', width: '120px', className: 'text-center movimiento-col-fecha', orderable: true, searchable: true, render: renderFechaMovimiento },
        { data: 'tipo', width: '160px', className: 'text-center movimiento-col-tipo', orderable: true, searchable: true, render: renderTipoMovimiento },
        { data: 'detalles', width: '170px', className: 'movimiento-col-bienes', orderable: true, searchable: true, render: renderBienesMovimiento },
        { data: 'detalles', width: '170px', className: 'movimiento-col-ubicacion', orderable: true, searchable: true, render: renderUbicacionMovimiento },
        { data: 'detalles', width: '96px', className: 'movimiento-col-grupos', visible: false, orderable: true, searchable: true, render: renderGruposMovimiento },
        { data: 'detalles', width: '150px', className: 'movimiento-col-responsable', orderable: true, searchable: true, render: renderResponsablesMovimiento },
        { data: 'nombreUsuario', width: '156px', className: 'movimiento-col-usuario', visible: false, orderable: true, searchable: true, render: (v, type) => renderTextoMovimiento(v || 'Usuario no disponible', type) },
        { data: 'referenciaDocumental', width: '126px', className: 'movimiento-col-referencia', visible: false, orderable: true, searchable: true, render: renderReferenciaMovimiento }
    ];
}

function columnasPrestamosMovimiento(escapar, editar) {
    return [
        { data: 'idPrestamoBien', width: '52px', className: 'text-center movimiento-col-detalle', orderable: false, searchable: false, render: (v, type) => type === 'display' ? botonDetalleMovimiento(v, 'prestamo') : '' },
        { data: 'idPrestamoBien', width: '72px', className: 'text-center movimiento-col-id', orderable: true, searchable: true, render: (v, type) => type === 'display' ? `<span class="tabla-id">#${escapar(v)}</span>` : (v ?? '') },
        { data: null, width: '100px', className: 'movimiento-col-destinatario', orderable: true, searchable: true, render: (_v, type, p) => renderTextoMovimiento(destinatarioPrestamo(p), type) },
        { data: 'detalles', width: '170px', className: 'movimiento-col-bienes', orderable: true, searchable: true, render: renderBienesMovimiento },
        { data: 'fechaPrestamo', width: '120px', className: 'text-center movimiento-col-fecha', orderable: true, searchable: true, render: renderFechaMovimiento },
        { data: 'fechaPrevistaRetorno', width: '130px', className: 'text-center movimiento-col-fecha', orderable: true, searchable: true, render: renderFechaMovimiento },
        { data: 'estado', width: '170px', className: 'col-centro movimiento-col-estado', orderable: true, searchable: true, render: renderEstadoPrestamo },
        { data: 'idPrestamoBien', width: '90px', className: 'text-center movimiento-col-acciones', orderable: false, searchable: false, render: (id, type, p) => {
            if (type !== 'display' || !editar || p.estado !== 'VIGENTE') return '';
            const detalle = (p.detalles || []).find(d => !d.devolucion);
            if (!detalle) return '';
            return TablaEstandar.grupo([
                TablaEstandar.boton({ id, clase: 'btn-extender-prestamo', icono: 'calendar-plus', texto: 'Extender plazo', variante: 'editar', datos: { fecha: escapar(p.fechaPrevistaRetorno) } }),
                TablaEstandar.boton({ id: detalle.idPrestamoBienDetalle, clase: 'btn-devolver-prestamo', icono: 'box-arrow-in-left', texto: 'Registrar devolución', variante: 'ver' })
            ]);
        } }
    ];
}

function renderEstadoPrestamo(valor, tipo, prestamo) {
    const fecha = String(prestamo?.fechaPrevistaRetorno ?? '').slice(0, 10);
    const vencido = prestamo?.estado === 'VIGENTE' && fecha && fecha < new Date().toISOString().slice(0, 10);
    const etiqueta = vencido ? 'Vencido · en seguimiento' : (String(valor ?? '') || 'Sin estado registrado');
    if (tipo === 'sort' || tipo === 'type') return normalizarTextoOrdenMovimiento(valor);
    if (tipo !== 'display') return etiqueta;
    const clase = vencido ? 'danger' : prestamo?.estado === 'VIGENTE' ? 'warning' : prestamo?.estado === 'DEVUELTO' ? 'success' : 'neutral';
    const icono = vencido ? 'exclamation-triangle' : prestamo?.estado === 'VIGENTE' ? 'clock' : prestamo?.estado === 'DEVUELTO' ? 'check-circle' : 'info-circle';
    return `<span class="status-pill status-pill--${clase}"><i class="bi bi-${icono} me-1" aria-hidden="true"></i>${escaparTextoMovimiento(etiqueta)}</span>`;
}

function resumenBienesAlerta(bienes) {
    const filas = Array.isArray(bienes) ? bienes : [];
    if (!filas.length) return 'Bien asociado no disponible';
    const resumen = filas.slice(0, 2).map(bien => {
        const identificador = bien.cbi ? rotuloCbi(bien.cbi) : `Bien #${bien.idBien ?? '—'}`;
        return `${identificador} · ${bien.descripcion || 'Sin descripción registrada'}`;
    });
    if (filas.length > resumen.length) resumen.push(`y ${filas.length - resumen.length} bien(es) más`);
    return resumen.join(' | ');
}

function datosPresentacionAlerta(categoria, fila) {
    const esPrestamo = categoria === 'porVencer' || categoria === 'vencidos';
    const bienes = esPrestamo ? fila?.bienes : fila?.bien ? [fila.bien] : [fila];
    const id = esPrestamo ? fila?.idPrestamoBien : categoria === 'investigacion' ? fila?.idIncidenciaBien : fila?.idBien;
    const cbi = bienes?.[0]?.cbi || fila?.cbi || 'bien sin CBI';
    return {
        id,
        esPrestamo,
        cbi,
        icono: categoria === 'porVencer' ? 'fa-calendar-day'
            : categoria === 'vencidos' ? 'fa-triangle-exclamation'
                : categoria === 'investigacion' ? 'fa-magnifying-glass' : 'fa-screwdriver-wrench',
        clase: categoria === 'vencidos' ? 'danger'
            : categoria === 'porVencer' || categoria === 'investigacion' ? 'warning' : 'neutral',
        bienes: resumenBienesAlerta(bienes),
        titulo: categoria === 'porVencer' ? 'Préstamo próximo a vencer'
            : categoria === 'vencidos' ? 'Préstamo vencido'
                : categoria === 'investigacion' ? `${etiquetaTipoMovimiento(fila?.tipo)} pendiente de investigación`
                    : 'Bien requiere atención operativa',
        estado: categoria === 'porVencer' ? 'Vigente · por vencer'
            : categoria === 'vencidos' ? 'Vencido · devolución pendiente'
                : categoria === 'investigacion' ? 'Investigación abierta'
                    : fila?.estado_operativo?.nombre || 'Estado operativo no disponible',
        fecha: categoria === 'porVencer' || categoria === 'vencidos'
            ? `Retorno previsto: ${formatearFechaMovimiento(fila?.fechaPrevistaRetorno)}`
            : categoria === 'investigacion' && fila?.fechaRegistro
                ? `Registrada: ${formatearFechaMovimiento(fila.fechaRegistro)}` : 'Estado operativo actual',
        accion: esPrestamo ? 'Ver préstamo' : categoria === 'investigacion' ? 'Ver incidencia' : 'Gestionar bien',
    };
}

function resolverGruposDestino(gruposDisponibles, decision, idsSeleccionados) {
    const grupos = Array.isArray(gruposDisponibles) ? gruposDisponibles : [];
    if (grupos.length === 0) return { valido: true, ids: [], mensaje: 'La sala no tiene grupos; los bienes quedarán sin grupo.' };
    if (decision === 'sin_grupo') return { valido: true, ids: [], mensaje: 'Los bienes quedarán sin grupo.' };
    if (decision !== 'grupos') return { valido: false, ids: [], mensaje: 'Seleccione grupos o indique que los bienes quedarán sin grupo.' };

    const ids = [...new Set((idsSeleccionados || []).map(String))];
    if (ids.length === 0) return { valido: false, ids: [], mensaje: 'Seleccione al menos un grupo o elija dejar los bienes sin grupo.' };
    const disponibles = new Set(grupos.map(grupo => String(grupo.idGrupo)));
    if (ids.some(id => !disponibles.has(id))) return { valido: false, ids: [], mensaje: 'La selección contiene grupos que no pertenecen a la sala de destino.' };
    const nombres = ids.map(id => grupos.find(grupo => String(grupo.idGrupo) === id)?.nombre).filter(Boolean);
    return { valido: true, ids, mensaje: `Se asignarán ${nombres.join(', ')} a cada bien seleccionado.` };
}

function normalizarBusquedaGrupo(valor) {
    return String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
}

function filtrarGruposDestino(grupos, termino) {
    const consulta = normalizarBusquedaGrupo(termino).trim();
    const filas = Array.isArray(grupos) ? grupos : [];
    if (!consulta) return filas;
    const terminos = consulta.split(/\s+/).filter(Boolean);
    return filas.filter(grupo => {
        const texto = normalizarBusquedaGrupo(`${grupo?.nombre ?? ''} ${grupo?.idGrupo ?? ''} ${grupo?.observacion ?? ''}`);
        return terminos.every(token => texto.includes(token));
    });
}

function actualizarSeleccionGrupoDestino(grupos, idsActuales, idGrupo, seleccionado) {
    const disponibles = new Set((Array.isArray(grupos) ? grupos : []).map(grupo => String(grupo.idGrupo)));
    const ids = [...new Set((Array.isArray(idsActuales) ? idsActuales : []).map(String))]
        .filter(id => disponibles.has(id));
    const id = String(idGrupo);
    if (!disponibles.has(id)) return ids;
    return seleccionado
        ? (ids.includes(id) ? ids : [...ids, id])
        : ids.filter(actual => actual !== id);
}

function resumenGruposActuales(bienes, idsSeleccionados) {
    const ids = new Set((idsSeleccionados || []).map(String));
    return (bienes || []).filter(bien => ids.has(String(bien.idBien))).map(bien => {
        const grupos = (bien.gruposActuales || []).map(grupo => grupo.nombre).filter(Boolean);
        return `${bien.etiqueta} — ${bien.nombreSalaActual || 'Sala sin nombre'} — ${grupos.length ? grupos.join(', ') : 'Sin grupo'}`;
    });
}

function respuestaGruposDestinoVigente(solicitud, solicitudActual, idSalaRespuesta, idSalaSeleccionada, esTraslado) {
    return esTraslado && solicitud === solicitudActual && String(idSalaRespuesta) === String(idSalaSeleccionada || '');
}

function bienesEnOtraSala(bienes, idsSeleccionados, idSalaDestino) {
    const ids = new Set((idsSeleccionados || []).map(String));
    return (bienes || []).filter(bien => ids.has(String(bien.idBien)))
        .every(bien => String(bien.idSala) !== String(idSalaDestino));
}

function crearControlVersionSolicitudes() {
    let versionActual = 0;
    return {
        nueva: () => ++versionActual,
        esActual: version => version === versionActual
    };
}

function estadoContadoresAlertas(estado, respuesta = {}) {
    if (estado === 'disponible') {
        return {
            valores: respuesta.conteos
                ? [respuesta.conteos.porVencer, respuesta.conteos.vencidos, respuesta.conteos.investigacion, respuesta.conteos.revision]
                : [respuesta.porVencer || [], respuesta.vencidos || [], respuesta.investigacion || [], respuesta.revision || []].map(filas => filas.length),
            mensaje: 'Alertas actualizadas.',
            ocupado: false
        };
    }

    if (estado === 'error') {
        return { valores: ['—', '—', '—', '—'], mensaje: 'Alertas no disponibles.', ocupado: false };
    }

    return { valores: ['…', '…', '…', '…'], mensaje: 'Cargando alertas operativas…', ocupado: true };
}

function iniciarEnvioFormularioUnico(formulario, textoProcesando) {
    if (!formulario || formulario.dataset.envioEnCurso === 'true') return null;

    const boton = formulario.querySelector('button[type="submit"], input[type="submit"], button:not([type])');
    if (!boton || boton.disabled) return null;

    const textoOriginal = boton.textContent;
    formulario.dataset.envioEnCurso = 'true';
    formulario.setAttribute('aria-busy', 'true');
    boton.disabled = true;
    boton.setAttribute('aria-busy', 'true');
    boton.textContent = textoProcesando;

    let finalizado = false;
    return function finalizarEnvio() {
        if (finalizado) return;
        finalizado = true;
        delete formulario.dataset.envioEnCurso;
        formulario.removeAttribute('aria-busy');
        boton.disabled = false;
        boton.removeAttribute('aria-busy');
        boton.textContent = textoOriginal;
    };
}

function extraerMensajeErrorMovimiento(xhr, fallback) {
    const respuesta = xhr?.responseJSON || {};
    const mensajes = [];
    if (respuesta.message) mensajes.push(String(respuesta.message));
    Object.values(respuesta.errors || {}).flat().forEach(mensaje => {
        if (mensaje && !mensajes.includes(String(mensaje))) mensajes.push(String(mensaje));
    });
    return mensajes.join(' ') || fallback;
}

const LIMITE_BIENES_OPERACION = 100;

function normalizarBusquedaBien(valor) {
    return String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
}

function camposBusquedaBien(bien) {
    return [
        bien?.cbi,
        bien?.codigoPatrimonial,
        bien?.descripcion,
        bien?.marca,
        bien?.modelo,
        bien?.serieMedida,
        bien?.color,
        bien?.otrasEspecificaciones,
    ].filter(valor => valor !== null && valor !== undefined && String(valor).trim() !== '').join(' ');
}

function filtrarBienesSelector(bienes, termino) {
    const consulta = normalizarBusquedaBien(termino).trim();
    const filas = Array.isArray(bienes) ? bienes : [];
    if (!consulta) return filas;

    const terminos = consulta.split(/\s+/).filter(Boolean);
    return filas.filter(bien => {
        const texto = normalizarBusquedaBien(camposBusquedaBien(bien));
        return terminos.every(token => texto.includes(token));
    });
}

function actualizarSeleccionBien(idsActuales, id, seleccionado, modo = 'multiple', limite = LIMITE_BIENES_OPERACION) {
    const ids = [...new Set((Array.isArray(idsActuales) ? idsActuales : [idsActuales])
        .filter(valor => valor !== null && valor !== undefined && String(valor) !== '')
        .map(String))];
    const valor = String(id);

    if (modo === 'single') {
        return { ids: seleccionado ? [valor] : ids.filter(actual => actual !== valor), excedido: false };
    }

    if (!seleccionado) return { ids: ids.filter(actual => actual !== valor), excedido: false };
    if (ids.includes(valor)) return { ids, excedido: false };
    if (ids.length >= limite) return { ids, excedido: true };
    return { ids: [...ids, valor], excedido: false };
}

function crearEstadoSeleccionBien(modo = 'multiple', limite = LIMITE_BIENES_OPERACION) {
    let ids = [];
    return {
        obtener: () => [...ids],
        sincronizar: valores => {
            const entrada = Array.isArray(valores) ? valores : [valores];
            ids = [...new Set(entrada.filter(valor => valor !== null && valor !== undefined && String(valor) !== '').map(String))];
            if (modo === 'single') ids = ids.slice(0, 1);
            if (modo === 'multiple') ids = ids.slice(0, limite);
            return [...ids];
        },
        cambiar: (id, seleccionado) => {
            const resultado = actualizarSeleccionBien(ids, id, seleccionado, modo, limite);
            if (!resultado.excedido) ids = resultado.ids;
            return { ...resultado, ids: [...ids] };
        },
    };
}

function estadoResultadosSelectorBien({ cargando = false, error = '', total = 0, encontrados = 0, termino = '' } = {}) {
    if (cargando) return 'Cargando bienes…';
    if (error) return 'No se pudieron cargar los bienes. Reintente la carga de opciones.';
    if (!total) return 'No hay bienes disponibles para esta operación.';
    if (!encontrados) return termino ? 'No se encontraron bienes con esos criterios.' : 'No hay bienes disponibles.';
    return `${encontrados} ${encontrados === 1 ? 'resultado' : 'resultados'} disponibles.`;
}

function crearSelectorBienes(elemento) {
    const idFuente = elemento.dataset.selectorSource;
    const fuente = document.getElementById(idFuente);
    const busqueda = elemento.querySelector('[data-selector-busqueda]');
    const resultados = elemento.querySelector('[data-selector-resultados]');
    const seleccionados = elemento.querySelector('[data-selector-seleccionados]');
    const estado = elemento.querySelector('[data-selector-estado]');
    const conteo = elemento.querySelector('[data-selector-conteo]');
    const modo = elemento.dataset.selectorModo === 'single' ? 'single' : 'multiple';
    const nombre = elemento.dataset.selectorLabel || 'bienes';
    const seleccion = crearEstadoSeleccionBien(modo);
    let bienes = [];
    let cargando = true;
    let error = '';
    let avisoLimite = false;
    let motivoBloqueo = () => '';
    const bloqueado = bien => String(motivoBloqueo(bien) || '');

    function actualizarConteo() {
        const cantidad = seleccion.obtener().length;
        if (conteo) {
            conteo.textContent = modo === 'multiple'
                ? `${cantidad}/${LIMITE_BIENES_OPERACION} seleccionados`
                : (cantidad ? '1 seleccionado' : 'Sin selección');
        }
    }

    function crearEtiquetaBien(bien) {
        const codigo = bien.codigoPatrimonial || bien.cbi || `Bien ${bien.idBien}`;
        const secundarios = [
            bien.codigoPatrimonial && bien.cbi ? rotuloCbi(bien.cbi) : '',
            bien.marca,
            bien.modelo,
        ].filter(Boolean);
        return { codigo: String(codigo), descripcion: String(bien.descripcion || 'Sin descripción'), secundarios };
    }

    function mostrarSeleccionados() {
        seleccionados.replaceChildren();
        const ids = seleccion.obtener();
        ids.forEach(id => {
            const bien = bienes.find(fila => String(fila.idBien) === id);
            if (!bien) return;
            const etiqueta = crearEtiquetaBien(bien);
            const chip = document.createElement('span');
            chip.className = 'selector-bienes__chip';
            const texto = document.createElement('span');
            texto.textContent = `${etiqueta.codigo} · ${etiqueta.descripcion}`;
            chip.append(texto);
            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'selector-bienes__quitar';
            quitar.setAttribute('aria-label', `Quitar ${etiqueta.codigo} ${etiqueta.descripcion} de ${nombre}`);
            quitar.title = 'Quitar selección';
            const icono = document.createElement('i');
            icono.className = 'fa-solid fa-xmark';
            icono.setAttribute('aria-hidden', 'true');
            quitar.append(icono);
            quitar.addEventListener('click', () => {
                seleccion.cambiar(id, false);
                avisoLimite = false;
                actualizarFuente();
                busqueda.focus();
            });
            chip.append(quitar);
            seleccionados.append(chip);
        });
        actualizarConteo();
    }

    function estadoActual(coincidencias) {
        estado.textContent = avisoLimite && seleccion.obtener().length >= LIMITE_BIENES_OPERACION
            ? `Límite de ${LIMITE_BIENES_OPERACION} bienes alcanzado. Quite uno para agregar otro.`
            : estadoResultadosSelectorBien({
                cargando,
                error,
                total: bienes.length,
                encontrados: coincidencias,
                termino: busqueda.value,
            });
        elemento.setAttribute('aria-busy', cargando ? 'true' : 'false');
    }

    function mostrarResultados() {
        resultados.replaceChildren();
        if (cargando || error || bienes.length === 0) {
            estadoActual(0);
            return;
        }

        const filas = filtrarBienesSelector(bienes, busqueda.value);
        const idsElegidos = new Set(seleccion.obtener());
        const alLimite = modo === 'multiple' && idsElegidos.size >= LIMITE_BIENES_OPERACION;
        filas.forEach((bien, indice) => {
            const id = String(bien.idBien);
            const etiqueta = crearEtiquetaBien(bien);
            const controlId = `${idFuente}-resultado-${indice}`;
            const fila = document.createElement('label');
            fila.className = 'selector-bienes__resultado';
            fila.htmlFor = controlId;

            const control = document.createElement('input');
            control.type = modo === 'multiple' ? 'checkbox' : 'radio';
            control.className = 'form-check-input mt-1';
            control.id = controlId;
            control.name = `${idFuente}-seleccion`;
            control.value = id;
            control.checked = idsElegidos.has(id);
            const motivo = bloqueado(bien);
            control.disabled = !!motivo || cargando || error || (modo === 'multiple' && alLimite && !control.checked);
            if (motivo) { fila.classList.add('is-bloqueado'); fila.title = motivo; }
            control.addEventListener('change', () => {
                const cambio = seleccion.cambiar(id, control.checked);
                const idFoco = control.id;
                avisoLimite = cambio.excedido;
                if (cambio.excedido) {
                    control.checked = false;
                    actualizarConteo();
                    estadoActual(filas.length);
                    return;
                }
                actualizarFuente(idFoco);
            });

            const cuerpo = document.createElement('span');
            cuerpo.className = 'selector-bienes__texto';
            const encabezado = document.createElement('strong');
            encabezado.textContent = `${etiqueta.codigo} · ${etiqueta.descripcion}`;
            cuerpo.append(encabezado);
            if (etiqueta.secundarios.length) {
                const secundario = document.createElement('small');
                secundario.textContent = etiqueta.secundarios.join(' · ');
                cuerpo.append(secundario);
            }
            const ubicacion = [bien.nombreSalaActual, bien.unidad, bien.responsable ? `Resp.: ${bien.responsable}` : 'Sin responsable', bien.estadoNombre].filter(Boolean);
            if (ubicacion.length) {
                const lugar = document.createElement('small');
                lugar.className = 'selector-bienes__lugar';
                lugar.textContent = ubicacion.join(' · ');
                cuerpo.append(lugar);
            }
            if (motivo) {
                const aviso = document.createElement('em');
                aviso.className = 'selector-bienes__motivo';
                aviso.textContent = motivo;
                cuerpo.append(aviso);
            }
            fila.append(control, cuerpo);
            resultados.append(fila);
        });
        estadoActual(filas.length);
    }

    function actualizarFuente(idFoco = null) {
        const ids = seleccion.obtener();
        $(fuente).val(modo === 'single' ? (ids[0] || '') : ids).trigger('change');
        if (idFoco) window.setTimeout(() => document.getElementById(idFoco)?.focus(), 0);
    }

    function sincronizarFuente() {
        seleccion.sincronizar($(fuente).val() || []);
        mostrarSeleccionados();
        mostrarResultados();
    }

    busqueda.addEventListener('input', () => {
        avisoLimite = false;
        mostrarResultados();
    });
    busqueda.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
    });
    $(fuente).on('change.selectorBienes', sincronizarFuente);
    if (fuente.form) {
        fuente.form.addEventListener('reset', () => window.setTimeout(sincronizarFuente, 0));
    }

    return {
        definirBloqueo(funcion) {
            motivoBloqueo = typeof funcion === 'function' ? funcion : () => '';
            Array.from(fuente.options).forEach(opcion => { opcion.disabled = !!opcion.value && !!bloqueado(bienes.find(b => String(b.idBien) === opcion.value) || {}); });
            seleccion.sincronizar(seleccion.obtener().filter(id => !bloqueado(bienes.find(b => String(b.idBien) === id) || {})));
            actualizarFuente();
        },
        cargar(opciones, placeholder = null) {
            const idsPrevios = seleccion.obtener();
            bienes = Array.isArray(opciones) ? opciones : [];
            fuente.replaceChildren();
            if (placeholder !== null) {
                const opcionInicial = document.createElement('option');
                opcionInicial.value = '';
                opcionInicial.textContent = placeholder;
                opcionInicial.defaultSelected = true;
                fuente.append(opcionInicial);
            }
            bienes.forEach(bien => {
                const opcion = document.createElement('option');
                opcion.value = String(bien.idBien);
                const etiqueta = crearEtiquetaBien(bien);
                opcion.textContent = `${etiqueta.codigo} · ${etiqueta.descripcion}${etiqueta.secundarios.length ? ` · ${etiqueta.secundarios.join(' · ')}` : ''}`;
                opcion.disabled = !!bloqueado(bien);
                fuente.append(opcion);
            });
            const disponibles = new Set(bienes.filter(bien => !bloqueado(bien)).map(bien => String(bien.idBien)));
            seleccion.sincronizar(idsPrevios.filter(id => disponibles.has(String(id))));
            cargando = false;
            error = '';
            busqueda.disabled = bienes.length === 0;
            actualizarFuente();
        },
        seleccionar(id) {
            const bien = bienes.find(fila => String(fila.idBien) === String(id));
            if (!bien || cargando || error) return false;
            seleccion.sincronizar([String(id)]);
            busqueda.value = crearEtiquetaBien(bien).codigo;
            mostrarSeleccionados();
            mostrarResultados();
            actualizarFuente();
            return true;
        },
        iniciarCarga() {
            cargando = true;
            error = '';
            busqueda.disabled = true;
            resultados.replaceChildren();
            mostrarSeleccionados();
            estadoActual(0);
        },
        fallo(mensaje = 'No se pudieron cargar las opciones.') {
            cargando = false;
            error = mensaje;
            busqueda.disabled = true;
            resultados.replaceChildren();
            mostrarSeleccionados();
            estadoActual(0);
        },
        obtenerIds: () => seleccion.obtener(),
        disponible: () => !cargando && !error,
    };
}

$(function () {
    $('#cargandoGruposDestino').attr({ role: 'status', 'aria-live': 'polite' });
    const escapar = escaparTextoMovimiento;
    const notificarSeguro = (tipo, mensaje) => mostrarNotyf(tipo, escapar(mensaje));
    const editar = !!window.movimientosPuedeEditar;
    const acciones = new Set(window.movimientosAcciones || []);
    const bienes = crearDataTable('#dtMovimientosBien', {
        order: [[2, 'desc']],
        autoWidth: false,
        language: { emptyTable: '', zeroRecords: 'No se encontraron movimientos.', search: 'Buscar:', searchPlaceholder: 'Buscar en el historial' },
        initComplete: function () { this.api().table().container().querySelector('.dt-search input')?.setAttribute('aria-label', 'Buscar en el historial de movimientos'); },
        ordering: true,
        exportacion: { formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'], columnas: [1, 2, 3, 4, 5, 6, 7, 8, 9] },
        columns: columnasHistorialMovimiento(escapar)
    });
    const prestamos = crearDataTable('#dtPrestamosBien', {
        order: [[1, 'desc']],
        autoWidth: false,
        language: { emptyTable: '', zeroRecords: 'No se encontraron préstamos.', search: 'Buscar:', searchPlaceholder: 'Buscar préstamos' },
        initComplete: function () { this.api().table().container().querySelector('.dt-search input')?.setAttribute('aria-label', 'Buscar en los préstamos'); },
        ordering: true,
        exportacion: { formatos: ['copyHtml5', 'excelHtml5', 'pdfHtml5'], columnas: [1, 2, 3, 4, 5, 6] },
        columns: columnasPrestamosMovimiento(escapar, editar)
    });

    // Sin scroll horizontal: en pantallas angostas las columnas secundarias pasan al detalle expandible.
    const columnasOcultablesMovimiento = [
        { tabla: bienes, media: '(max-width: 991.98px)', columnas: [7] },
        { tabla: bienes, media: '(max-width: 767.98px)', columnas: [1, 5] },
        { tabla: prestamos, media: '(max-width: 991.98px)', columnas: [4] },
        { tabla: prestamos, media: '(max-width: 767.98px)', columnas: [1, 3] },
        { tabla: prestamos, media: '(max-width: 575.98px)', columnas: [5] },
        { tabla: bienes, media: '(max-width: 575.98px)', columnas: [2] },
    ].map(regla => ({ ...regla, consulta: window.matchMedia(regla.media) }));
    function aplicarColumnasResponsivas() {
        columnasOcultablesMovimiento.forEach(({ tabla, columnas, consulta }) => {
            columnas.forEach(indice => tabla.column(indice).visible(!consulta.matches, false));
        });
        [bienes, prestamos].forEach(tabla => tabla.columns.adjust());
    }
    columnasOcultablesMovimiento.forEach(({ consulta }) => consulta.addEventListener('change', aplicarColumnasResponsivas));
    aplicarColumnasResponsivas();

    function actualizarEstadoTablaMovimiento(tipo, estado, mensaje = '') {
        const $estado = tipo === 'movimientos' ? $('#estadoCargaMovimientos') : $('#estadoCargaPrestamos');
        const $panel = tipo === 'movimientos' ? $('#panelMovimientosHistorial') : $('#panelPrestamosHistorial');
        if (!$estado.length) return;
        const mostrar = ['loading', 'empty', 'error'].includes(estado);
        $estado.prop('hidden', !mostrar).removeClass('is-loading is-loaded is-empty is-error').addClass(`is-${estado}`);
        $estado.attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $panel.attr('aria-busy', estado === 'loading' ? 'true' : 'false');
        $estado.find('.spinner-border').prop('hidden', estado !== 'loading');
        $estado.find('[data-table-state-message]').text(mensaje);
        $estado.find(`[data-table-state-retry="${tipo}"]`).prop('hidden', estado !== 'error');
    }

    activarTooltipsCabeceraMovimientos('#dtMovimientosBien');
    activarTooltipsCabeceraMovimientos('#dtPrestamosBien');

    bienes.on('click', 'tbody button[data-tipo-detalle="movimiento"]', function () {
        const boton = $(this);
        const fila = bienes.row(boton.closest('tr'));
        const registro = fila.data();
        alternarDetalleMovimiento(fila, boton, renderDetalleMovimiento(registro), registro.idMovimientoBien, 'movimiento');
    });

    prestamos.on('click', 'tbody button[data-tipo-detalle="prestamo"]', function () {
        const boton = $(this);
        const fila = prestamos.row(boton.closest('tr'));
        const registro = fila.data();
        alternarDetalleMovimiento(fila, boton, renderDetallePrestamo(registro), registro.idPrestamoBien, 'préstamo');
    });

    const selectoresTablasHistorial = ['#dtPrestamosBien', '#dtMovimientosBien'];
    const scrollportsTablasHistorial = selectoresTablasHistorial
        .map(selector => ({ selector, elemento: document.querySelector(`${selector}_wrapper .dt-scroll-body`) }))
        .filter(item => item.elemento);
    const scrollportPorElemento = new WeakMap(scrollportsTablasHistorial.map(item => [item.elemento, item.selector]));
    const ajustesPendientesHistorial = new Set();
    let frameAjusteHistorial = 0;

    const ajustarTablasHistorial = () => {
        frameAjusteHistorial = 0;
        if (!document.getElementById('areaHistorial')?.classList.contains('active')) return;
        const pendientes = [...ajustesPendientesHistorial];
        ajustesPendientesHistorial.clear();
        pendientes.forEach(selector => {
            if ($.fn.dataTable.isDataTable(selector)) $(selector).DataTable().columns.adjust();
        });
    };

    const programarAjusteTablasHistorial = (selectores = selectoresTablasHistorial) => {
        selectores.forEach(selector => ajustesPendientesHistorial.add(selector));
        if (frameAjusteHistorial) return;
        frameAjusteHistorial = window.requestAnimationFrame(ajustarTablasHistorial);
    };

    $('#movimientosTabs').on('shown.bs.tab', 'button[data-bs-toggle="tab"]', function (evento) {
        if (evento.target.id === 'tabHistorial') programarAjusteTablasHistorial();
    });

    if (scrollportsTablasHistorial.length && typeof ResizeObserver === 'function') {
        const anchosScrollports = new WeakMap();
        const observerScrollportsHistorial = new ResizeObserver(entradas => {
            const cambiados = [];
            entradas.forEach(entrada => {
                const ancho = entrada.contentRect.width;
                const previo = anchosScrollports.get(entrada.target) ?? 0;
                anchosScrollports.set(entrada.target, ancho);
                const selector = scrollportPorElemento.get(entrada.target);
                if (selector && ancho > 0 && Math.abs(ancho - previo) >= 1) cambiados.push(selector);
            });
            if (cambiados.length) programarAjusteTablasHistorial(cambiados);
        });

        scrollportsTablasHistorial.forEach(({ elemento }) => {
            anchosScrollports.set(elemento, elemento.getBoundingClientRect().width);
            observerScrollportsHistorial.observe(elemento);
        });
    } else {
        window.addEventListener('resize', () => programarAjusteTablasHistorial(), { passive: true });
    }

    prestamos.on('draw', function () {
        if (!acciones.has('extender_prestamo')) $('.btn-extender-prestamo').remove();
        if (!acciones.has('devolver')) $('.btn-devolver-prestamo').remove();
    });

    let salas = [];
    let dependencias = [];
    let datosBienes = [];
    let personales = [];
    let gruposDisponiblesDestino = null;
    let idsGruposDestinoSeleccionados = [];
    let salaGruposDestinoId = null;
    let solicitudGruposDestino = 0;
    const controlOpciones = crearControlVersionSolicitudes();
    const solicitudesListado = { movimientos: 0, prestamos: 0, alertas: 0 };
    const datosAlertas = { porVencer: [], vencidos: [], investigacion: [], revision: [] };
    const cursoresAlertas = { porVencer: null, vencidos: null, investigacion: null, revision: null };
    const solicitudesCategoriaAlertas = {};
    const cargasCategoriaAlertas = new Set();
    const alertasVisibles = { porVencer: 8, vencidos: 8, investigacion: 8, revision: 8 };
    let cursorMovimientos = null;
    let cursorPrestamos = null;
    let filtrosMovimientosAplicados = {};
    let cargandoMasMovimientos = false;
    let cargandoMasPrestamos = false;
    const selectoresBienes = new Map();
    document.querySelectorAll('[data-selector-bienes]').forEach(elemento => {
        const idFuente = elemento.dataset.selectorSource;
        if (idFuente && document.getElementById(idFuente)) {
            selectoresBienes.set(idFuente, crearSelectorBienes(elemento));
        }
    });

    const ESTADOS_LIBRES = ['DISPONIBLE', 'ASIGNADO'];
    const ESTADOS_INCIDENCIA = ['EN_INVESTIGACION', 'PERDIDA_CONFIRMADA', 'ROBO_CONFIRMADO'];
    const baseBloqueo = bien => bien.enPrestamo ? 'Tiene un préstamo vigente: registre primero la devolución.'
        : bien.salaEnInventario ? 'Su sala tiene un inventario abierto: espere a que se cierre.' : '';
    function definirBloqueosSelectores() {
        const tipo = $('#tipoMovimientoBien').val();
        const poner = (id, fn) => selectoresBienes.get(id)?.definirBloqueo(fn);
        poner('bienesMovimiento', bien => baseBloqueo(bien)
            || (tipo !== 'TRASLADO' && !ESTADOS_LIBRES.includes(bien.estadoCodigo) ? `Su estado (${bien.estadoNombre || 'no disponible'}) no permite asignar responsable.` : '')
            || (tipo === 'ENTREGA' && bien.responsable ? `Ya tiene responsable (${bien.responsable}): use «Cambiar de responsable».` : '')
            || (tipo === 'CAMBIO_RESPONSABLE' && !bien.responsable ? 'No tiene responsable: use «Entregar a un responsable» para asignarle el primero.' : ''));
        poner('bienesPrestamo', bien => baseBloqueo(bien)
            || (!ESTADOS_LIBRES.includes(bien.estadoCodigo) ? `Su estado (${bien.estadoNombre || 'no disponible'}) no permite prestarlo.` : ''));
        poner('bienIncidencia', bien => bien.salaEnInventario ? baseBloqueo(bien)
            : bien.estadoCodigo === 'EN_INVESTIGACION' ? 'Ya tiene una investigación abierta.' : '');
        poner('bienEstadoOperativo', bien => baseBloqueo(bien)
            || (ESTADOS_INCIDENCIA.includes(bien.estadoCodigo) ? 'Resuelva primero la incidencia.' : '')
            || (['EN_REVISION', 'EN_MANTENIMIENTO'].includes(bien.estadoCodigo) ? 'Ya está fuera de uso: use Reactivar para devolverlo.' : ''));
        poner('bienReactivar', bien => baseBloqueo(bien));
    }
    function poblarSelectorBienes(idFuente, filas, placeholder = null) {
        selectoresBienes.get(idFuente)?.cargar(filas, placeholder);
    }

    function validarSelectorBienes(idFuente, mensaje) {
        const selector = selectoresBienes.get(idFuente);
        if (selector?.disponible() && selector.obtenerIds().length > 0) return true;
        document.querySelector(`[data-selector-source="${idFuente}"] [data-selector-busqueda]`)?.focus();
        notificarSeguro('warning', selector?.disponible() ? mensaje : 'Espere a que se carguen las opciones de bienes o reintente la carga.');
        return false;
    }

    function poblarSelect(selector, filas, id, texto, placeholder) {
        const $select = $(selector).empty();
        if (placeholder) $select.append($('<option>', { value: '', text: placeholder }));
        (filas || []).forEach(f => $select.append($('<option>', { value: f[id], text: f[texto] })));
    }
    function cargarOpciones() {
        const solicitud = controlOpciones.nueva();
        $('#estadoOpcionesMovimientos').text('Cargando opciones de movimientos…').removeClass('visually-hidden').attr('aria-busy', 'true');
        $('#reintentarOpcionesMovimientos').prop('hidden', true);
        selectoresBienes.forEach(selector => selector.iniciarCarga());
        $('#frmMovimientoBien, #frmPrestamoBien').attr('aria-busy', 'true');
        return $.get(window.movimientosUrls.opciones).done(r => {
            if (!controlOpciones.esActual(solicitud)) return;
            datosBienes = r.bienes || [];
            salas = r.salas || [];
            dependencias = r.dependencias || [];
            personales = r.personal || [];
            definirBloqueosSelectores();
            poblarSelectorBienes('bienesMovimiento', datosBienes);
            actualizarResumenGruposActuales();
            poblarSelectorBienes('bienesPrestamo', datosBienes);
            poblarSelectorBienes('bienIncidencia', datosBienes, 'Seleccione un bien');
            poblarSelectorBienes('bienEstadoOperativo', datosBienes, 'Seleccione un bien');
            poblarSelectorBienes('bienReactivar', datosBienes.filter(b => ['EN_REVISION', 'EN_MANTENIMIENTO'].includes(b.estadoCodigo)), 'Seleccione un bien en revisión o mantenimiento');
            poblarSelect('#salaDestinoMovimiento', salas, 'idSala', 'nombre', 'Seleccione sala');
            poblarSelect('#salaRetornoPrestamo', salas, 'idSala', 'nombre', 'Proponer ubicación de origen');
            poblarSelect('#filtroMovimientoDependencia', dependencias, 'idDependencia', 'nombre', 'Todas');
            poblarSelectorBienes('filtroMovimientoBien', datosBienes, 'Todos');
            poblarSelect('#filtroMovimientoPersonal', personales, 'idPersonal', 'nombre', 'Todos');
            const bienEnlace = new URLSearchParams(window.location.search).get('bien');
            if (bienEnlace) $('#filtroMovimientoBien').val(bienEnlace).trigger('change');
            aplicarEnlaceOperacion(bienEnlace);
            actualizarSalasFiltro();
            poblarSelect('#personalRecibePrestamo', personales, 'idPersonal', 'nombre', 'Seleccione Personal');
            const $personal = $('#personalDestinoMovimiento, #personalPrestamo').empty();
            $personal.append($('<option>', { value: '', text: 'Seleccione Personal' }));
            personales.forEach(p => $personal.append($('<option>', { value: p.idPersonal, text: p.nombre })));
            $('#estadoOpcionesMovimientos').text('Opciones listas.').removeClass('text-danger').addClass('text-muted visually-hidden').attr('aria-busy', 'false');
            $('#reintentarOpcionesMovimientos').prop('hidden', true);
            $('#frmMovimientoBien, #frmPrestamoBien').attr('aria-busy', 'false');
        }).fail(xhr => {
            if (!controlOpciones.esActual(solicitud)) return;
            selectoresBienes.forEach(selector => selector.fallo());
            $('#estadoOpcionesMovimientos').text('No se pudieron cargar las opciones. Actualice la sección para reintentar.').removeClass('text-muted visually-hidden').addClass('text-danger').attr('aria-busy', 'false');
            $('#reintentarOpcionesMovimientos').prop('hidden', false);
            $('#frmMovimientoBien, #frmPrestamoBien').attr('aria-busy', 'false');
            notificarSeguro('error', xhr.responseJSON?.message || 'No se pudieron cargar los datos del módulo.');
        });
    }
    // ---- Operaciones guiadas (modal) ----
    const modalOperacionEl = document.getElementById('modalOperacion');
    const OPERACIONES = {
        traslado: { form: 'frmMovimientoBien', tipo: 'TRASLADO', icono: 'arrow-left-right', titulo: 'Trasladar bienes', sub: 'Cambio permanente de sala. Es la única vía para mover un bien.', fuente: 'bienesMovimiento', enviar: 'Registrar traslado', ayuda: 'Elija los bienes que cambian de sala. En el paso siguiente indicará la sala de destino y sus grupos.' },
        entrega: { form: 'frmMovimientoBien', tipo: 'ENTREGA', icono: 'person-check', titulo: 'Entregar a un responsable', sub: 'Asigna al primer responsable de bienes sin custodio.', fuente: 'bienesMovimiento', enviar: 'Registrar entrega', ayuda: 'Solo aparecen como elegibles los bienes SIN responsable. Si un bien ya tiene responsable, use «Cambiar de responsable».' },
        cambio_responsable: { form: 'frmMovimientoBien', tipo: 'CAMBIO_RESPONSABLE', icono: 'person-gear', titulo: 'Cambiar de responsable', sub: 'Pasa la custodia de una persona a otra.', fuente: 'bienesMovimiento', enviar: 'Registrar cambio', ayuda: 'Solo aparecen como elegibles los bienes CON responsable. Se registra de quién a quién pasa la custodia.' },
        prestamo: { form: 'frmPrestamoBien', icono: 'clock-history', titulo: 'Prestar bienes', sub: 'Entrega temporal con fecha de retorno.', fuente: 'bienesPrestamo' },
        pedir: { form: 'frmSolicitudBien', icono: 'send', titulo: 'Pedir a otra sala', sub: 'Su encargado decide y se le avisa.', fuente: null },
        incidencia: { form: 'frmIncidenciaBien', icono: 'exclamation-triangle', titulo: 'Reportar pérdida o robo', sub: 'Abre una investigación y bloquea el bien.', fuente: 'bienIncidencia' },
        estado: { form: 'frmEstadoOperativoBien', icono: 'tools', titulo: 'Revisión o mantenimiento', sub: 'Retira el bien de uso con su motivo.', fuente: 'bienEstadoOperativo' },
        reactivar: { form: 'frmReactivarBien', icono: 'check-circle', titulo: 'Reactivar un bien', sub: 'Devuelve al uso un bien ya revisado.', fuente: 'bienReactivar' },
    };
    let operacionActual = null;
    function abrirOperacion(operacion, idBien = null) {
        const cfg = OPERACIONES[operacion];
        const form = cfg && document.getElementById(cfg.form);
        if (!cfg || !modalOperacionEl || !form) {
            notificarSeguro('warning', 'Su rol no permite esta operación. Puede pedirla a la sala del bien.');
            return false;
        }
        operacionActual = operacion;
        modalOperacionEl.querySelectorAll('[data-operacion-panel]').forEach(panel => { panel.hidden = panel !== form; });
        document.getElementById('modalOperacionTitulo').textContent = cfg.titulo;
        document.getElementById('modalOperacionSubtitulo').textContent = cfg.sub;
        document.getElementById('modalOperacionIcono').className = `bi bi-${cfg.icono}`;
        form.reset();
        if (cfg.tipo) {
            $('#tipoMovimientoBien').val(cfg.tipo).trigger('change');
            form.querySelector('[data-ayuda-texto]').textContent = cfg.ayuda;
            const etiqueta = form.querySelector('[data-submit-label]');
            if (etiqueta) etiqueta.textContent = cfg.enviar;
            $('#salaDestinoMovimiento').trigger('change');
        }
        $('#tipoDestinatarioPrestamo').trigger('change');
        definirBloqueosSelectores();
        window.inventraGuiada?.iniciar(form);
        bootstrap.Modal.getOrCreateInstance(modalOperacionEl).show();
        let preseleccionado = false;
        if (idBien && cfg.fuente) {
            preseleccionado = !!selectoresBienes.get(cfg.fuente)?.seleccionar(idBien);
            if (!preseleccionado) notificarSeguro('warning', 'El bien indicado no está disponible para esta operación en su ámbito o tiene un bloqueo.');
        }
        if (preseleccionado && form.dataset.pasosTotal) window.inventraGuiada?.ir(form, 2);
        window.dispatchEvent(new CustomEvent('inventra:operacion-abierta', { detail: { operacion, idBien, form } }));
        return true;
    }
    function cerrarOperacion() {
        if (modalOperacionEl) bootstrap.Modal.getOrCreateInstance(modalOperacionEl).hide();
    }
    function operacionExitosa() {
        cerrarOperacion();
        listar();
        cargarOpciones();
    }
    document.querySelectorAll('[data-abrir-operacion]').forEach(tile => {
        tile.addEventListener('click', () => abrirOperacion(tile.dataset.abrirOperacion));
    });
    document.querySelectorAll('[data-ir-a-pedir]').forEach(boton => {
        boton.addEventListener('click', () => abrirOperacion('pedir'));
    });
    $('#tipoMovimientoBien').on('change.bloqueos', definirBloqueosSelectores);
    window.inventraMov = {
        abrirOperacion,
        cerrarOperacion,
        operacionExitosa,
        refrescar: () => { listar(); cargarOpciones(); },
        datos: () => ({ bienes: datosBienes, salas, personales }),
        selector: id => selectoresBienes.get(id),
        actual: () => operacionActual,
    };
    // Enlace desde Bienes u otros módulos: ?operacion=traslado|entrega|cambio_responsable|prestamo|pedir|incidencia|estado|reactivar&bien=ID
    let enlaceOperacionAplicado = false;
    function aplicarEnlaceOperacion(idBien) {
        if (enlaceOperacionAplicado) return;
        const operacion = new URLSearchParams(window.location.search).get('operacion');
        if (!operacion || !OPERACIONES[operacion]) return;
        enlaceOperacionAplicado = true;
        abrirOperacion(operacion, idBien);
    }
    function listar() {
        const solicitudMovimientos = ++solicitudesListado.movimientos;
        const solicitudPrestamos = ++solicitudesListado.prestamos;
        const solicitudAlertas = ++solicitudesListado.alertas;
        cursorMovimientos = null;
        cursorPrestamos = null;
        cargandoMasMovimientos = false;
        cargandoMasPrestamos = false;
        Object.keys(datosAlertas).forEach(categoria => {
            datosAlertas[categoria] = [];
            cursoresAlertas[categoria] = null;
            alertasVisibles[categoria] = 8;
            cargasCategoriaAlertas.delete(categoria);
        });
        $('#cargarMasMovimientos, #cargarMasPrestamos').prop('hidden', true).prop('disabled', false);
        actualizarEstadoTablaMovimiento('movimientos', 'loading', bienes.rows().count() ? 'Actualizando movimientos…' : 'Cargando movimientos…');
        actualizarEstadoTablaMovimiento('prestamos', 'loading', prestamos.rows().count() ? 'Actualizando préstamos…' : 'Cargando préstamos…');
        $('#panelAlertasBienes').attr('aria-busy', 'true');
        mostrarContadoresAlertas('cargando');
        $('#detalleAlertasBienes').empty();
        filtrosMovimientosAplicados = {
            desde: $('#filtroMovimientoDesde').val() || undefined,
            hasta: $('#filtroMovimientoHasta').val() || undefined,
            tipo: $('#filtroMovimientoTipo').val() || undefined,
            idDependencia: $('#filtroMovimientoDependencia').val() || undefined,
            idSala: $('#filtroMovimientoSala').val() || undefined,
            idBien: $('#filtroMovimientoBien').val() || undefined,
            idPersonal: $('#filtroMovimientoPersonal').val() || undefined
        };
        const solicitudMovimientosAjax = $.get(window.movimientosUrls.listar, filtrosMovimientosAplicados).done(r => {
            if (solicitudMovimientos !== solicitudesListado.movimientos) return;
            const filas = Array.isArray(r.listar) ? r.listar : [];
            bienes.settings()[0].oLanguage.sZeroRecords = filas.length ? 'No se encontraron movimientos.' : '';
            bienes.clear().rows.add(filas).draw();
            cursorMovimientos = r.paginacion?.hayMas ? r.paginacion.siguiente : null;
            $('#cargarMasMovimientos').prop('hidden', !cursorMovimientos);
            actualizarEstadoTablaMovimiento('movimientos', bienes.rows().count() ? 'loaded' : 'empty', bienes.rows().count() ? '' : 'No hay movimientos disponibles para estos filtros.');
        }).fail(() => {
            if (solicitudMovimientos === solicitudesListado.movimientos) {
                actualizarEstadoTablaMovimiento('movimientos', 'error', bienes.rows().count() ? 'No se pudieron actualizar los movimientos. Se conservan los resultados anteriores.' : 'No se pudo cargar el historial de movimientos.');
                notificarSeguro('error', 'No se pudo cargar el historial de movimientos.');
            }
        });
        const solicitudPrestamosAjax = $.get(window.movimientosUrls.prestamos).done(r => {
            if (solicitudPrestamos !== solicitudesListado.prestamos) return;
            const filas = Array.isArray(r.listar) ? r.listar : [];
            prestamos.settings()[0].oLanguage.sZeroRecords = filas.length ? 'No se encontraron préstamos.' : '';
            prestamos.clear().rows.add(filas).draw();
            cursorPrestamos = r.paginacion?.hayMas ? r.paginacion.siguiente : null;
            $('#cargarMasPrestamos').prop('hidden', !cursorPrestamos);
            actualizarEstadoTablaMovimiento('prestamos', prestamos.rows().count() ? 'loaded' : 'empty', prestamos.rows().count() ? '' : 'No hay préstamos disponibles.');
        }).fail(() => {
            if (solicitudPrestamos === solicitudesListado.prestamos) {
                actualizarEstadoTablaMovimiento('prestamos', 'error', prestamos.rows().count() ? 'No se pudieron actualizar los préstamos. Se conservan los resultados anteriores.' : 'No se pudo cargar el historial de préstamos.');
                notificarSeguro('error', 'No se pudo cargar el historial de préstamos.');
            }
        });
        const solicitudAlertasAjax = $.get(window.movimientosUrls.alertas).done(r => {
            if (solicitudAlertas !== solicitudesListado.alertas) return;
            Object.keys(datosAlertas).forEach(categoria => {
                datosAlertas[categoria] = r[categoria] || [];
                cursoresAlertas[categoria] = r.mas?.[categoria] ? r.siguientes?.[categoria] : null;
            });
            mostrarContadoresAlertas('disponible', r);
            renderizarDetalleAlertas();
            $('#panelAlertasBienes').attr('aria-busy', 'false');
            window.dispatchEvent(new CustomEvent('inventra:movimientos-alertas-cargadas', { detail: r }));
        }).fail(() => {
            if (solicitudAlertas === solicitudesListado.alertas) {
                mostrarContadoresAlertas('error');
                $('#detalleAlertasBienes').text('No se pudieron cargar las alertas operativas.');
                $('#panelAlertasBienes').attr('aria-busy', 'false');
                notificarSeguro('error', 'No se pudieron cargar las alertas.');
                window.dispatchEvent(new CustomEvent('inventra:movimientos-alertas-error'));
            }
        });
        return { movimientos: solicitudMovimientosAjax, prestamos: solicitudPrestamosAjax, alertas: solicitudAlertasAjax };
    }

    $('[data-table-state-retry="movimientos"], [data-table-state-retry="prestamos"]').on('click', listar);

    function rutaAlerta(categoria, id) {
        const url = new URL(window.movimientosUrls.index, window.location.origin);
        url.searchParams.set('alerta', categoria);
        url.searchParams.set('id', String(id));
        return url.toString();
    }

    function renderizarDetalleAlertas() {
        const categorias = {
            porVencer: { titulo: 'Préstamos por vencer', icono: 'fa-calendar-day', clase: 'warning' },
            vencidos: { titulo: 'Préstamos vencidos', icono: 'fa-triangle-exclamation', clase: 'danger' },
            investigacion: { titulo: 'Investigaciones pendientes', icono: 'fa-magnifying-glass', clase: 'warning' },
            revision: { titulo: 'Bienes en revisión o mantenimiento', icono: 'fa-screwdriver-wrench', clase: 'neutral' }
        };
        const html = [];
        ['vencidos', 'porVencer', 'investigacion', 'revision'].forEach(categoria => {
            const filas = datosAlertas[categoria];
            const total = Number(document.getElementById(`cantidad${categoria[0].toUpperCase()}${categoria.slice(1)}`)?.textContent || 0);
            if (filas.length === 0 && !cursoresAlertas[categoria] && total === 0) return;
            const visual = categorias[categoria];
            html.push(`<section class="movimiento-alert-section"><header class="movimiento-alert-section__heading"><h6><i class="fa-solid ${visual.icono}" aria-hidden="true"></i>${escapar(visual.titulo)}</h6><span class="movimiento-alert-count">${escapar(total)}</span></header>`);
            if (filas.length) {
                html.push('<div class="movimiento-alert-list">');
                filas.slice(0, alertasVisibles[categoria]).forEach(fila => {
                    const visual = datosPresentacionAlerta(categoria, fila);
                    const accion = categoria === 'revision' && !acciones.has('cambiar_estado_operativo') ? 'Ver alerta' : visual.accion;
                    const href = rutaAlerta(categoria, visual.id);
                    const resolucion = categoria === 'investigacion' && acciones.has('registrar_incidencia')
                        ? `<button type="button" class="btn btn-sm btn-outline-success btn-resolver-incidencia" data-id="${escapar(fila.idIncidenciaBien)}" data-confirmado="1" aria-label="Confirmar investigación de ${escapar(visual.cbi)}"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Confirmar</button><button type="button" class="btn btn-sm btn-outline-secondary btn-resolver-incidencia" data-id="${escapar(fila.idIncidenciaBien)}" data-confirmado="0" aria-label="Descartar investigación de ${escapar(visual.cbi)}"><i class="fa-solid fa-xmark me-1" aria-hidden="true"></i>Descartar</button>` : '';
                    html.push(`<article id="alerta-${escapar(categoria)}-${escapar(visual.id)}" class="movimiento-alert-card"><span class="movimiento-alert-card__icon movimiento-alert-card__icon--${visual.clase}"><i class="fa-solid ${visual.icono}" aria-hidden="true"></i></span><div class="movimiento-alert-card__body"><strong>${escapar(visual.titulo)}</strong><small>${escapar(visual.bienes)}</small><span class="movimiento-badge movimiento-badge--${visual.clase}">${escapar(visual.estado)}</span><small>${escapar(visual.fecha)}</small>${visual.esPrestamo ? `<small>Referencia: préstamo #${escapar(visual.id)}</small>` : ''}</div><div class="movimiento-alert-actions"><a class="btn btn-sm btn-outline-primary" href="${escapar(href)}" aria-label="${escapar(accion)} para ${escapar(visual.cbi)}"><i class="fa-solid fa-arrow-up-right-from-square me-1" aria-hidden="true"></i>${escapar(accion)}</a>${resolucion}</div></article>`);
                });
                html.push('</div>');
            }
            const cursor = cursoresAlertas[categoria];
            const quedanEnMemoria = filas.length > alertasVisibles[categoria];
            if (quedanEnMemoria || cursor) {
                const cursorFecha = cursor?.fecha ? ` data-cursor-fecha="${escapar(cursor.fecha)}"` : '';
                const cursorAttrs = !quedanEnMemoria && cursor ? ` data-cursor-id="${escapar(cursor.id)}"${cursorFecha}` : '';
                const mostradas = Math.min(filas.length, alertasVisibles[categoria]);
                html.push(`<p class="small text-muted mb-2">Mostrando ${escapar(mostradas)} de ${escapar(total)} alertas.</p><button type="button" class="btn btn-outline-secondary btn-sm btn-cargar-alertas" data-categoria="${categoria}"${cursorAttrs}${cargasCategoriaAlertas.has(categoria) ? ' disabled aria-busy="true"' : ''}><i class="fa-solid ${cargasCategoriaAlertas.has(categoria) ? 'fa-spinner fa-spin' : 'fa-chevron-down'} me-1" aria-hidden="true"></i>${cargasCategoriaAlertas.has(categoria) ? 'Cargando…' : quedanEnMemoria ? 'Mostrar más' : 'Cargar más alertas'}</button>`);
            }
            html.push('</section>');
        });
        const hayAlertas = Object.values(datosAlertas).some(filas => filas.length)
            || Object.values(cursoresAlertas).some(Boolean)
            || ['#cantidadPorVencer', '#cantidadVencidos', '#cantidadInvestigacion', '#cantidadRevision'].some(selector => Number($(selector).text()) > 0);
        $('#detalleAlertasBienes').html(hayAlertas ? html.join('') : '<div class="movimiento-alert-empty"><i class="fa-regular fa-circle-check" aria-hidden="true"></i><span>No hay alertas operativas.</span></div>');
    }

    $('#detalleAlertasBienes').on('click', '.btn-cargar-alertas', function () {
        const boton = this;
        const categoria = boton.dataset.categoria;
        const cursor = cursoresAlertas[categoria];
        if (cargasCategoriaAlertas.has(categoria)) return;
        if (datosAlertas[categoria].length > alertasVisibles[categoria]) {
            alertasVisibles[categoria] += 8;
            renderizarDetalleAlertas();
            return;
        }
        if (!cursor) return;
        cargasCategoriaAlertas.add(categoria);
        const versionLista = solicitudesListado.alertas;
        const solicitud = solicitudesCategoriaAlertas[categoria] = (solicitudesCategoriaAlertas[categoria] || 0) + 1;
        renderizarDetalleAlertas();
        const parametros = { categoria, cursorId: cursor.id };
        if (cursor.fecha) parametros.cursorFecha = cursor.fecha;
        $.get(window.movimientosUrls.alertas, parametros).done(r => {
            if (versionLista !== solicitudesListado.alertas || solicitud !== solicitudesCategoriaAlertas[categoria]) return;
            datosAlertas[categoria] = datosAlertas[categoria].concat(r[categoria] || []);
            cursoresAlertas[categoria] = r.mas?.[categoria] ? r.siguientes?.[categoria] : null;
            alertasVisibles[categoria] += 8;
        }).fail(() => {
            if (versionLista === solicitudesListado.alertas && solicitud === solicitudesCategoriaAlertas[categoria]) {
                $('#estadoAlertasBienes').text('No se pudieron cargar más alertas; los datos anteriores se conservan.').removeClass('text-muted').addClass('text-danger');
            }
        }).always(() => {
            if (versionLista !== solicitudesListado.alertas || solicitud !== solicitudesCategoriaAlertas[categoria]) return;
            cargasCategoriaAlertas.delete(categoria);
            renderizarDetalleAlertas();
        });
    });

    function cargarMasMovimientos() {
        if (!cursorMovimientos || cargandoMasMovimientos) return;
        cargandoMasMovimientos = true;
        const cursor = cursorMovimientos;
        const solicitud = ++solicitudesListado.movimientos;
        actualizarEstadoTablaMovimiento('movimientos', 'loading', 'Cargando más movimientos…');
        $('#cargarMasMovimientos').prop('disabled', true).attr('aria-busy', 'true').html('<i class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>Cargando movimientos…');
        $.get(window.movimientosUrls.listar, {
            ...filtrosMovimientosAplicados,
            cursorFecha: cursor.fecha,
            cursorId: cursor.id
        }).done(r => {
            if (solicitud !== solicitudesListado.movimientos) return;
            bienes.rows.add(r.listar || []).draw(false);
            cursorMovimientos = r.paginacion?.hayMas ? r.paginacion.siguiente : null;
            $('#cargarMasMovimientos').prop('hidden', !cursorMovimientos).html('<i class="fa-solid fa-chevron-down me-1" aria-hidden="true"></i>Cargar más movimientos');
            actualizarEstadoTablaMovimiento('movimientos', 'loaded');
        }).fail(() => {
            if (solicitud === solicitudesListado.movimientos) {
                $('#cargarMasMovimientos').prop('disabled', false).removeAttr('aria-busy').html('<i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Reintentar carga de movimientos');
                actualizarEstadoTablaMovimiento('movimientos', 'error', 'No se pudieron cargar más movimientos. Se conservan los resultados anteriores.');
            }
        }).always(() => {
            if (solicitud === solicitudesListado.movimientos) cargandoMasMovimientos = false;
        });
    }

    function cargarMasPrestamos() {
        if (!cursorPrestamos || cargandoMasPrestamos) return;
        cargandoMasPrestamos = true;
        const cursor = cursorPrestamos;
        const solicitud = ++solicitudesListado.prestamos;
        actualizarEstadoTablaMovimiento('prestamos', 'loading', 'Cargando más préstamos…');
        $('#cargarMasPrestamos').prop('disabled', true).attr('aria-busy', 'true').html('<i class="fa-solid fa-spinner fa-spin me-1" aria-hidden="true"></i>Cargando préstamos…');
        $.get(window.movimientosUrls.prestamos, { cursorFecha: cursor.fecha, cursorId: cursor.id }).done(r => {
            if (solicitud !== solicitudesListado.prestamos) return;
            prestamos.rows.add(r.listar || []).draw(false);
            cursorPrestamos = r.paginacion?.hayMas ? r.paginacion.siguiente : null;
            $('#cargarMasPrestamos').prop('hidden', !cursorPrestamos).html('<i class="fa-solid fa-chevron-down me-1" aria-hidden="true"></i>Cargar más préstamos');
            actualizarEstadoTablaMovimiento('prestamos', 'loaded');
        }).fail(() => {
            if (solicitud === solicitudesListado.prestamos) {
                $('#cargarMasPrestamos').prop('disabled', false).removeAttr('aria-busy').html('<i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Reintentar carga de préstamos');
                actualizarEstadoTablaMovimiento('prestamos', 'error', 'No se pudieron cargar más préstamos. Se conservan los resultados anteriores.');
            }
        }).always(() => {
            if (solicitud === solicitudesListado.prestamos) cargandoMasPrestamos = false;
        });
    }

    $('#cargarMasMovimientos').on('click', cargarMasMovimientos);
    $('#cargarMasPrestamos').on('click', cargarMasPrestamos);

    function mostrarContadoresAlertas(estado, respuesta) {
        const resultado = estadoContadoresAlertas(estado, respuesta);
        ['#cantidadPorVencer', '#cantidadVencidos', '#cantidadInvestigacion', '#cantidadRevision'].forEach((selector, indice) => {
            $(selector).text(resultado.valores[indice]);
        });
        $('#estadoAlertasBienes').text(resultado.mensaje).attr('aria-busy', resultado.ocupado ? 'true' : 'false').toggleClass('visually-hidden', estado === 'disponible');
    }

    function mostrarPestana(idBoton, alMostrar = () => {}) {
        const boton = document.getElementById(idBoton);
        if (!boton) return;
        if (boton.classList.contains('active')) {
            window.requestAnimationFrame(alMostrar);
            return;
        }
        boton.addEventListener('shown.bs.tab', alMostrar, { once: true });
        bootstrap.Tab.getOrCreateInstance(boton).show();
    }

    function resaltarRegistro(elemento) {
        if (!elemento) return;
        elemento.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
        elemento.classList.add('is-highlighted');
        window.setTimeout(() => elemento.classList.remove('is-highlighted'), 5000);
    }

    function enfocarPrestamo(id) {
        $.get(window.movimientosUrls.prestamos, { idPrestamoBien: id }).done(respuesta => {
            const fila = (respuesta.listar || []).find(item => String(item.idPrestamoBien) === String(id));
            if (!fila) {
                notificarSeguro('info', 'El préstamo ya no está disponible en este ámbito o dejó de estar vigente.');
                return;
            }
            const existe = prestamos.rows().data().toArray().some(item => String(item.idPrestamoBien) === String(id));
            if (!existe) prestamos.rows.add([fila]);
            const idSeguro = $.fn.dataTable.util.escapeRegex(String(id));
            prestamos.column(1).search(`^${idSeguro}$`, true, false).draw();
            $('#filtroAlertaPrestamoActivo').prop('hidden', false).find('[data-prestamo-id]').text(`#${id}`);
            $('#quitarFiltroAlertaPrestamo').off('click.movimientosAlerta').on('click.movimientosAlerta', () => {
                prestamos.column(1).search('').draw();
                $('#filtroAlertaPrestamoActivo').prop('hidden', true);
            });
            window.requestAnimationFrame(() => {
                const filaDOM = Array.from(document.querySelectorAll('#dtPrestamosBien tbody tr'))
                    .find(tr => tr.querySelector('td')?.textContent.trim() === `#${id}`);
                resaltarRegistro(filaDOM);
            });
        }).fail(() => notificarSeguro('error', 'No se pudo abrir el préstamo seleccionado.'));
    }

    function enfocarAlerta(categoria, id) {
        $.get(window.movimientosUrls.alertas, { categoria, id }).done(respuesta => {
            const filas = Array.isArray(respuesta[categoria]) ? respuesta[categoria] : [];
            if (!filas.length) {
                notificarSeguro('info', 'La condición de esta alerta ya no está activa o el registro ya no pertenece a su ámbito.');
                return;
            }
            datosAlertas[categoria] = filas;
            cursoresAlertas[categoria] = null;
            alertasVisibles[categoria] = 8;
            renderizarDetalleAlertas();
            window.requestAnimationFrame(() => resaltarRegistro(document.getElementById(`alerta-${categoria}-${id}`)));
        }).fail(() => notificarSeguro('error', 'No se pudo abrir el detalle de la alerta.'));
    }

    function aplicarEnlaceAlerta(cargas, categoria, id) {
        const esPrestamo = categoria === 'porVencer' || categoria === 'vencidos';
        mostrarPestana(esPrestamo ? 'tabHistorial' : 'tabSeguimiento', () => {
            if (esPrestamo) {
                activarHistorial('prestamos');
                cargas.prestamos?.always(() => enfocarPrestamo(id));
                return;
            }
            cargas.alertas?.always(() => enfocarAlerta(categoria, id));
        });
    }
    document.querySelectorAll('[data-ir-alerta]').forEach(boton => {
        boton.addEventListener('click', () => {
            const categoria = boton.dataset.irAlerta;
            if (categoria === 'porVencer' || categoria === 'vencidos') {
                mostrarPestana('tabHistorial', () => {
                    activarHistorial('prestamos');
                    $('#filtroPrestamoEstado').val(categoria === 'vencidos' ? 'Vencido' : 'VIGENTE').trigger('change');
                });
            } else {
                mostrarPestana('tabSeguimiento', () => document.getElementById('detalleAlertasBienes')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            }
        });
    });
    function activarHistorial(cual) {
        document.querySelectorAll('[data-historial]').forEach(boton => {
            const activo = boton.dataset.historial === cual;
            boton.classList.toggle('is-active', activo);
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
        });
        const panelMov = document.getElementById('panelMovimientosHistorial');
        const panelPre = document.getElementById('panelPrestamosHistorial');
        if (panelMov) panelMov.hidden = cual !== 'movimientos';
        if (panelPre) panelPre.hidden = cual !== 'prestamos';
        programarAjusteTablasHistorial();
    }
    document.querySelectorAll('[data-historial]').forEach(boton => {
        boton.addEventListener('click', () => activarHistorial(boton.dataset.historial));
    });
    $('#filtroPrestamoEstado').on('change', function () {
        const valor = $(this).val();
        prestamos.column(6).search(valor, false, true).draw();
        $('#limpiarFiltroPrestamo').prop('hidden', !valor);
    });
    $('#limpiarFiltroPrestamo').on('click', () => $('#filtroPrestamoEstado').val('').trigger('change'));

    function obtenerFocoInicial() {
        const parametros = new URLSearchParams(window.location.search);
        const categoria = parametros.get('alerta');
        const id = parametros.get('id');
        if (!['porVencer', 'vencidos', 'investigacion', 'revision'].includes(categoria) || !/^\d+$/.test(id || '') || Number(id) < 1) return null;
        return { categoria, id };
    }

    function actualizarSalasFiltro() {
        const dependencia = $('#filtroMovimientoDependencia').val();
        const filas = dependencia ? salas.filter(s => String(s.idDependencia || '') === String(dependencia)) : salas;
        poblarSelect('#filtroMovimientoSala', filas, 'idSala', 'nombre', 'Todas');
    }
    $('#filtroMovimientoDependencia').on('change', actualizarSalasFiltro);
    function actualizarLimpiarFiltros() {
        const activo = ['#filtroMovimientoDesde', '#filtroMovimientoHasta', '#filtroMovimientoTipo', '#filtroMovimientoDependencia', '#filtroMovimientoSala', '#filtroMovimientoBien', '#filtroMovimientoPersonal']
            .some(selector => !!$(selector).val());
        $('#limpiarFiltrosMovimientos').prop('hidden', !activo);
        const detalles = document.getElementById('detallesFiltroBien');
        if (detalles && $('#filtroMovimientoBien').val()) detalles.open = true;
    }
    $('#frmFiltroMovimientosBien').on('submit', function (e) { e.preventDefault(); listar(); });
    $('#frmFiltroMovimientosBien').on('change', 'select, input[type="date"]', function () {
        actualizarLimpiarFiltros();
        if (this.id !== 'filtroMovimientoDependencia') listar();
    });
    $('#filtroMovimientoDependencia').on('change', function () { actualizarLimpiarFiltros(); listar(); });
    $('#limpiarFiltrosMovimientos').on('click', function () {
        $('#frmFiltroMovimientosBien')[0].reset();
        actualizarSalasFiltro();
        actualizarLimpiarFiltros();
        listar();
    });

    function cambiarCamposMovimiento() {
        const tipo = $('#tipoMovimientoBien').val();
        $('.campo-sala-destino').toggle(tipo === 'TRASLADO');
        $('.campo-personal-destino').toggle(tipo !== 'TRASLADO');
        $('#etiquetaPersonalDestino').text(tipo === 'ENTREGA' ? '¿A quién se entrega?' : 'Nuevo responsable');
        $('#panelGruposTraslado').prop('hidden', tipo !== 'TRASLADO');
        if (tipo !== 'TRASLADO') {
            solicitudGruposDestino++;
            gruposDisponiblesDestino = null;
            salaGruposDestinoId = null;
            idsGruposDestinoSeleccionados = [];
            $('input[name="decisionGruposDestino"]').prop('checked', false);
            $('#panelGruposTraslado').attr('aria-busy', 'false');
            $('#cargandoGruposDestino, #sinGruposDestino, #decisionGruposDestino, #errorGruposDestino').prop('hidden', true);
            $('#reintentarGruposDestino').prop('hidden', true);
            idsGruposDestinoSeleccionados = [];
            $('#buscarGruposDestino').val('');
            $('#gruposDestinoSeleccionados, #resultadosGruposDestino, #gruposDestinoMovimiento').empty();
            $('#estadoSelectorGruposDestino').text('');
        }
        actualizarResumenGruposActuales();
    }

    function actualizarResumenGruposActuales() {
        const filas = resumenGruposActuales(datosBienes, $('#bienesMovimiento').val() || []);
        const $resumen = $('#resumenGruposActuales').empty();
        if (filas.length) filas.forEach(fila => $resumen.append($('<div>', { text: fila })));
        else $resumen.text('Seleccione bienes para revisar su ubicación y grupos actuales.');
    }

    function renderizarSelectorGruposDestino() {
        const grupos = Array.isArray(gruposDisponiblesDestino) ? gruposDisponiblesDestino : [];
        const ids = new Set(idsGruposDestinoSeleccionados);
        const $seleccionados = $('#gruposDestinoSeleccionados').empty();
        const $resultados = $('#resultadosGruposDestino').empty();
        const $fuente = $('#gruposDestinoMovimiento').empty();
        const termino = $('#buscarGruposDestino').val();
        const filasSeleccionadas = grupos.filter(grupo => ids.has(String(grupo.idGrupo)));

        grupos.forEach(grupo => $fuente.append($('<option>', { value: grupo.idGrupo, text: grupo.nombre })));
        $fuente.val([...ids]);
        $('#conteoGruposDestino').text(filasSeleccionadas.length === 1 ? '1 seleccionado' : `${filasSeleccionadas.length} seleccionados`);

        filasSeleccionadas.forEach(grupo => {
            const chip = document.createElement('span');
            chip.className = 'selector-grupos__chip';
            const texto = document.createElement('span');
            texto.textContent = grupo.nombre;
            chip.append(texto);

            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'selector-grupos__quitar';
            quitar.setAttribute('aria-label', `Quitar grupo ${grupo.nombre} de la selección`);
            quitar.title = 'Quitar selección';
            const icono = document.createElement('i');
            icono.className = 'fa-solid fa-xmark';
            icono.setAttribute('aria-hidden', 'true');
            quitar.append(icono);
            quitar.addEventListener('click', () => {
                idsGruposDestinoSeleccionados = actualizarSeleccionGrupoDestino(gruposDisponiblesDestino, idsGruposDestinoSeleccionados, grupo.idGrupo, false);
                renderizarSelectorGruposDestino();
                document.getElementById('buscarGruposDestino')?.focus();
                actualizarResumenGruposDestino();
            });
            chip.append(quitar);
            $seleccionados.append(chip);
        });

        const encontrados = filtrarGruposDestino(grupos, termino);
        encontrados.forEach((grupo, indice) => {
            const id = String(grupo.idGrupo);
            const controlId = `grupoDestino-${id}-${indice}`;
            const fila = document.createElement('label');
            fila.className = 'selector-grupos__resultado';
            fila.htmlFor = controlId;

            const control = document.createElement('input');
            control.type = 'checkbox';
            control.className = 'form-check-input mt-1';
            control.id = controlId;
            control.value = id;
            control.checked = ids.has(id);
            control.addEventListener('change', () => {
                idsGruposDestinoSeleccionados = actualizarSeleccionGrupoDestino(gruposDisponiblesDestino, idsGruposDestinoSeleccionados, id, control.checked);
                renderizarSelectorGruposDestino();
                document.getElementById(controlId)?.focus();
                actualizarResumenGruposDestino();
            });

            const cuerpo = document.createElement('span');
            cuerpo.className = 'selector-grupos__texto';
            const nombre = document.createElement('strong');
            nombre.textContent = grupo.nombre;
            const secundario = document.createElement('small');
            secundario.textContent = `ID ${grupo.idGrupo}`;
            cuerpo.append(nombre, secundario);
            fila.append(control, cuerpo);
            $resultados.append(fila);
        });

        const mensaje = grupos.length === 0
            ? 'No hay grupos disponibles.'
            : (encontrados.length ? `${encontrados.length} ${encontrados.length === 1 ? 'resultado' : 'resultados'}.` : 'No se encontraron grupos con ese término.');
        $('#estadoSelectorGruposDestino').text(mensaje);
    }

    function actualizarResumenGruposDestino() {
        if (gruposDisponiblesDestino === null) return;
        const estado = resolverGruposDestino(
            gruposDisponiblesDestino,
            $('input[name="decisionGruposDestino"]:checked').val(),
            $('#gruposDestinoMovimiento').val() || []
        );
        $('#resumenGruposDestino').text(estado.valido ? estado.mensaje : '');
        $('#errorGruposDestino').text(estado.valido ? '' : estado.mensaje).prop('hidden', estado.valido);
    }

    function cargarGruposDestino() {
        const idSala = $('#salaDestinoMovimiento').val();
        const solicitud = ++solicitudGruposDestino;
        gruposDisponiblesDestino = null;
        salaGruposDestinoId = idSala || null;
        $('#sinGruposDestino, #decisionGruposDestino, #errorGruposDestino').prop('hidden', true);
        $('#reintentarGruposDestino').prop('hidden', true);
        $('#selectorGruposDestinoContenedor').prop('hidden', true);
        $('#gruposDestinoMovimiento').empty();
        $('#buscarGruposDestino').val('');
        $('#gruposDestinoSeleccionados, #resultadosGruposDestino').empty();
        $('#estadoSelectorGruposDestino').text('');
        idsGruposDestinoSeleccionados = [];
        $('input[name="decisionGruposDestino"]').prop('checked', false);
        $('#resumenGruposDestino').text('');
        $('#panelGruposTraslado').attr('aria-busy', 'false');
        if (!idSala || $('#tipoMovimientoBien').val() !== 'TRASLADO') {
            $('#cargandoGruposDestino').prop('hidden', true);
            return;
        }

        $('#cargandoGruposDestino').prop('hidden', false);
        $('#panelGruposTraslado').attr('aria-busy', 'true');
        const url = `${window.movimientosUrls.gruposSala}/${encodeURIComponent(idSala)}/grupos`;
        $.get(url).done(respuesta => {
            if (!respuestaGruposDestinoVigente(solicitud, solicitudGruposDestino, respuesta.idSala, $('#salaDestinoMovimiento').val(), $('#tipoMovimientoBien').val() === 'TRASLADO')) return;
            $('#cargandoGruposDestino').prop('hidden', true);
            if (!Array.isArray(respuesta.grupos)) {
                gruposDisponiblesDestino = null;
                $('#panelGruposTraslado').attr('aria-busy', 'false');
                $('#errorGruposDestino').text('No se pudo interpretar la lista de grupos.').prop('hidden', false);
                $('#reintentarGruposDestino').prop('hidden', false);
                return;
            }

            gruposDisponiblesDestino = respuesta.grupos;
            $('#panelGruposTraslado').attr('aria-busy', 'false');
            if (gruposDisponiblesDestino.length === 0) {
                $('#sinGruposDestino').text(`La sala ${respuesta.nombreSala} no tiene grupos. Los bienes quedarán sin grupo.`).prop('hidden', false);
                $('#resumenGruposDestino').text('El destino se registrará sin grupos.');
                return;
            }

            $('#salaGruposDestinoEtiqueta').text(`Grupos disponibles en ${respuesta.nombreSala}`);
            renderizarSelectorGruposDestino();
            $('#decisionGruposDestino').prop('hidden', false);
            actualizarResumenGruposDestino();
        }).fail(() => {
            if (!respuestaGruposDestinoVigente(solicitud, solicitudGruposDestino, idSala, $('#salaDestinoMovimiento').val(), $('#tipoMovimientoBien').val() === 'TRASLADO')) return;
            $('#cargandoGruposDestino').prop('hidden', true);
            gruposDisponiblesDestino = null;
            $('#panelGruposTraslado').attr('aria-busy', 'false');
            $('#errorGruposDestino').text('No se pudieron cargar los grupos de esta sala. Puede reintentar sin cambiar la selección.').prop('hidden', false);
            $('#reintentarGruposDestino').prop('hidden', false);
        });
    }

    $('#bienesMovimiento').on('change', function () {
        actualizarResumenGruposActuales();
        actualizarResumenGruposDestino();
    });
    $('#salaDestinoMovimiento').on('change', cargarGruposDestino);
    $('#buscarGruposDestino').on('input', renderizarSelectorGruposDestino);
    $('#buscarGruposDestino').on('keydown', function (evento) {
        if (evento.key === 'Enter') evento.preventDefault();
    });
    $('#reintentarGruposDestino').on('click', cargarGruposDestino);
    $('input[name="decisionGruposDestino"]').on('change', function () {
        $('#selectorGruposDestinoContenedor').prop('hidden', $(this).val() !== 'grupos');
        if ($(this).val() !== 'grupos') {
            idsGruposDestinoSeleccionados = [];
            renderizarSelectorGruposDestino();
        }
        actualizarResumenGruposDestino();
    });
    $('#tipoMovimientoBien').on('change', function () {
        cambiarCamposMovimiento();
        if ($('#tipoMovimientoBien').val() === 'TRASLADO' && $('#salaDestinoMovimiento').val()) cargarGruposDestino();
    });
    cambiarCamposMovimiento();
    $('#tipoDestinatarioPrestamo').on('change', function () {
        const externo = $(this).val() === 'EXTERNO';
        $('.campo-personal-prestamo').prop('hidden', externo);
        $('.campo-externo-prestamo').prop('hidden', !externo);
    });

    if (editar) {
        $('#frmMovimientoBien').on('submit', function (e) {
            e.preventDefault();
            if (!validarSelectorBienes('bienesMovimiento', 'Seleccione al menos un bien para registrar el movimiento.')) return;
            const tipo = $('#tipoMovimientoBien').val();
            let idsGruposDestino = null;
            if (tipo === 'TRASLADO') {
                if (gruposDisponiblesDestino === null || String(salaGruposDestinoId) !== String($('#salaDestinoMovimiento').val() || '')) {
                    notificarSeguro('warning', 'Espere a que se carguen los grupos de la sala de destino.');
                    return;
                }
                if (!bienesEnOtraSala(datosBienes, $('#bienesMovimiento').val() || [], $('#salaDestinoMovimiento').val())) {
                    const mensaje = 'La sala de destino debe ser distinta de la sala actual de todos los bienes seleccionados.';
                    $('#errorGruposDestino').text(mensaje).prop('hidden', false);
                    notificarSeguro('warning', mensaje);
                    return;
                }
                const decision = resolverGruposDestino(
                    gruposDisponiblesDestino,
                    $('input[name="decisionGruposDestino"]:checked').val(),
                    idsGruposDestinoSeleccionados
                );
                if (!decision.valido) {
                    $('#errorGruposDestino').text(decision.mensaje).prop('hidden', false);
                    notificarSeguro('warning', decision.mensaje);
                    return;
                }
                idsGruposDestino = decision.ids;
            }
            const payload = {
                tipo,
                bienes: $('#bienesMovimiento').val() || [],
                idSalaDestino: tipo === 'TRASLADO' ? $('#salaDestinoMovimiento').val() : null,
                idPersonalNuevo: tipo !== 'TRASLADO' ? $('#personalDestinoMovimiento').val() : null,
                observaciones: $('#observacionesMovimiento').val(),
                referenciaDocumental: $('#referenciaMovimiento').val()
            };
            if (tipo === 'TRASLADO') payload.idGruposDestino = idsGruposDestino;
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Registrando movimiento...');
            if (!finalizarEnvio) return;
            // JSON conserva la lista vacía de "sin grupo"; $.post la omitiría.
            $.ajax({ url: window.movimientosUrls.registrar, method: 'POST', contentType: 'application/json', data: JSON.stringify(payload) }).done(r => {
                notificarSeguro('success', r.men || 'Movimiento registrado.');
                this.reset(); cambiarCamposMovimiento(); cargarGruposDestino(); operacionExitosa();
            }).fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo registrar el movimiento.'))
                .always(finalizarEnvio);
        });

        $('#frmPrestamoBien').on('submit', function (e) {
            e.preventDefault();
            if (!validarSelectorBienes('bienesPrestamo', 'Seleccione al menos un bien para registrar el préstamo.')) return;
            const tipo = $('#tipoDestinatarioPrestamo').val();
            const payload = {
                tipoDestinatario: tipo,
                idPersonalDestinatario: tipo === 'INTERNO' ? $('#personalPrestamo').val() : null,
                nombreDestinatarioExterno: tipo === 'EXTERNO' ? $('#nombreExternoPrestamo').val() : null,
                entidadExterna: tipo === 'EXTERNO' ? $('#entidadExternaPrestamo').val() : null,
                fechaPrevistaRetorno: $('#fechaRetornoPrestamo').val(),
                bienes: $('#bienesPrestamo').val() || [],
                observaciones: $('#observacionesPrestamo').val()
            };
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Creando préstamo...');
            if (!finalizarEnvio) return;
            $.post(window.movimientosUrls.prestar, payload).done(r => {
                notificarSeguro('success', r.men || 'Préstamo creado.'); this.reset(); operacionExitosa();
            }).fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo registrar el préstamo.'))
                .always(finalizarEnvio);
        });

        $('#frmIncidenciaBien').on('submit', function (e) {
            e.preventDefault();
            if (!validarSelectorBienes('bienIncidencia', 'Seleccione el bien relacionado con la incidencia.')) return;
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Registrando incidencia...');
            if (!finalizarEnvio) return;
            $.post(window.movimientosUrls.incidencia, { idBien: $('#bienIncidencia').val(), tipo: $('#tipoIncidencia').val(), descripcion: $('#descripcionIncidencia').val() })
                .done(r => { notificarSeguro('success', r.men || 'Incidencia registrada.'); this.reset(); operacionExitosa(); })
                .fail(xhr => notificarSeguro('error', extraerMensajeErrorMovimiento(xhr, 'No se pudo registrar la incidencia.')))
                .always(finalizarEnvio);
        });

        $('#detalleAlertasBienes').on('click', '.btn-resolver-incidencia', function () {
            $('#idIncidenciaResolver').val($(this).data('id'));
            $('#resultadoIncidenciaResolver').val($(this).data('confirmado'));
            $('#notaIncidenciaResolver').val('');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResolverIncidencia')).show();
        });
        $('#frmResolverIncidencia').on('submit', function (e) {
            e.preventDefault();
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Guardando resultado...');
            if (!finalizarEnvio) return;
            $.post(window.movimientosUrls.confirmarIncidencia, {
                idIncidenciaBien: $('#idIncidenciaResolver').val(),
                confirmado: $('#resultadoIncidenciaResolver').val(),
                resultadoInvestigacion: $('#notaIncidenciaResolver').val()
            }).done(r => {
                notificarSeguro('success', r.men || 'Investigación actualizada.');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalResolverIncidencia')).hide();
                listar(); cargarOpciones();
            }).fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo registrar el resultado.'))
                .always(finalizarEnvio);
        });

        $('#frmEstadoOperativoBien').on('submit', function (e) {
            e.preventDefault();
            if (!validarSelectorBienes('bienEstadoOperativo', 'Seleccione un bien para cambiar su estado operativo.')) return;
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Actualizando estado...');
            if (!finalizarEnvio) return;
            $.post(window.movimientosUrls.estadoOperativo, {
                idBien: $('#bienEstadoOperativo').val(),
                codigo: $('#estadoOperativoNuevo').val(),
                motivo: $('#motivoEstadoOperativo').val()
            }).done(r => {
                notificarSeguro('success', r.men || 'Estado operativo actualizado.');
                this.reset(); operacionExitosa();
            }).fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo cambiar el estado operativo.'))
                .always(finalizarEnvio);
        });

        $('#frmReactivarBien').on('submit', function (e) {
            e.preventDefault();
            if (!validarSelectorBienes('bienReactivar', 'Seleccione un bien en revisión o mantenimiento para reactivarlo.')) return;
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, 'Reactivando bien...');
            if (!finalizarEnvio) return;
            $.post(window.movimientosUrls.reactivar, { idBien: $('#bienReactivar').val(), motivo: $('#motivoReactivar').val() })
                .done(r => { notificarSeguro('success', r.men || 'Bien reactivado.'); this.reset(); operacionExitosa(); })
                .fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo reactivar el bien.'))
                .always(finalizarEnvio);
        });

        $('#frmRevertirMovimiento').on('submit', function (e) {
            e.preventDefault();
            Mconfirmar('Registrar corrección', 'Se añadirá un nuevo evento y se conservará el original. ¿Continuar?', function () {
                const finalizarEnvio = iniciarEnvioFormularioUnico(document.getElementById('frmRevertirMovimiento'), 'Registrando corrección...');
                if (!finalizarEnvio) return;
                $.post(window.movimientosUrls.revertir, {
                    idMovimientoBien: $('#idMovimientoRevertir').val(),
                    motivo: $('#motivoRevertirMovimiento').val()
                }).done(r => {
                    notificarSeguro('success', r.men || 'Corrección registrada.');
                    $('#frmRevertirMovimiento')[0].reset();
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCorregir')).hide();
                    listar(); cargarOpciones();
                }).fail(xhr => notificarSeguro('error', extraerMensajeErrorMovimiento(xhr, 'No se pudo registrar la corrección.')))
                    .always(finalizarEnvio);
            });
        });

        $('#dtMovimientosBien').on('click', '.btn-corregir-movimiento', function () {
            $('#idMovimientoRevertir').val($(this).data('id'));
            $('#motivoRevertirMovimiento').val('');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCorregir')).show();
        });
        $('#dtPrestamosBien tbody').on('click', '.btn-extender-prestamo', function () {
            $('#idPrestamoAccion').val($(this).data('id'));
            $('#nuevaFechaPrestamo').val('');
            $('#modalAccionPrestamoTitulo').text('Extender préstamo');
            $('.campo-extension').prop('hidden', false); $('.campo-devolucion').prop('hidden', true);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAccionPrestamo')).show();
        });
        $('#dtPrestamosBien tbody').on('click', '.btn-devolver-prestamo', function () {
            $('#idPrestamoDetalleAccion').val($(this).data('id'));
            $('#modalAccionPrestamoTitulo').text('Registrar devolución');
            $('.campo-extension').prop('hidden', true); $('.campo-devolucion').prop('hidden', false);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAccionPrestamo')).show();
        });
        $('#frmAccionPrestamo').on('submit', function (e) {
            e.preventDefault();
            const devolver = !$('.campo-devolucion').prop('hidden');
            const datos = devolver ? {
                idPrestamoBienDetalle: $('#idPrestamoDetalleAccion').val(),
                idSalaRetorno: $('#salaRetornoPrestamo').val(),
                condicionFisica: $('#condicionRetornoPrestamo').val(),
                requiereRevision: $('#requiereRevisionPrestamo').is(':checked') ? 1 : 0,
                danios: $('#daniosRetornoPrestamo').val(),
                idPersonalRecibe: $('#personalRecibePrestamo').val() || null,
                observaciones: $('#motivoAccionPrestamo').val()
            } : {
                idPrestamoBien: $('#idPrestamoAccion').val(), fechaNueva: $('#nuevaFechaPrestamo').val(), motivo: $('#motivoAccionPrestamo').val()
            };
            const finalizarEnvio = iniciarEnvioFormularioUnico(this, devolver ? 'Registrando devolución...' : 'Actualizando préstamo...');
            if (!finalizarEnvio) return;
            $.post(devolver ? window.movimientosUrls.devolver : window.movimientosUrls.extender, datos).done(r => {
                notificarSeguro('success', r.men || 'Préstamo actualizado.');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAccionPrestamo')).hide(); listar(); cargarOpciones();
            }).fail(xhr => notificarSeguro('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') || 'No se pudo completar la operación.'))
                .always(finalizarEnvio);
        });
    }

    $('#reintentarOpcionesMovimientos').on('click', cargarOpciones);
    $('#actualizarMovimientos').on('click', function () { listar(); cargarOpciones(); });
    const cargaOpciones = cargarOpciones();
    const cargasListado = listar();
    const focoInicial = obtenerFocoInicial();
    if (focoInicial) aplicarEnlaceAlerta({ ...cargasListado, opciones: cargaOpciones }, focoInicial.categoria, focoInicial.id);
    const seccionInicial = new URLSearchParams(window.location.search).get('seccion');
    if (['seguimiento', 'solicitudes', 'historial'].includes(seccionInicial)) mostrarPestana({ seguimiento: 'tabSeguimiento', solicitudes: 'tabSolicitudes', historial: 'tabHistorial' }[seccionInicial]);
});
