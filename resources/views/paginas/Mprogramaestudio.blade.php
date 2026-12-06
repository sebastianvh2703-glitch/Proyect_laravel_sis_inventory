@extends('plantillas.app')

@section('titulo', 'Programas de estudio')
@section('titulo_modulo', 'Programas de estudio')
@section('seccion', 'Organización')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tarjetas-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de programas</h4>
            @if (\App\Helpers\Permisos::esAdmin())
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarProgramaEstudio">
                <i class="bi bi-plus-lg"></i> Nuevo programa
            </button>
            @endif
        </div>

        @include('partials.listado-tarjetas', [
            'id' => 'listaProgramasEstudio',
            'etiqueta' => 'programas',
            'mensajeCarga' => 'Cargando programas de estudio…',
            'mensajeVacio' => 'No hay programas de estudio disponibles.',
            'filtros' => [
                ['etiqueta' => 'Institución', 'campo' => 'institucion.idInstitucion', 'todos' => 'Todas las instituciones'],
                ['etiqueta' => 'Estado', 'campo' => 'st_registro'],
            ],
        ])
    </div>
@endsection

@section('modales')
    @include('modales.modalProgramaEstudio')
    @include('modales.modalProgramaDetalle')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.puedeCrearPrograma = @json(\App\Helpers\Permisos::esAdmin());
        window.urlListar = "{{ route('programaestudio.lista') }}";
        window.urlAgregar = "{{ route('programaestudio.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.programaestudio') }}";
        window.urlEditar = "{{ route('programaestudio.editar') }}";
        window.urlEliminar = "{{ route('programaestudio.eliminar') }}";
        window.urlListarInstituciones = "{{ route('institucion.lista') }}";
        window.urlListarPersonales = "{{ route('personal.lista') }}";
        window.urlSalasPrograma = "{{ route('sala.index') }}";
    </script>
    <script src="{{ asset('js/modulos/programaestudio.js') }}"></script>
@endpush
