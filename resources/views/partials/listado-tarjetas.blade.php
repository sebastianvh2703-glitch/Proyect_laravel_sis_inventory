@props([
    'id',
    'etiqueta' => 'registros',
    'mensajeCarga' => 'Cargando registros…',
    'mensajeVacio' => 'No hay registros disponibles.',
    'filtros' => [],
])

<section id="{{ $id }}" class="organizacion-card-list" data-card-list data-empty-message="{{ $mensajeVacio }}" aria-busy="true">
    <div class="organizacion-card-list__active-filter" data-card-active-filter role="status" hidden>
        <span data-card-active-filter-label></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-card-clear-route-filter>Quitar filtro</button>
    </div>
    <div class="organizacion-card-list__controls">
        <div class="organizacion-card-list__search">
            <label class="form-label" for="{{ $id }}Buscar">Buscar {{ $etiqueta }}</label>
            <input id="{{ $id }}Buscar" class="form-control" type="search" data-card-search autocomplete="off">
        </div>
        <div class="organizacion-card-list__page-size">
            <label class="form-label" for="{{ $id }}Cantidad">Mostrar</label>
            <select id="{{ $id }}Cantidad" class="form-select" data-card-page-size>
                <option value="6">6</option>
                <option value="12" selected>12</option>
                <option value="24">24</option>
                <option value="-1">Todos</option>
            </select>
        </div>
        @foreach ($filtros as $filtro)
            <div class="organizacion-card-list__filter">
                <label class="form-label" for="{{ $id }}Filtro{{ $loop->index }}">{{ $filtro['etiqueta'] }}</label>
                <select id="{{ $id }}Filtro{{ $loop->index }}" class="form-select" data-card-filter="{{ $filtro['campo'] }}">
                    <option value="">{{ $filtro['todos'] ?? 'Todos' }}</option>
                </select>
            </div>
        @endforeach
        <div class="organizacion-card-list__clear">
            <button type="button" class="btn btn-outline-secondary" data-card-clear-filters>
                <i class="fa-solid fa-filter-circle-xmark me-1" aria-hidden="true"></i>Limpiar filtros
            </button>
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
            <button type="button" class="btn btn-sm btn-outline-secondary" data-card-previous aria-label="Página anterior">Anterior</button>
            <span class="organizacion-card-list__pages" data-card-pages></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-card-next aria-label="Página siguiente">Siguiente</button>
        </nav>
    </div>
    <span class="visually-hidden" data-card-empty-label>{{ $mensajeVacio }}</span>
</section>
