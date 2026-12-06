@props([
    'id',
    'etiqueta' => 'registros',
    'mensajeCarga' => 'Cargando registros…',
    'mensajeVacio' => 'No hay registros disponibles.',
    'filtros' => [],
    'placeholder' => null,
])

{{-- Mismo orden y comportamiento que las tablas del estándar: Filtrar → Mostrar/Buscar → contenido → pie. --}}
<section id="{{ $id }}" class="organizacion-card-list" data-card-list data-empty-message="{{ $mensajeVacio }}" aria-busy="true">
    <div class="organizacion-card-list__active-filter" data-card-active-filter role="status" hidden>
        <span data-card-active-filter-label></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-card-clear-route-filter>Quitar filtro</button>
    </div>

    <div class="tabla-filtros" role="group" aria-label="Filtros de {{ $etiqueta }}">
        <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
        @foreach ($filtros as $filtro)
            <select id="{{ $id }}Filtro{{ $loop->index }}" class="form-select" data-card-filter="{{ $filtro['campo'] }}" aria-label="Filtrar por {{ mb_strtolower($filtro['etiqueta']) }}">
                <option value="">{{ $filtro['todos'] ?? 'Todos' }}</option>
            </select>
        @endforeach
        <button type="button" class="btn btn-sm btn-link" data-card-clear-filters hidden><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar</button>
    </div>

    <div class="tarjetas-barra">
        <label class="tarjetas-barra__cantidad" for="{{ $id }}Cantidad">Mostrar
            <select id="{{ $id }}Cantidad" class="form-select" data-card-page-size>
                <option value="6">6</option>
                <option value="12" selected>12</option>
                <option value="24">24</option>
                <option value="-1">Todos</option>
            </select>
            registros
        </label>
        <div class="tarjetas-barra__buscar">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input id="{{ $id }}Buscar" class="form-control" type="search" data-card-search autocomplete="off" placeholder="{{ $placeholder ?? 'Buscar ' . $etiqueta }}" aria-label="Buscar {{ $etiqueta }}">
        </div>
    </div>

    <div class="organizacion-table-status" data-card-status role="status" aria-live="polite" aria-atomic="true">
        <span class="organizacion-table-status__spinner spinner-border spinner-border-sm" data-card-spinner aria-hidden="true"></span>
        <span data-card-status-message>{{ $mensajeCarga }}</span>
        <button type="button" class="btn btn-sm btn-outline-primary" data-card-retry hidden>Reintentar</button>
    </div>

    <div class="organizacion-card-grid" data-card-grid role="list" aria-live="polite"></div>

    <div class="organizacion-card-list__footer">
        <span class="organizacion-card-list__info" data-card-info>Mostrando 0–0 de 0 registros</span>
        <nav class="organizacion-card-list__pagination" aria-label="Paginación de {{ $etiqueta }}">
            <button type="button" class="btn btn-sm" data-card-first aria-label="Primera página">Primero</button>
            <button type="button" class="btn btn-sm" data-card-previous aria-label="Página anterior">Anterior</button>
            <span class="organizacion-card-list__pages" data-card-pages></span>
            <button type="button" class="btn btn-sm" data-card-next aria-label="Página siguiente">Siguiente</button>
            <button type="button" class="btn btn-sm" data-card-last aria-label="Última página">Último</button>
        </nav>
    </div>
    <span class="visually-hidden" data-card-empty-label>{{ $mensajeVacio }}</span>
</section>
