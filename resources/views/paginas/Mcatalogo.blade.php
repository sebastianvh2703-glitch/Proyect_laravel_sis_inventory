@extends('plantillas.app')

@section('titulo', 'Catálogos')
@section('titulo_modulo', 'Catálogos')
@section('seccion', 'Administración')

@section('content')
    <div class="catalog-page">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div>
                <h1 class="catalog-title mb-1">Catálogos</h1>
                <p class="catalog-subtitle mb-0">Tipos, marcas, modelos y estados del patrimonio.</p>
            </div>
        </div>

        <div class="catalog-tabs" role="tablist" aria-label="Catálogos">
            <button type="button" class="catalog-tab active" data-catalog="tipo">Tipos de bien</button>
            <button type="button" class="catalog-tab" data-catalog="marca">Marcas</button>
            <button type="button" class="catalog-tab" data-catalog="modelo">Modelos</button>
            <button type="button" class="catalog-tab" data-catalog="estado">Estados</button>
            <button type="button" class="catalog-tab" data-catalog="rol">Roles</button>
        </div>

        <div class="catalog-card">
            <div class="catalog-toolbar">
                <div>
                    <h2 id="catalogTitle">Tipos de bien</h2>
                    <small id="catalogMeta">0 registros activos</small>
                </div>
                <button type="button" class="btn btn-primary catalog-add-btn" id="catalogAddBtn">+ Añadir</button>
            </div>

            <div class="catalog-table-wrap">
                <table class="table catalog-table">
                    <thead>
                        <tr id="catalogHeaderRow"></tr>
                    </thead>
                    <tbody id="catalogTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modales')
    @include('modales.modalTipo')
    @include('modales.modalMarca')
    @include('modales.modalModelo')
    @include('modales.modalEstado')
    @include('modales.modalRol')
@endsection

@push('styles')
    <style>
        .catalog-page {
            color: #1f2937;
            background: transparent;
        }

        .catalog-demo-btn {
            background: rgba(59, 130, 246, 0.12);
            border: 1px solid rgba(59, 130, 246, 0.25);
            color: #0f172a;
        }

        .catalog-title {
            font-size: clamp(2.1rem, 4vw, 2.8rem);
            font-weight: 800;
            margin: 0;
            color: #111827;
        }

        .catalog-subtitle {
            color: #475569;
            font-size: 1.02rem;
        }

        .catalog-tabs {
            display: flex;
            gap: 0.8rem;
            flex-wrap: wrap;
            margin-bottom: 1.4rem;
        }

        .catalog-tab {
            background: #edf2f8;
            border: 1px solid #dfe7f1;
            color: #1f2937;
            border-radius: 0.7rem;
            padding: 0.8rem 1.3rem;
            font-weight: 600;
            min-width: 140px;
        }

        .catalog-tab.active {
            background: linear-gradient(135deg, #2d7ff9, #5aa8ff);
            color: #ffffff;
            border-color: transparent;
            box-shadow: 0 10px 22px rgba(45, 127, 249, 0.22);
        }

        .catalog-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 1rem;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
        }

        .catalog-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 1.25rem 1.35rem;
            border-bottom: 1px solid #e5e7eb;
            background: #f8fafc;
        }

        .catalog-toolbar h2 {
            margin: 0;
            font-size: 1.8rem;
            color: #111827;
        }

        .catalog-toolbar small {
            color: #64748b;
        }

        .catalog-add-btn {
            border-radius: 0.8rem;
            padding: 0.7rem 1.2rem;
            background: linear-gradient(135deg, #2d7ff9, #5aa8ff);
            border: none;
            color: #ffffff;
            font-weight: 700;
        }

        .catalog-table-wrap {
            overflow-x: auto;
        }

        .catalog-table {
            margin-bottom: 0;
            color: #111827;
        }

        .catalog-table thead th {
            background: #f8fafc;
            color: #1f2937;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-size: 0.76rem;
            padding: 0.9rem 1rem;
        }

        .catalog-table tbody td {
            padding: 0.95rem 1rem;
            border-bottom: 1px solid #e5e7eb;
            color: #111827;
            vertical-align: middle;
        }

        .catalog-table tbody tr:hover {
            background: rgba(45, 127, 249, 0.04);
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.32rem 0.7rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-pill--success {
            background: rgba(16, 185, 129, 0.12);
            color: #047857;
        }

        .status-pill--danger {
            background: rgba(239, 68, 68, 0.1);
            color: #b91c1c;
        }

        .catalog-actions {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
        }

        .catalog-actions .btn {
            border-radius: 0.55rem;
        }

        @media (max-width: 768px) {
            .catalog-toolbar {
                flex-direction: column;
                align-items: flex-start;
            }

            .catalog-tab {
                flex: 1 1 44%;
            }
        }
    </style>
@endpush

@push('scripts')
    <script>
        window.puedeEditar = @json(\App\Helpers\Permisos::puedeEditar());
        window.esAsistente = @json(\App\Helpers\Permisos::esAsistente());
        window.permisosCatalogos = @json(\App\Helpers\Permisos::permisosCatalogosActuales());
        window.urlListarTipos = "{{ route('tipo.lista') }}";
        window.urlAgregarTipo = "{{ route('tipo.agregar') }}";
        window.urlObtenerTipo = "{{ route('obtener.tipo') }}";
        window.urlEditarTipo = "{{ route('tipo.editar') }}";
        window.urlEliminarTipo = "{{ route('tipo.eliminar') }}";

        window.urlListarMarcas = "{{ route('marca.lista') }}";
        window.urlAgregarMarca = "{{ route('marca.agregar') }}";
        window.urlObtenerMarca = "{{ route('obtener.marca') }}";
        window.urlEditarMarca = "{{ route('marca.editar') }}";
        window.urlEliminarMarca = "{{ route('marca.eliminar') }}";

        window.urlListarModelos = "{{ route('modelo.lista') }}";
        window.urlAgregarModelo = "{{ route('modelo.agregar') }}";
        window.urlObtenerModelo = "{{ route('obtener.modelo') }}";
        window.urlEditarModelo = "{{ route('modelo.editar') }}";
        window.urlEliminarModelo = "{{ route('modelo.eliminar') }}";

        window.urlListarEstados = "{{ route('estado.lista') }}";
        window.urlAgregarEstado = "{{ route('estado.agregar') }}";
        window.urlObtenerEstado = "{{ route('obtener.estado') }}";
        window.urlEditarEstado = "{{ route('estado.editar') }}";
        window.urlEliminarEstado = "{{ route('estado.eliminar') }}";

        window.urlListarRoles = "{{ route('rol.lista') }}";
        window.urlAgregarRol = "{{ route('rol.agregar') }}";
        window.urlObtenerRol = "{{ route('obtener.rol') }}";
        window.urlEditarRol = "{{ route('rol.editar') }}";
        window.urlEliminarRol = "{{ route('rol.eliminar') }}";

        window.urlListarMarcasCatalogo = "{{ route('marca.lista') }}";
    </script>
    <script src="{{ asset('js/modulos/catalogos.js') }}"></script>
@endpush
