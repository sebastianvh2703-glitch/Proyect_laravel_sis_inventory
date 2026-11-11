<?php

namespace App\Http\Requests\ProgramaEstudio;

use App\Models\Personal;
use App\Models\Programa_Estudio;
use App\Models\Usuario;
use Illuminate\Validation\Validator;

trait ValidaResponsablesPrograma
{
    protected function validarResponsablesPrograma(Validator $validator, ?Programa_Estudio $programa = null): void
    {
        $campos = [
            'idCoordinadorArea' => 'COORDINADOR',
            'idAsistenteAreaT1' => 'ASISTENTE',
            'idAsistenteAreaT2' => 'ASISTENTE',
        ];
        $valores = [];

        foreach ($campos as $campo => $rolEsperado) {
            $valor = $this->exists($campo) ? $this->input($campo) : $programa?->{$campo};
            $valores[$campo] = $valor === '' ? null : $valor;

            if ($validator->errors()->has($campo) || $valor === null) {
                continue;
            }

            if ($programa && (int) $valor === (int) $programa->{$campo}) {
                continue;
            }

            $personal = Personal::with('usuario.rol')->find((int) $valor);
            $usuario = $personal?->usuario;
            $rolActivo = $usuario?->rol;

            if (!$personal || !$personal->st_registro
                || !$usuario || !$usuario->st_registro
                || !$rolActivo || !$rolActivo->st_registro
                || Usuario::normalizarRol($rolActivo->nombreRol) !== $rolEsperado) {
                $validator->errors()->add($campo, $rolEsperado === 'COORDINADOR'
                    ? 'El coordinador debe tener Personal y cuenta activos, con el rol Coordinador activo.'
                    : 'El asistente debe tener Personal y cuenta activos, con el rol Asistente de Sala activo.');
            }
        }

        if ($valores['idAsistenteAreaT1'] !== null
            && $valores['idAsistenteAreaT2'] !== null
            && (int) $valores['idAsistenteAreaT1'] === (int) $valores['idAsistenteAreaT2']) {
            $duplicidadHistoricaSinCambios = $programa
                && (int) $programa->idAsistenteAreaT1 === (int) $valores['idAsistenteAreaT1']
                && (int) $programa->idAsistenteAreaT2 === (int) $valores['idAsistenteAreaT2'];

            if (!$duplicidadHistoricaSinCambios) {
                $validator->errors()->add('idAsistenteAreaT2', 'Los asistentes T1 y T2 deben ser personas distintas.');
            }
        }
    }
}
