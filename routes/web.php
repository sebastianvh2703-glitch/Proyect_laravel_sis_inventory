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
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SalaController;
use App\Http\Controllers\TipoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\Usuario_ProgramaestudioController;
use Illuminate\Support\Facades\Route;

Route::controller(UsuarioController::class)->group(function () {
    Route::get('/', 'mostrarVistaAcceso')->name('acceso.index');
    Route::post('login-usuario', 'iniciarSesion')->name('login.usuario');
});

Route::middleware('sesion')->group(function () {
    Route::controller(HomeController::class)->group(function () {
        Route::get('home', 'index')->name('home.index');
        Route::get('salir', 'salirSistema')->name('salir.index');
    });

    Route::controller(UsuarioController::class)->group(function () {
        Route::get('usuario/listar', 'listarUsuarios')->name('usuario.lista');
        Route::post('usuario/agregar', 'guardarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.agregar');
        Route::get('usuario/obtener', 'obtenerUsuarioPorId')->name('obtener.usuario');
        Route::post('usuario/editar', 'actualizarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.editar');
        Route::post('usuario/eliminar', 'eliminarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.eliminar');
        Route::get('modulo/usuarios', function () {
            return view('paginas.Musuario');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.index');
    });

    Route::controller(Usuario_ProgramaestudioController::class)->group(function () {
        Route::get('usuario-programa/listar', 'listarProgramasUsuario')->name('usuario.programa.lista');
        Route::post('usuario-programa/asignar', 'guardarProgramasUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.programa.guardar');
    });

    Route::controller(ReporteController::class)->group(function () {
        Route::get('modulo/reportes', function () {
            return view('paginas.Mreporte');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.index');
        Route::get('reporte/programas', 'listarProgramas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.programas');
        Route::get('reporte/salas', 'listarSalas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.salas');
        Route::get('reporte/inventarios', 'listarInventarios')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.inventarios');
        Route::get('reporte/excel', 'exportarExcel')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.excel');
    });

    Route::controller(BienController::class)->group(function () {
        Route::get('bien/listar', 'listarBienes')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.lista');
        Route::post('bien/agregar', 'guardarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('bien.agregar');
        Route::get('bien/obtener', 'obtenerBienPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.bien');
        Route::post('bien/editar', 'actualizarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('bien.editar');
        Route::post('bien/eliminar', 'eliminarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('bien.eliminar');
        Route::get('modulo/bienes', function () {
            return view('paginas.Mbien');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.index');
    });

    Route::controller(InventarioController::class)->group(function () {
        Route::get('inventario/listar', 'listarInventarios')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.lista');
        Route::post('inventario/agregar', 'guardarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('inventario.agregar');
        Route::get('inventario/obtener', 'obtenerInventarioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.inventario');
        Route::post('inventario/editar', 'actualizarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('inventario.editar');
        Route::post('inventario/eliminar', 'eliminarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('inventario.eliminar');
        Route::post('inventario/estado', 'cambiarEstadoInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('inventario.estado');
        Route::post('inventario/correlativo', 'correlativoInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.correlativo');
        Route::get('modulo/inventarios', function () {
            return view('paginas.Minventario');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.index');
    });

    Route::controller(Detalle_InventarioController::class)->group(function () {
        Route::get('detalleinventario/listar', 'listarDetallesInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('detalleinventario.lista');
        Route::post('detalleinventario/agregar', 'guardarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.agregar');
        Route::get('detalleinventario/obtener', 'obtenerDetalleInventarioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.detalleinventario');
        Route::post('detalleinventario/editar', 'actualizarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.editar');
        Route::post('detalleinventario/eliminar', 'eliminarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.eliminar');
    });

    Route::controller(TipoController::class)->group(function () {
        Route::get('tipo/listar', 'listarTipos')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('tipo.lista');
        Route::post('tipo/agregar', 'guardarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.agregar');
        Route::get('tipo/obtener', 'obtenerTipoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.tipo');
        Route::post('tipo/editar', 'actualizarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.editar');
        Route::post('tipo/eliminar', 'eliminarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.eliminar');
        Route::get('modulo/tipos', function () {
            return view('paginas.Mtipo');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('tipo.index');
    });

    Route::controller(MarcaController::class)->group(function () {
        Route::get('marca/listar', 'listarMarcas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('marca.lista');
        Route::post('marca/agregar', 'guardarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.agregar');
        Route::get('marca/obtener', 'obtenerMarcaPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.marca');
        Route::post('marca/editar', 'actualizarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.editar');
        Route::post('marca/eliminar', 'eliminarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.eliminar');
        Route::get('modulo/marcas', function () {
            return view('paginas.Mmarca');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('marca.index');
    });

    Route::controller(EstadoController::class)->group(function () {
        Route::get('estado/listar', 'listarEstados')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('estado.lista');
        Route::post('estado/agregar', 'guardarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.agregar');
        Route::get('estado/obtener', 'obtenerEstadoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.estado');
        Route::post('estado/editar', 'actualizarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.editar');
        Route::post('estado/eliminar', 'eliminarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.eliminar');
        Route::get('modulo/estados', function () {
            return view('paginas.Mestado');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('estado.index');
    });

    Route::controller(RolController::class)->group(function () {
        Route::get('rol/listar', 'listarRoles')->name('rol.lista');
        Route::post('rol/agregar', 'guardarRol')->name('rol.agregar');
        Route::get('rol/obtener', 'obtenerRolPorId')->name('obtener.rol');
        Route::post('rol/editar', 'actualizarRol')->name('rol.editar');
        Route::post('rol/eliminar', 'eliminarRol')->name('rol.eliminar');
        Route::get('modulo/roles', function () {
            return view('paginas.Mrol');
        })->name('rol.index');
    });

    Route::get('modulo/catalogos', function () {
        return view('paginas.Mcatalogo');
    })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('catalogo.index');

    Route::controller(InstitucionController::class)->group(function () {
        Route::get('institucion/listar', 'listarInstituciones')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('institucion.lista');
        Route::post('institucion/agregar', 'guardarInstitucion')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('institucion.agregar');
        Route::get('institucion/obtener', 'obtenerInstitucionPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.institucion');
        Route::post('institucion/editar', 'actualizarInstitucion')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('institucion.editar');
        Route::post('institucion/eliminar', 'eliminarInstitucion')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('institucion.eliminar');
        Route::get('modulo/instituciones', function () {
            return view('paginas.Minstitucion');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('institucion.index');
    });

    Route::controller(PersonalController::class)->group(function () {
        Route::get('personal/listar', 'listarPersonales')->name('personal.lista');
        Route::post('personal/agregar', 'guardarPersonal')->name('personal.agregar');
        Route::get('personal/obtener', 'obtenerPersonalPorId')->name('obtener.personal');
        Route::post('personal/editar', 'actualizarPersonal')->name('personal.editar');
        Route::post('personal/eliminar', 'eliminarPersonal')->name('personal.eliminar');
        Route::get('modulo/personales', function () {
            return view('paginas.Mpersonal');
        })->name('personal.index');
    });

    Route::controller(ProgramaEstudioController::class)->group(function () {
        Route::get('programaestudio/listar', 'listarProgramasEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('programaestudio.lista');
        Route::post('programaestudio/agregar', 'guardarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.agregar');
        Route::get('programaestudio/obtener', 'obtenerProgramaEstudioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.programaestudio');
        Route::post('programaestudio/editar', 'actualizarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.editar');
        Route::post('programaestudio/eliminar', 'eliminarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.eliminar');
        Route::get('modulo/programas', function () {
            return view('paginas.Mprogramaestudio');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.index');
    });

    Route::controller(ModeloController::class)->group(function () {
        Route::get('modelo/listar', 'listarModelos')->name('modelo.lista');
        Route::post('modelo/agregar', 'guardarModelo')->name('modelo.agregar');
        Route::get('modelo/obtener', 'obtenerModeloPorId')->name('obtener.modelo');
        Route::post('modelo/editar', 'actualizarModelo')->name('modelo.editar');
        Route::post('modelo/eliminar', 'eliminarModelo')->name('modelo.eliminar');
        Route::get('modulo/modelos', function () {
            return view('paginas.Mmodelo');
        })->name('modelo.index');
    });

    Route::controller(SalaController::class)->group(function () {
        Route::get('sala/listar', 'listarSalas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('sala.lista');
        Route::post('sala/agregar', 'guardarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.agregar');
        Route::get('sala/obtener', 'obtenerSalaPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.sala');
        Route::post('sala/editar', 'actualizarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.editar');
        Route::post('sala/eliminar', 'eliminarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.eliminar');
        Route::get('modulo/salas', function () {
            return view('paginas.Msala');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('sala.index');
    });

    Route::controller(GrupoController::class)->group(function () {
        Route::get('grupo/listar', 'listarGrupos')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('grupo.lista');
        Route::post('grupo/agregar', 'guardarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('grupo.agregar');
        Route::get('grupo/obtener', 'obtenerGrupoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.grupo');
        Route::post('grupo/editar', 'actualizarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('grupo.editar');
        Route::post('grupo/eliminar', 'eliminarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('grupo.eliminar');
        Route::get('modulo/grupos', function () {
            return view('paginas.Mgrupo');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('grupo.index');
    });
});
