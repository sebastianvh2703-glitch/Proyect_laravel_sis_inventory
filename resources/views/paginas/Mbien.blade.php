@extends('plantillas.app')

@section('titulo', 'Bienes')
@section('titulo_modulo', 'Bienes')
@section('seccion', 'Inventario')

@section('content')
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Catálogo de bienes</h4>
            <div class="d-flex gap-2 flex-wrap">
                @if (\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente())
                    <a href="{{ route('importacion-bienes.index') }}" class="btn btn-outline-primary">Importar desde Excel</a>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarBien">
                        <i class="bi bi-plus-lg"></i> Nuevo bien
                    </button>
                @endif
            </div>
        </div>

        <div class="table-responsive">
            <table id="dtBien" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Sala</th>
                        <th>Grupo</th>
                        <th>Tipo</th>
                        <th>Estado</th>
                        <th>CBI</th>
                        <th>Código patrimonial</th>
                        <th>Color</th>
                        <th>Descripción</th>
                        <th class="text-center">Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosBien"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalBien')
    @include('modales.modalBienDetalle')
@endsection

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente());
        window.urlListar = "{{ route('bien.lista') }}";
        window.urlAgregar = "{{ route('bien.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.bien') }}";
        window.urlEditar = "{{ route('bien.editar') }}";
        window.urlEliminar = "{{ route('bien.eliminar') }}";
        window.urlAgregarReferenciaHistorica = "{{ route('bien.referencia-historica.agregar') }}";
        window.urlListarSalas = "{{ route('sala.lista') }}";
        window.urlListarGrupos = "{{ route('grupo.lista') }}";
        window.urlListarTipos = "{{ route('tipo.lista') }}";
        window.urlListarEstados = "{{ route('estado.lista') }}";
        window.urlListarMarcas = "{{ route('marca.lista') }}";
        window.urlListarModelos = "{{ route('modelo.lista') }}";
    </script>
    <script src="{{ asset('js/modulos/bien.js') }}"></script>
@endpush
