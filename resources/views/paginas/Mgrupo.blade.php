@extends('plantillas.app')

@section('titulo', 'Grupos')
@section('titulo_modulo', 'Grupos')
@section('seccion', 'Organización')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tarjetas-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/datatables/dataTables.bootstrap5.min.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de grupos</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarGrupo">
                <i class="bi bi-plus-lg"></i> Nuevo grupo
            </button>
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
    <script src="{{ asset('js/modulos/grupo.js') }}"></script>
@endpush
