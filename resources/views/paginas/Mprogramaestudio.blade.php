@extends('plantillas.app')

@section('titulo', 'Programas de estudio')
@section('titulo_modulo', 'Programas de estudio')
@section('seccion', 'Organización')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de programas</h4>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarProgramaEstudio">
                <i class="bi bi-plus-lg"></i> Nuevo programa
            </button>
        </div>

        <div class="table-responsive">
            <table id="dtProgramaEstudio" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Institución</th>
                        <th>Nombre</th>
                        <th>Coordinador</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosProgramaEstudio"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalProgramaEstudio')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.urlListar = "{{ route('programaestudio.lista') }}";
        window.urlAgregar = "{{ route('programaestudio.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.programaestudio') }}";
        window.urlEditar = "{{ route('programaestudio.editar') }}";
        window.urlEliminar = "{{ route('programaestudio.eliminar') }}";
        window.urlListarInstituciones = "{{ route('institucion.lista') }}";
        window.urlListarPersonales = "{{ route('personal.lista') }}";
    </script>
    <script src="{{ asset('js/modulos/programaestudio.js') }}"></script>
@endpush
