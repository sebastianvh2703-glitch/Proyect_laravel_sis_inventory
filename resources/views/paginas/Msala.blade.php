@extends('plantillas.app')

@section('titulo', 'Salas')
@section('titulo_modulo', 'Salas')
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
            <h4 class="mb-0">Catálogo de salas</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarSala">
                <i class="bi bi-plus-lg"></i> Nueva sala
            </button>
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
    <script src="{{ asset('js/modulos/sala.js') }}"></script>
@endpush
