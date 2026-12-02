@extends('plantillas.app')

@section('titulo', 'Permisos de bienes')
@section('titulo_modulo', 'Ámbitos y permisos de bienes')
@section('seccion', 'Administración')

@section('content')
<div class="surface-card p-3 p-md-4">
    <div class="mb-4">
        <h4 class="mb-1">Ámbitos organizacionales y permisos funcionales</h4>
        <p class="text-muted mb-0">Los programas se administran desde Usuarios y asignaciones. Aquí se autoriza el ámbito administrativo y las acciones de bienes.</p>
    </div>
    <div class="row g-3">
        <div class="col-lg-4">
            <label for="usuarioAlcanceBienes" class="form-label">Usuario</label>
            <select id="usuarioAlcanceBienes" class="form-select"><option value="">Seleccione un usuario</option></select>
            <div id="resumenProgramasBienes" class="form-text mt-2">Los permisos dependen también del alcance de programas existente.</div>
        </div>
        <div class="col-lg-4">
            <fieldset>
                <legend class="h6">Dependencias autorizadas</legend>
                <div id="listaDependenciasBienes" class="d-grid gap-2"><span class="text-muted">Seleccione un usuario.</span></div>
            </fieldset>
        </div>
        <div class="col-lg-4">
            <fieldset>
                <legend class="h6">Permisos funcionales</legend>
                <div id="listaAccionesBienes" class="d-grid gap-2"></div>
            </fieldset>
        </div>
    </div>
    <div class="d-flex justify-content-end mt-4">
        <button id="guardarAlcanceBienes" class="btn btn-primary" type="button" disabled>Guardar autorizaciones</button>
    </div>
</div>
@endsection

@push('scripts')
<script>
window.alcanceBienesUrls = {
    usuarios: @json(route('alcance-bienes.usuarios')),
    dependencias: @json(route('alcance-bienes.dependencias')),
    obtener: @json(route('alcance-bienes.obtener')),
    guardar: @json(route('alcance-bienes.guardar'))
};
window.accionesBienesDisponibles = @json($acciones);
</script>
<script src="{{ asset('js/modulos/alcanceBienes.js') }}"></script>
@endpush
