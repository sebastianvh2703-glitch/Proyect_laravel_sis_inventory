<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idProgramaEstudio' => ['required', 'integer', Rule::exists('programa_estudios', 'idProgramaEstudio')->where(fn ($query) => $query->where('st_registro', true))],
            'idSala' => ['required', 'integer', Rule::exists('salas', 'idSala')->where(fn ($query) => $query->where('st_registro', true))],
            'serie' => ['required', 'string', 'max:10', 'regex:/^\d{4}-(I|II)$/'],
            'numero' => ['required', 'string', 'size:8', 'regex:/^[0-9]+$/', Rule::unique('inventarios', 'numero')->where(fn ($query) => $query->where('serie', strtoupper(trim($this->serie))))],
            'inventarioDRELM' => ['nullable', 'boolean'],
            'idCoordinadorArea' => ['nullable', 'required_without_all:idAsistenteAreaT1,idAsistenteAreaT2', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT1' => ['nullable', 'required_without_all:idCoordinadorArea,idAsistenteAreaT2', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT2' => ['nullable', 'required_without_all:idCoordinadorArea,idAsistenteAreaT1', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)), 'different:idAsistenteAreaT1'],
            'fechaEntrega' => ['nullable', 'date'],
            'observacion' => ['nullable', 'string', 'max:500'],
            'st_inventario' => ['sometimes', 'string', 'in:ABIERTO'],
        ];
    }

    public function messages(): array
    {
        return [
            'idProgramaEstudio.required' => 'Debe seleccionar un programa de estudio.',
            'idProgramaEstudio.exists' => 'El programa seleccionado no existe.',
            'idSala.required' => 'Debe seleccionar una sala.',
            'idSala.exists' => 'La sala seleccionada no existe.',
            'serie.required' => 'La serie es obligatoria.',
            'serie.regex' => 'La serie debe tener el formato YYYY-I o YYYY-II.',
            'numero.required' => 'El número del inventario es obligatorio.',
            'numero.size' => 'El número del inventario debe tener exactamente 8 dígitos.',
            'numero.regex' => 'El número del inventario debe contener solo dígitos.',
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
            'st_inventario.required' => 'El inventario nuevo debe iniciar abierto.',
            'st_inventario.in' => 'Un inventario nuevo debe iniciar en estado ABIERTO.',
        ];
    }
}
