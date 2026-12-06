# Inventra: guía para asistentes de IA

## Proyecto
Sistema de inventario institucional. Laravel 12, PHP 8.2+, MariaDB/MySQL (XAMPP), Bootstrap 5, DataTables, JavaScript nativo y jQuery solo donde ya se usa.

## Estándares aprobados
- Módulos de gestión: seguir `docs/ESTANDAR_MODULO_GESTION.md` (referencia: módulo Usuarios). Frase de uso: "Aplica el estándar de módulo al módulo X".
- Resto de UI/UX: `docs/ESTANDARES_UI_UX_INVENTRA.md`. Si se contradicen en una tabla de gestión, manda el primero.

## Reglas
- Al estandarizar un módulo: hacerlo en la pantalla a la que se llega desde el menú lateral (no solo en páginas sueltas), con sus tres modales (nuevo, editar, detalle) en el estándar, y verificarlo entrando por el menú en claro, oscuro y celular. Si hay dos pantallas para lo mismo, dejar una y redirigir la otra.
- Una tarea pequeña a la vez; no reescribir lo que ya funciona.
- Librerías en `public/vendor`; no cargar nada desde CDN.
- Respetar mayúsculas en nombres de archivo y clase.
- Con jQuery, las listas vacías no se envían en formularios: usar JSON si la lista vacía tiene significado.
- No cambiar la base de datos sin una migración nueva.
- No subir `.env` ni datos personales.

## Verificar antes de dar por terminado
1. `php artisan test` (usa SQLite en memoria).
2. Probar en el navegador el botón afectado, con F12 abierto (Consola y Red).
3. Un commit por cambio que funcione.
