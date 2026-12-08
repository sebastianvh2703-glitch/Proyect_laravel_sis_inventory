# Integración documental con Decolecta

## Alcance

Inventra consulta DNI desde RENIEC y RUC desde SUNAT por medio del servicio interno `ConsultaIdentidadService`. Los adaptadores HTTP se encuentran separados por proveedor/tipo de documento. Los controladores no construyen peticiones al proveedor ni guardan la respuesta automáticamente.

La consulta devuelve sugerencias. La persona usuaria revisa y corrige los campos antes de guardar mediante los formularios ordinarios.

## Endpoints y datos

Contrato DNI: `document_number` debe coincidir exactamente con el documento consultado; `first_name`, `first_last_name`, `second_last_name` y `full_name` deben venir con tipos validos. El modelo actual solo tiene un campo `apellido`, por lo que la sugerencia concatena apellido paterno y materno en ese orden, sin cambiar el esquema.

Clasificacion de errores del proveedor, sin propagar el cuerpo remoto: `401` credencial rechazada; `403` acceso al servicio denegado; `400`/`422` solicitud rechazada; `404` documento no encontrado; `429` y `5xx` servicio no disponible. Los errores `401`/`403` se responden como `502` en Inventra y conservan estados JSON distintos.

- DNI: `GET https://api.decolecta.com/v1/reniec/dni?numero={DNI}`. El adaptador normaliza nombres, apellido paterno y apellido materno. Inventra los presenta como una sugerencia y no registra automáticamente a la persona.
- RUC avanzado: `GET https://api.decolecta.com/v1/sunat/ruc/full?numero={RUC}`. La interfaz presenta los datos disponibles en una vista previa y requiere aceptación antes de aplicar nombre y dirección al formulario.
- Autenticación: `Authorization: Bearer {API_KEY}` por HTTPS. Nunca enviar el token en la URL.

La tabla `instituciones` solo persiste actualmente RUC, nombre y dirección. Estado tributario, condición, ubicación, actividad económica y otros datos avanzados no tienen campos de persistencia en el modelo actual, por lo que se muestran para revisión contextual y no se guardan. Los elementos de `locales_anexos` se tratan como una lista opaca documentada por Decolecta; Inventra no presupone el esquema de sus elementos.

La API de DNI requiere confirmar que la cuenta y el acuerdo institucional habilitan ese servicio. La presencia del endpoint en documentación técnica no garantiza permisos en una cuenta concreta.

## Configuración

En desarrollo, ejecute `php artisan decolecta:configurar` desde una terminal interactiva. El comando solicita el token sin mostrarlo y actualiza solo `DECOLECTA_API_TOKEN` en `.env`. Para una rotación use `php artisan decolecta:configurar --reemplazar` y confirme expresamente. No se acepta la clave como argumento, por lo que no queda en el historial de comandos.

Para consultar el estado sin revelar secretos:

```powershell
php artisan decolecta:configurar --estado
```

Variables disponibles (todas están documentadas sin credenciales en `.env.example`):

| Variable | Uso | Predeterminado |
|---|---|---:|
| `DECOLECTA_API_TOKEN` | Token de cuenta, secreto | vacío |
| `DECOLECTA_DNI_ENABLED` | Habilita consulta DNI | `false` |
| `DECOLECTA_RUC_ENABLED` | Habilita consulta RUC | `false` |
| `DECOLECTA_DNI_PRODUCTION_ENABLED` | Permite DNI en `production` | `false` |
| `DECOLECTA_RUC_PRODUCTION_ENABLED` | Permite RUC en `production` | `false` |
| `DECOLECTA_LIMITE_MENSUAL_INTERNO` | Máximo interno de llamadas externas combinadas DNI/RUC; `0` desactiva el tope | `100` |
| `DECOLECTA_UMBRAL_ADVERTENCIA` | Porcentaje desde el que se advierte | `80` |
| `DECOLECTA_CACHE_SEGUNDOS` | Vigencia de respuestas exitosas cifradas; `0` desactiva caché | `86400` |
| `DECOLECTA_LIMITE_POR_MINUTO` | Límite por usuario y dirección IP | `5` |

Los límites y métricas son internos de Inventra. No representan la cuota, facturación ni el criterio de consumo del proveedor. Confirme el plan de la cuenta en Decolecta antes de fijar el límite institucional.

En staging y producción, el comando no escribe credenciales. Defina `DECOLECTA_API_TOKEN` en el gestor de secretos o variable protegida del servicio, luego habilite las banderas autorizadas. Las variables externas tienen precedencia y no deben copiarse a Git. Proteja el acceso al archivo `.env` en instalaciones que lo utilicen.

## Caché, consumo y privacidad

- Solo se cachean respuestas exitosas; el contenido se cifra con la clave de aplicación y expira según `DECOLECTA_CACHE_SEGUNDOS`.
- Una búsqueda repetida usa caché. Una búsqueda explícita de actualización evita caché y cuenta como nuevo intento externo.
- Las tablas `consumo_consultas_documento` y `consultas_documento_intentos` almacenan periodo, tipo (DNI/RUC), origen (proveedor/caché), resultado, duración y correlación aleatoria. No guardan número de documento, nombres, RUC, respuesta remota ni token.
- El contador de llamadas externas se reserva transaccionalmente antes de llamar al proveedor para no exceder el límite configurado en solicitudes concurrentes. Los errores de red también cuentan conservadoramente como intento interno; el consumo real facturado puede diferir.
- Si el proveedor, credencial, caché o cuota no está disponible, se mantiene el ingreso manual. El backend requiere una sesión activa de Administrador, aplica CSRF y limita solicitudes por usuario e IP.

Para una prueba de conexión opcional, ejecute `php artisan decolecta:configurar --probar`. Después de confirmar, realiza una sola consulta RUC al identificador público de ejemplo documentado por Decolecta y puede consumir cuota del proveedor. La respuesta real no se imprime ni se guarda en el reporte.

## Pruebas

La suite local debe usar `Http::fake()` / `Http::fakeSequence()` y SQLite en memoria. Está prohibido usar documentos reales en pruebas permanentes. Las pruebas de proveedor verifican endpoint, bearer, normalización, límites de respuesta, errores y ausencia de persistencia. La validación real se efectúa por separado, con un documento autorizado facilitado específicamente para esa validación y sin guardar el resultado en evidencia.
