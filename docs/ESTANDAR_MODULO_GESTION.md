# Estándar de tabla de gestión de Inventra

Aprobado en el módulo **Usuarios**. Para aplicarlo a otro módulo basta pedir:
**"Aplica el estándar de tabla de gestión al módulo X"**.

## Referencia viva
| Pieza | Archivo |
|---|---|
| Estilos (clase raíz `.tabla-estandar`) | `public/css/tabla-estandar.css` |
| Botones de fila y filas desplegables | `public/js/tabla-estandar.js` |
| Encabezado de módulo, ayudas, modales | `public/css/modulos/gestion.css` |
| Ejemplo completo | `resources/views/paginas/Musuario.blade.php` y `public/js/modulos/usuario.js` |

## Qué debe cumplir
- Encabezado en MAYÚSCULAS, con fondo propio en claro y oscuro.
- Columnas de texto a la izquierda; ID, estado y acciones centrados (encabezado y celdas).
- ID como etiqueta `#n` (`.tabla-id`); estado con `.status-pill`.
- Sin scroll horizontal: una sola tabla; las columnas que no caben pasan a una fila desplegable.
- Un botón por acción, siempre en el mismo orden. Si no se puede usar, atenuado con el motivo.
- Filtros encima; "Mostrar", exportar y buscador en una línea; en celular, apilados y paginación centrada.
- Ayuda breve que explique los botones. Contraste correcto en ambos temas.

## Pasos para un módulo nuevo
1. Vista: cargar `css/modulos/gestion.css`, `css/tabla-estandar.css` y `js/tabla-estandar.js` (antes del script del módulo).
2. Contenedor: `<div class="surface-card p-3 p-md-4 tabla-estandar">`; tabla con `table table-hover align-middle tabla-estandar__tabla`.
3. Filtros: `<div class="tabla-filtros">` con `<span class="tabla-filtros__titulo">`. Filtrar con `crearFiltroExactoDataTable`.
4. DataTable: `crearDataTable()` con `autoWidth: false`, **sin** `scrollX`, y `className` por columna
   (`col-centro col-id`, `col-estado`, `col-acciones`).
5. Celda principal (nunca se oculta): `<span class="usuario-celda">` + `TablaEstandar.flecha()` + texto en `.tabla-texto`.
6. Acciones: `TablaEstandar.grupo([TablaEstandar.boton({ id, clase, icono, texto, variante, motivo })])`.
   Variantes: `editar`, `permisos`, `desactivar`, `activar`.
7. Plegado: `TablaEstandar.plegable(table, contenedor, [[indiceColumna, anchoMinimoPx, 'Etiqueta'], ...])`,
   ordenado de lo primero que se oculta a lo último.
8. Seguridad: ocultar o atenuar un botón no autoriza nada; el servidor debe validar cada acción.

## Verificación antes de dar por terminado
- Anchos 320, 390, 768, 1024, 1366 y 1920 px, y cambiando bruscamente: encabezados alineados y sin scroll lateral.
- Tema claro y oscuro.
- Exportar en pantalla pequeña incluye las columnas ocultas.
- `php artisan test` y `node --test tests/JavaScript/*.cjs`.

## Alcance
No migrar en bloque las tablas con necesidades propias (Inventarios, historial de Movimientos):
adaptarlas una por una y verificarlas.

---

# Estándar de módulo completo (referencia: Usuarios)

Al pedir "Aplica el estándar de módulo al módulo X", se replica lo siguiente. La tabla (arriba) es solo una parte.

1. **Cabecera**: `.modulo-cabecera` con icono, título, una línea de ayuda y, a la derecha, `.modulo-acciones` (chips de cupo/estado y el botón principal "Nuevo …").
2. **Ayuda**: `.ayuda-breve` con los iconos de las acciones de fila y una frase sobre los botones atenuados; `<details>` "¿Qué puede hacer cada rol?". Avisos accionables con `.ayuda-breve--alerta .ayuda-breve--accion`.
3. **Filtros**: `.tabla-filtros` con selects por columna clave y "Limpiar" oculto hasta usar un filtro. Buscador y exportaciones los pone `crearDataTable`.
4. **Tabla**: `.tabla-estandar__tabla`, cabeceras en mayúsculas, ID en `.tabla-id`, estados en `.status-pill`, columnas plegables con `TablaEstandar.plegable`, sin scroll horizontal.
5. **Acciones de fila**: `TablaEstandar.boton`, siempre en el orden Editar · Acceso/permisos (tuerca) · Estado · acción contextual. Un botón no permitido se muestra **atenuado con el motivo** en `title`; no se oculta, salvo que la persona nunca pueda usarlo.
6. **Quién puede qué lo decide el servidor** (en `app/Services`), y el listado devuelve por fila `permisos` con `motivo…`. El JavaScript solo lo pinta.
7. **Modales nuevo/editar**: `.modal-panel`, cabecera con `.modulo-icono`, título y subtítulo que cambian entre nuevo/editar, campos con `.campo-icono`, texto de ayuda `.form-text` bajo cada campo, interruptores `.envio-correo`, pie con Cancelar + acción principal con icono.
8. **Confirmaciones**: `Mconfirmar` con texto que dice a quién afecta y qué consecuencias tiene.
9. **Avisos**: `mostrarNotyf` para éxito/error breve; `Swal` solo cuando hay que leer o decidir algo.
10. **Colores y temas**: solo tokens de `public/css/tokens.css`; probar claro, oscuro y 375 px.
11. **Vacíos y errores**: estado de carga/vacío/error con reintentar (`crearControladorCargaDataTable`).
12. **Campana**: un evento nuevo define `tipo` (icono en `presentacionNotificacion` de `app.js`), `tipoObjetivo` y la URL en `NotificacionController`.

## Quién gestiona cuentas (Usuarios)

| Rol | Ve | Crea | Edita / activa / desactiva | Tuerca |
|---|---|---|---|---|
| Administrador | todas | sin límite | todas, menos a sí mismo (estado y rol) | todo; fija el límite mensual de cada Coordinador |
| Coordinador | su cuenta y Asistentes/Consulta de sus ámbitos | Asistente/Consulta en su ámbito, con límite mensual (5 por defecto, `USUARIOS_LIMITE_MENSUAL`) | solo Asistente/Consulta de su ámbito que no trabajen fuera de él; nunca a sí mismo | cuentas compartidas: solo sus programas/dependencias; operaciones solo las que él tiene; sin catálogos; su propia fila es solo lectura |
| Asistente / Consulta | no entran al módulo | — | — | — |

Olvidé mi contraseña: crea un pedido (`solicitudes_clave`), avisa por la campana al Coordinador que puede gestionar la cuenta o, si no hay, a los Administradores. Quien atiende genera una contraseña temporal. Si el único Administrador la olvida: `php artisan usuarios:restablecer <usuario>`.


## Modales (obligatorio en todo módulo)
- **Nuevo y editar**: `.modal-dialog-centered .modal-dialog-scrollable`, cabecera `.modulo-titulo` con `.modulo-icono`, `<h2>` y subtítulo (cambian entre nuevo y editar), campos con etiqueta, `.form-text` de ayuda, errores con `mostrarNotyf`, pie con Cancelar y botón principal con icono (`bi-save`).
- **Detalle**: solo lectura, misma cabecera (icono `bi-eye`), rejilla `.organizacion-detail-grid`, insignias con colores del tema y pie con "Cerrar".
- **Confirmar**: `Mconfirmar` indicando a quién afecta y las consecuencias.
- Nada de colores fijos ni estilos `<style>` en la vista: solo tokens y las hojas compartidas.
- Verificar siempre entrando desde el menú lateral, en claro, oscuro y 390 px.
