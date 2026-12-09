@extends('plantillas.app')

@section('titulo', 'Reportes')
@section('titulo_modulo', 'Reportes')
@section('seccion', 'Reportes')

@section('content')
@php
    $tipos = ['inventario' => ['titulo' => 'Inventario de sala', 'ayuda' => 'El acta de un inventario ya registrado: lista completa de bienes, grupos y firmas.', 'icono' => 'clipboard-check']]
        + \App\Services\ReporteTiposService::TIPOS;
    $puedeMarcar = \App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente();
@endphp
    <div class="surface-card p-3 p-md-4 tabla-estandar reporte-page">
    <header class="modulo-cabecera">
        <div class="modulo-titulo">
            <span class="modulo-icono"><i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i></span>
            <div><h4>Reportes</h4><p>Elija el informe, la unidad y descárguelo en Excel o imprímalo con el formato institucional.</p></div>
        </div>
    </header>
    <div id="reportePrintArea" class="reporte-print-area">
        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Cómo funciona:</span> 1) elija el tipo de reporte, 2) indique el programa o la dependencia y 3) revise lo que incluirá antes de imprimir o exportar.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Formato:</span> las firmas y cargos salen según el programa o dependencia elegido. Los datos vacíos se muestran como <strong>S/N</strong> (sin número o serie) o <strong>S/M</strong> (sin marca o modelo), y la leyenda queda al final de la última hoja.</p>
            </div>
        </div>

        <section class="reporte-paso" aria-labelledby="reportePaso1">
            <h5 id="reportePaso1" class="reporte-paso__titulo"><span class="reporte-paso__num">1</span>¿Qué reporte necesita?</h5>
            <div class="reporte-tipos" role="radiogroup" aria-labelledby="reportePaso1">
                @foreach($tipos as $clave => $t)
                    <label class="reporte-tipo">
                        <input type="radio" name="tipoReporte" value="{{ $clave }}" @checked($clave === 'inventario')>
                        <span class="reporte-tipo__cuerpo">
                            <i class="bi bi-{{ $t['icono'] }}" aria-hidden="true"></i>
                            <strong>{{ $t['titulo'] }}</strong>
                            <small>{{ $t['ayuda'] }}</small>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>

        <section class="reporte-paso" aria-labelledby="reportePaso2">
            <h5 id="reportePaso2" class="reporte-paso__titulo"><span class="reporte-paso__num">2</span>¿De qué programa o dependencia?</h5>
            <div class="tabla-filtros" role="group" aria-label="Filtros del reporte">
                <span class="tabla-filtros__titulo"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</span>
                <select id="programaReporte" class="form-select" aria-label="Filtrar por programa de estudio">
                    <option value="">Todos los programas</option>
                </select>
                <select id="dependenciaReporte" class="form-select" aria-label="Filtrar por dependencia"><option value="">Todas las dependencias</option></select>
                <select id="salaReporte" class="form-select" aria-label="Filtrar por sala">
                    <option value="">Todas las salas</option>
                </select>
                <button id="limpiarFiltrosReporte" type="button" class="btn btn-sm btn-link" hidden>
                    <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Limpiar
                </button>
            </div>

            <div id="opcionesReporte" class="reporte-opciones" hidden>
                <div class="reporte-opcion" data-opcion-tipo="bajas">
                    <label for="tramiteReporte">Trámite</label>
                    <select id="tramiteReporte" class="form-select">
                        <option value="PENDIENTE">Pendientes de envío</option>
                        <option value="ENVIADO">Ya enviadas a la DRELM</option>
                        <option value="TODOS">Todas</option>
                    </select>
                </div>
                <div class="reporte-opcion" data-opcion-tipo="bajas">
                    <label for="desdeReporte">Baja desde</label>
                    <input id="desdeReporte" type="date" class="form-control">
                </div>
                <div class="reporte-opcion" data-opcion-tipo="bajas">
                    <label for="hastaReporte">Hasta</label>
                    <input id="hastaReporte" type="date" class="form-control">
                </div>
                <div class="reporte-opcion" data-opcion-tipo="responsable">
                    <label for="personalReporte">Responsable</label>
                    <select id="personalReporte" class="form-select"><option value="">Todos los responsables</option></select>
                </div>
            </div>
            <p id="reporteAvisoUnidad" class="reporte-aviso" role="status" hidden></p>
        </section>

        <section class="reporte-paso" aria-labelledby="reportePaso3">
            <div class="reporte-paso__cabecera">
                <h5 id="reportePaso3" class="reporte-paso__titulo mb-0"><span class="reporte-paso__num">3</span><span id="reporteTituloResultado">Elija el inventario</span></h5>
                <div class="reporte-acciones">
                    @if($puedeMarcar)
                        <button type="button" class="btn btn-outline-secondary" id="btnMarcarBajas" hidden>
                            <i class="bi bi-send-check me-1" aria-hidden="true"></i>Marcar como enviadas
                        </button>
                    @endif
                    <button type="button" class="btn btn-success" id="btnExportarExcel">
                        <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Exportar Excel
                    </button>
                    <button type="button" class="btn btn-primary" id="btnImprimirReporte">
                        <i class="bi bi-printer me-1" aria-hidden="true"></i>Imprimir / PDF
                    </button>
                </div>
            </div>
            <small id="reporteSubtitulo" class="text-muted d-block mb-2">Todas las unidades · Todas las salas</small>

            <div id="panelInventarios">
                <div class="table-responsive" id="reporteTablaShell" aria-busy="true">
                    <div id="reporteTablaEstado" class="inventra-table-state" role="status" aria-live="polite" aria-atomic="true" aria-busy="true">
                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                        <span data-reporte-table-message>Cargando inventarios…</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-reporte-table-retry hidden><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Reintentar</button>
                    </div>
                    <table id="dtReporteInventario" class="table table-hover align-middle tabla-estandar__tabla">
                        <thead>
                            <tr>
                                <th class="text-center">SELECCIONAR</th>
                                <th>ACTA</th>
                                <th>UNIDAD ORGANIZACIONAL</th>
                                <th>SALA</th>
                                <th>TIPO</th>
                                <th>FECHA</th>
                                <th>FECHA CIERRE</th>
                                <th>FECHA ANULACIÓN</th>
                                <th>RESPONSABLES</th>
                                <th>BIENES</th>
                                <th>ESTADO</th>
                            </tr>
                        </thead>
                        <tbody id="datosReporteInventario"></tbody>
                    </table>
                </div>
            </div>

            <div id="panelEspecifico" class="reporte-vista" hidden aria-live="polite">
                <div id="reporteVistaEstado" class="inventra-table-state" role="status" hidden>
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span data-vista-mensaje>Calculando…</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-vista-reintentar hidden><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Reintentar</button>
                </div>
                <div id="reporteVistaContenido" hidden>
                    <div class="reporte-vista__resumen">
                        <div class="reporte-vista__total"><strong id="vistaTotal">0</strong><span>bien(es) en el reporte</span></div>
                        <div id="vistaSecciones" class="reporte-vista__chips"></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle tabla-estandar__tabla reporte-vista__tabla">
                            <thead><tr><th>Grupo</th><th>CBI</th><th>Descripción</th><th>Marca</th><th>Modelo</th><th>Serie</th><th class="text-center">Estado</th><th>Detalle</th></tr></thead>
                            <tbody id="vistaMuestra"></tbody>
                        </table>
                    </div>
                    <p id="vistaMas" class="reporte-vista__mas"></p>
                </div>
            </div>
        </section>
    </div>
    </div>

@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/reporte.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/detalle-tabla-accesible.js') }}"></script>
    <script>
        window.urlListarProgramas = "{{ route('reporte.programas') }}";
        window.urlListarDependencias = "{{ route('reporte.dependencias') }}";
        window.urlListarSalas = "{{ route('reporte.salas') }}";
        window.urlListarInventarios = "{{ route('reporte.inventarios') }}";
        window.urlExportarExcel = "{{ route('reporte.excel') }}";
        window.urlImprimirReporte = "{{ route('reporte.imprimir') }}";
        window.urlResumenReporte = "{{ route('reporte.resumen') }}";
        window.urlMarcarBajas = "{{ route('reporte.bajas.enviar') }}";
        window.tiposReporte = @json(collect($tipos)->map(fn ($t) => $t['titulo']));
    </script>
    <script src="{{ asset('js/modulos/reporte.js') }}"></script>
@endpush
