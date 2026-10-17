# CONTEXTO_COPILOT.md

## 1. OBJETIVO DEL PROYECTO

Este proyecto es una aplicación Laravel para la gestión de inventarios institucionales. La solución busca centralizar la administración de bienes, salas, programas de estudio, personal, usuarios y tomas de inventario, con control de acceso y reportes básicos.

La aplicación resuelve principalmente:
- registro y consulta de bienes institucionales,
- control de inventarios por programa y sala,
- manejo de usuarios y permisos por rol,
- validación de correlativos y series por periodo,
- consulta y exportación de reportes del inventario.

La visión que se observa en el código es una herramienta operativa para administración académica o institucional, con flujo CRUD sobre catálogos y documentos de inventario, y con restricciones por rol para equipos como Administrador, Coordinador, Asistente y Consulta.

## 2. TECNOLOGÍAS Y ARQUITECTURA

### Tecnologías verificadas
- PHP: ^8.2 (según `composer.json`)
- Laravel: ^12.0 (según `composer.json`)
- Vite: ^7.0.7 (según `package.json`)
- PHPUnit: ^11.5.50 (según `composer.json`)
- Blade templates para vistas,
- jQuery y DataTables para listados interactivos,
- Bootstrap para layout y modales,
- MySQL-style Laravel migrations para persistencia.

### Estructura actual verificable del repo
- `app/Http/Controllers/` → controladores del sistema
- `app/Http/Middleware/` → middleware de sesión y permisos
- `app/Models/` → modelos Eloquent
- `app/Helpers/` → helpers generales (`Permisos.php`)
- `app/Http/Requests/` → validaciones
- `bootstrap/app.php` → alias de middleware
- `database/migrations/` → esquema principal
- `database/seeders/` → sembradores
- `resources/views/` → vistas Blade y modales
- `resources/views/partials/` → sidebar y fragmentos reutilizables
- `public/js/modulos/` → JS por módulo
- `public/css/` → estilos generales y modulares
- `routes/web.php` → rutas principales
- `tests/Feature/` → pruebas de flujo

### Arquitectura del flujo
El proyecto sigue un patrón típico Laravel:
- Ruta web
- controlador
- request de validación
- modelo Eloquent
- respuesta JSON
- JS + DataTables para renderizar y interactuar

## 3. FUNCIONALIDADES

### Completadas y verificadas
- Login básico y sesión del usuario.
- Asignación de programas a usuarios.
- Validación mínima de programas al crear/editar usuario.
- Gestión de inventarios: listar, crear, obtener, editar, cambiar estado y correlativo.
- Gestión de detalles de inventario.
- Validación de serie/número del inventario.
- Estrategia de fecha por defecto para inventario nuevo.
- Sidebar con roles y acceso parcial por tipo de usuario.
- Reportes básicos de inventarios con exportación CSV.
- Pruebas Laravel funcionales corriendo correctamente.

### En desarrollo o parcialmente alineado
- Middleware y permisos aún requieren estandarización más estricta con la convención del prompt.
- Filtrado real por programa para Asistente aún no está totalmente uniforme en todos los módulos.
- Catálogos aún no están completamente estandarizados bajo una sola convención visual y lógica.
- Reportes de Excel/PDF y lógica de impresión aún no están finalizados a la referencia pedida.
- Seguridad y permisos por módulo todavía requieren pulido para el flujo de roles completos.

### Pendientes por confirmar o completar
- Implementación completa del estándar del ejemplo de referencia en rutas, vistas y JS.
- Reportes Excel/PDF con diseño exacto.
- Filtros avanzados por rol y programa para todos los módulos.
- Finalización del diseño y comportamiento visual de algunos módulos no estandarizados.

## 4. DECISIONES IMPORTANTES

### Requisitos y reglas de negocio verificadas
- Un usuario debe tener como mínimo un programa de estudio seleccionado al guardar/editar usuario.
- El inventario usa serie y número correlativo por programa y sala.
- El inventario puede estar en estado ABIERTO, CERRADO o ANULADO.
- No se puede cerrar un inventario sin detalles registrados.
- El inventario nuevo, si no tiene fecha, usa la fecha actual.
- El sistema usa `softDeletes` en varios modelos y baja lógica en ciertos casos.

### Decisiones ya aprobadas en el proyecto
- El flujo real del proyecto se basa en Laravel + Blade + jQuery.
- La validación con FormRequest está en uso para usuarios y algunos módulos.
- El proyecto prioriza estabilidad operacional sobre reescrituras grandes.
- Se mantiene compatibilidad con el estado actual del repo aunque haya nombres alternativos de middleware.

### Decisiones pendientes por confirmar
- Estándar exacto de `VerificarRol` / `VerificarSesion` frente a aliases antiguos.
- Completar la estandarización de rutas y JS siguiendo la convención del ejemplo de referencia.
- Definir si los reportes deben ser solo abiertos/cerrados o incluir anulados.
- Definir la regla final de permisos aplicados a grupos, salas y programas para asistentes/consultas.

## 5. ESTADO ACTUAL DEL CÓDIGO

### Modelos principales existentes
- `Bien` — bienes institucionales
- `Detalle_Inventario` — detalle de bienes dentro de un inventario
- `Estado` — estados catalogados
- `Grupo` — grupos de bienes
- `Institucion` — institución
- `Inventario` — toma de inventario
- `Marca` — marca
- `Modelo` — modelo
- `Personal` — personal
- `Programa_Estudio` — programas
- `Rol` — roles
- `Sala` — salas/ambientes
- `Tipo` — tipo de bien
- `Usuario` — usuarios del sistema
- `Usuario_Programaestudio` — relación usuario-programa

### Controladores relevantes
- `BienController`
- `Detalle_InventarioController`
- `EstadoController`
- `GrupoController`
- `HomeController`
- `InstitucionController`
- `InventarioController`
- `MarcaController`
- `ModeloController`
- `PersonalController`
- `ProgramaEstudioController`
- `Programa_EstudioController`
- `ReporteController`
- `RolController`
- `SalaController`
- `TipoController`
- `UsuarioController`
- `Usuario_ProgramaestudioController`

### Rutas principales
- `routes/web.php` define rutas para login, home, módulos CRUD, sidebar y reportes.
- Hay rutas con middlewares `sesion` y `rol`.
- El sistema usa agrupaciones por controlador (`Route::controller(...)`).

### Vistas principales
- `resources/views/paginas/Minventario.blade.php`
- `resources/views/paginas/Mcatalogo.blade.php`
- `resources/views/paginas/Mreporte.blade.php`
- `resources/views/partials/sidebar.blade.php`
- `resources/views/modales/modalInventario.blade.php`
- `resources/views/modales/modalDetalleInventario.blade.php`

### Cambios recientes verificados
- Se reforzó la validación de usuario con mínimo un programa.
- Se corrigió la lógica de fecha de entrega y el conflicto de timezone/ISO.
- Se corrigió el comportamiento del formulario de edición para no sobreescribir la fecha con la fecha actual.
- Se agregó compatibilidad de middleware Verificar* junto con los nombres antiguos.
- Se actualizó la sesión para guardar `programas` permitidos.

## 6. BASE DE DATOS

### Tablas verificadas por migración
- `cache`
- `jobs`
- `instituciones`
- `roles`
- `personales`
- `estados`
- `marcas`
- `tipos`
- `programa_estudios`
- `usuarios`
- `modelos`
- `salas`
- `grupos`
- `usuario_programaestudios`
- `bienes`
- `inventarios`
- `detalle_inventarios`
- `sessions`

### Relaciones clave observadas
- `Usuario` -> `rol()`
- `Usuario` -> `personal()`
- `Usuario` -> `usuarioProgramaEstudios()`
- `Usuario` -> `programaEstudios()`
- `Inventario` -> `programaEstudio()`
- `Inventario` -> `sala()`
- `Inventario` -> `coordinadorArea()`
- `Inventario` -> `asistenteAreaT1()`
- `Inventario` -> `asistenteAreaT2()`
- `Inventario` -> `detalles()`
- `Usuario_Programaestudio` -> `usuario()`
- `Usuario_Programaestudio` -> `programaEstudio()`

### Campos relevantes de inventarios
- `idProgramaEstudio`
- `idSala`
- `serie`
- `numero`
- `inventarioDRELM`
- `idCoordinadorArea`
- `idAsistenteAreaT1`
- `idAsistenteAreaT2`
- `fechaEntrega`
- `observacion`
- `st_inventario`
- `st_registro`
- `idUsuarioCrea`, `fechaCrea`, `pcTerminalCrea`
- `idUsuarioModifica`, `fechaModifica`, `pcTerminalModifica`

### Migraciones recientes verificadas
- `2026_10_15_000001_alter_inventarios_serie_length.php`
- `2026_10_16_000001_fix_inventarios_serie_length.php`

No se puede afirmar que la base final esté completa sin revisar el estado final exacto de cada migración adicional y sin ejecutar migraciones nuevas en un entorno limpio. Lo que sí está verificado es que el proyecto ya incluye una estructura bastante avanzada y ya ejecutada en este workspace.

## 7. ERRORES Y PENDIENTES

### Errores o problemas ya resueltos en este contexto
- Error de guardado de inventario por longitud/serie corregido.
- Error de validación mínimo de un programa al guardar usuario corregido.
- Error de fecha en JS por manejo incorrecto de ISO/UTC corregido.
- Error de edición de inventario sobrescribiendo la fecha real al abrir el modal corregido.

### Estado de pruebas verificado
Se ejecutó `php artisan test` y el resultado verificable fue:
- 15 pruebas pasadas
- 49 assertions
- 0 fallos

### Pendientes conocidas
- Completar la estandarización del middleware y permisos según el prompt.
- Completar el flujo de reportes Excel/PDF.
- Uniformizar JS y estilos por módulo.
- Reforzar validación por programa en listados para asistentes.
- Reducir la diferencia con la referencia del proyecto estándar.

### Evidencias no totalmente recuperadas
No pude confirmar con lectura directa la estructura completa de `referencia/ProyectoLaravel` ni el contenido exacto de la referencia frontend en una profundidad completa, porque el árbol de referencia no mostró un conjunto claro y navegable de archivos Laravel listos para comparar. Esto no invalida el proyecto actual, pero sí limita la comparación exacta con la “regla de oro” referencial.

## 8. PLAN DE CONTINUACIÓN

### Próximo paso exacto y verificado
Continuar con el módulo de permisos y sesión, siguiendo el orden del prompt:
1. Middleware + sesión + sidebar
2. Usuarios y permisos
3. Catálogos
4. Inventarios
5. Reportes
6. Correcciones extra

### Tarea actual siguiente recomendada
- Reforzar la consistencia de `VerificarRol` / `VerificarSesion` y dejar una política única.
- Asegurar que cada módulo use la sesión con `programas` permitidos.
- Proteger rutas y UI por rol y permitir solo lectura para consulta y asistentes según corresponda.
- Validar que la sesión al iniciar login cargue un array bien definido de programas autorizados.

## 9. INSTRUCCIONES PARA EL NUEVO CHAT

Para continuar desde otra cuenta de GitHub Copilot sin perder contexto:

1. Abre el proyecto en la carpeta raíz del Laravel.
2. Lee este archivo `CONTEXTO_COPILOT.md` primero.
3. No repitas cambios ya validados: fechas, permisos básicos, inventario y pruebas.
4. Trabaja módulo por módulo en el orden del prompt.
5. Si se modifica una regla de negocio, documentarla aquí antes de continuar.
6. Antes de declarar cambios completos, ejecuta `php artisan test` y documenta el resultado real.
7. No cambies la base de datos sin una migración nueva y sin justificar el motivo.
8. Respeta la prioridad de: seguridad > roles > módulos > reportes > refinamiento visual.
9. Si no puedes recuperar un dato exacto, marca como “no verificado” y no lo inventes.

## 10. MENSAJE PARA RETOMAR EL PROYECTO

Copiar y pegar en un nuevo chat:

> Continuemos desde el estado real del proyecto Laravel ya avanzado. El objetivo es terminar la aplicación de inventarios institucionales con permisos por rol, gestión de inventarios, reportes y flujo de catálogos, respetando la estructura actual del repo.
>
> Contexto importante:
> - Proyecto Laravel con PHP 8.2 y Laravel 12.
> - Estructura principal: routes/web.php, app/Http/Controllers, app/Models, app/Http/Middleware, app/Http/Requests, resources/views, public/js, public/css, database/migrations.
> - Estado funcionando: login, sesión, usuarios, asignación de programas, inventarios, detalles, pruebas funcionales.
> - Validación actual verificada: `php artisan test` -> 15 pruebas pasadas, 49 assertions, 0 fallos.
> - Reglas ya aprobadas: mínimo un programa al guardar/editar usuario; inventarios con serie y correlativo; no cerrar inventarios sin detalles; fecha por defecto hoy en nuevos inventarios; uso de softDeletes en varios módulos.
> - Debemos mantener el trabajo actual y no repetir correcciones ya hechas.
> - Orden de trabajo: 1) middleware + sesión + sidebar, 2) usuarios y permisos, 3) catálogos, 4) inventarios, 5) reportes, 6) correcciones extra.
> - No inventar información. Si algo no queda verificado, lo indico como no confirmado.
> - No cambiar decisiones ya aprobadas ni reescribir lógica funcional sin necesidad.
>
> Tarea exacta actual: continuar con la fase de seguridad y permisos, alineando middleware, sesión y permisos por rol con la convención del prompt, sin romper la lógica funcional ya validada.

---

## Nota de cierre

Este archivo fue creado en la raíz del proyecto para dejar el contexto listo para continuar desde otra cuenta de Copilot sin perder el estado actual del repositorio.

Lo que no pude recuperar con exactitud por falta de acceso directo a toda la referencia del profesor fue una comparación completa del estándar de referencia `ProyectoLaravel`, así como una lectura profunda del contenido de los archivos de referencia frontend si no están presentes o no fueron listados completos por el sistema. Por eso, las decisiones y el plan se basan en hechos verificados del proyecto abierto y en la convención explicada en el prompt, sin inventar detalles no comprobados.
