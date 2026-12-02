<?php

namespace App\Http\Requests\Bien;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBienRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $cbi = $this->input('cbi');
        if (is_string($cbi) && (trim($cbi) === '' || mb_strtoupper(trim($cbi)) === 'S/N')) {
            $this->merge(['cbi' => null]);
        }
        $codigoPatrimonial = $this->input('codigoPatrimonial');
        if (is_string($codigoPatrimonial) && (trim($codigoPatrimonial) === '' || mb_strtoupper(trim($codigoPatrimonial)) === 'S/N')) {
            $this->merge(['codigoPatrimonial' => null]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idSala' => ['nullable', 'integer', Rule::exists('salas', 'idSala')->where('st_registro', true)->whereNull('deleted_at')],
            'idGrupo' => ['nullable', 'integer', Rule::exists('grupos', 'idGrupo')->where('st_registro', true)->whereNull('deleted_at')],
            'idGrupos' => ['sometimes', 'array'],
            'idGrupos.*' => ['required', 'integer', 'distinct', Rule::exists('grupos', 'idGrupo')->where('st_registro', true)->whereNull('deleted_at')],
            'idTipo' => ['required', 'integer', Rule::exists('tipos', 'idTipo')->where('st_registro', true)->whereNull('deleted_at')],
            'idEstado' => ['required', 'integer', Rule::exists('estados', 'idEstado')->where('st_registro', true)->whereNull('deleted_at')],
            'idMarca' => ['nullable', 'integer', Rule::exists('marcas', 'idMarca')->where('st_registro', true)->whereNull('deleted_at')],
            'idModelo' => ['nullable', 'integer', Rule::exists('modelos', 'idModelo')->where('st_registro', true)->whereNull('deleted_at')],
            'cbi' => ['nullable', 'string', 'max:20', 'unique:bienes,cbi'],
            'codigoPatrimonial' => ['nullable', 'string', 'max:30'],
            'descripcion' => ['required', 'string', 'max:150'],
            'serieMedida' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:60'],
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
            'codigoPatrimonial.string' => 'El código patrimonial debe ser texto.',
            'codigoPatrimonial.max' => 'El código patrimonial no puede superar 30 caracteres.',
            'descripcion.required' => 'La descripción del bien es obligatoria.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar 150 caracteres.',
            'serieMedida.string' => 'La serie/medida debe ser texto.',
            'serieMedida.max' => 'La serie/medida no puede superar 100 caracteres.',
            'color.string' => 'El color debe ser texto.',
            'color.max' => 'El color no puede superar 60 caracteres.',
            'otrasEspecificaciones.string' => 'Las especificaciones deben ser texto.',
            'otrasEspecificaciones.max' => 'Las especificaciones no pueden superar 250 caracteres.',
        ];
    }
}
