# Procedimiento seguro de actualización institucional

Este procedimiento conserva la base de datos, `.env`, credenciales y archivos institucionales fuera del reemplazo de código.

## Antes de actualizar

1. Identifique el release y revise sus notas y migraciones.
2. Ponga la aplicación en mantenimiento si la ventana lo requiere.
3. Respalde MariaDB/MySQL, archivos institucionales y configuración protegida. Verifique que el respaldo pueda leerse.
4. Compruebe que el árbol de instalación no contiene cambios locales que se perderían al desplegar.

## Instalación

1. Descargue el release aprobado en un directorio de versión nuevo. No sobrescriba `.env`, `storage/`, cargas institucionales ni archivos persistentes.
2. Instale dependencias desde los lockfiles: `composer install --no-dev --prefer-dist --optimize-autoloader` y, solo si el release distribuye cambios compilados, use los artefactos frontend incluidos en el release.
3. Revise la identidad de la base y la lista de migraciones pendientes. Para esta integración, la migración nueva crea tablas aditivas de métricas y no altera tablas de negocio.
4. Ejecute `php artisan migrate --force` únicamente en la base institucional confirmada y dentro de la ventana aprobada.
5. Mantenga `DECOLECTA_API_TOKEN` en el gestor de secretos del servidor o en `.env` protegido. En producción, el comando de configuración solo informa el estado y no reemplaza variables externas.
6. Configure las banderas de DNI/RUC según el acuerdo de Decolecta y la política institucional. No habilite producción hasta confirmar el permiso del plan y del entorno.
7. Reconstruya la caché de configuración con `php artisan config:cache`; después reinicie procesos de cola, PHP-FPM/Apache u otros procesos persistentes según el despliegue.
8. Abra la aplicación, verifique login, listado de Personal e Instituciones y consulta manual. Use `php artisan decolecta:configurar --estado` para confirmar únicamente presencia/flags y métricas, sin exponer la credencial.
9. Quite mantenimiento y monitoree errores de forma que no se registren documentos ni encabezados de autorización.

## Reversión

1. Si falla la aplicación, vuelva al directorio/release de código anterior y reconstruya la caché de configuración.
2. Mantenga la base y las tablas nuevas de métricas: el código anterior las ignora y eliminarlas perdería trazabilidad de consultas.
3. No ejecute `migrate:rollback` ni elimine tablas manualmente como reacción al rollback de código. Restaure la base desde respaldo solo ante daño confirmado y conforme al procedimiento institucional.
4. Si el problema es la consulta externa, desactive `DECOLECTA_DNI_ENABLED` o `DECOLECTA_RUC_ENABLED` y reconstruya caché; el ingreso manual permanece disponible.

## Entrega de releases

Cada parche debe tener identificador de release, notas de migración, variables nuevas documentadas, pruebas ejecutadas y limitaciones conocidas. Nunca incluya `.env`, API Keys, datos de documentos, respuestas de Decolecta ni capturas con información personal.
