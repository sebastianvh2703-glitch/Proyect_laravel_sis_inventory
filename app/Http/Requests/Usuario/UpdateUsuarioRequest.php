<?php

namespace App\Http\Requests\Usuario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nickname' => ['required', 'string', 'max:20', Rule::unique('usuarios', 'nickname')->ignore($this->input('id'), 'idUsuario')],
            'password' => ['nullable', 'string', 'min:6'],
            'idPersonal' => ['required', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)), Rule::unique('usuarios', 'idPersonal')->ignore($this->input('id'), 'idUsuario')],
            'idRol' => ['required', 'integer', Rule::exists('roles', 'idRol')->where(fn ($query) => $query->where('st_registro', true))],
            'programas' => ['required', 'array', 'min:1'],
            'programas.*' => ['integer', Rule::exists('programa_estudios', 'idProgramaEstudio')->where(fn ($query) => $query->where('st_registro', true))],
        ];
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
        ];
    }
}
