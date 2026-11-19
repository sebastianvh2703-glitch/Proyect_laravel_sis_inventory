<?php

use App\Http\Controllers\BienController;
use App\Http\Controllers\Detalle_InventarioController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstitucionController;
use App\Http\Controllers\ImportacionBienesController;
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
    Route::post('login-usuario', 'iniciarSesion')->middleware('throttle:5,1')->name('login.usuario');
});

Route::middleware('sesion')->group(function () {
    Route::controller(HomeController::class)->group(function () {
        Route::get('home', 'index')->name('home.index');
        Route::get('salir', 'salirSistema')->name('salir.index');
    });

    Route::controller(UsuarioController::class)->group(function () {
        Route::get('usuario/listar', 'listarUsuarios')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.lista');
        Route::post('usuario/agregar', 'guardarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.agregar');
        Route::get('usuario/obtener', 'obtenerUsuarioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('obtener.usuario');
        Route::post('usuario/editar', 'actualizarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.editar');
        Route::post('usuario/eliminar', 'eliminarUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.eliminar');
        Route::get('modulo/usuarios', function () {
            $usuario = \App\Models\Usuario::with('rol')->find((int) session('idUsuario'));
            $puedeAsignarRolesPrivilegiados = $usuario
                && \App\Helpers\Permisos::normalizarRol($usuario->rol?->nombreRol) === 'ADMINISTRADOR';

            return view('paginas.Musuario', compact('puedeAsignarRolesPrivilegiados'));
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.index');
    });

    Route::controller(Usuario_ProgramaestudioController::class)->group(function () {
        Route::get('usuario-programa/listar', 'listarProgramasUsuario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('usuario.programa.lista');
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
        Route::get('reporte/imprimir', 'imprimirReporte')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('reporte.imprimir');
    });

    Route::controller(BienController::class)->group(function () {
        Route::get('bien/listar', 'listarBienes')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('bien.lista');
        Route::post('bien/agregar', 'guardarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.agregar');
        Route::get('bien/obtener', 'obtenerBienPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.bien');
        Route::post('bien/editar', 'actualizarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.editar');
        Route::post('bien/eliminar', 'eliminarBien')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.eliminar');
        Route::post('bien/referencia-historica/agregar', 'guardarReferenciaHistorica')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('bien.referencia-historica.agregar');
        Route::get('modulo/bienes', function () {
            return view('paginas.Mbien');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('bien.index');
    });

    Route::controller(ImportacionBienesController::class)->group(function () {
        Route::get('modulo/importar-bienes', 'index')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('importacion-bienes.index');
        Route::post('importacion-bienes/previsualizar', 'previsualizar')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('importacion-bienes.previsualizar');
        Route::post('importacion-bienes/catalogo', 'crearCatalogo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('importacion-bienes.catalogo.agregar');
        Route::post('importacion-bienes/importar', 'importar')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('importacion-bienes.importar');
        Route::post('importacion-bienes/exportar', 'exportar')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('importacion-bienes.exportar');
        Route::post('importacion-bienes/cancelar', 'cancelar')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('importacion-bienes.cancelar');
    });

    Route::controller(InventarioController::class)->group(function () {
        Route::get('inventario/listar', 'listarInventarios')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('inventario.lista');
        Route::post('inventario/preferencia-anulados', 'guardarPreferenciaAnulados')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('inventario.preferencia-anulados');
        Route::get('inventario/personal', 'listarPersonalInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('inventario.personal');
        Route::post('inventario/agregar', 'guardarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.agregar');
        Route::get('inventario/obtener', 'obtenerInventarioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.inventario');
        Route::post('inventario/editar', 'actualizarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.editar');
        Route::post('inventario/eliminar', 'eliminarInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.eliminar');
        Route::post('inventario/estado', 'cambiarEstadoInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('inventario.estado');
        Route::post('inventario/correlativo', 'correlativoInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('inventario.correlativo');
        Route::get('modulo/inventarios', function () {
            return view('paginas.Minventario');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('inventario.index');
    });

    Route::controller(Detalle_InventarioController::class)->group(function () {
        Route::get('detalleinventario/listar', 'listarDetallesInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('detalleinventario.lista');
        Route::post('detalleinventario/agregar', 'guardarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.agregar');
        Route::get('detalleinventario/obtener', 'obtenerDetalleInventarioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('obtener.detalleinventario');
        Route::post('detalleinventario/editar', 'actualizarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.editar');
        Route::post('detalleinventario/eliminar', 'eliminarDetalleInventario')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('detalleinventario.eliminar');
    });

    Route::controller(TipoController::class)->group(function () {
        Route::get('tipo/listar', 'listarTipos')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('tipo.lista');
        Route::post('tipo/agregar', 'guardarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.agregar');
        Route::get('tipo/obtener', 'obtenerTipoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.tipo');
        Route::post('tipo/editar', 'actualizarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.editar');
        Route::post('tipo/eliminar', 'eliminarTipo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('tipo.eliminar');
        Route::get('modulo/tipos', function () {
            return view('paginas.Mtipo');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('tipo.index');
    });

    Route::controller(MarcaController::class)->group(function () {
        Route::get('marca/listar', 'listarMarcas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('marca.lista');
        Route::post('marca/agregar', 'guardarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.agregar');
        Route::get('marca/obtener', 'obtenerMarcaPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.marca');
        Route::post('marca/editar', 'actualizarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.editar');
        Route::post('marca/eliminar', 'eliminarMarca')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('marca.eliminar');
        Route::get('modulo/marcas', function () {
            return view('paginas.Mmarca');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('marca.index');
    });

    Route::controller(EstadoController::class)->group(function () {
        Route::get('estado/listar', 'listarEstados')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('estado.lista');
        Route::post('estado/agregar', 'guardarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.agregar');
        Route::get('estado/obtener', 'obtenerEstadoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.estado');
        Route::post('estado/editar', 'actualizarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.editar');
        Route::post('estado/eliminar', 'eliminarEstado')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('estado.eliminar');
        Route::get('modulo/estados', function () {
            return view('paginas.Mestado');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('estado.index');
    });

    Route::controller(RolController::class)->group(function () {
        Route::get('rol/listar', 'listarRoles')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('rol.lista');
        Route::post('rol/agregar', 'guardarRol')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('rol.agregar');
        Route::get('rol/obtener', 'obtenerRolPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('obtener.rol');
        Route::post('rol/editar', 'actualizarRol')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('rol.editar');
        Route::post('rol/eliminar', 'eliminarRol')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('rol.eliminar');
        Route::get('modulo/roles', function () {
            return view('paginas.Mrol');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('rol.index');
    });

    Route::get('modulo/catalogos', function () {
        return view('paginas.Mcatalogo');
    })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('catalogo.index');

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
        Route::get('personal/listar', 'listarPersonales')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('personal.lista');
        Route::post('personal/agregar', 'guardarPersonal')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('personal.agregar');
        Route::get('personal/obtener', 'obtenerPersonalPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('obtener.personal');
        Route::post('personal/editar', 'actualizarPersonal')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('personal.editar');
        Route::post('personal/eliminar', 'eliminarPersonal')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('personal.eliminar');
        Route::get('modulo/personales', function () {
            return view('paginas.Mpersonal');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('personal.index');
    });

    Route::controller(ProgramaEstudioController::class)->group(function () {
        Route::get('programaestudio/listar', 'listarProgramasEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('programaestudio.lista');
        Route::post('programaestudio/agregar', 'guardarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.agregar');
        Route::get('programaestudio/obtener', 'obtenerProgramaEstudioPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.programaestudio');
        Route::post('programaestudio/editar', 'actualizarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.editar');
        Route::post('programaestudio/eliminar', 'eliminarProgramaEstudio')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('programaestudio.eliminar');
        Route::get('modulo/programas', function () {
            return view('paginas.Mprogramaestudio');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,CONSULTA')->name('programaestudio.index');
    });

    Route::controller(ModeloController::class)->group(function () {
        Route::get('modelo/listar', 'listarModelos')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('modelo.lista');
        Route::post('modelo/agregar', 'guardarModelo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('modelo.agregar');
        Route::get('modelo/obtener', 'obtenerModeloPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('obtener.modelo');
        Route::post('modelo/editar', 'actualizarModelo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('modelo.editar');
        Route::post('modelo/eliminar', 'eliminarModelo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('modelo.eliminar');
        Route::get('modulo/modelos', function () {
            return view('paginas.Mmodelo');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('modelo.index');
    });

    Route::controller(SalaController::class)->group(function () {
        Route::get('sala/listar', 'listarSalas')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('sala.lista');
        Route::post('sala/agregar', 'guardarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.agregar');
        Route::get('sala/obtener', 'obtenerSalaPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.sala');
        Route::post('sala/editar', 'actualizarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.editar');
        Route::post('sala/eliminar', 'eliminarSala')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA')->name('sala.eliminar');
        Route::get('modulo/salas', function () {
            return view('paginas.Msala');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('sala.index');
    });

    Route::controller(GrupoController::class)->group(function () {
        Route::get('grupo/listar', 'listarGrupos')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('grupo.lista');
        Route::post('grupo/agregar', 'guardarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('grupo.agregar');
        Route::get('grupo/obtener', 'obtenerGrupoPorId')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('obtener.grupo');
        Route::post('grupo/editar', 'actualizarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('grupo.editar');
        Route::post('grupo/eliminar', 'eliminarGrupo')->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA')->name('grupo.eliminar');
        Route::get('modulo/grupos', function () {
            return view('paginas.Mgrupo');
        })->middleware('rol:ADMINISTRADOR,COORDINADOR DE AREA,ASISTENTE DE SALA,CONSULTA')->name('grupo.index');
    });
});
