<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Cuatro cuentas y dos dependencias de ejemplo para probar los roles y las
 * solicitudes. Solo para entornos de demostración. Puede ejecutarse varias veces.
 */
class RolesDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('RolesDemoSeeder no se ejecuta en producción.');
        }
        $clave = (string) $this->command->secret('Contraseña para las 4 cuentas demo (mínimo 12 caracteres)');
        if (mb_strlen($clave) < 12) {
            throw new RuntimeException('La contraseña es demasiado corta. No se creó nada.');
        }

        $this->call(RolSeeder::class);
        if (!DB::table('tipos')->exists() || !DB::table('estados')->exists()) {
            $this->call(CatalogosSeeder::class);
        }

        DB::transaction(function () use ($clave): void {
            $almacen = $this->fila('dependencias', 'idDependencia', ['nombre' => 'Demo Almacén Central'], ['st_registro' => true]);
            $laboratorio = $this->fila('dependencias', 'idDependencia', ['nombre' => 'Demo Laboratorio'], ['st_registro' => true]);
            $salaAlmacen = $this->fila('salas', 'idSala', ['nombre' => 'Demo Almacén'], ['idDependencia' => $almacen, 'st_registro' => true]);
            $this->fila('salas', 'idSala', ['nombre' => 'Demo Sala de cómputo'], ['idDependencia' => $laboratorio, 'st_registro' => true]);

            $disponible = DB::table('estados_operativos_bien')->where('codigo', 'DISPONIBLE')->value('idEstadoOperativo');
            foreach (['Proyector multimedia', 'Laptop institucional', 'Impresora láser'] as $i => $nombre) {
                $this->fila('bienes', 'idBien', ['cbi' => 'DEMO-' . ($i + 1)], [
                    'descripcion' => $nombre,
                    'idSala' => $salaAlmacen,
                    'idTipo' => DB::table('tipos')->value('idTipo'),
                    'idEstado' => DB::table('estados')->value('idEstado'),
                    'idEstadoOperativo' => $disponible,
                    'st_registro' => true,
                ]);
            }

            $permisos = ['entregar', 'trasladar', 'prestar', 'extender_prestamo', 'devolver', 'cambiar_estado_operativo', 'registrar_incidencia'];
            $this->cuenta('demo_admin', 'Administrador', 'Ana', $clave, [], []);
            $this->cuenta('demo_coordinador', 'Coordinador', 'Carlos', $clave, [$almacen], $permisos);
            $this->cuenta('demo_asistente', 'Asistente', 'Andrea', $clave, [$laboratorio], ['devolver', 'registrar_incidencia']);
            $this->cuenta('demo_consulta', 'Consulta', 'Luis', $clave, [$almacen, $laboratorio], []);
        });

        $this->command->info('Listo: demo_admin, demo_coordinador, demo_asistente y demo_consulta.');
    }

    private function fila(string $tabla, string $llave, array $buscar, array $datos): int
    {
        $id = DB::table($tabla)->where($buscar)->value($llave);

        if ($id) {
            return (int) $id;
        }
        if (Schema::hasColumn($tabla, 'pcTerminalCrea')) {
            $datos['pcTerminalCrea'] = 'SEEDER';
        }

        return (int) DB::table($tabla)->insertGetId($buscar + $datos, $llave);
    }

    private function cuenta(string $nickname, string $rol, string $nombre, string $clave, array $dependencias, array $permisos): void
    {
        $usuario = Usuario::withTrashed()->where('nickname', $nickname)->first();
        if (!$usuario) {
            $idPersonal = $this->fila('personales', 'idPersonal', ['nombre' => $nombre, 'apellido' => 'Demo'], ['st_registro' => true]);
            $usuario = Usuario::create([
                'nickname' => $nickname,
                'password' => Hash::make($clave),
                'idPersonal' => $idPersonal,
                'idRol' => Rol::where('nombreRol', $rol)->value('idRol'),
                'pcTerminalCrea' => 'SEEDER',
                'st_registro' => true,
            ]);
        }
        foreach ($dependencias as $id) {
            DB::table('usuario_dependencias')->updateOrInsert(['idUsuario' => $usuario->idUsuario, 'idDependencia' => $id], ['acceso' => true]);
        }
        foreach ($permisos as $accion) {
            DB::table('usuario_permisos_bienes')->updateOrInsert(['idUsuario' => $usuario->idUsuario, 'accion' => $accion], ['permitido' => true]);
        }
    }
}
