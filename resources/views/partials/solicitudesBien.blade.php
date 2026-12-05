<section class="tab-pane fade" id="areaSolicitudes" role="tabpanel" aria-labelledby="tabSolicitudes" tabindex="0"
    data-opciones="{{ route('solicitudes.opciones') }}" data-lista="{{ route('solicitudes.lista') }}" data-base="{{ url('solicitudes-bienes') }}">
    <div class="modulo-cabecera">
        <div class="modulo-titulo">
            <span class="modulo-icono"><i class="fa-solid fa-hand-holding" aria-hidden="true"></i></span>
            <div>
                <h2>Solicitudes de bienes</h2>
                <p>Pida un bien de otra sala y siga su respuesta.</p>
            </div>
        </div>
    </div>
    <div class="row g-3">
        @if ($rol !== 'CONSULTA')
        <div class="col-xl-5">
            <form id="frmSolicitudBien" class="panel-tema p-3" novalidate>
                <div class="d-grid gap-3">
                    <div>
                        <h3 class="h6 mb-2"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Nueva solicitud</h3>
                        <div class="ayuda-breve"><i class="fa-regular fa-bell" aria-hidden="true"></i><span>El encargado de la sala donde está el bien recibirá un aviso.</span></div>
                    </div>
                    <fieldset>
                        <legend class="form-label fs-6">¿Qué necesita?</legend>
                        <div class="btn-group w-100 solicitud-tipos" role="group">
                            <input type="radio" class="btn-check" name="tipo" id="solTraslado" value="TRASLADO" checked>
                            <label class="btn btn-outline-primary" for="solTraslado"><i class="fa-solid fa-right-left" aria-hidden="true"></i>Traslado</label>
                            <input type="radio" class="btn-check" name="tipo" id="solPrestamo" value="PRESTAMO">
                            <label class="btn btn-outline-primary" for="solPrestamo"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>Préstamo</label>
                            <input type="radio" class="btn-check" name="tipo" id="solEntrega" value="ENTREGA">
                            <label class="btn btn-outline-primary" for="solEntrega"><i class="fa-solid fa-user-check" aria-hidden="true"></i>Entrega</label>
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
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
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
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>Enviar solicitud</button>
                </div>
            </form>
        </div>
        @endif
        <div class="{{ $rol !== 'CONSULTA' ? 'col-xl-7' : 'col-12' }}">
            <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Filtrar solicitudes">
                <button type="button" class="btn btn-sm btn-primary" data-filtro="">Todas</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="resolver">Por aprobar</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="PENDIENTE">Pendientes</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="APROBADA">Aprobadas</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="RECHAZADA">Rechazadas</button>
            </div>
            <div id="listaSolicitudes" class="d-grid gap-3" aria-live="polite"></div>
        </div>
    </div>
</section>
