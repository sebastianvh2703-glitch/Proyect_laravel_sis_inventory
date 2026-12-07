@extends('plantillas.app')

@section('titulo', 'Grupos')
@section('titulo_modulo', 'Grupos de bienes')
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
                <span class="modulo-icono"><i class="bi bi-collection" aria-hidden="true"></i></span>
                <div><h4>Grupos de bienes</h4><p>Agrupe bienes de una sala y consulte la composición de cada grupo.</p></div>
            </div>
            <div class="modulo-acciones">
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarGrupo">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo grupo
            </button>
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Cada grupo organiza bienes asociados a una sala.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por tarjeta:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle; según permisos y estado, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o reactivar.</p>
            </div>
        </div>
        @include('partials.listado-tarjetas', [
            'id' => 'listaGrupos',
            'etiqueta' => 'grupos',
            'mensajeCarga' => 'Cargando grupos…',
            'mensajeVacio' => 'No hay grupos disponibles.',
            'filtros' => [
                ['etiqueta' => 'Sala', 'campo' => 'idSala'],
            ],
        ])
    </div>
@endsection

@section('modales')
    @include('modales.modalGrupo')
    @include('modales.modalGrupoDetalle')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente());
        window.urlListar = "{{ route('grupo.lista') }}";
        window.urlAgregar = "{{ route('grupo.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.grupo') }}";
        window.urlEditar = "{{ route('grupo.editar') }}";
        window.urlEliminar = "{{ route('grupo.eliminar') }}";
        window.urlListarSalas = "{{ route('sala.lista') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/grupo.js') }}"></script>
@endpush
