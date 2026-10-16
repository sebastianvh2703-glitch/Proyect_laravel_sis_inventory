<?php

namespace App\Http\Requests\Rol;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('idRol', $this->input('id_rol', $this->input('id')));

        return [
            'nombreRol' => ['required', 'string', 'max:30', 'unique:roles,nombreRol,' . $id . ',idRol'],
            'descripcion' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombreRol.required' => 'El nombre del rol es obligatorio.',
            'nombreRol.string' => 'El nombre del rol debe ser texto.',
            'nombreRol.max' => 'El nombre del rol no puede superar 30 caracteres.',
            'nombreRol.unique' => 'Ese rol ya existe.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar 100 caracteres.',
        ];
    }
}
