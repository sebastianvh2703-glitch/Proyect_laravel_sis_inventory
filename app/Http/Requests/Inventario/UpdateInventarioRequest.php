<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idProgramaEstudio' => ['nullable', 'integer', Rule::exists('programa_estudios', 'idProgramaEstudio')->where(fn ($query) => $query->where('st_registro', true))],
            'idSala' => ['required', 'integer', Rule::exists('salas', 'idSala')->where(fn ($query) => $query->where('st_registro', true))],
            'inventarioDRELM' => ['nullable', 'boolean'],
            'idCoordinadorArea' => ['sometimes', 'nullable', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT1' => ['sometimes', 'nullable', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT2' => ['sometimes', 'nullable', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)), 'different:idAsistenteAreaT1'],
            'fechaEntrega' => ['nullable', 'date'],
            'observacion' => ['nullable', 'string', 'max:500'],
            'st_inventario' => ['required', 'string', 'in:ABIERTO,CERRADO,ANULADO'],
        ];
    }

    public function messages(): array
    {
        return [
            'idProgramaEstudio.required' => 'Debe seleccionar un programa de estudio.',
            'idProgramaEstudio.exists' => 'El programa seleccionado no existe.',
            'idSala.required' => 'Debe seleccionar una sala.',
            'idSala.exists' => 'La sala seleccionada no existe.',
            'inventarioDRELM.boolean' => 'El valor de DRELM no es válido.',
            'idCoordinadorArea.exists' => 'El coordinador seleccionado no existe.',
            'idCoordinadorArea.required_without_all' => 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.',
            'idAsistenteAreaT1.exists' => 'El asistente T1 seleccionado no existe.',
            'idAsistenteAreaT1.required_without_all' => 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.',
            'idAsistenteAreaT2.exists' => 'El asistente T2 seleccionado no existe.',
            'idAsistenteAreaT2.required_without_all' => 'Debe seleccionar al menos un responsable: coordinador, asistente T1 o asistente T2.',
            'idAsistenteAreaT2.different' => 'El asistente T1 y T2 deben ser personas distintas.',
            'fechaEntrega.date' => 'La fecha de entrega debe ser válida.',
            'observacion.string' => 'La observación debe ser texto.',
            'observacion.max' => 'La observación no puede superar 500 caracteres.',
            'st_inventario.required' => 'El estado del inventario es obligatorio.',
            'st_inventario.in' => 'El estado del inventario debe ser ABIERTO, CERRADO o ANULADO.',
        ];
    }
}
