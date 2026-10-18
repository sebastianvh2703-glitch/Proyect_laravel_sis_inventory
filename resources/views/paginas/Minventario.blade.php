@extends('plantillas.app')

@section('titulo', 'Inventarios')
@section('titulo_modulo', 'Inventarios')
@section('seccion', 'Inventario')

@section('content')
    @php $puedeEditar = \App\Helpers\Permisos::puedeEditar() || \App\Helpers\Permisos::esAsistente(); @endphp
    <div class="surface-card p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="mb-0">Gestión de inventarios</h4>
            @if ($puedeEditar)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarInventario">
                    <i class="bi bi-plus-lg"></i> Nuevo inventario
                </button>
            @endif
        </div>

        <div class="row g-3 mb-3 align-items-end">
            <div class="col-md-3">
                <label for="filtroEstadoInventario" class="form-label">Filtrar por estado</label>
                <select id="filtroEstadoInventario" class="form-select">
                    <option value="">Todos</option>
                    <option value="ABIERTO">Abiertos</option>
                    <option value="CERRADO">Cerrados</option>
                    <option value="ANULADO">Anulados</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table id="dtInventario" class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Programa</th>
                        <th>Sala</th>
                        <th>Correlativo</th>
                        <th>Coordinador</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="datosInventario"></tbody>
            </table>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalInventario')
    @include('modales.modalDetalleInventario')
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/modulos/inventario.css') }}">
@endpush

@push('scripts')
    <script>
        window.puedeEditar = @json($puedeEditar);
        window.urlListar = "{{ route('inventario.lista') }}";
        window.urlAgregar = "{{ route('inventario.agregar') }}";
        window.urlObtenerId = "{{ route('obtener.inventario') }}";
        window.urlEditar = "{{ route('inventario.editar') }}";
        window.urlEliminar = "{{ route('inventario.eliminar') }}";
        window.urlCambiarEstado = "{{ route('inventario.estado') }}";
        window.urlListarProgramas = "{{ route('programaestudio.lista') }}";
        window.urlListarSalas = "{{ route('sala.lista') }}";
        window.urlCorrelativoInventario = "{{ route('inventario.correlativo') }}";
        window.urlListarPersonales = "{{ route('personal.lista') }}";
        window.urlListarPersonalesInventario = "{{ route('inventario.personal') }}";
        window.urlListarBienes = "{{ route('bien.lista') }}";
        window.urlListarDetallesInventario = "{{ route('detalleinventario.lista') }}";
        window.urlAgregarDetalleInventario = "{{ route('detalleinventario.agregar') }}";
        window.urlEliminarDetalleInventario = "{{ route('detalleinventario.eliminar') }}";
    </script>
    <script src="{{ asset('js/modulos/inventario.js') }}"></script>
@endpush
