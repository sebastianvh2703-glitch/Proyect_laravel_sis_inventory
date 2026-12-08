{{-- Selector reutilizable de bienes. Variables: fuente, buscar, etiqueta (obligatorias); modo, leyenda, ayuda, placeholder, filtro (opcionales). --}}
@php
    $modo = $modo ?? 'single';
    $leyenda = $leyenda ?? 'Bien';
    $ayuda = $ayuda ?? null;
    $placeholder = $placeholder ?? 'Buscar por CBI, código, descripción, marca o modelo';
    $filtro = $filtro ?? false;
@endphp
@php($multiple = $modo === 'multiple')
<fieldset class="selector-bienes{{ $filtro ? ' selector-bienes--filtro' : '' }}" data-selector-bienes data-selector-modo="{{ $modo }}" data-selector-source="{{ $fuente }}" data-selector-label="{{ $etiqueta }}">
    <legend class="form-label mb-1">{{ $leyenda }}@if ($multiple) <span class="badge text-bg-secondary" data-selector-conteo>0/100 seleccionados</span>@endif</legend>
    <label class="visually-hidden" for="{{ $buscar }}">Buscar {{ $etiqueta }}</label>
    <div class="input-group mb-2"><span class="input-group-text" aria-hidden="true"><i class="bi bi-search"></i></span><input id="{{ $buscar }}" type="search" class="form-control" data-selector-busqueda placeholder="{{ $placeholder }}" autocomplete="off"@if ($ayuda) aria-describedby="{{ $fuente }}Ayuda"@endif></div>
    @if ($ayuda)<div id="{{ $fuente }}Ayuda" class="form-text mb-2">{{ $ayuda }}</div>@endif
    <div class="selector-bienes__seleccionados" data-selector-seleccionados aria-label="Selección: {{ $etiqueta }}"></div>
    <div class="selector-bienes__resultados" data-selector-resultados role="{{ $multiple ? 'group' : 'radiogroup' }}" aria-label="Resultados: {{ $etiqueta }}"></div>
    <div class="small text-muted mt-2" data-selector-estado role="status" aria-live="polite" aria-atomic="true">Cargando bienes…</div>
    <select id="{{ $fuente }}" class="selector-bienes__source"@if ($multiple) multiple @endif tabindex="-1" aria-hidden="true"></select>
</fieldset>
