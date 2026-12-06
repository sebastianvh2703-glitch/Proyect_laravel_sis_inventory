<?php

namespace App\Http\Requests\Usuario;

use App\Models\Personal;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\GestionUsuarios;
use App\Helpers\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = Usuario::with('rol')->find((int) session('idUsuario'));

        if (!$usuario || !$usuario->st_registro || !$usuario->rol || !$usuario->rol->st_registro) {
            return false;
        }

        $rolActual = Permisos::normalizarRol((string) $usuario->rol->nombreRol);

        return in_array($rolActual, ['ADMINISTRADOR', 'COORDINADOR'], true);
    }

    public function rules(): array
    {
        return [
            'nickname' => ['required', 'string', 'max:20', 'unique:usuarios,nickname'],
            'password' => ['required', 'string', 'min:6'],
            'idPersonal' => ['required', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)->whereNull('deleted_at')), 'unique:usuarios,idPersonal'],
            'idRol' => ['required', 'integer', 'exists:roles,idRol', Rule::in($this->idsRolesAsignables())],
            // El Coordinador debe dar un programa inicial para no perder de vista la cuenta;
            // el Administrador puede asignar los accesos después, desde la tuerca.
            'programas' => $this->esAdministrador() ? ['sometimes', 'array'] : ['required_without:dependencias', 'array', 'min:1'],
            'dependencias' => $this->esAdministrador() ? ['prohibited'] : ['sometimes', 'array', 'min:1'],
            'dependencias.*' => ['integer', Rule::in($this->idsDependenciasPropias())],
            'enviarCredenciales' => ['sometimes', 'boolean'],
            'programas.*' => ['integer', 'exists:programa_estudios,idProgramaEstudio,st_registro,1', Rule::in($this->idsProgramasAsignables())],
        ];
    }

    private function idsDependenciasPropias(): array
    {
        if (!session('idUsuario')) return [];

        return app(GestionUsuarios::class)->ambito((int) session('idUsuario'))['dependencias'];
    }

    private function esAdministrador(): bool
    {
        $idUsuario = (int) session('idUsuario', 0);
        if ($idUsuario <= 0) {
            return false;
        }

        return Permisos::normalizarRol((string) (Usuario::with('rol')->find($idUsuario)?->rol?->nombreRol ?? '')) === 'ADMINISTRADOR';
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->boolean('enviarCredenciales')
                && !Personal::query()->whereKey((int) $this->input('idPersonal'))->whereNotNull('email')->where('email', '<>', '')->exists()) {
                $validator->errors()->add('enviarCredenciales', 'El personal seleccionado no tiene correo registrado. Añádalo en Personal o desmarque el envío.');
            }
        });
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
            'password.required' => 'La contraseña es obligatoria.',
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
            'programas.required_without' => 'Indique el ámbito inicial de la cuenta.',
            'dependencias.*.in' => 'No tienes permiso para asignar esa dependencia.',
            'programas.array' => 'La selección de programas es inválida.',
            'programas.min' => 'Debe seleccionar al menos un programa de estudio.',
            'programas.*.integer' => 'Uno de los programas seleccionados es inválido.',
            'programas.*.exists' => 'Uno de los programas seleccionados no existe.',
            'programas.*.in' => 'No tienes permiso para asignar uno de los programas seleccionados.',
        ];
    }
}
