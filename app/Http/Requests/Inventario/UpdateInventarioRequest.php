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
        $id = $this->input('idInventario', $this->input('id_inventario', $this->input('id')));

        return [
            'idProgramaEstudio' => ['required', 'integer', Rule::exists('programa_estudios', 'idProgramaEstudio')->where(fn ($query) => $query->where('st_registro', true))],
            'idSala' => ['required', 'integer', Rule::exists('salas', 'idSala')->where(fn ($query) => $query->where('st_registro', true))],
            'serie' => ['required', 'string', 'regex:/^\d{4}-(I|II)$/'],
            'numero' => ['required', 'string', 'size:8', 'regex:/^[0-9]+$/', Rule::unique('inventarios', 'numero')->ignore($id, 'idInventario')->where(fn ($query) => $query->where('serie', strtoupper(trim($this->serie))))],
            'inventarioDRELM' => ['nullable', 'boolean'],
            'idCoordinadorArea' => ['required', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT1' => ['required', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true))],
            'idAsistenteAreaT2' => ['nullable', 'integer', Rule::exists('personales', 'idPersonal')->where(fn ($query) => $query->where('st_registro', true)), 'different:idAsistenteAreaT1'],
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
            'serie.required' => 'La serie es obligatoria.',
            'serie.regex' => 'La serie debe tener el formato YYYY-I o YYYY-II.',
            'numero.required' => 'El número del inventario es obligatorio.',
            'numero.size' => 'El número del inventario debe tener exactamente 8 dígitos.',
            'numero.regex' => 'El número del inventario debe contener solo dígitos.',
            'numero.unique' => 'Ya existe un inventario con la misma serie y número.',
            'inventarioDRELM.boolean' => 'El valor de DRELM no es válido.',
            'idCoordinadorArea.required' => 'Debe seleccionar un coordinador de área.',
            'idCoordinadorArea.exists' => 'El coordinador seleccionado no existe.',
            'idAsistenteAreaT1.required' => 'Debe seleccionar un asistente de área T1.',
            'idAsistenteAreaT1.exists' => 'El asistente T1 seleccionado no existe.',
            'idAsistenteAreaT2.exists' => 'El asistente T2 seleccionado no existe.',
            'idAsistenteAreaT2.different' => 'El asistente T1 y T2 deben ser personas distintas.',
            'fechaEntrega.date' => 'La fecha de entrega debe ser válida.',
            'observacion.string' => 'La observación debe ser texto.',
            'observacion.max' => 'La observación no puede superar 500 caracteres.',
            'st_inventario.required' => 'El estado del inventario es obligatorio.',
            'st_inventario.in' => 'El estado del inventario debe ser ABIERTO, CERRADO o ANULADO.',
        ];
    }
}
