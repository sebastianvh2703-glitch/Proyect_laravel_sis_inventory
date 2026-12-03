@extends('plantillas.app')

@section('titulo', 'Reportes')
@section('titulo_modulo', 'Reportes')
@section('seccion', 'Reportes')

@section('content')
    <div id="reportePrintArea" class="surface-card p-3 p-md-4">
        <div class="border rounded p-3 mb-3 bg-light-subtle print-header">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <div class="small text-uppercase text-muted mb-1">Sistema de Inventarios</div>
                    <h4 class="mb-1">Reporte institucional</h4>
                    <small id="reporteSubtitulo" class="text-muted">Todas las unidades · Todas las salas</small>
                </div>
                <div class="text-end">
                    <div class="small text-muted">Fecha de emisión</div>
                    <strong>{{ now()->format('d/m/Y') }}</strong>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h5 class="mb-0">Reporte de inventarios por unidad organizacional</h5>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-success" id="btnExportarExcel">
                    <i class="bi bi-file-earmark-excel"></i> Exportar Excel
                </button>
                <button type="button" class="btn btn-outline-primary" id="btnImprimirReporte">
                    <i class="bi bi-printer"></i> Imprimir
                </button>
            </div>
        </div>

        <div class="row g-3 mb-3 align-items-end">
            <div class="col-md-4">
                <label for="programaReporte" class="form-label">Programa de estudios</label>
                <select id="programaReporte" class="form-select">
                    <option value="">Todos los programas</option>
                </select>
            </div>
            <div class="col-md-4">
                <label for="dependenciaReporte" class="form-label">Dependencia</label>
                <select id="dependenciaReporte" class="form-select"><option value="">Todas las dependencias</option></select>
            </div>
            <div class="col-md-4">
                <label for="salaReporte" class="form-label">Sala</label>
                <select id="salaReporte" class="form-select">
                    <option value="">Todas las salas</option>
                </select>
            </div>
            <div class="col-12 col-md-4 d-flex align-items-end">
                <button id="limpiarFiltrosReporte" type="button" class="btn btn-outline-secondary w-100">
                    <i class="fa-solid fa-filter-circle-xmark me-1" aria-hidden="true"></i>Limpiar filtros
                </button>
            </div>
        </div>

        <div class="table-responsive" id="reporteTablaShell" aria-busy="true">
            <div id="reporteTablaEstado" class="inventra-table-state" role="status" aria-live="polite" aria-atomic="true" aria-busy="true">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span data-reporte-table-message>Cargando inventarios…</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-reporte-table-retry hidden><i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Reintentar</button>
            </div>
            <table id="dtReporteInventario" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>Seleccionar</th>
                        <th>Acta</th>
                        <th>Unidad organizacional</th>
                        <th>Sala</th>
                        <th>Tipo</th>
                        <th>Fecha</th>
                        <th>Fecha cierre</th>
                        <th>Fecha anulación</th>
                        <th>Responsables</th>
                        <th>Bienes</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody id="datosReporteInventario"></tbody>
            </table>
        </div>
    </div>

@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/reporte.css') }}">
@endpush

@push('scripts')
    <script>
        window.urlListarProgramas = "{{ route('reporte.programas') }}";
        window.urlListarDependencias = "{{ route('reporte.dependencias') }}";
        window.urlListarSalas = "{{ route('reporte.salas') }}";
        window.urlListarInventarios = "{{ route('reporte.inventarios') }}";
        window.urlExportarExcel = "{{ route('reporte.excel') }}";
        window.urlImprimirReporte = "{{ route('reporte.imprimir') }}";
    </script>
    <script src="{{ asset('js/modulos/reporte.js') }}"></script>
@endpush
