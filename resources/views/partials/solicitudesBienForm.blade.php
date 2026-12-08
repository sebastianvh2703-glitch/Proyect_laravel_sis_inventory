<form id="frmSolicitudBien" class="solicitud-form" data-operacion-panel="pedir" hidden novalidate>
    <div class="modal-body d-grid gap-3">
        <div class="ayuda-breve"><i class="bi bi-bell" aria-hidden="true"></i><span>El encargado de la sala donde está el bien recibirá un aviso y decidirá. Usted verá la respuesta en la pestaña Solicitudes.</span></div>
        <fieldset>
            <legend class="form-label fs-6">¿Qué necesita?</legend>
            <div class="btn-group w-100 solicitud-tipos" role="group">
                <input type="radio" class="btn-check" name="tipo" id="solTraslado" value="TRASLADO" checked>
                <label class="btn btn-outline-primary" for="solTraslado"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>Traslado</label>
                <input type="radio" class="btn-check" name="tipo" id="solPrestamo" value="PRESTAMO">
                <label class="btn btn-outline-primary" for="solPrestamo"><i class="bi bi-clock-history" aria-hidden="true"></i>Préstamo</label>
                <input type="radio" class="btn-check" name="tipo" id="solEntrega" value="ENTREGA">
                <label class="btn btn-outline-primary" for="solEntrega"><i class="bi bi-person-check" aria-hidden="true"></i>Entrega</label>
            </div>
            <div id="solAyuda" class="form-text"></div>
        </fieldset>
        <div>
            <label class="form-label" for="solBuscar">Bien</label>
            <input type="search" id="solBuscar" class="form-control mb-2" placeholder="Buscar por código, nombre o sala">
            <select id="solBien" name="idBien" class="form-select" size="5" required></select>
        </div>
        <div>
            <label class="form-label" for="solDestino">Mi sala (donde se necesita)</label>
            <select id="solDestino" name="idSalaDestino" class="form-select" required></select>
        </div>
        <div id="solVista" class="solicitud-ruta" aria-live="polite">
            <div><div class="small texto-suave">Sala actual</div><strong id="solVistaOrigen">—</strong><div class="small texto-suave" id="solVistaOrigenUnidad"></div></div>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
            <div><div class="small texto-suave">Sala que lo pide</div><strong id="solVistaDestino">—</strong><div class="small texto-suave" id="solVistaDestinoUnidad"></div></div>
        </div>
        <div id="solGrupoFecha" hidden>
            <label class="form-label" for="solFecha">Fecha de devolución</label>
            <input type="date" id="solFecha" name="fechaRetorno" class="form-control" min="{{ now()->toDateString() }}">
        </div>
        <div>
            <label class="form-label" for="solMotivo">Motivo</label>
            <textarea id="solMotivo" name="motivo" class="form-control" rows="2" maxlength="500" required placeholder="¿Para qué se necesita?"></textarea>
        </div>
    </div>
    <div class="modal-footer border-0 pt-2">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelar</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Enviar solicitud</button>
    </div>
</form>
