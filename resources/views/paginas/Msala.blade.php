@extends('plantillas.app')

@section('titulo', 'Salas')
@section('titulo_modulo', 'Salas y ambientes')
@section('seccion', 'Organización')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tarjetas-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-door-open" aria-hidden="true"></i></span>
                <div><h4>Salas y ambientes</h4><p>Organice las salas por unidad y revise los bienes y grupos asociados.</p></div>
            </div>
            <div class="modulo-acciones">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarSala">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva sala
            </button>
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Las salas se adscriben a una unidad y permiten consultar sus bienes y grupos.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por tarjeta:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle; según permisos, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o reactivar.</p>
            </div>
        </div>
        @include('partials.listado-tarjetas', [
            'id' => 'listaSalas',
            'etiqueta' => 'salas',
            'mensajeCarga' => 'Cargando salas…',
            'mensajeVacio' => 'No hay salas disponibles.',
            'filtros' => [
                ['etiqueta' => 'Programa', 'campo' => 'idProgramaEstudio'],
                ['etiqueta' => 'Dependencia', 'campo' => 'idDependencia'],
            ],
        ])
    </div>
@endsection

@section('modales')
    @include('modales.modalSala')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('sala.lista') }}";
        window.urlAgregar = "{{ route('sala.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.sala') }}";
        window.urlEditar = "{{ route('sala.editar') }}";
        window.urlEliminar = "{{ route('sala.eliminar') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
        window.urlListarDependencias = "{{ route('dependencia.lista') }}";
        window.salaNavigationUrls = { bienes: "{{ route('bien.index') }}", grupos: "{{ route('grupo.index') }}" };
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/sala.js') }}"></script>
@endpush
