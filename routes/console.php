<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Para cuando el único Administrador olvida su contraseña (requiere acceso al servidor).
Artisan::command('usuarios:restablecer {nickname}', function (string $nickname) {
    $usuario = \App\Models\Usuario::where('nickname', $nickname)->first();
    if (!$usuario) {
        $this->error('No existe ese usuario.');

        return 1;
    }
    $clave = \Illuminate\Support\Str::password(14, symbols: false);
    $usuario->update(['password' => \Illuminate\Support\Facades\Hash::make($clave), 'debe_cambiar_password' => true]);
    $this->info("Contraseña temporal de {$nickname}: {$clave}");
    $this->line('Se pedirá cambiarla al ingresar.');

    return 0;
})->purpose('Genera una contraseña temporal para una cuenta');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
