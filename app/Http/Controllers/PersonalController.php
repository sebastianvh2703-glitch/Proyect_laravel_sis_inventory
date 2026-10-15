<?php

namespace App\Http\Controllers;

use App\Http\Requests\Personal\StorePersonalRequest;
use App\Http\Requests\Personal\UpdatePersonalRequest;
use App\Models\Personal;
use Illuminate\Http\Request;

class PersonalController extends Controller
{
    public function listar_personales(Request $request)
    {
        $personales = Personal::orderBy('apellido')->orderBy('nombre')->get();
        return response()->json(['listar' => $personales]);
    }

    public function agregar_personales(StorePersonalRequest $request)
    {
        Personal::create([
            'apellido' => trim($request->apellido),
            'nombre' => trim($request->nombre),
            'dni' => trim($request->dni),
            'email' => trim($request->email ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'direccion' => trim($request->direccion ?? ''),
            'st_registro' => true,
        ]);

        return response()->json(['men' => 'Personal registrado con éxito.']);
    }

    public function obtener_personal_por_id(Request $request)
    {
        $personal = Personal::findOrFail($request->id_personal);
        return response()->json(['personal' => $personal]);
    }

    public function editar_personales(UpdatePersonalRequest $request)
    {
        $personal = Personal::findOrFail($request->id);
        $personal->update([
            'apellido' => trim($request->apellido),
            'nombre' => trim($request->nombre),
            'dni' => trim($request->dni),
            'email' => trim($request->email ?? ''),
            'telefono' => trim($request->telefono ?? ''),
            'direccion' => trim($request->direccion ?? ''),
        ]);

        return response()->json(['men' => 'Personal actualizado con éxito.']);
    }

    public function eliminar_personales(Request $request)
    {
        $personal = Personal::findOrFail($request->id_personal);
        $personal->update(['st_registro' => false]);

        return response()->json(['men' => 'Personal desactivado con éxito.']);
    }
}
