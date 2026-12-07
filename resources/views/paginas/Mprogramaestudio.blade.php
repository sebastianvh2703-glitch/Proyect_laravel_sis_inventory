@extends('plantillas.app')

@section('titulo', 'Programas de estudio')
@section('titulo_modulo', 'Programas de estudio')
@section('seccion', 'Organización')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/modulos/gestion-dialogos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tabla-estandar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tarjetas-estandar.css') }}">
@endpush

@section('content')
    <div class="surface-card p-3 p-md-4">
        <header class="modulo-cabecera">
            <div class="modulo-titulo">
                <span class="modulo-icono"><i class="bi bi-mortarboard" aria-hidden="true"></i></span>
                <div><h4>Programas de estudio</h4><p>Administre programas y consulte sus salas, responsables y bienes asociados.</p></div>
            </div>
            <div class="modulo-acciones">
            @if (\App\Helpers\Permisos::esAdmin())
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarProgramaEstudio">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo programa
            </button>
            @endif
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Cada programa reúne institución, responsables, salas y bienes vinculados.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por tarjeta:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle; <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> cambiar estado cuando el permiso y el estado lo permiten.</p>
            </div>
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
        window.idInstitucionPredeterminada = @json(\App\Models\Institucion::predeterminadaDelUsuario((int) session('idUsuario', 0))?->idInstitucion);
        window.urlSalasPrograma = "{{ route('sala.index') }}";
    </script>
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script src="{{ asset('js/modulos/programaestudio.js') }}"></script>
@endpush
