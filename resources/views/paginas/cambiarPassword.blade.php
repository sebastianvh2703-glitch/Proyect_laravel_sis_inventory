@extends('plantillas.auth')

@section('content')
    <div class="surface-card p-4 mx-auto my-5" style="width:min(26rem, calc(100% - 2rem))">
        <h1 class="h4 mb-1"><i class="bi bi-shield-lock me-2" aria-hidden="true"></i>Cambiar contraseña</h1>
        <p class="text-body-secondary small">{{ $obligatorio ? 'Por seguridad, reemplace la contraseña que recibió antes de continuar.' : 'Elija una contraseña que solo usted conozca.' }}</p>

        @if ($errors->any())
            <div class="alert alert-danger py-2 small" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.actualizar') }}">
            @csrf
            <label class="form-label" for="actual">Contraseña actual</label>
            <input class="form-control mb-3" type="password" id="actual" name="actual" autocomplete="current-password" required autofocus>
            <label class="form-label" for="password">Contraseña nueva (mínimo 8 caracteres)</label>
            <input class="form-control mb-3" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
            <label class="form-label" for="password_confirmation">Repita la contraseña nueva</label>
            <input class="form-control mb-4" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="8" required>
            <button type="submit" class="btn btn-primary w-100">Guardar y continuar</button>
        </form>
        <p class="text-center small mt-3 mb-0"><a href="{{ route('salir.index') }}">Cerrar sesión</a></p>
    </div>
@endsection
