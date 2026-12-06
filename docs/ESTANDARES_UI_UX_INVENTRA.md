# Estándares UI/UX de Inventra

Este documento es la referencia obligatoria para nuevas tablas y modales y para cambios visuales en módulos existentes. Los ajustes deben respetar el comportamiento aprobado de cada módulo. Antes de reutilizar una regla, comprobar que corresponde a la estructura, los datos y el ciclo de vida del componente.

> **Tablas de gestión (listados CRUD):** usar `docs/ESTANDAR_MODULO_GESTION.md`.

## Versiones y recursos del proyecto

Las vistas y dependencias del repositorio declaran:

- Bootstrap 5.3.3 y Bootstrap Icons 1.11.3.
- DataTables 2.1.8 con integración Bootstrap 5.
- DataTables Buttons 3.1.2, cuando la página necesita exportaciones.
- Font Awesome 6.5.2.
- Laravel 12 (`composer.json` declara `laravel/framework:^12.0`).

Usar las APIs de estas versiones. No añadir extensiones, dependencias ni una segunda capa de estilos sin una necesidad demostrada.

## Referencias visuales y técnicas

Las referencias aprobadas son:

1. Tabla principal de Inventarios: `#dtInventario` en `Minventario.blade.php`, inicialización en `public/js/modulos/inventario.js` y estilos de `public/css/modulos/inventario.css`.
2. Historial de Movimientos y Préstamos: `#dtMovimientosBien` y `#dtPrestamosBien` en `Mmovimientos.blade.php`; inicialización y detalles expandibles en `public/js/modulos/movimientosBien.js`; estilos del módulo en `public/css/estilo.css`.
3. Bienes de Detalle de inventario: `#dtDetalleInventario` en `modalDetalleInventario.blade.php`, inicializado una sola vez al cargar los datos y ajustado al mostrarse el modal.
4. Modales Nuevo inventario y Detalle de inventario.

Las tres tablas resuelven contextos diferentes. No convertir sus configuraciones en una única configuración global:

| Tabla | Configuración adecuada | Motivo |
|---|---|---|
| Inventarios | DataTable directo, `scrollX`, `scrollY`, anchos por columna y observación del contenedor | Orden operativo oculto, filtros/acciones propios y scroll en dos ejes |
| Historial / Préstamos | `crearDataTable()`, `scrollX`, columnas porcentuales y ajuste cuando el contenedor cambia | Controles compartidos y tablas inicialmente dentro de una pestaña oculta |
| Bienes del modal | `crearDataTable()`, `scrollX: false`, desplazamiento horizontal en `.dt-layout-table` | Una sola tabla de cabecera y cuerpo, dentro de un modal |

## 1. Estándar de tablas

### Presentación

- Mantener jerarquía legible: encabezados semibold o bold; celdas con peso normal; filas con padding uniforme.
- Aplicar colores semánticos a estados y acciones y conservar contraste en tema claro y oscuro.
- Usar badges compactos, iconografía consistente y anchos proporcionales al contenido.
- Evitar columnas grandes sin contenido, alturas rígidas y espacios vacíos artificiales.
- Definir estados de carga, vacío confirmado, sin resultados de búsqueda y error por separado. No presentar cero como un resultado confirmado mientras los datos cargan.
- Preservar hover, foco, orden, paginación y detalles expandidos cuando se actualicen estilos.

### Encabezado y celdas alineados

Cada columna tiene una alineación explícita y coherente entre `th` y `td`:

- Preferir `className` por columna en la configuración DataTables, por ejemplo `text-start`, `text-center` o `text-end`. DataTables aplica `className` tanto a la celda de encabezado como a las celdas de datos.
- En tablas con cabecera separada por `scrollX`, comprobar que la clase y el estilo también alcancen la cabecera generada y el cuerpo.
- No alinear columnas con `nth-child()` frágil cuando hay columnas ocultas, detalles o configuraciones diferentes por módulo.
- Alinear el contenido expandido con el ancho del contenedor y permitir que textos largos se partan sin empujar la tabla completa.

### Controles DataTables

- Usar `crearDataTable()` de `public/js/datatable.js` para listados ordinarios. Este helper combina la configuración común de DataTables 2, el `layout` de longitud/búsqueda/información/paginación y rechaza una segunda inicialización; las opciones del módulo pueden reemplazar las comunes.
- Inicializar directamente con `DataTable()` solo cuando la tabla requiera un ciclo o una distribución realmente específica, como `scrollY`, un orden interno oculto o controles propios. En tal caso, conservar una sola inicialización y cubrirla con pruebas.
- En escritorio, alinear buscador y selector de cantidad en una fila si caben. En pantallas estrechas, apilar los grupos de forma ordenada. Mantener información de rango y total y paginación accesible.
- Mantener controles, buscadores externos y acciones fuera del contenedor que realiza el desplazamiento horizontal.
- No duplicar buscadores: si el módulo usa una búsqueda externa, desactivar el control de búsqueda interno según la configuración de la tabla y mantener ambos estados sincronizados con una sola instancia.

### Anchos, scroll y cabeceras clonadas

- Activar `scrollX` solo cuando el contenido realmente necesite desplazamiento horizontal. DataTables separa la cabecera del cuerpo en esa modalidad; no manipular manualmente una copia de los `th`.
- Para una tabla con `scrollX`, dejar que DataTables administre los anchos calculados y sus elementos `col`. No aplicar al `<table>` una clase como Bootstrap `.w-100`, porque usa `width: 100% !important` y puede prevalecer sobre el ancho que DataTables asigna en línea.
- No combinar reglas contradictorias de `width`, `min-width`, atributos de columna y `table-layout`. Si se requiere un ancho mínimo para conservar la lectura y desplazar solo la tabla, aplicarlo de forma intencional y uniforme a la tabla fuente y a las tablas generadas de cabecera/cuerpo.
- Si las columnas usan porcentajes, sus valores deben sumar 100 %. Si usan anchos fijos, justificar cada ancho y comprobar que el total no deja una franja artificial.
- Evitar un `.table-responsive` exterior cuando DataTables ya crea un viewport `scrollX`; los scrolls anidados hacen ambiguo qué elemento debe desplazarse.
- Delimitar el scroll horizontal al contenedor de tabla. Los controles, títulos y paneles no deben desplazarse con las filas.
- Usar `responsive: false` cuando la extensión Responsive no esté cargada o cuando el diseño aprobado usa scroll horizontal. No activar Responsive y `scrollX` simultáneamente sin una prueba visual de su interacción.
- Cuando no se necesita cabecera clonada, preferir un único `<table>` y permitir que `.dt-layout-table` sea el único contenedor horizontal. Así se evita sincronizar dos cabeceras.

### Inicialización y redimensionamiento

- Crear una instancia por tabla. No destruir y reconstruir para cambiar de pestaña, actualizar datos o corregir anchos.
- No volver a registrar handlers de `draw`, `resize`, pestañas o modales cada vez que se abre un componente.
- Tras mostrar una pestaña o un modal que estaba oculto, llamar una vez a `columns.adjust()` dentro de `requestAnimationFrame` o de una tarea diferida equivalente.
- Un evento `window.resize` no detecta todos los cambios de ancho. El colapso del sidebar, por ejemplo, cambia el grid de `.app-shell` sin cambiar el viewport. Para tablas con `scrollX`, observar un contenedor estable con `ResizeObserver` cuando sea necesario.
- Filtrar cambios menores de un píxel y agrupar recalculados con un debounce o `requestAnimationFrame`. No ajustar columnas durante cada evento de scroll.
- La acción de ajuste debe ser `tabla.columns.adjust()`. No llamar `draw()` como consecuencia del ajuste de ancho: volver a renderizar filas no es necesario para recalcular columnas y puede activar renderizadores y handlers repetidamente.
- Si se usa `ResizeObserver`, no añadir también un listener de `resize` en navegadores compatibles. Usar el listener como fallback cuando `ResizeObserver` no exista.
- Observar el ancho del contenedor, no una dimensión que el propio ajuste de columnas vaya a cambiar. Si la observación crea un ciclo de realimentación, revisar la estructura antes de añadir excepciones.
- Mantener la carga de datos independiente del ajuste de ancho. Cambiar viewport, abrir un modal o activar una pestaña no debe disparar solicitudes AJAX innecesarias.

Patrón de referencia:

```js
const ajustar = () => tabla.columns.adjust();

contenedor.addEventListener('shown.bs.tab', () => {
    window.requestAnimationFrame(ajustar);
});

// Para cambios de ancho que no generan window.resize (por ejemplo, sidebar):
const observer = new ResizeObserver(debouncedAjustar);
observer.observe(contenedorEstable);
```

El ejemplo es orientativo: evitar observar el `<table>` generado y no combinar el fallback con el observer en el mismo navegador.

### Detalles expandibles

- Usar un botón real para expandir, con nombre accesible, `aria-expanded`, estado visible del icono y `aria-controls` apuntando al panel expandido.
- Mantener icono, tamaño, forma y estado del botón iguales entre tablas de referencia. Tooltip complementario; el nombre accesible no depende del tooltip.
- Para contenido dinámico, escapar valores o insertarlos como texto. No interpretar nombres, descripciones ni snapshots como HTML.
- No colocar un botón global en el encabezado solo para explicar el botón de fila. Una ayuda contextual en el encabezado debe ser un elemento informativo enfocable con nombre accesible.
- Si se expande una fila dentro de una tabla desplazable, el contenido debe ajustarse al ancho del viewport de la tabla y no ensanchar el documento.

## 2. Estándar de modales

- Mantener el encabezado y el pie disponibles durante el desplazamiento del formulario.
- Usar el contenido como único scroll vertical: `.modal-content` en columna y con `max-height` relativo al viewport; encabezado y pie con `flex: 0 0 auto`; cuerpo con `min-height: 0`, `flex: 1 1 auto` y `overflow-y: auto`.
- Proporcionar fallback `vh` y preferir `dvh` cuando esté soportado. En móvil, respetar márgenes pequeños sin empujar las acciones fuera de pantalla.
- Evitar scrolls verticales anidados entre modal, cuerpo y tabla. Si una tabla necesita scroll horizontal, limitarlo a su wrapper.
- Conservar tema claro/oscuro, foco visible, labels, mensajes de carga/error/vacío y jerarquía de título, descripción, campos y acciones.
- No inicializar una tabla mientras esté oculta si sus medidas no son válidas. Si la inicialización es diferida, hacerla una sola vez y ajustar al evento `shown.bs.modal`.
- Al cerrar, cancelar o invalidar respuestas asíncronas y limpiar datos que no deben reaparecer en la siguiente apertura.
- Proteger contra envíos simultáneos y restaurar el botón tanto en éxito como en error.

## 3. Accesibilidad y temas

- Asociar etiquetas visibles o accesibles a controles y usar `aria-label` en botones solo-icono.
- Tooltips complementan el nombre de una acción; nunca son la única identificación. Deben funcionar con foco y, donde aplique, con interacción táctil.
- Usar `aria-expanded` en controles expandibles y `aria-busy`/`role="status"` para cargas pertinentes.
- Mantener foco visible, navegación por teclado, orden semántico y mensajes de validación claros.
- Reutilizar tokens de tema del sistema (`--foreground`, `--muted-foreground`, `--card`, `--muted`, `--border`, `--primary` o los tokens específicos del módulo). No fijar colores que se vuelvan ilegibles en `html.dark`.
- Los iconos decorativos llevan `aria-hidden="true"`; los iconos informativos reciben un nombre accesible.

## 4. Rendimiento y datos

- No cargar relaciones que la vista no usa ni serializar modelos Eloquent completos cuando basta una estructura explícita.
- Evitar N+1, peticiones duplicadas y trabajo de render en cada evento de scroll o resize.
- Reutilizar la instancia al refrescar datos y actualizar las filas; no destruir la tabla para vaciarla.
- No persistir respuestas externas ni añadir caché de datos personales para resolver problemas de presentación.
- Mantener búsquedas/paginación compatibles con el tamaño esperado de la lista y no ocultar errores bajo estados vacíos.

## 5. Pruebas de cambios UI/UX

Antes de cerrar un cambio, cubrir según corresponda:

- Número y orden de columnas, relación entre datos, títulos, índices, visibilidad y `orderable`.
- Una sola instancia y ausencia de handlers duplicados.
- Búsqueda, orden, paginación, selector de cantidad, filtros y acciones por fila.
- Cambio de pestaña/modal, cierre, datos vacíos/error y respuestas AJAX fuera de orden.
- Ajuste tras cambio de viewport, sidebar y apertura de contenedor oculto.
- Escape de valores dinámicos y nombres accesibles de acciones con icono.
- `node --check`, pruebas JavaScript, pruebas Feature pertinentes si se altera backend y `git diff --check`.

Las pruebas automatizadas no sustituyen la revisión visual. Comprobar escritorio ancho/estrecho, móvil, poca altura de viewport, temas claro/oscuro, carga con muchas/pocas filas, búsqueda, orden, paginación y modales abiertos/cerrados. Si no se usó un navegador, dejar la revisión visual pendiente y decirlo claramente.

## 6. No crear una capa común innecesaria

La base reusable vigente es `crearDataTable()` para opciones compartidas y el helper `crearListadoTarjetas()` para tarjetas. Las reglas de ajuste de ancho dependen de si la tabla está en un modal, pestaña, layout con sidebar o contenedor `scrollY`; conservarlas locales mientras no exista un mismo ciclo probado en varios módulos. No crear un framework de tablas, un manejador global de `resize` ni abstracciones de una sola utilización.

## Registro de auditoría de referencias

En la revisión que estableció esta guía se corrigieron estos puntos concretos:

- El ajuste de ancho de Inventarios vuelve a calcular columnas sin redibujar las filas.
- Historial observa el ancho real de sus contenedores; así detecta el cambio de ancho cuando se colapsa/expande el sidebar, que no emite `window.resize`.
- Las tablas con `scrollX` de Movimientos ya no llevan la clase Bootstrap `w-100`, cuyo `!important` podía imponerse al ancho calculado por DataTables.
- La tabla del modal Detalle de inventario conserva una sola cabecera, usa el botón de expansión del patrón Historial y ofrece una ayuda contextual accesible en la primera cabecera.
