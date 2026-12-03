# SOLUCIÓN GLPI-380

## 1. Resumen

GLPI-380 incorpora un nuevo reporte Excel denominado **Productos por Bodega** dentro de la pantalla:

```text
/reporte/reporteria
```

La solución también optimiza la carga y búsqueda del bloque **Catálogo de productos en existencia**, conserva el Excel original del catálogo y agrega una pantalla de espera para impedir descargas duplicadas mientras se generan los archivos.

No se realizaron migraciones ni modificaciones de información en la base de datos.

## 2. Solicitud atendida

La pantalla ya mostraba un catálogo con una fila por producto y una columna de existencia total. El requerimiento fue agregar una descarga adicional que permitiera conocer la distribución de esa existencia por bodega.

El reporte utiliza un formato horizontal:

- Cada producto aparece una sola vez.
- Cada bodega activa (`bodega.estado_id = 1`) aparece como una columna.
- Si un producto no tiene existencia en una bodega activa, la celda contiene cero.
- Las columnas se agregan o eliminan automáticamente cuando cambia el estado de las bodegas.

Ejemplo:

| Código | Producto | Bodega A1 | Bodega A3 | Bodega Comayagua | Sala de Venta | Existencia total |
|---:|---|---:|---:|---:|---:|---:|
| 9523 | Lonchera YOLO | 5 | 7 | 15 | 3 | 30 |

## 3. Reglas del reporte Productos por Bodega

### 3.1 Contenido

El archivo contiene las siguientes columnas:

1. Código.
2. Código de barra.
3. Producto.
4. Marca.
5. ISV.
6. Categoría.
7. Subcategoría.
8. Una columna por cada bodega activa, ordenada por nombre.
9. `SIN BODEGA`, únicamente cuando existan movimientos válidos sin ubicación.
10. Existencia total en bodegas activas y sin ubicación.
11. Precio base.

### 3.2 Agrupación

- Cada fila representa un producto.
- Todas las bodegas activas aparecen como columnas, aunque un producto no tenga existencia en ellas.
- Las celdas sin existencia contienen cero.
- Las cantidades de diferentes secciones pertenecientes a la misma bodega se suman.
- Los productos se ordenan por nombre y las columnas de bodega por nombre.
- Si un movimiento no tiene una ubicación de bodega válida, se agrega la columna `SIN BODEGA` para no ocultar existencia.
- Las bodegas inactivas no se muestran ni forman parte de la existencia total del reporte horizontal.

### 3.3 Existencias incluidas

Se conserva la lógica del catálogo original:

- Se incluye la existencia proveniente de compras activas.
- Se incluye la existencia proveniente de ajustes, identificados porque `recibido_bodega.compra_id` es nulo.
- Se excluye la existencia proveniente de compras inactivas.
- Los ajustes con cantidad cero no afectan el resultado.
- Solo se exportan productos que tengan una suma distinta de cero en al menos una bodega activa o en `SIN BODEGA`.

La existencia total se calcula como la suma horizontal de las columnas de bodegas activas y, cuando corresponda, `SIN BODEGA`.

### 3.4 Códigos de barra

La columna **Código de barra** utiliza formato de texto en Excel. Esto evita que Excel:

- Elimine ceros iniciales.
- Convierta códigos largos a notación científica.
- Redondee identificadores numéricos.

### 3.5 Formatos del Excel

- Encabezados en negrita.
- Filtros automáticos en la primera fila.
- Primera fila congelada.
- Existencias con formato de número entero y cero visible cuando no hay existencia.
- Precio base con formato contable en lempiras.
- Columnas ajustadas automáticamente.

## 4. Filtros compartidos

El nuevo Excel respeta exactamente el resultado visible de la búsqueda:

- Búsqueda general de DataTables.
- Filtro de código.
- Filtro de código de barra.
- Filtro de producto.
- Filtro de marca.
- Filtro de ISV.
- Filtro de categoría.
- Filtro de subcategoría.
- Filtro de existencia total.
- Filtro de precio base.

Si no existen filtros activos, descarga el catálogo completo.

Los filtros no se aplican solamente a la página visible. Se ejecutan en el servidor sobre todo el catálogo y después se genera el Excel con todos los productos coincidentes.

## 5. Conservación del Excel original

El botón **Excel** existente se conserva.

Debido a la optimización con paginación del servidor, el exportador nativo de DataTables habría descargado únicamente las filas de la página actual. Para evitar ese cambio de comportamiento, el Excel original también se trasladó a una exportación del servidor.

Ahora:

- **Excel** descarga el catálogo completo que coincida con los filtros.
- **Productos por Bodega** descarga esos mismos productos, desglosados por bodega.
- Ambos botones utilizan las mismas reglas de búsqueda.

## 6. Optimización del catálogo

### 6.1 Problema anterior

El catálogo tenía:

- 8,531 productos.
- 43,165 movimientos en `recibido_bodega`.

La consulta anterior ejecutaba dos subconsultas correlacionadas por cada producto:

1. Una para existencia por compra.
2. Otra para existencia por ajuste.

Después enviaba los 8,531 registros completos al navegador. La búsqueda, ordenamiento y paginación se ejecutaban en el cliente.

Esto causaba:

- Espera prolongada antes de mostrar la primera página.
- Transferencia innecesaria de miles de registros.
- Mayor consumo de memoria en el navegador.
- Búsquedas lentas.
- Riesgo de que el usuario presionara varias veces los botones durante la espera.

### 6.2 Solución aplicada

Se creó una consulta agregada que:

1. Recorre `recibido_bodega` una sola vez.
2. Une `compra` para validar su estado.
3. Agrupa la existencia por producto.
4. Une el resultado agregado al catálogo.

DataTables ahora funciona con:

```text
serverSide: true
processing: true
deferRender: true
searchDelay: 350
```

Esto significa:

- El servidor procesa búsqueda, ordenamiento y paginación.
- El navegador recibe únicamente las filas de la página solicitada.
- La primera página contiene 10 productos, no los 8,531.
- La búsqueda espera 350 milisegundos después de escribir para evitar una petición por cada tecla.

### 6.3 Índices

Se verificaron los índices de:

- `producto`.
- `recibido_bodega`.
- `compra`.

Los índices necesarios para las relaciones principales ya existían. No fue necesario agregar una migración ni cambiar la estructura de la base de datos.

## 7. Pantalla de carga y prevención de doble clic

Ambos botones muestran una pantalla de carga mientras el servidor genera el archivo:

- Overlay de pantalla completa.
- Fondo oscurecido.
- Spinner animado.
- Mensaje específico según el reporte.
- Bloqueo de interacción con la pantalla.
- Botones de exportación deshabilitados.
- Protección mediante una variable de estado que ignora clics repetidos.

Para **Productos por Bodega** se informa que la agrupación puede tardar algunos segundos.

Al finalizar:

- Se inicia la descarga.
- Se libera la URL temporal utilizada por el navegador.
- Se oculta el overlay.
- Se habilitan nuevamente los botones.

Si ocurre un error:

- Se muestra un mensaje mediante SweetAlert.
- Se identifica si falló el catálogo normal o el reporte por bodega.
- La pantalla siempre se desbloquea.

## 8. Flujo técnico

### 8.1 Carga de la tabla

1. El usuario presiona **Cargar catálogo**.
2. DataTables solicita la primera página a:

```text
GET /reporte/reporteria/productos
```

3. Laravel ejecuta la consulta agregada.
4. Yajra DataTables aplica filtros, ordenamiento y paginación.
5. El navegador recibe solamente las filas necesarias.

### 8.2 Excel del catálogo

1. El usuario aplica opcionalmente filtros.
2. Presiona **Excel**.
3. Se muestra el overlay.
4. El navegador envía la búsqueda general y los nueve filtros a:

```text
POST /reporte/reporteria/productos-exportar
```

5. El servidor vuelve a aplicar los filtros sobre todo el catálogo.
6. Se genera `CATALOGO_PRODUCTOS_YYYY-MM-DD_HH-mm-ss.xlsx`.
7. El navegador descarga el archivo y oculta el overlay.

### 8.3 Excel por bodega

1. El usuario aplica opcionalmente filtros.
2. Presiona **Productos por Bodega**.
3. Se muestra el overlay.
4. El navegador envía los mismos filtros a:

```text
POST /reporte/reporteria/productos-por-bodega
```

5. El servidor obtiene los IDs de todos los productos coincidentes.
6. El exportador obtiene todas las bodegas activas y convierte sus existencias en columnas.
7. Se genera `Productos_por_Bodega_YYYY-MM-DD_HH-mm-ss.xlsx`.
8. El navegador descarga el archivo y oculta el overlay.

## 9. Archivos creados

### `app/Services/Reportes/CatalogoProductosService.php`

Responsabilidades:

- Construir la consulta optimizada del catálogo.
- Agregar la existencia una sola vez.
- Definir las nueve columnas filtrables.
- Aplicar búsqueda general.
- Aplicar filtros individuales.
- Normalizar búsquedas numéricas con comas o prefijo de lempiras.

### `app/Exports/CatalogoProductosExport.php`

Responsabilidades:

- Generar el Excel original desde el servidor.
- Mantener todas las filas filtradas, no solo la página visible.
- Preservar códigos de barra.
- Aplicar formatos y filtros de Excel.

### `app/Exports/ProductosPorBodegaExport.php`

Responsabilidades:

- Generar una fila por producto.
- Crear dinámicamente una columna por cada bodega activa.
- Colocar cero cuando un producto no tenga existencia en una bodega.
- Aplicar las reglas de compras activas y ajustes.
- Excluir bodegas inactivas del reporte horizontal.
- Incluir existencia de bodega y existencia total.
- Dar formato al archivo.

### `tests/Feature/ProductosPorBodegaExportTest.php`

Pruebas incluidas:

- Conversión de las bodegas activas a columnas.
- Una sola fila por producto.
- Cero para bodegas activas sin existencia.
- Exclusión de bodegas inactivas.
- Suma de compras activas y ajustes.
- Exclusión de compras inactivas.
- Exclusión de cantidades cero.
- Existencia total repetida correctamente.
- Respeto de los productos filtrados.
- Consulta optimizada del catálogo.
- Búsqueda general y filtros por columna.

### `SOLUCIÓN GLPI-380.md`

Documento integral de la solución.

## 10. Archivos modificados

### `app/Livewire/Reportes/Reporteria.php`

Cambios:

- Sustitución de la consulta correlacionada del catálogo.
- Integración con `CatalogoProductosService`.
- DataTables del lado del servidor.
- Método para exportar el catálogo original.
- Método para exportar productos por bodega.
- Validación de búsquedas y filtros recibidos.
- Rechazo explícito cuando no existen productos coincidentes.

### `resources/views/livewire/reportes/reporteria.blade.php`

Cambios:

- DataTables en modo servidor.
- Idioma local de DataTables.
- Búsqueda con espera de 350 milisegundos.
- Botón **Productos por Bodega**.
- Conversión del botón **Excel** a descarga backend.
- Envío de búsqueda general y filtros por columna.
- Descarga de respuestas binarias.
- Formato visual de existencia total.
- Overlay de pantalla completa.
- Spinner animado.
- Desactivación temporal de botones.
- Prevención de clics duplicados.
- Mensajes de error diferenciados.

### `routes/web.php`

Rutas agregadas:

```text
POST /reporte/reporteria/productos-exportar
POST /reporte/reporteria/productos-por-bodega
```

La ruta existente optimizada se conserva:

```text
GET /reporte/reporteria/productos
```

## 11. Validaciones realizadas

### Pruebas automatizadas

Resultado:

```text
2 pruebas aprobadas
9 aserciones aprobadas
```

### Sintaxis

Se validó la sintaxis PHP de:

- Servicio del catálogo.
- Exportador del catálogo.
- Exportador por bodega.
- Componente Reporteria.
- Rutas.
- Pruebas.

### Validación de Blade

Las plantillas Blade se compilaron correctamente mediante:

```text
php artisan view:cache
```

### Validación contra `profac_app`

Primera página:

```text
Total de productos: 8,531
Filas recibidas: 10
Tiempo aproximado: 289 ms
```

Excel completo del catálogo:

```text
Productos: 8,531
Tamaño aproximado: 523 KB
Tiempo aproximado: 4.85 segundos
Archivo válido: sí
```

Excel completo por bodega:

```text
Tamaño aproximado: 820 KB
Tiempo aproximado: 11.4 segundos
Archivo válido: sí
```

Los archivos de validación fueron eliminados al finalizar.

## 12. Rutas verificadas

```text
GET|HEAD /reporte/reporteria/productos
POST     /reporte/reporteria/productos-exportar
POST     /reporte/reporteria/productos-por-bodega
```

## 13. Guía de uso

1. Ingresar a `/reporte/reporteria`.
2. Ubicar **Catálogo de productos en existencia**.
3. Presionar **Cargar catálogo**.
4. Aplicar búsqueda general o filtros por columna, si se necesitan.
5. Presionar:
   - **Excel** para el catálogo normal.
   - **Productos por Bodega** para el desglose de inventario.
6. Esperar a que desaparezca la pantalla de carga.
7. Abrir el archivo descargado.

## 14. Guía de soporte

### La tabla no muestra resultados

Revisar:

1. La respuesta de `GET /reporte/reporteria/productos`.
2. Los filtros individuales en la segunda fila del encabezado.
3. La búsqueda general.
4. Que las tablas `producto`, `marca`, `sub_categoria` y `categoria_producto` tengan las relaciones esperadas.

### El total no coincide con una bodega

La columna **Existencia total** corresponde a todas las bodegas. Debe compararse contra la suma de todas las filas del mismo producto, no contra una sola fila.

Revisar:

1. `recibido_bodega.producto_id`.
2. `recibido_bodega.cantidad_disponible`.
3. `recibido_bodega.compra_id`.
4. `compra.estado_compra_id`.
5. La relación `seccion → segmento → bodega`.

### El Excel no inicia la descarga

Revisar:

1. La respuesta de la ruta POST correspondiente.
2. La sesión y permisos del usuario.
3. El token CSRF configurado para Axios.
4. Los logs de Laravel.
5. Memoria y tiempo máximo de PHP para exportaciones completas.

La pantalla debe desbloquearse incluso cuando la petición falle.

## 15. Alcance excluido

GLPI-380 no:

- Modifica cantidades de inventario.
- Crea o corrige movimientos de bodega.
- Cambia el estado de compras.
- Agrega tablas o columnas.
- Ejecuta migraciones.
- Cambia la lógica de otros reportes de la pantalla.
- Modifica el reporte de ventas por fecha.
- Modifica el reporte de clientes.
- Exporta combinaciones producto+bodega cuya existencia neta sea cero.

## 16. Resultado final

La pantalla ahora permite:

- Consultar el catálogo con respuesta paginada y rápida.
- Buscar sin cargar miles de filas en el navegador.
- Descargar el catálogo original completo.
- Descargar el inventario desglosado por bodega.
- Aplicar los mismos filtros a ambos Excel.
- Conservar códigos de barra correctamente.
- Evitar descargas duplicadas mediante bloqueo visual y spinner.

La solución fue implementada sin modificar la estructura ni los datos de la base.
