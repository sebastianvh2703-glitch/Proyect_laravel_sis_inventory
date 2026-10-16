<?php

namespace App\Http\Requests\Tipo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTipoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('idTipo', $this->input('id_tipo', $this->input('id')));

        return [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('tipos', 'nombre')->ignore($id, 'idTipo')],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del tipo es obligatorio.',
            'nombre.string' => 'El nombre del tipo debe ser texto.',
            'nombre.max' => 'El nombre del tipo no puede superar 60 caracteres.',
            'nombre.unique' => 'Ese tipo ya existe.',
        ];
    }
}
