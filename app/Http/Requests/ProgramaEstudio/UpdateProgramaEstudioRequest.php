<?php

namespace App\Http\Requests\ProgramaEstudio;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use App\Models\Programa_Estudio;

class UpdateProgramaEstudioRequest extends FormRequest
{
    use ValidaResponsablesPrograma;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idInstitucion' => ['required', 'integer', 'exists:instituciones,idInstitucion'],
            'nombre' => ['required', 'string', 'max:150', 'unique:programa_estudios,nombre,' . $this->id . ',idProgramaEstudio'],
            'descripcion' => ['nullable', 'string', 'max:250'],
            'observacion' => ['nullable', 'string', 'max:250'],
            'idCoordinadorArea' => ['nullable', 'integer', 'exists:personales,idPersonal'],
            'idAsistenteAreaT1' => ['nullable', 'integer', 'exists:personales,idPersonal'],
            'idAsistenteAreaT2' => ['nullable', 'integer', 'exists:personales,idPersonal'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $programa = Programa_Estudio::find((int) $this->input('id'));
            $this->validarResponsablesPrograma($validator, $programa);
        });
    }

    public function messages(): array
    {
        return [
            'idInstitucion.required' => 'La institución es obligatoria.',
            'idInstitucion.integer' => 'La institución es inválida.',
            'idInstitucion.exists' => 'La institución seleccionada no existe.',
            'nombre.required' => 'El nombre del programa es obligatorio.',
            'nombre.string' => 'El nombre del programa debe ser texto.',
            'nombre.max' => 'El nombre del programa no puede superar 150 caracteres.',
            'nombre.unique' => 'Ese programa ya existe.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar 250 caracteres.',
            'observacion.string' => 'La observación debe ser texto.',
            'observacion.max' => 'La observación no puede superar 250 caracteres.',
            'idCoordinadorArea.integer' => 'El coordinador es inválido.',
            'idCoordinadorArea.exists' => 'El coordinador seleccionado no existe.',
            'idAsistenteAreaT1.integer' => 'El asistente 1 es inválido.',
            'idAsistenteAreaT1.exists' => 'El asistente 1 seleccionado no existe.',
            'idAsistenteAreaT2.integer' => 'El asistente 2 es inválido.',
            'idAsistenteAreaT2.exists' => 'El asistente 2 seleccionado no existe.',
        ];
    }
}
