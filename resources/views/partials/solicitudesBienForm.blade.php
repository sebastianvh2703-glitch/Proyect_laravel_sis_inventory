<form id="frmSolicitudBien" class="solicitud-form" data-operacion-panel="pedir" data-pasos-total="3" hidden novalidate>
    <div class="modal-body d-grid gap-3">
        <ol class="pasos" data-pasos aria-label="Pasos de la solicitud">
            <li data-paso-indicador="1" class="is-activo" aria-current="step"><span class="pasos__numero">1</span><span class="pasos__nombre">Qué y cuál bien</span></li>
            <li data-paso-indicador="2"><span class="pasos__numero">2</span><span class="pasos__nombre">Su sala y motivo</span></li>
            <li data-paso-indicador="3"><span class="pasos__numero">3</span><span class="pasos__nombre">Confirmar</span></li>
        </ol>

        <div data-paso="1" class="d-grid gap-3">
            <div class="ayuda-breve"><i class="bi bi-bell" aria-hidden="true"></i><span>Pide un bien que está en <strong>otra sala</strong>. Su encargado recibe un aviso y decide; usted verá la respuesta en <strong>Solicitudes</strong>. El bien no se mueve hasta que se apruebe.</span></div>
            <fieldset>
                <legend class="form-label">¿Qué necesita?</legend>
                <div class="tipo-opciones" role="radiogroup">
                    <label class="tipo-opcion"><input type="radio" name="tipo" id="solTraslado" value="TRASLADO" checked><span class="tipo-opcion__cuerpo"><i class="bi bi-arrow-left-right" aria-hidden="true"></i><strong>Traslado</strong><small>El bien se queda en mi sala para siempre.</small></span></label>
                    <label class="tipo-opcion"><input type="radio" name="tipo" id="solPrestamo" value="PRESTAMO"><span class="tipo-opcion__cuerpo"><i class="bi bi-clock-history" aria-hidden="true"></i><strong>Préstamo</strong><small>Lo uso un tiempo y lo devuelvo en una fecha.</small></span></label>
                    <label class="tipo-opcion"><input type="radio" name="tipo" id="solEntrega" value="ENTREGA"><span class="tipo-opcion__cuerpo"><i class="bi bi-person-check" aria-hidden="true"></i><strong>Entrega</strong><small>Quedo como responsable; no cambia de sala.</small></span></label>
                </div>
                <div id="solAyuda" class="form-text" aria-live="polite"></div>
            </fieldset>
            <div>
                <label class="form-label" for="solBuscar">Bien que necesita</label>
                <div class="input-group campo-icono mb-2"><span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span><input type="search" id="solBuscar" class="form-control" placeholder="Buscar por código, descripción o sala" autocomplete="off"></div>
                <input type="hidden" id="solBien" name="idBien">
                <div id="solLista" class="selector-bienes__resultados solicitud-lista" role="radiogroup" aria-label="Bienes que puede pedir"></div>
                <div id="solEstadoLista" class="form-text" role="status" aria-live="polite"></div>
            </div>
        </div>

        <div data-paso="2" class="d-grid gap-3" hidden>
            <div>
                <label class="form-label" for="solDestino">¿En qué sala lo necesita?</label>
                <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-door-open" aria-hidden="true"></i></span><select id="solDestino" name="idSalaDestino" class="form-select" required></select></div>
                <div class="form-text">Solo aparecen las salas donde usted puede recibir bienes.</div>
            </div>
            <div id="solVista" class="solicitud-ruta" aria-live="polite">
                <div><div class="small texto-suave">Sala actual del bien</div><strong id="solVistaOrigen">—</strong><div class="small texto-suave" id="solVistaOrigenUnidad"></div></div>
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                <div><div class="small texto-suave">Sala que lo pide</div><strong id="solVistaDestino">—</strong><div class="small texto-suave" id="solVistaDestinoUnidad"></div></div>
            </div>
            <div id="solGrupoFecha" hidden>
                <label class="form-label" for="solFecha">Fecha de devolución</label>
                <div class="input-group campo-icono"><span class="input-group-text"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><input type="date" id="solFecha" name="fechaRetorno" class="form-control" min="{{ now()->addDay()->toDateString() }}"></div>
            </div>
            <div>
                <label class="form-label" for="solMotivo">Motivo</label>
                <textarea id="solMotivo" name="motivo" class="form-control" rows="3" maxlength="500" placeholder="¿Para qué se necesita? Ej. Clase práctica del laboratorio de cómputo"></textarea>
                <div class="form-text"><span id="solMotivoConteo">0</span>/500 · Ayuda a quien decide a responder más rápido.</div>
            </div>
        </div>

        <div data-paso="3" class="d-grid gap-3" hidden>
            <div id="resumenOperacionPedir" class="resumen-operacion" aria-live="polite"></div>
            <div class="ayuda-breve"><i class="bi bi-hourglass-split" aria-hidden="true"></i><span>Al enviar, la solicitud queda <strong>Pendiente</strong>. Puede cancelarla en Solicitudes mientras nadie la haya atendido.</span></div>
        </div>
    </div>
    <div class="modal-footer border-0 pt-2">
        <button type="button" class="btn btn-outline-secondary me-auto" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelar</button>
        <button type="button" class="btn btn-outline-secondary" data-paso-atras hidden><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Atrás</button>
        <button type="button" class="btn btn-primary" data-paso-siguiente>Siguiente<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button>
        <button type="submit" class="btn btn-primary" data-paso-enviar hidden><i class="bi bi-send me-1" aria-hidden="true"></i>Enviar solicitud</button>
    </div>
</form>
