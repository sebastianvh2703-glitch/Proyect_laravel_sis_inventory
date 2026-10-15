<?php

namespace App\Http\Requests\Bien;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBienRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idSala' => ['nullable', 'integer', 'exists:salas,idSala'],
            'idGrupo' => ['nullable', 'integer', 'exists:grupos,idGrupo'],
            'idTipo' => ['required', 'integer', 'exists:tipos,idTipo'],
            'idEstado' => ['required', 'integer', 'exists:estados,idEstado'],
            'idMarca' => ['nullable', 'integer', 'exists:marcas,idMarca'],
            'idModelo' => ['nullable', 'integer', 'exists:modelos,idModelo'],
            'cbi' => ['nullable', 'string', 'max:20', Rule::unique('bienes', 'cbi')->ignore($this->id)],
            'descripcion' => ['required', 'string', 'max:150'],
            'serieMedida' => ['nullable', 'string', 'max:100'],
            'otrasEspecificaciones' => ['nullable', 'string', 'max:250'],
        ];
    }

    public function messages(): array
    {
        return [
            'idTipo.required' => 'Debe seleccionar un tipo.',
            'idTipo.integer' => 'El tipo seleccionado es inválido.',
            'idTipo.exists' => 'El tipo seleccionado no existe.',
            'idEstado.required' => 'Debe seleccionar un estado.',
            'idEstado.integer' => 'El estado seleccionado es inválido.',
            'idEstado.exists' => 'El estado seleccionado no existe.',
            'idSala.integer' => 'La sala seleccionada es inválida.',
            'idSala.exists' => 'La sala seleccionada no existe.',
            'idGrupo.integer' => 'El grupo seleccionado es inválido.',
            'idGrupo.exists' => 'El grupo seleccionado no existe.',
            'idMarca.integer' => 'La marca seleccionada es inválida.',
            'idMarca.exists' => 'La marca seleccionada no existe.',
            'idModelo.integer' => 'El modelo seleccionado es inválido.',
            'idModelo.exists' => 'El modelo seleccionado no existe.',
            'cbi.string' => 'El CBI debe ser texto.',
            'cbi.max' => 'El CBI no puede superar 20 caracteres.',
            'cbi.unique' => 'Ese CBI ya está registrado.',
            'descripcion.required' => 'La descripción del bien es obligatoria.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar 150 caracteres.',
            'serieMedida.string' => 'La serie/medida debe ser texto.',
            'serieMedida.max' => 'La serie/medida no puede superar 100 caracteres.',
            'otrasEspecificaciones.string' => 'Las especificaciones deben ser texto.',
            'otrasEspecificaciones.max' => 'Las especificaciones no pueden superar 250 caracteres.',
        ];
    }
}
