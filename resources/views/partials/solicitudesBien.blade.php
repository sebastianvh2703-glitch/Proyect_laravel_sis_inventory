<section class="tab-pane fade" id="areaSolicitudes" role="tabpanel" aria-labelledby="tabSolicitudes" tabindex="0"
    data-opciones="{{ route('solicitudes.opciones') }}" data-lista="{{ route('solicitudes.lista') }}" data-base="{{ url('solicitudes-bienes') }}">
    <div class="tabla-filtros" role="group" aria-label="Filtrar solicitudes">
        <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
        <button type="button" class="btn btn-sm btn-primary" data-filtro="">Todas</button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="resolver">Por aprobar</button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="PENDIENTE">Pendientes</button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="APROBADA">Aprobadas</button>
        <button type="button" class="btn btn-sm btn-outline-primary" data-filtro="RECHAZADA">Rechazadas</button>
        @if ($rol !== 'CONSULTA')
        <button type="button" class="btn btn-sm btn-primary ms-auto" data-ir-a-pedir><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva solicitud</button>
        @endif
    </div>
    <div id="listaSolicitudes" class="d-grid gap-3" aria-live="polite"></div>
</section>
