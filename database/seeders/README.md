# Seeders de Inventra

`DatabaseSeeder` prepara la base institucional: roles, institución, programas y estados. No crea salas, grupos, bienes, usuarios ni contraseñas.

En una base preparada y seleccionada expresamente para la instalación:

```powershell
php artisan migrate
php artisan db:seed
php artisan inventra:crear-administrador
```

El comando de Administrador solicita nombres y DNI reales, y pide la contraseña de forma oculta con confirmación. Se detiene si ya encuentra una cuenta Administrador. No imprime ni guarda la contraseña en texto plano.

`DemoSeeder` y `CatalogosSeeder` son exclusivamente para bases desechables de demostración. `DemoSeeder` conserva los datos sintéticos heredados y no debe ejecutarse en una base institucional.

`InstitucionalSeeder` incorpora tipos y marcas observados en sus columnas respectivas del Excel y modelos únicamente cuando existe una pareja marca-modelo en una misma fila. Omite marcadores y excluye de Tipo los valores ambiguos `SATRA` y `DAHUA`, que requieren clasificación institucional. Conserva grafías originales y no crea bienes. Los códigos numéricos de estado del Excel no se convierten automáticamente. Las salas y grupos se crean solo después de recibir una relación institucional confirmada.

Las cuentas de Coordinador, Asistente y Consulta requieren registros reales de Personal. No se generan DNI, nombres, nicknames ni contraseñas por defecto.
