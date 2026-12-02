<?php

namespace App\Services;

use App\Helpers\Permisos;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;

class ProteccionAdministrador
{
    public const MENSAJE_SIN_ADMINISTRADOR_FUNCIONAL = 'La operación no se puede completar porque dejaría el sistema sin un Administrador funcional.';
    public const MENSAJE_ULTIMO_ADMINISTRADOR_ACTIVO = 'No se puede desactivar el último Administrador activo.';

    /**
     * Serializa las operaciones que pueden retirar acceso administrativo y
     * devuelve las cuentas que actualmente cumplen la regla de acceso común.
     * Debe invocarse dentro de una transacción.
     */
    public function bloquearYObtenerAdministradoresFuncionales(): Collection
    {
        $roles = Rol::withTrashed()
            ->orderBy('idRol')
            ->lockForUpdate()
            ->get();

        $idsRolesAdministrador = $roles
            ->filter(fn (Rol $rol) => Permisos::normalizarRol($rol->nombreRol) === 'ADMINISTRADOR')
            ->pluck('idRol')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($idsRolesAdministrador === []) {
            return new Collection();
        }

        return Usuario::withTrashed()
            ->with([
                'personal' => fn ($query) => $query->withTrashed(),
                'rol' => fn ($query) => $query->withTrashed(),
            ])
            ->whereIn('idRol', $idsRolesAdministrador)
            ->orderBy('idUsuario')
            ->lockForUpdate()
            ->get()
            ->filter(fn (Usuario $usuario) => $usuario->cuentaHabilitada()
                && Permisos::normalizarRol($usuario->rol?->nombreRol) === 'ADMINISTRADOR')
            ->values();
    }

    /**
     * Indica si retirar las cuentas indicadas dejaría cero administradores.
     * La colección debe proceder del método bloqueante anterior.
     */
    public function dejaSinAdministradorFuncional(Collection $administradores, array $idsUsuariosRetirados): bool
    {
        $idsRetirados = array_fill_keys(array_map('intval', $idsUsuariosRetirados), true);

        return $administradores->contains(
            fn (Usuario $administrador) => !isset($idsRetirados[(int) $administrador->idUsuario])
        ) === false;
    }
}
