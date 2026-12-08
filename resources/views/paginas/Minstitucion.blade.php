@extends('plantillas.app')

@section('titulo', 'Instituciones')
@section('titulo_modulo', 'Instituciones')
@section('seccion', 'Administración')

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
                <span class="modulo-icono"><i class="bi bi-bank" aria-hidden="true"></i></span>
                <div><h4>Instituciones</h4><p>Mantenga los datos que organizan los programas y dependencias vinculados a la institución.</p></div>
            </div>
            <div class="modulo-acciones">
            @if (\App\Helpers\Permisos::esAdmin())
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInstitucion">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva institución
            </button>
            @endif
            </div>
        </header>

        <div class="ayuda-breve ayuda-breve--contextual mb-3">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <div class="ayuda-breve__contenido">
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Información:</span> Cada tarjeta reúne la identificación, el contacto y los programas de la institución. La marcada como <strong>Predeterminada</strong> se elige sola al crear programas y titula sus reportes.</p>
                <p class="ayuda-breve__bloque"><span class="ayuda-breve__etiqueta">Acciones por tarjeta:</span> <i class="bi bi-eye" aria-hidden="true"></i> ver detalle; <i class="bi bi-star" aria-hidden="true"></i> predeterminar; y, solo el administrador, <i class="bi bi-pencil" aria-hidden="true"></i> editar y <i class="bi bi-x-circle" aria-hidden="true"></i>/<i class="bi bi-check-circle" aria-hidden="true"></i> desactivar o reactivar.</p>
            </div>
        </div>
        @include('partials.listado-tarjetas', [
            'id' => 'listaInstituciones',
            'etiqueta' => 'instituciones',
            'mensajeCarga' => 'Cargando instituciones…',
            'mensajeVacio' => 'No hay instituciones disponibles.',
            'filtros' => [
                ['etiqueta' => 'Estado', 'campo' => 'st_registro'],
            ],
            'placeholder' => 'Buscar por nombre, RUC o director',
        ])
    </div>
@endsection

@section('modales')
    @include('modales.modalInstitucion')
    @include('modales.modalInstitucionDetalle')
@endsection

@push('scripts')
    <script src="{{ asset('js/tabla-estandar.js') }}"></script>
    <script>
        window.puedeAdministrarInstituciones = @json(\App\Helpers\Permisos::esAdmin());
        window.urlListar = "{{ route('institucion.lista') }}";
        window.urlAgregar = "{{ route('institucion.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.institucion') }}";
        window.urlEditar = "{{ route('institucion.editar') }}";
        window.urlEliminar = "{{ route('institucion.eliminar') }}";
        window.consultaRucDisponible = @json((bool) ($consultaRucDisponible ?? false));
        window.urlConsultarRucInstitucion = "{{ route('institucion.consultar-ruc') }}";
        window.urlComprobarRucInstitucion = "{{ route('institucion.comprobar-ruc') }}";
        window.urlPredeterminarInstitucion = "{{ route('institucion.predeterminar') }}";
    </script>
    <script src="{{ asset('js/modulos/institucion.js') }}"></script>
@endpush
