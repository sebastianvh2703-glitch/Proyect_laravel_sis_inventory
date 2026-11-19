# Inventra v3

Sistema institucional para administrar bienes, salas, grupos, programas e inventarios del IESTP Julio César Tello.

## Requisitos

- PHP 8.2 o posterior compatible con Composer.
- Composer.
- MariaDB/MySQL para una instalación institucional. Use SQLite solo para pruebas o demostraciones aisladas.
- Node.js y npm para compilar los recursos del frontend.

Las dependencias PHP y sus versiones compatibles están fijadas en `composer.lock`. Instale con `composer install`; no ejecute `composer update` en una instalación.

## Instalación institucional

1. Clone la rama de trabajo aprobada y entre al directorio del proyecto.
2. Instale dependencias y prepare la configuración local:

   ```powershell
   composer install
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   php artisan key:generate
   ```

3. Edite `.env` localmente con la conexión MariaDB que le proporcione el administrador de la base. No publique ese archivo ni comparta sus credenciales. Configure `DB_CONNECTION=mysql`, host, puerto, base, usuario y contraseña del entorno correspondiente.
4. Antes de continuar, confirme con el administrador que la base seleccionada es la destinada a esta instalación y que existe respaldo. Ejecute las migraciones:

   ```powershell
   php artisan migrate
   ```

5. Prepare los catálogos y programas institucionales:

   ```powershell
   php artisan db:seed
   ```

   `DatabaseSeeder` llama a `InstitucionalSeeder`. Este es idempotente, conserva registros existentes y detiene la transacción ante conflictos de identidad, duplicados normalizados o catálogos inactivos. La transición de Computación e Informática a DSI conserva el ID y las relaciones, y deja la denominación anterior en la observación existente. Si encuentra ambos registros, no los fusiona y aborta para revisión manual.

6. Cree el primer Administrador con datos reales y contraseña ingresada de forma oculta:

   ```powershell
   php artisan inventra:crear-administrador
   ```

   El comando no define una contraseña predeterminada. Se detiene si ya existe una cuenta Administrador. Mantenga una copia de seguridad y guarde la contraseña por el procedimiento institucional.
7. Instale y compile el frontend:

   ```powershell
   npm ci
   npm run build
   ```

8. Para una demostración local, inicie Laravel:

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Abra `http://127.0.0.1:8000`. `artisan serve` es para demostración/desarrollo; para operación institucional use el servidor web aprobado por la institución.

## Datos preparados y límites

- Los roles, la institución, programas, estados, tipos, marcas y parejas marca-modelo se preparan desde el seeder institucional.
- Los cuatro estados son NUEVO, BUENO, REGULAR y MALO. Los códigos `1`, `2`, `3` y `4` del Excel no se convierten a esos estados: su equivalencia institucional aún requiere confirmación.
- `SATRA` y `DAHUA` se excluyen del catálogo Tipo porque aparecen en descripciones y su clasificación no está confirmada. Los valores originales del Excel no se sustituyen ni se importan con el seeder.
- No se generan bienes, salas, grupos ni usuarios Consulta automáticamente. Las hojas del Excel son procedencia de datos, no una definición confirmada de salas.
- Para registrar a Pedro Bravo, Segundo Teodulo Sanchez Rodriguez y Luis Alberto Gutierrez Chura se necesitan sus DNI reales de ocho dígitos. No se generan identificadores ni cuentas ficticias.
- Para Coordinador, Asistente y Consulta hacen falta cuentas vinculadas a Personal, roles activos y asignaciones explícitas al programa. No se crean contraseñas de esas cuentas automáticamente.
- La importación del Excel dispone de pantalla de revisión, pero la carga de los 644 bienes reales requiere revisión y aprobación de filas, estados y relaciones; no se ejecuta durante la instalación.

## Datos de demostración

`DemoSeeder` y sus seeders heredados (`CatalogosSeeder`, `UsuarioSeeder`, `PersonalSeeder`) son solo para bases desechables. Crean datos sinteticos. Si la cuenta demo `admin` no existe, `UsuarioSeeder` solicita una contrasena sin eco y pide confirmarla; solo guarda el hash y conserva intacta una cuenta existente. Nunca ejecute estos seeders en bases institucionales, compartidas o de produccion.

`DemoInventariosSeeder` también es independiente y está destinado a una base aislada preparada expresamente para la demostración. No se ejecuta desde `DatabaseSeeder`.

## Módulos

La aplicación incluye acceso y dashboard; Personal, usuarios y asignaciones de programa; programas, salas y grupos; bienes y catálogos; inventarios y sus detalles; reportes, impresión y Excel; e importación revisable de bienes desde Excel. El acceso a datos se limita por rol y programa. Consulta es de solo lectura; Administrador, Coordinador y Asistente tienen capacidades distintas según el módulo.

Las pruebas automatizadas están configuradas para SQLite en memoria (`phpunit.xml`). Ejecútelas con:

```powershell
php artisan test
```

## Primera instalación: lista de control

- Confirmar el entorno y la base destino con el administrador.
- Revisar conflictos institucionales antes de `migrate`/`db:seed`.
- Crear el Administrador con el comando interactivo y datos reales.
- Registrar Personal con DNI verificado; después crear usuarios, asignar roles y habilitar solo los programas autorizados.
- Confirmar responsables DSI y las relaciones de salas antes de cargar bienes.
- Resolver institucionalmente la leyenda de estados y revisar duplicados del Excel antes de importar.
- Mantener fuera del despliegue `.env`, Excel de datos personales, `a.out`, harness local, manifiestos y artefactos de pruebas.
