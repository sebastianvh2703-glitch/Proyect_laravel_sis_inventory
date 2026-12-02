@extends('plantillas.app')

@section('titulo', 'Dependencias')
@section('titulo_modulo', 'Dependencias institucionales')
@section('seccion', 'Organización')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <h4 class="mb-1">Dependencias institucionales</h4>
                <p class="text-muted mb-0">Unidades administrativas que pueden tener salas propias.</p>
            </div>
            @if ($puedeAdministrar)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalDependencia">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva dependencia
                </button>
            @endif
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
            <div class="modal-dialog modal-dialog-centered">
                <form id="frmDependencia" class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tituloModalDependencia">Nueva dependencia</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="idDependencia">
                        <h6 class="form-section-title"><i class="fa-solid fa-building" aria-hidden="true"></i>Datos de la dependencia</h6>
                        <label for="nombreDependencia" class="form-label"><i class="fa-solid fa-tag me-1" aria-hidden="true"></i>Nombre <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="nombreDependencia" class="form-control" maxlength="120" required>
                        <label for="descripcionDependencia" class="form-label mt-3"><i class="fa-solid fa-align-left me-1" aria-hidden="true"></i>Descripción</label>
                        <textarea id="descripcionDependencia" class="form-control" rows="3" maxlength="250"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button id="guardarDependencia" type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="modal fade" id="detalleDependencia" tabindex="-1" aria-labelledby="detalleDependenciaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content modal-panel">
                <div class="modal-header border-0 pb-2">
                    <div><p class="modal-kicker">Consulta</p><h5 class="modal-title" id="detalleDependenciaTitulo">Detalle de dependencia</h5></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="organizacion-detail-grid">
                        <article class="organizacion-detail-item"><span><i class="fa-solid fa-building" aria-hidden="true"></i>Dependencia</span><strong id="detalleDependenciaNombre">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Estado</span><strong id="detalleDependenciaEstado">—</strong></article>
                        <article class="organizacion-detail-item"><span><i class="fa-solid fa-door-open" aria-hidden="true"></i>Salas relacionadas</span><strong id="detalleDependenciaSalas">0</strong></article>
                    </div>
                    <article class="organizacion-detail-item mt-3"><span><i class="fa-solid fa-align-left" aria-hidden="true"></i>Descripción</span><p id="detalleDependenciaDescripcion" class="mb-0">—</p></article>
                    <div class="organizacion-detail-summary mt-3"><span><i class="fa-solid fa-boxes-stacked me-2" aria-hidden="true"></i>Bienes activos relacionados</span><strong id="detalleDependenciaBienes">0</strong></div>
                    <p class="form-text mb-0 mt-2">Los bienes se consultan desde sus salas para conservar el contexto de ubicación.</p>
                </div>
                <div class="modal-footer border-0 pt-2"><a id="detalleDependenciaVerSalas" class="btn btn-primary" href="#"><i class="fa-solid fa-arrow-up-right-from-square me-1" aria-hidden="true"></i>Ver salas de esta dependencia</a><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button></div>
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
    <script src="{{ asset('js/modulos/dependencia.js') }}"></script>
@endpush
