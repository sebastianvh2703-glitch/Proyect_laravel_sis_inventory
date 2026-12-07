@extends('plantillas.app')

@section('titulo', 'Dependencias')
@section('titulo_modulo', 'Dependencias institucionales')
@section('seccion', 'Organización')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tarjetas-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-building" aria-hidden="true"></i></span>
                <div>
                    <h4>Dependencias institucionales</h4>
                    <p>Unidades administrativas que pueden tener salas propias.</p>
                </div>
            </div>
            <div class="modulo-acciones">
                @if ($puedeAdministrar)
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalDependencia">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva dependencia
                    </button>
                @endif
            </div>
        </div>
                <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Cada dependencia agrupa salas y bienes asignados a una unidad.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por tarjeta:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle{!! $puedeAdministrar ? ', <i class="bi bi-pencil" aria-hidden="true"></i> editar, <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o reactivar' : '' !!}.</p>
            </div>
        </div>
        @include('partials.listado-tarjetas', [
            'id' => 'listaDependencias',
            'etiqueta' => 'dependencias',
            'mensajeCarga' => 'Cargando dependencias…',
            'mensajeVacio' => 'No hay dependencias disponibles.',
            'filtros' => $puedeAdministrar ? [['etiqueta' => 'Estado', 'campo' => 'st_registro']] : [],
        ])
    </div>

    @if ($puedeAdministrar)
        <div class="modal fade" id="modalDependencia" tabindex="-1" aria-labelledby="tituloModalDependencia" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content modal-panel">
                    <div class="modal-header">
                        <div class="modulo-titulo">
                            <span class="modulo-icono"><i id="iconoModalDependencia" class="bi bi-building-add" aria-hidden="true"></i></span>
                            <div>
                                <h2 id="tituloModalDependencia">Nueva dependencia</h2>
                                <p id="subtituloDependencia">Una unidad administrativa de la institución.</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form id="frmDependencia" class="d-flex flex-column overflow-hidden" novalidate>
                        <div class="modal-body">
                            <input type="hidden" id="idDependencia">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="nombreDependencia" class="form-label">Nombre <span class="text-danger">*</span></label>
                                    <div class="input-group campo-icono">
                                        <span class="input-group-text"><i class="bi bi-building" aria-hidden="true"></i></span>
                                        <input id="nombreDependencia" class="form-control" maxlength="120" required placeholder="Ej. Biblioteca, Laboratorio central">
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label for="descripcionDependencia" class="form-label">Descripción</label>
                                    <div class="input-group campo-icono">
                                        <span class="input-group-text"><i class="bi bi-card-text" aria-hidden="true"></i></span>
                                        <textarea id="descripcionDependencia" class="form-control" rows="3" maxlength="250" placeholder="Opcional"></textarea>
                                    </div>
                                    <div class="form-text">Ayuda a reconocerla al crear salas.</div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button id="guardarDependencia" type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i><span id="textoGuardarDependencia">Guardar</span></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="modal fade" id="detalleDependencia" tabindex="-1" aria-labelledby="detalleDependenciaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content modal-panel">
                <div class="modal-header">
                    <div class="modulo-titulo">
                        <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                        <div>
                            <h2 id="detalleDependenciaTitulo">Detalle de dependencia</h2>
                            <p>Solo consulta. Para cambiar datos use Editar.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="organizacion-detail-grid">
                        <article class="organizacion-detail-item"><span><i class="bi bi-building" aria-hidden="true"></i>Dependencia</span><strong id="detalleDependenciaNombre">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span><div><span id="detalleDependenciaEstado" class="status-pill">—</span></div></article>
                        <article class="organizacion-detail-item"><span><i class="bi bi-door-open" aria-hidden="true"></i>Salas relacionadas</span><strong id="detalleDependenciaSalas">0</strong></article>
                    </div>
                    <article class="organizacion-detail-item mt-3"><span><i class="bi bi-card-text" aria-hidden="true"></i>Descripción</span><p id="detalleDependenciaDescripcion" class="mb-0">—</p></article>
                    <div class="organizacion-detail-summary mt-3"><span><i class="bi bi-boxes me-2" aria-hidden="true"></i>Bienes activos relacionados</span><strong id="detalleDependenciaBienes">0</strong></div>
                    <p class="form-text mb-0 mt-2">Los bienes se consultan desde sus salas para conservar el contexto de ubicación.</p>
                </div>
                <div class="modal-footer">
                    <a id="detalleDependenciaVerSalas" class="btn btn-primary me-auto" href="#"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Ver salas</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.dependenciaPuedeAdministrar = @json($puedeAdministrar);
        window.dependenciaUrls = {
            listar: @json(route('dependencia.lista')),
            obtener: @json(route('dependencia.obtener')),
            agregar: @json(route('dependencia.agregar')),
            editar: @json(route('dependencia.editar')),
            estado: @json(route('dependencia.estado')),
            salas: @json(route('sala.index'))
        };
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/dependencia.js') }}"></script>
@endpush
