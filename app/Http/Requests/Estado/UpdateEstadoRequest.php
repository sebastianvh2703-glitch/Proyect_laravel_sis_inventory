<?php

namespace App\Http\Requests\Estado;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEstadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('idEstado', $this->input('id_estado', $this->input('id')));

        return [
            'nombre' => ['required', 'string', 'max:60', 'unique:estados,nombre,' . $id . ',idEstado'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del estado es obligatorio.',
            'nombre.string' => 'El nombre del estado debe ser texto.',
            'nombre.max' => 'El nombre del estado no puede superar 60 caracteres.',
            'nombre.unique' => 'Ese estado ya existe.',
        ];
    }
}
