<?php

namespace App\Http\Requests\Usuario;

use App\Helpers\Permisos;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuarioActual = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuarioActual || !$usuarioActual->st_registro || !$usuarioActual->rol || !$usuarioActual->rol->st_registro) {
            return false;
        }

        $rolActual = Permisos::normalizarRol((string) $usuarioActual->rol->nombreRol);

        if ($rolActual === 'ADMINISTRADOR') {
            return true;
        }

        if ($rolActual !== 'COORDINADOR') {
            return false;
        }

        $usuarioDestino = Usuario::with('rol')->find((int) $this->input('id'));
        $rolDestino = Permisos::normalizarRol((string) ($usuarioDestino?->rol?->nombreRol ?? ''));

        return $usuarioDestino
            && in_array($rolDestino, ['ASISTENTE', 'CONSULTA'], true);
    }

    public function rules(): array
    {
        return [
            'nickname' => ['required', 'string', 'max:20', Rule::unique('usuarios', 'nickname')->ignore($this->input('id'), 'idUsuario')],
            'password' => ['nullable', 'string', 'min:6'],
            'idPersonal' => ['required', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)), Rule::unique('usuarios', 'idPersonal')->ignore($this->input('id'), 'idUsuario')],
            'idRol' => ['required', 'integer', 'exists:roles,idRol', Rule::in($this->idsRolesAsignables())],
            'programas' => ['required', 'array', 'min:1'],
            'programas.*' => ['integer', 'exists:programa_estudios,idProgramaEstudio,st_registro,1', Rule::in($this->idsProgramasAsignables())],
        ];
    }

    private function idsRolesAsignables(): array
    {
        $idUsuario = (int) session('idUsuario');

        if ($idUsuario <= 0) {
            return [];
        }

        $usuario = Usuario::with('rol')->find($idUsuario);
        $rolActual = Permisos::normalizarRol((string) ($usuario?->rol?->nombreRol ?? ''));
        $roles = Rol::query()->where('st_registro', true)->get();

        if ($rolActual === 'ADMINISTRADOR') {
            return $roles->pluck('idRol')->map(fn ($id) => (int) $id)->all();
        }

        return $roles
            ->filter(fn ($rol) => in_array(Permisos::normalizarRol($rol->nombreRol), ['ASISTENTE', 'CONSULTA'], true))
            ->pluck('idRol')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function idsProgramasAsignables(): array
    {
        $idUsuario = (int) session('idUsuario', 0);
        if ($idUsuario <= 0) {
            return [];
        }

        $usuario = Usuario::with('rol')->find($idUsuario);

        return Usuario::idsProgramasPermitidosParaSesion((int) ($usuario?->idUsuario ?? 0));
    }

    public function messages(): array
    {
        return [
            'nickname.required' => 'El nombre de usuario es obligatorio.',
            'nickname.string' => 'El nombre de usuario debe ser texto.',
            'nickname.max' => 'El nombre de usuario no puede superar 20 caracteres.',
            'nickname.unique' => 'Ese nombre de usuario ya existe.',
            'password.string' => 'La contraseña debe ser texto.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'idPersonal.required' => 'Debe seleccionar un personal.',
            'idPersonal.integer' => 'El personal seleccionado es inválido.',
            'idPersonal.exists' => 'El personal seleccionado no existe o está inactivo.',
            'idPersonal.unique' => 'Ese personal ya tiene un usuario asignado.',
            'idRol.required' => 'Debe seleccionar un rol.',
            'idRol.integer' => 'El rol seleccionado es inválido.',
            'idRol.exists' => 'El rol seleccionado no existe.',
            'programas.required' => 'Debe seleccionar al menos un programa de estudio.',
            'programas.array' => 'La selección de programas es inválida.',
            'programas.min' => 'Debe seleccionar al menos un programa de estudio.',
            'programas.*.integer' => 'Uno de los programas seleccionados es inválido.',
            'programas.*.exists' => 'Uno de los programas seleccionados no existe.',
            'programas.*.in' => 'No tienes permiso para asignar uno de los programas seleccionados.',
        ];
    }
}
