<?php

namespace App\Http\Requests\Modelo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateModeloRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('idModelo', $this->input('id_modelo', $this->input('id')));

        return [
            'idMarca' => ['required', 'integer', 'exists:marcas,idMarca'],
            'nombre' => [
                'required',
                'string',
                'max:60',
                Rule::unique('modelos', 'nombre')->where(fn ($query) => $query->where('idMarca', $this->idMarca))->ignore($id, 'idModelo'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'idMarca.required' => 'La marca es obligatoria.',
            'idMarca.integer' => 'La marca es inválida.',
            'idMarca.exists' => 'La marca seleccionada no existe.',
            'nombre.required' => 'El nombre del modelo es obligatorio.',
            'nombre.string' => 'El nombre del modelo debe ser texto.',
            'nombre.max' => 'El nombre del modelo no puede superar 60 caracteres.',
            'nombre.unique' => 'Ese modelo ya existe para la marca seleccionada.',
        ];
    }
}
