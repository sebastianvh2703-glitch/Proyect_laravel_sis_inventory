@extends('plantillas.app')

@section('titulo', 'Dashboard')
@section('titulo_modulo', 'Dashboard')
@section('seccion', 'Principal')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
@endpush

@section('content')
    <header class="modulo-cabecera">
        <div class="modulo-titulo">
            <span class="modulo-icono"><i class="bi bi-grid-1x2" aria-hidden="true"></i></span>
            <div><h4>Resumen institucional</h4><p>Revise los indicadores y la actividad reciente disponibles en su ámbito organizacional.</p></div>
        </div>
    </header>
    <div class="row g-3 g-lg-4">
        <div class="col-6 col-md-3">
            <div class="surface-card dashboard-card">
                <div class="dashboard-card__head">
                    <span>Bienes activos</span>
                    <i class="bi bi-boxes"></i>
                </div>
                <h3>{{ number_format($totales['bienes'], 0, ',', '.') }}</h3>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="surface-card dashboard-card">
                <div class="dashboard-card__head">
                    <span>Programas</span>
                    <i class="bi bi-building"></i>
                </div>
                <h3>{{ number_format($totales['programas'], 0, ',', '.') }}</h3>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="surface-card dashboard-card">
                <div class="dashboard-card__head">
                    <span>Salas</span>
                    <i class="bi bi-door-open"></i>
                </div>
                <h3>{{ number_format($totales['salas'], 0, ',', '.') }}</h3>
            </div>
        </div>

        <div class="col-6 col-md-3">
            <div class="surface-card dashboard-card">
                <div class="dashboard-card__head">
                    <span>Inventarios</span>
                    <i class="bi bi-clipboard-check"></i>
                </div>
                <h3>{{ number_format($totales['inventarios'], 0, ',', '.') }}</h3>
            </div>
        </div>
    </div>

    <div class="row g-4 mt-1">
        <div class="col-md-4">
            <div class="surface-card h-100 p-3">
                <h5 class="mb-3">Estado de inventarios</h5>
                <div class="d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="status-pill status-pill--success"><i class="bi bi-clock me-1" aria-hidden="true"></i>ABIERTO</span>
                        <strong>{{ $totales['abiertos'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="status-pill status-pill--neutral"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>CERRADO</span>
                        <strong>{{ $totales['cerrados'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="status-pill status-pill--danger"><i class="bi bi-slash-circle me-1" aria-hidden="true"></i>ANULADO</span>
                        <strong>{{ $totales['anulados'] }}</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="surface-card h-100 p-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Inventarios recientes</h5>
                    <span class="text-muted small">Últimos 5</span>
                </div>

                @if($inventariosRecientes->isEmpty())
                    <p class="mb-0 text-muted">No hay inventarios registrados aún.</p>
                @else
                    <div class="list-group list-group-flush">
                        @foreach($inventariosRecientes as $inventario)
                            <div class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3">
                                <div>
                                    <div class="fw-semibold">{{ $inventario->serie ?? '—' }}-{{ $inventario->numero ?? '—' }}</div>
                                    <small class="text-muted">
                                        {{ $inventario->programaEstudio->nombre ?? 'Sin programa' }} · {{ $inventario->sala->nombre ?? 'Sin sala' }}
                                    </small>
                                </div>
                                @php($estadoInventario = $inventario->st_inventario ?? 'ABIERTO')
                                @if ($estadoInventario === 'ANULADO')
                                    <span class="status-pill status-pill--danger"><i class="bi bi-slash-circle me-1" aria-hidden="true"></i>ANULADO</span>
                                @elseif ($estadoInventario === 'CERRADO')
                                    <span class="status-pill status-pill--neutral"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>CERRADO</span>
                                @else
                                    <span class="status-pill status-pill--success"><i class="bi bi-clock me-1" aria-hidden="true"></i>ABIERTO</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
