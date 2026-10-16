<?php

namespace App\Http\Requests\Marca;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMarcaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->input('idMarca', $this->input('id_marca', $this->input('id')));

        return [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('marcas', 'nombre')->ignore($id, 'idMarca')],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la marca es obligatorio.',
            'nombre.string' => 'El nombre de la marca debe ser texto.',
            'nombre.max' => 'El nombre de la marca no puede superar 60 caracteres.',
            'nombre.unique' => 'Esa marca ya existe.',
        ];
    }
}
