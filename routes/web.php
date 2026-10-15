<?php

use App\Http\Controllers\BienController;
use App\Http\Controllers\Detalle_InventarioController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstitucionController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\ModeloController;
use App\Http\Controllers\PersonalController;
use App\Http\Controllers\ProgramaEstudioController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SalaController;
use App\Http\Controllers\TipoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\Usuario_ProgramaestudioController;
use Illuminate\Support\Facades\Route;

Route::controller(UsuarioController::class)->group(function () {
    Route::get('/', 'index')->name('acceso.index');
    Route::post('login-usuario', 'login_usurio')->name('login.usuario');
});

Route::middleware('sesion')->group(function () {
    Route::controller(HomeController::class)->group(function () {
        Route::get('home', 'index')->name('home.index');
        Route::get('salir', 'salir_sistema')->name('salir.index');
    });

    Route::controller(UsuarioController::class)->group(function () {
        Route::get('usuario/listar', 'listar_usuarios')->name('usuario.lista');
        Route::post('usuario/agregar', 'agregar_usuarios')->name('usuario.agregar');
        Route::get('usuario/obtener', 'obtener_usuario_por_id')->name('obtener.usuario');
        Route::post('usuario/editar', 'editar_usuarios')->name('usuario.editar');
        Route::post('usuario/eliminar', 'eliminar_usuarios')->name('usuario.eliminar');
        Route::get('modulo/usuarios', function () {
            return view('paginas.Musuario');
        })->name('usuario.index');
    });

    Route::controller(Usuario_ProgramaestudioController::class)->group(function () {
        Route::get('usuario-programa/listar', 'listar_programas_usuario')->name('usuario.programa.lista');
        Route::post('usuario-programa/asignar', 'guardar_programas_usuario')->name('usuario.programa.guardar');
    });

    Route::controller(BienController::class)->group(function () {
        Route::get('bien/listar', 'listar_bienes')->name('bien.lista');
        Route::post('bien/agregar', 'agregar_bienes')->name('bien.agregar');
        Route::get('bien/obtener', 'obtener_bien_por_id')->name('obtener.bien');
        Route::post('bien/editar', 'editar_bienes')->name('bien.editar');
        Route::post('bien/eliminar', 'eliminar_bienes')->name('bien.eliminar');
        Route::get('modulo/bienes', function () {
            return view('paginas.Mbien');
        })->name('bien.index');
    });

    Route::controller(InventarioController::class)->group(function () {
        Route::get('inventario/listar', 'listar_inventarios')->name('inventario.lista');
        Route::post('inventario/agregar', 'agregar_inventarios')->name('inventario.agregar');
        Route::get('inventario/obtener', 'obtener_inventario_por_id')->name('obtener.inventario');
        Route::post('inventario/editar', 'editar_inventarios')->name('inventario.editar');
        Route::post('inventario/eliminar', 'eliminar_inventarios')->name('inventario.eliminar');
        Route::post('inventario/estado', 'cambiar_estado_inventario')->name('inventario.estado');
        Route::get('modulo/inventarios', function () {
            return view('paginas.Minventario');
        })->name('inventario.index');
    });

    Route::controller(Detalle_InventarioController::class)->group(function () {
        Route::get('detalleinventario/listar', 'listar_detalles_inventario')->name('detalleinventario.lista');
        Route::post('detalleinventario/agregar', 'agregar_detalle_inventario')->name('detalleinventario.agregar');
        Route::get('detalleinventario/obtener', 'obtener_detalle_inventario_por_id')->name('obtener.detalleinventario');
        Route::post('detalleinventario/editar', 'editar_detalle_inventario')->name('detalleinventario.editar');
        Route::post('detalleinventario/eliminar', 'eliminar_detalle_inventario')->name('detalleinventario.eliminar');
    });

    Route::controller(TipoController::class)->group(function () {
        Route::get('tipo/listar', 'listar_tipos')->name('tipo.lista');
        Route::post('tipo/agregar', 'agregar_tipos')->name('tipo.agregar');
        Route::get('tipo/obtener', 'obtener_tipo_por_id')->name('obtener.tipo');
        Route::post('tipo/editar', 'editar_tipos')->name('tipo.editar');
        Route::post('tipo/eliminar', 'eliminar_tipos')->name('tipo.eliminar');
        Route::get('modulo/tipos', function () {
            return view('paginas.Mtipo');
        })->name('tipo.index');
    });

    Route::controller(MarcaController::class)->group(function () {
        Route::get('marca/listar', 'listar_marcas')->name('marca.lista');
        Route::post('marca/agregar', 'agregar_marcas')->name('marca.agregar');
        Route::get('marca/obtener', 'obtener_marca_por_id')->name('obtener.marca');
        Route::post('marca/editar', 'editar_marcas')->name('marca.editar');
        Route::post('marca/eliminar', 'eliminar_marcas')->name('marca.eliminar');
        Route::get('modulo/marcas', function () {
            return view('paginas.Mmarca');
        })->name('marca.index');
    });

    Route::controller(EstadoController::class)->group(function () {
        Route::get('estado/listar', 'listar_estados')->name('estado.lista');
        Route::post('estado/agregar', 'agregar_estados')->name('estado.agregar');
        Route::get('estado/obtener', 'obtener_estado_por_id')->name('obtener.estado');
        Route::post('estado/editar', 'editar_estados')->name('estado.editar');
        Route::post('estado/eliminar', 'eliminar_estados')->name('estado.eliminar');
        Route::get('modulo/estados', function () {
            return view('paginas.Mestado');
        })->name('estado.index');
    });

    Route::controller(RolController::class)->group(function () {
        Route::get('rol/listar', 'listar_roles')->name('rol.lista');
        Route::post('rol/agregar', 'agregar_roles')->name('rol.agregar');
        Route::get('rol/obtener', 'obtener_rol_por_id')->name('obtener.rol');
        Route::post('rol/editar', 'editar_roles')->name('rol.editar');
        Route::post('rol/eliminar', 'eliminar_roles')->name('rol.eliminar');
        Route::get('modulo/roles', function () {
            return view('paginas.Mrol');
        })->name('rol.index');
    });

    Route::controller(InstitucionController::class)->group(function () {
        Route::get('institucion/listar', 'listar_instituciones')->name('institucion.lista');
        Route::post('institucion/agregar', 'agregar_instituciones')->name('institucion.agregar');
        Route::get('institucion/obtener', 'obtener_institucion_por_id')->name('obtener.institucion');
        Route::post('institucion/editar', 'editar_instituciones')->name('institucion.editar');
        Route::post('institucion/eliminar', 'eliminar_instituciones')->name('institucion.eliminar');
        Route::get('modulo/instituciones', function () {
            return view('paginas.Minstitucion');
        })->name('institucion.index');
    });

    Route::controller(PersonalController::class)->group(function () {
        Route::get('personal/listar', 'listar_personales')->name('personal.lista');
        Route::post('personal/agregar', 'agregar_personales')->name('personal.agregar');
        Route::get('personal/obtener', 'obtener_personal_por_id')->name('obtener.personal');
        Route::post('personal/editar', 'editar_personales')->name('personal.editar');
        Route::post('personal/eliminar', 'eliminar_personales')->name('personal.eliminar');
        Route::get('modulo/personales', function () {
            return view('paginas.Mpersonal');
        })->name('personal.index');
    });

    Route::controller(ProgramaEstudioController::class)->group(function () {
        Route::get('programaestudio/listar', 'listar_programas_estudio')->name('programaestudio.lista');
        Route::post('programaestudio/agregar', 'agregar_programas_estudio')->name('programaestudio.agregar');
        Route::get('programaestudio/obtener', 'obtener_programa_estudio_por_id')->name('obtener.programaestudio');
        Route::post('programaestudio/editar', 'editar_programas_estudio')->name('programaestudio.editar');
        Route::post('programaestudio/eliminar', 'eliminar_programas_estudio')->name('programaestudio.eliminar');
        Route::get('modulo/programas', function () {
            return view('paginas.Mprogramaestudio');
        })->name('programaestudio.index');
    });

    Route::controller(ModeloController::class)->group(function () {
        Route::get('modelo/listar', 'listar_modelos')->name('modelo.lista');
        Route::post('modelo/agregar', 'agregar_modelos')->name('modelo.agregar');
        Route::get('modelo/obtener', 'obtener_modelo_por_id')->name('obtener.modelo');
        Route::post('modelo/editar', 'editar_modelos')->name('modelo.editar');
        Route::post('modelo/eliminar', 'eliminar_modelos')->name('modelo.eliminar');
        Route::get('modulo/modelos', function () {
            return view('paginas.Mmodelo');
        })->name('modelo.index');
    });

    Route::controller(SalaController::class)->group(function () {
        Route::get('sala/listar', 'listar_salas')->name('sala.lista');
        Route::post('sala/agregar', 'agregar_salas')->name('sala.agregar');
        Route::get('sala/obtener', 'obtener_sala_por_id')->name('obtener.sala');
        Route::post('sala/editar', 'editar_salas')->name('sala.editar');
        Route::post('sala/eliminar', 'eliminar_salas')->name('sala.eliminar');
        Route::get('modulo/salas', function () {
            return view('paginas.Msala');
        })->name('sala.index');
    });

    Route::controller(GrupoController::class)->group(function () {
        Route::get('grupo/listar', 'listar_grupos')->name('grupo.lista');
        Route::post('grupo/agregar', 'agregar_grupos')->name('grupo.agregar');
        Route::get('grupo/obtener', 'obtener_grupo_por_id')->name('obtener.grupo');
        Route::post('grupo/editar', 'editar_grupos')->name('grupo.editar');
        Route::post('grupo/eliminar', 'eliminar_grupos')->name('grupo.eliminar');
        Route::get('modulo/grupos', function () {
            return view('paginas.Mgrupo');
        })->name('grupo.index');
    });
});
