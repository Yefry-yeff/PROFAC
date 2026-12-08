# Análisis funcional: descuento de comisiones por mora global

## 1. Objetivo

Definir el comportamiento funcional para calcular y aplicar una penalización mensual a la comisión de los asesores comerciales responsables de facturas vencidas con saldo pendiente.

La penalización será equivalente al **1% del saldo pendiente vencido** atribuido al asesor comercial registrado en cada factura.

Este documento consolida las reglas confirmadas durante el análisis. No representa una implementación técnica definitiva.

---

## 2. Conceptos principales

### 2.1. Mora del período

Para este proceso, la "mora del mes" no corresponde únicamente a las facturas que se vencieron durante ese mes.

Corresponde a:

> Toda la cartera vencida que conserve saldo pendiente a la fecha de corte del cierre mensual.

Por ejemplo, para un cierre con fecha de corte 31 de diciembre de 2026, se deben considerar todas las facturas que:

- estén activas;
- estén vencidas al 31 de diciembre de 2026;
- tengan saldo pendiente mayor que cero;
- pertenezcan a un asesor comercial identificable;
- no estén afectadas por una exclusión vigente.

### 2.2. Mora global

La mora global incluye todas las facturas vencidas históricas con saldo pendiente. No existe una fecha general de inicio para excluir deuda antigua.

La fecha del 1 de diciembre de 2026 se utilizará únicamente para controlar una decisión inicial sobre la incorporación de la cartera histórica.

### 2.3. Asesor responsable

El responsable siempre será el asesor comercial almacenado en:

```text
factura.vendedor
```

No se debe utilizar el vendedor actual del cliente para reasignar deuda histórica.

Si un cliente cambia de asesor, la mora de una factura anterior continúa atribuida al asesor que realizó esa venta.

---

## 3. Base y fórmula del cálculo

El 1% se calculará sobre el **saldo total pendiente de la factura** al momento del corte.

No se calculará sobre:

- el subtotal sin impuestos;
- el total original si ya existen abonos;
- la comisión producida por la factura;
- el saldo original ignorando pagos, notas o ajustes válidos.

Fórmula:

```text
penalización mensual = saldo pendiente vencido × 1%
```

Ejemplo:

```text
Total original de factura:   L 100,000
Abonos recibidos:            L  40,000
Saldo pendiente:             L  60,000
Penalización del período:    L     600
```

El saldo utilizado deberá quedar congelado en un snapshot del cierre para que movimientos posteriores no alteren el resultado histórico.

---

## 4. Penalización recurrente

La penalización se calculará nuevamente en cada cierre mientras la factura continúe vencida y con saldo pendiente.

Ejemplo:

| Período | Saldo pendiente al corte | Penalización del período |
|---|---:|---:|
| Diciembre | L 60,000 | L 600 |
| Enero | L 60,000 | L 600 |
| Febrero | L 30,000 | L 300 |

Que una factura haya generado penalización en un período anterior no impide que vuelva a generarla.

La protección contra duplicados debe impedir que una misma factura sea penalizada más de una vez dentro del mismo período y para el mismo asesor.

La identificación conceptual sería:

```text
factura + asesor + período
```

---

## 5. Cartera histórica inicial

### 5.1. Universo histórico

La carga histórica inicial estará compuesta por facturas con:

```text
fecha_emision < 2026-12-01
```

Además, para ser consideradas en la mora, deberán:

- estar activas;
- estar vencidas;
- tener saldo pendiente mayor que cero.

La fecha de emisión anterior al corte no significa automáticamente que una factura esté vencida. La fecha de vencimiento siempre deberá evaluarse.

### 5.2. Decisión extraordinaria

La persona autorizada deberá tomar una decisión inicial sobre todo ese universo:

```text
¿Incorporar la cartera histórica anterior al 01/12/2026
al cálculo de penalización por mora?
```

Las respuestas posibles serán:

- incorporar la cartera histórica;
- no incorporar la cartera histórica.

La decisión debe registrar:

- usuario que decidió;
- fecha y hora;
- fecha de corte utilizada;
- cantidad de facturas evaluadas;
- saldo vencido total;
- penalización potencial;
- decisión;
- observación.

### 5.3. Si se incorpora la cartera histórica

Las facturas históricas pasarán a la política normal.

Mientras continúen vencidas y con saldo pendiente, producirán nuevamente el 1% en cada cierre mensual.

La decisión no deberá preguntarse nuevamente en todos los cierres.

### 5.4. Si no se incorpora la cartera histórica

Las facturas deberán conservarse identificadas como cartera histórica no incorporada. No deberán eliminarse ni ocultarse de la auditoría.

Si posteriormente la empresa decide incorporarlas, se requerirá una nueva autorización extraordinaria que registre:

- decisión anterior;
- nueva decisión;
- fecha efectiva de incorporación;
- usuario autorizador;
- motivo.

No se generarán penalizaciones retroactivas automáticamente, salvo una instrucción expresa del negocio.

### 5.5. Configuración del corte

El 01/12/2026 corresponde a la carga inicial, pero el negocio podría ampliar o modificar este corte.

Por ello, la fecha no deberá quedar fija en el código. Deberá manejarse como una configuración auditada.

---

## 6. Facturas posteriores al corte inicial

Las facturas con:

```text
fecha_emision >= 2026-12-01
```

entrarán automáticamente al cálculo cuando:

- estén activas;
- estén vencidas;
- tengan saldo pendiente;
- no posean una exclusión aplicable.

Para este universo no existirá una decisión general mensual de aplicar o no aplicar la mora.

La política será obligatoria. La persona encargada solamente podrá registrar exclusiones justificadas sobre clientes o facturas específicas.

---

## 7. Exclusiones

Se permitirá excluir:

- una factura individual;
- todas las facturas de un cliente.

### 7.1. Exclusión del período

La factura o cliente no generará penalización en un cierre específico.

Si continúa en mora, volverá a evaluarse en el siguiente período.

Ejemplo:

```text
Excluida en diciembre
Evaluada nuevamente en enero
```

### 7.2. Exclusión global

La factura o cliente dejará de generar penalizaciones en períodos futuros hasta que la exclusión sea revocada.

Una exclusión global no deberá borrar penalizaciones aplicadas antes de su vigencia.

### 7.3. Información obligatoria

Cada exclusión deberá registrar:

- alcance: factura o cliente;
- modalidad: período o global;
- período afectado, cuando corresponda;
- motivo obligatorio;
- usuario que autorizó;
- fecha y hora;
- saldo excluido;
- penalización excluida;
- estado de la exclusión;
- usuario y fecha de revocación, si aplica;
- motivo de revocación.

### 7.4. Presentación en el cierre

El resumen deberá distinguir:

```text
Penalización calculada antes de exclusiones
- Penalización excluida
= Penalización autorizada
```

Ejemplo:

```text
Mora total calculada:          L 5,000
Exclusiones autorizadas:       L 1,200
Mora finalmente autorizada:    L 3,800
```

---

## 8. Asesores inactivos

La mora debe calcularse y registrarse aun cuando el asesor:

- esté inactivo;
- ya no trabaje en la empresa;
- no tenga comisión durante el período.

La deuda no deberá reasignarse automáticamente a otro asesor.

La pantalla deberá mostrar claramente su estado:

```text
Juan Pérez - INACTIVO
Mora calculada:       L 2,500
Comisión disponible: L     0
Deuda acumulada:      L 2,500
```

El proceso afecta exclusivamente al asesor comercial. No deberá descontarse a:

- facturadores;
- teleasesores;
- gestores de entrega;
- otros participantes de la comisión.

---

## 9. Aplicación contra la comisión

La penalización puede superar la comisión generada por el asesor durante el período.

La comisión neta pagable no deberá quedar negativa. El excedente se registrará como deuda acumulada del asesor hacia la empresa.

### 9.1. Fórmula

```text
total_por_descontar =
    deuda_pendiente_anterior
    + penalización_nueva_autorizada

descuento_aplicado =
    mínimo(comisión_bruta, total_por_descontar)

comisión_neta =
    comisión_bruta - descuento_aplicado

deuda_pendiente_siguiente =
    total_por_descontar - descuento_aplicado
```

### 9.2. Ejemplo

```text
Comisión bruta del mes:                 L   500
Penalización nueva autorizada:          L 1,000
Deuda pendiente anterior:               L   200
Total por descontar:                    L 1,200

Descuento aplicado este mes:            L   500
Comisión neta pagable:                  L     0
Deuda para el siguiente período:        L   700
```

En el siguiente cierre, la deuda anterior se sumará a la nueva penalización recurrente:

```text
Comisión bruta:                         L 2,000
Deuda pendiente anterior:               L   700
Penalización nueva autorizada:          L   800
Total por descontar:                    L 1,500
Descuento aplicado:                     L 1,500
Comisión neta pagable:                  L   500
Deuda para el siguiente período:        L     0
```

---

## 10. Presentación y conciliación del cierre

El cierre debe guardar los componentes por separado.

No deberá sobrescribirse únicamente la comisión acumulada porque se perdería la explicación del descuento.

Resumen recomendado:

```text
Comisión bruta
Penalización calculada del período
Penalización excluida
Penalización autorizada
Deuda pendiente anterior
Total por descontar
Descuento aplicado
Comisión neta pagable
Deuda trasladada al siguiente período
```

Ejemplo:

```text
Comisión bruta:                         L 10,000
Penalización calculada:                 L  2,000
Penalización excluida:                  L    500
Penalización autorizada:                L  1,500
Deuda pendiente anterior:               L    500
Total por descontar:                    L  2,000
Descuento aplicado:                     L  2,000
Comisión neta pagable:                  L  8,000
Deuda para el siguiente período:        L      0
```

---

## 11. Flujo mensual propuesto

### Paso 1. Definir el corte

Seleccionar el período y la fecha exacta de corte.

### Paso 2. Generar snapshot

Obtener todas las facturas activas, vencidas y con saldo pendiente.

El snapshot deberá congelar:

- factura;
- cliente;
- asesor histórico;
- estado activo o inactivo del asesor;
- fecha de emisión;
- fecha de vencimiento;
- días de mora;
- saldo pendiente;
- porcentaje;
- penalización calculada.

### Paso 3. Clasificar

Agrupar:

```text
Asesor
  Cliente
    Facturas
```

Identificar además:

- cartera histórica incorporada;
- cartera histórica no incorporada;
- cartera corriente;
- exclusiones del período;
- exclusiones globales;
- asesores activos;
- asesores inactivos.

### Paso 4. Calcular

Aplicar el 1% al saldo pendiente de cada factura elegible.

### Paso 5. Revisar exclusiones

Permitir exclusiones por factura o cliente, con alcance de período o global.

### Paso 6. Consolidar por asesor

Sumar:

- penalización autorizada del período;
- deuda pendiente anterior.

### Paso 7. Aplicar contra la comisión

Descontar hasta el monto de la comisión bruta disponible y trasladar cualquier excedente.

### Paso 8. Conciliar

Guardar el resumen, detalle, decisiones, exclusiones y deuda trasladada.

---

## 12. Modificaciones posteriores al cierre

Un cierre conciliado no deberá editarse directamente.

Cualquier corrección deberá quedar registrada como una nueva operación auditada.

### 12.1. Antes de que la comisión sea pagada

Podrá permitirse la reapertura controlada del período, requiriendo:

- permiso especial;
- motivo obligatorio;
- snapshot del cierre anterior;
- nueva versión del cálculo;
- nueva autorización;
- conservación de ambas versiones.

### 12.2. Después de que la comisión sea pagada

El cierre original no deberá modificarse.

La corrección se aplicará como un ajuste en un período posterior.

Ejemplo:

```text
Tipo de ajuste:       reversión de penalización
Período de origen:    diciembre 2026
Monto:                L 500
Período de aplicación: enero 2027
Motivo:               exclusión autorizada posteriormente
```

### 12.3. Regla recomendada

- Antes del pago: reapertura controlada.
- Después del pago: ajuste en un período posterior.
- Nunca eliminar registros históricos.
- Nunca sustituir silenciosamente una autorización.

---

## 13. Auditoría requerida

El proceso debe conservar trazabilidad de:

- período;
- fecha de corte;
- porcentaje aplicado;
- factura;
- cliente;
- asesor responsable;
- estado activo o inactivo del asesor;
- saldo usado como base;
- penalización calculada;
- exclusiones;
- penalización autorizada;
- deuda anterior;
- descuento aplicado;
- deuda trasladada;
- usuario que generó;
- usuario que autorizó;
- usuario que excluyó;
- usuario que reabrió o ajustó;
- fechas y observaciones;
- versiones del cierre.

El detalle deberá almacenarse de manera estructurada. No es recomendable depender únicamente de un resumen JSON para los reportes y la auditoría.

---

## 14. Relación con el sistema actual

El sistema ya dispone de elementos que pueden servir como base:

- `factura.vendedor` conserva al asesor responsable de la venta;
- existe información de saldo pendiente en cuentas por cobrar;
- existe conciliación y reapertura de períodos de comisión;
- existen snapshots y logs de cierres;
- existe un mecanismo de retención por mora.

Sin embargo, la retención por mora existente no representa esta nueva política.

La retención actual:

- se aplica durante el procesamiento de pagos;
- trabaja factura por factura;
- puede afectar diferentes roles;
- calcula la reducción sobre la comisión generada;
- utiliza períodos de gracia configurables.

La nueva política:

- se calcula en cada cierre mensual;
- utiliza toda la cartera vencida pendiente;
- afecta exclusivamente al asesor comercial;
- calcula el 1% sobre el saldo pendiente;
- puede generar deuda acumulada del asesor;
- admite exclusiones del período y globales.

Por lo tanto, ambos conceptos deben mantenerse separados funcional y contablemente, aunque compartan información de facturas, saldos y comisiones.

---

## 15. Decisiones confirmadas

1. El porcentaje será 1%.
2. La base será el saldo total pendiente vencido.
3. La penalización se calculará nuevamente cada mes.
4. La mora del mes será toda la mora existente al cierre.
5. La mora global incluirá todas las facturas vencidas.
6. El responsable será siempre `factura.vendedor`.
7. El descuento afectará únicamente al asesor comercial.
8. Los asesores inactivos conservarán su deuda y deberán identificarse en pantalla.
9. El descuento podrá superar la comisión.
10. La comisión neta pagable no será negativa.
11. El excedente se acumulará como deuda para períodos posteriores.
12. Podrán excluirse facturas y clientes.
13. Las exclusiones podrán ser del período o globales.
14. El corte del 01/12/2026 controlará la incorporación inicial de cartera histórica.
15. Las facturas posteriores al corte entrarán automáticamente al cálculo cuando estén vencidas.
16. Los cierres conciliados no deberán editarse directamente.

---

## 16. Decisiones pendientes

Antes de implementar todavía deberá confirmarse:

1. Si el cálculo monetario se redondeará por factura, cliente o asesor.
2. Qué efectos tendrán las notas de crédito registradas después de un cierre.
3. Cuándo una comisión se considerará pagada y ya no podrá reabrirse.
4. Qué roles o permisos podrán:
   - autorizar la carga histórica;
   - registrar exclusiones;
   - revocar exclusiones globales;
   - reabrir cierres;
   - registrar ajustes posteriores.
5. Cómo se gestionará una deuda de un asesor inactivo que no volverá a generar comisiones.
6. Si una exclusión global por cliente afectará:
   - únicamente facturas existentes;
   - también todas las facturas futuras del cliente.
7. Si las inclusiones posteriores de cartera histórica producirán penalización solamente desde la fecha de incorporación o permitirán una carga retroactiva autorizada.
8. Si el porcentaje del 1% será fijo o deberá quedar configurable y versionado.

---

## 17. Criterios funcionales mínimos de aceptación

La funcionalidad se considerará correcta cuando:

1. Una factura vencida con saldo pendiente genere el 1% en cada cierre.
2. Un abono reduzca la base del siguiente período.
3. Una factura pagada deje de generar penalización.
4. El cálculo se atribuya al vendedor almacenado en la factura.
5. Un asesor inactivo continúe apareciendo con su deuda.
6. Una exclusión del período afecte solamente ese cierre.
7. Una exclusión global permanezca vigente hasta su revocación.
8. La cartera histórica requiera la decisión inicial definida.
9. La cartera posterior al corte ingrese automáticamente cuando se vuelva morosa.
10. El descuento aplicado nunca supere la comisión disponible.
11. El excedente se traslade al siguiente período.
12. El cierre muestre comisión bruta, descuento, comisión neta y deuda trasladada por separado.
13. Una ejecución repetida del mismo cierre no duplique la penalización.
14. Una corrección posterior deje evidencia y no elimine el cierre original.

---

## 18. Decisión de integración con Proyecciones

La nueva funcionalidad se desarrollará a partir de la pantalla y los cálculos de **Proyecciones**.

La proyección actual y la mora global representan universos diferentes:

```text
PROYECCIÓN DE COMISIÓN
Facturas pagadas o cerradas dentro del rango
        ↓
Comisión proyectada

MORA GLOBAL
Facturas vencidas y todavía pendientes a la fecha de corte
        ↓
Penalización proyectada
```

Los cálculos actuales no deberán modificarse. La mora global se calculará como una capa separada y ambos resultados se unirán únicamente al consolidar por:

```text
asesor_id
```

No se distribuirá la mora global entre las líneas de producto de la proyección porque:

- una factura puede tener múltiples productos;
- una factura puede repetirse por rol;
- la mora corresponde al saldo de la factura;
- la deuda anterior corresponde al asesor;
- distribuirla por producto podría duplicar el descuento.

La regla de integración será:

```text
resultado_comisiones_existente =
    ejecutar proyección actual sin modificar sus fórmulas

resultado_mora_global =
    consultar cartera vencida al corte
    agrupar por factura.vendedor
    calcular saldo pendiente × 1%
    aplicar exclusiones
    sumar deuda anterior

resultado_final =
    consolidar ambos resultados por asesor_id
```

---

## 19. Alcance de la pantalla

La pantalla actual se convertirá en:

```text
Proyección y Cierre de Comisiones
```

Visualmente quedará una única sección principal basada en Proyecciones. Dentro de ella existirán las siguientes subpestañas:

1. Resumen.
2. Comisiones proyectadas.
3. Mora global.
4. Exclusiones.
5. Cierre del período.

Las funciones existentes que continúen siendo necesarias no se eliminarán. Se reorganizarán dentro de las nuevas subpestañas:

- la funcionalidad de Nómina se integrará en Comisiones proyectadas;
- las comisiones conciliadas se consultarán desde Cierre del período;
- el detalle por actor podrá quedar dentro de Comisiones proyectadas;
- la auditoría se trasladará al historial del cierre.

---

## 20. Restricción sobre la Nómina Proyectada

El formato actual del documento de **Nómina Proyectada no será modificado**.

El botón y el archivo actual deberán conservar:

- las mismas hojas;
- las mismas columnas;
- el mismo orden;
- el mismo formato;
- las mismas fórmulas actuales.

Por ahora no se agregarán al documento existente:

- deuda anterior;
- mora global;
- exclusiones nuevas;
- descuento global aplicado;
- deuda siguiente.

La mora global se manejará dentro del sistema y del proceso de cierre. Si se necesitan documentos adicionales, se generarán como exportaciones separadas.

---

## 21. Encabezado y filtros compartidos

La parte superior de la pantalla tendrá filtros comunes:

```text
Período de comisión
Fecha de inicio
Fecha de fin
Fecha de corte de mora
Usuario
Rol para calcular
Estado de la proyección
```

La fecha de corte de mora podrá tomar inicialmente la fecha final seleccionada, pero ambos conceptos deben mantenerse separados:

- el rango de fechas controla la proyección de comisión;
- la fecha de corte determina la fotografía de la cartera vencida.

El selector actual de usuario activo no es suficiente para la mora. La pantalla deberá permitir:

```text
Todos los asesores
Asesores activos
Asesores inactivos
Asesor específico
```

La mora global se aplicará únicamente al asesor comercial. Si se proyectan todos los roles:

- la comisión se calculará normalmente para todos;
- la mora se descontará únicamente al asesor;
- el resumen deberá distinguir comisiones de asesores y de otros roles.

Acciones iniciales:

```text
Generar proyección
Limpiar
```

Acciones posteriores:

```text
Guardar borrador
Actualizar proyección
Preparar cierre
```

---

## 22. Estados de la proyección

La pantalla deberá mostrar siempre el estado actual:

```text
SIMULACIÓN
BORRADOR
EN REVISIÓN
LISTA PARA CIERRE
CERRADA
REABIERTA
ANULADA
```

### 22.1. Simulación

- puede utilizar cualquier rango o filtro;
- no genera deuda oficial;
- no modifica comisiones;
- no puede cerrar el período directamente.

### 22.2. Borrador

- guarda un snapshot inicial;
- permite actualizar datos;
- permite gestionar exclusiones;
- conserva versiones o historial de cambios.

### 22.3. En revisión

- representa una versión enviada para validación;
- no debe cambiar silenciosamente;
- cualquier actualización debe regresar a borrador o crear una nueva versión.

### 22.4. Lista para cierre

- todas las validaciones están resueltas;
- la versión se encuentra congelada;
- no se permiten cambios sin devolverla a revisión o borrador.

### 22.5. Cerrada

- el resultado ya fue aplicado al período;
- se registraron movimientos de penalización y deuda;
- una segunda ejecución no puede duplicar valores.

### 22.6. Reabierta o anulada

- conserva el cierre original;
- registra contramovimientos;
- crea una nueva versión para correcciones.

---

## 23. Subpestaña Resumen

Será la primera vista después de generar la proyección.

### 23.1. Indicadores generales

Mostrará:

```text
Comisión total proyectada
Retención por pago tardío actual
Comisión disponible
Saldo global vencido
Penalización global del 1%
Penalización excluida
Penalización autorizada
Deuda anterior
Descuento proyectado
Comisión neta proyectada
Deuda trasladable
```

La retención actual debe distinguirse visualmente de la nueva regla:

```text
Retención por pago tardío
Penalización por cartera vencida global
```

### 23.2. Estado del período

Ejemplo:

```text
Período:              diciembre 2026
Fecha de corte:       31/12/2026
Estado:               Borrador
Asesores incluidos:   35
Facturas comisión:    420
Facturas en mora:     180
Exclusiones:          12
```

### 23.3. Alertas

Ejemplos:

```text
3 asesores inactivos tienen deuda.
5 facturas no tienen vendedor asignado.
2 exclusiones globales están pendientes de autorización.
La cartera histórica todavía no ha sido decidida.
La proyección cambió después de recibir nuevos pagos.
```

### 23.4. Consolidado por asesor

Columnas recomendadas:

| Asesor | Estado | Comisión bruta | Retención actual | Comisión disponible | Mora vencida | Penalización nueva | Exclusiones | Deuda anterior | Descuento aplicable | Comisión neta | Deuda siguiente |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|

El consolidado debe incluir:

- asesores con comisión y mora;
- asesores con comisión sin mora;
- asesores con mora sin comisión;
- asesores inactivos con mora.

---

## 24. Subpestaña Comisiones proyectadas

Esta sección conservará el comportamiento actual:

- filtros;
- detalle por factura;
- detalle por producto;
- escalas;
- roles;
- usuarios;
- comisión bruta;
- retención por pago tardío actual;
- comisión neta actual;
- política anterior;
- facturas técnicamente excluidas;
- exportaciones existentes;
- Nómina Proyectada sin cambios.

Cada comisión podrá tener un estado interno:

```text
Incluida
Excluida técnicamente
Excluida manualmente
Pendiente de revisión
```

Las exclusiones nuevas de mora no deben confundirse con las facturas que ya son técnicamente no comisionables.

---

## 25. Subpestaña Mora global

Mostrará la cartera vencida agrupada:

```text
Asesor
  Cliente
    Facturas
```

Columnas recomendadas:

| Asesor | Estado | Cliente | Factura | Emisión | Vencimiento | Días de mora | Saldo | 1% | Estado |
|---|---|---|---|---|---|---:|---:|---:|---|

Filtros internos:

```text
Asesor activo o inactivo
Cliente
Factura
Rango de días de mora
Cartera histórica o corriente
Incluidas o excluidas
Con o sin comisión disponible
```

Acciones por factura:

```text
Ver detalle
Excluir del período
Excluir globalmente
Ver historial de penalizaciones
Ver historial de exclusiones
```

Acciones por cliente:

```text
Excluir cliente del período
Excluir cliente globalmente
Ver todas sus facturas vencidas
```

### 25.1. Banner de cartera histórica

Mientras la decisión inicial esté pendiente:

```text
CARTERA HISTÓRICA PENDIENTE DE DECISIÓN

Facturas emitidas antes del 01/12/2026
Facturas actualmente vencidas
Saldo vencido
Penalización potencial mensual

Revisar cartera histórica
```

Después de la decisión solamente se mostrará el estado y su auditoría.

---

## 26. Subpestaña Exclusiones

Secciones:

```text
Exclusiones del período
Exclusiones globales
Exclusiones revocadas
Solicitudes pendientes
```

Acciones:

```text
Excluir factura
Excluir cliente
Revocar exclusión global
Ver historial
```

El formulario deberá indicar:

```text
Tipo:
- Solo período actual
- Global hasta revocación

Alcance:
- Factura
- Cliente

Si es cliente global:
- Solo facturas existentes
- Facturas existentes y futuras

Motivo obligatorio
Observación adicional
```

Antes de confirmar mostrará:

```text
Saldo afectado
Penalización excluida
Cantidad de facturas
```

---

## 27. Subpestaña Cierre del período

El cierre deberá realizarse a partir de las comisiones incluidas en la versión oficial de Proyecciones.

No deberá volver a calcular todo de forma independiente.

Flujo:

```text
Generar proyección
        ↓
Revisar comisiones incluidas
        ↓
Calcular mora global
        ↓
Aplicar exclusiones
        ↓
Consolidar por asesor
        ↓
Congelar snapshot oficial
        ↓
Cerrar exactamente esa versión
```

### 27.1. Información del cierre

```text
Período
Versión de proyección
Estado
Fecha de generación
Fecha de actualización
Generado por
Revisado por
Autorizado por
Cerrado por
```

### 27.2. Totales

```text
Comisión bruta
Retención actual
Comisión disponible
Penalización global
Exclusiones
Deuda anterior
Descuento aplicado
Comisión neta
Deuda trasladada
```

### 27.3. Validaciones

```text
Proyección oficial generada
Cartera histórica resuelta
Exclusiones autorizadas
Sin facturas pendientes de revisión
Sin cambios posteriores al snapshot
Asesores inactivos revisados
Deuda anterior conciliada
```

### 27.4. Acciones

Antes del cierre:

```text
Guardar borrador
Enviar a revisión
Actualizar proyección
Preparar cierre
Cerrar período
```

Después del cierre:

```text
Ver cierre
Exportar detalle
Solicitar reapertura
```

---

## 28. Regla de cierres oficiales

Los filtros podrán utilizarse libremente para simulaciones.

Para un cierre mensual completo se deberá exigir:

```text
Mes completo
Todos los usuarios aplicables
Todos los roles comisionables
Fecha de corte válida
Sin alertas críticas
Cartera histórica resuelta
Exclusiones resueltas
```

Esto evita cerrar accidentalmente un período mientras la pantalla está filtrada por un asesor o rol.

Si se necesitan cierres parciales, deberán crearse explícitamente como cierres parciales con un alcance registrado.

---

## 29. Control de cambios entre proyección y cierre

Antes de cerrar se comparará el snapshot con los datos actuales.

Cambios que deben detectarse:

- nuevos pagos;
- cambios de saldo;
- notas de crédito;
- facturas anuladas;
- nuevas comisiones;
- comisiones revertidas;
- cambios de asesor;
- nuevas exclusiones;
- exclusiones revocadas.

Si existen diferencias:

```text
La proyección cambió desde su última revisión.

3 facturas fueron pagadas.
1 factura recibió nota de crédito.
2 nuevas comisiones fueron generadas.
El saldo de mora disminuyó L 12,000.
```

Acciones:

```text
Ver cambios
Actualizar borrador
```

No se permitirá cerrar silenciosamente una versión desactualizada.

---

## 30. Exportaciones adicionales

Las exportaciones actuales se conservarán.

Podrán agregarse documentos separados:

1. Resumen de impacto de mora.
2. Detalle por asesor.
3. Detalle por cliente.
4. Detalle por factura.
5. Exclusiones.
6. Deuda acumulada.
7. Asesores inactivos.
8. Auditoría del cierre.

Estas exportaciones no modificarán el documento actual de Nómina Proyectada.

---

## 31. Plan de implementación

La implementación deberá realizarse en fases para proteger el comportamiento existente.

### Fase 0. Confirmar reglas pendientes

Confirmar:

1. Redondeo por factura, cliente o asesor. Recomendación: redondear a dos decimales por factura y luego sumar.
2. Tratamiento de notas de crédito posteriores.
3. Momento en que una comisión se considera pagada.
4. Alcance de exclusiones globales de clientes.
5. Porcentaje fijo o configurable.
6. Gestión administrativa de deuda de asesores inactivos.

### Fase 1. Proteger la proyección actual

1. Documentar resultados reales.
2. Crear casos de regresión para:
   - asesor;
   - teleasesor;
   - gestor;
   - política anterior;
   - facturas excluidas;
   - retención actual;
   - devoluciones;
   - notas de crédito.
3. Verificar los totales actuales.
4. Conservar una muestra del Excel de Nómina Proyectada.
5. Confirmar que los cálculos actuales no cambian.

### Fase 2. Crear estructura de datos

Crear, conceptualmente, las siguientes estructuras:

#### Configuración

```text
comision_mora_configuracion
```

Para:

- porcentaje;
- corte histórico;
- vigencia;
- versión;
- usuario;
- observación.

#### Decisión histórica

```text
comision_mora_historica_decision
```

Para:

- corte;
- universo evaluado;
- saldo;
- penalización potencial;
- decisión;
- usuario;
- fecha;
- observación.

#### Cabecera de proyección oficial

```text
comision_proyeccion_periodo
```

Para:

- período;
- rango;
- corte;
- estado;
- versión;
- totales;
- usuarios responsables;
- fechas.

#### Snapshot de comisiones

```text
comision_proyeccion_detalle
```

Para:

- usuario;
- rol;
- factura;
- comisión;
- retención actual;
- estado de inclusión;
- referencia original.

#### Snapshot de mora

```text
comision_mora_detalle
```

Para:

- factura;
- cliente;
- asesor;
- estado del asesor;
- fechas;
- saldo;
- días;
- porcentaje;
- penalización;
- cartera histórica o corriente;
- exclusión;
- penalización autorizada.

Restricción de unicidad:

```text
proyección + factura + asesor
```

#### Exclusiones

```text
comision_mora_exclusion
```

Para:

- alcance;
- modalidad;
- período;
- factura o cliente;
- facturas futuras;
- vigencia;
- estado;
- autorización;
- revocación.

#### Cuenta corriente del asesor

```text
comision_asesor_deuda_movimiento
```

Tipos de movimiento:

```text
penalización
descuento aplicado
ajuste
reversión
pago administrativo
```

El saldo deberá obtenerse del historial de movimientos, no de un único valor editable sin trazabilidad.

### Fase 3. Unificar la fuente del saldo

1. Revisar la lógica actual de cuentas por cobrar.
2. Extraer o reutilizar una fuente común.
3. Evitar fórmulas diferentes entre:
   - cartera;
   - correos de cobro;
   - mora de comisiones.
4. Validar facturas sin registro previo en aplicación de pagos.
5. Probar abonos, notas, anulaciones y saldos parciales.

### Fase 4. Crear el calculador de mora

Crear un servicio separado, por ejemplo:

```text
CalculadorMoraGlobalComisiones
```

Responsabilidades:

1. Recibir fecha de corte.
2. Consultar facturas activas.
3. Calcular saldo pendiente.
4. Filtrar vencidas.
5. Resolver `factura.vendedor`.
6. Identificar asesores activos e inactivos.
7. Clasificar histórica o corriente.
8. Aplicar la decisión histórica.
9. Aplicar exclusiones globales.
10. Calcular saldo × porcentaje.
11. Agrupar por factura, cliente y asesor.

Inicialmente funcionará solo en modo lectura.

### Fase 5. Implementar la decisión histórica

1. Obtener el universo anterior al corte.
2. Aplicar condiciones de vencimiento y saldo.
3. Presentar cantidad, saldo y penalización potencial.
4. Permitir incorporar o no incorporar.
5. Registrar la decisión.
6. Bloquear modificaciones directas.
7. Permitir cambios posteriores únicamente mediante una nueva versión autorizada.

### Fase 6. Implementar exclusiones

Primero:

- exclusión global de factura;
- exclusión global de cliente;
- alcance sobre facturas futuras;
- revocación;
- historial.

Después:

- exclusión de factura por período;
- exclusión de cliente por período;
- reversión antes del cierre.

Validaciones:

- motivo obligatorio;
- coherencia entre factura y cliente;
- evitar duplicados activos;
- impedir cambios sobre cierres cerrados;
- impedir revocaciones repetidas.

### Fase 7. Consolidar Proyecciones y mora

1. Ejecutar el cálculo actual sin cambiarlo.
2. Obtener mora global.
3. Obtener deuda anterior.
4. Unir por asesor.
5. Incluir asesores con mora aunque no tengan comisión.
6. Mantener el detalle de producto sin distribuir la mora.

### Fase 8. Reorganizar la pantalla

Implementar:

1. Resumen.
2. Comisiones proyectadas.
3. Mora global.
4. Exclusiones.
5. Cierre del período.

La lógica de pantalla se desarrollará primero en modo simulación.

### Fase 9. Crear el borrador oficial

Al guardar un borrador:

1. Validar que el período esté abierto.
2. Crear cabecera.
3. Guardar snapshot de comisiones.
4. Guardar snapshot de mora.
5. Aplicar exclusiones vigentes.
6. Obtener deuda anterior.
7. Consolidar por asesor.
8. Guardar totales.
9. Registrar versión y usuario.

Mientras sea borrador podrá regenerarse con trazabilidad.

### Fase 10. Detectar cambios

Comparar snapshot contra datos actuales y reportar:

- pagos;
- cambios de saldo;
- notas;
- anulaciones;
- nuevas comisiones;
- reversiones;
- cambios de vendedor;
- cambios de exclusiones.

No permitir cierre de una versión desactualizada.

### Fase 11. Consolidar montos por asesor

Aplicar:

```text
comisión_disponible =
    comisión_bruta - retención_actual

penalización_nueva =
    mora autorizada no excluida

total_por_descontar =
    deuda_anterior + penalización_nueva

descuento_aplicado =
    mínimo(comisión_disponible, total_por_descontar)

comisión_neta =
    comisión_disponible - descuento_aplicado

deuda_siguiente =
    total_por_descontar - descuento_aplicado
```

Guardar el consolidado dentro del snapshot oficial.

### Fase 12. Preparar cierre

Transiciones:

```text
BORRADOR → EN REVISIÓN → LISTA PARA CIERRE
```

Validar:

1. período mensual;
2. alcance completo;
3. cartera histórica resuelta;
4. exclusiones autorizadas;
5. asesores identificados;
6. asesores inactivos revisados;
7. ausencia de cambios;
8. totales conciliados;
9. permisos.

### Fase 13. Aplicar cierre

Dentro de una sola transacción:

1. Bloquear el período.
2. Verificar que continúa abierto.
3. Bloquear la proyección.
4. Verificar estado y versión.
5. Confirmar que no existe otro cierre aplicado.
6. Tomar comisiones del snapshot.
7. Tomar penalización autorizada.
8. Tomar deuda anterior.
9. Registrar penalizaciones.
10. Registrar descuentos aplicados.
11. Calcular deuda siguiente.
12. Guardar comisión neta.
13. Guardar detalle de facturas y exclusiones.
14. Conciliar el período.
15. Registrar log.
16. Marcar la proyección como cerrada.
17. Confirmar la transacción.

Una segunda ejecución debe ser rechazada sin duplicar movimientos.

### Fase 14. Reapertura y ajustes

Antes del pago:

- solicitar reapertura;
- autorizar;
- registrar contramovimientos;
- conservar el cierre anterior;
- crear nueva versión.

Después del pago:

- no editar el cierre original;
- crear un ajuste en un período posterior;
- relacionar el ajuste con el cierre de origen.

### Fase 15. Permisos

Separar permisos para:

```text
ver proyecciones
generar simulaciones
crear borrador oficial
administrar exclusiones del período
administrar exclusiones globales
decidir cartera histórica
enviar a revisión
autorizar proyección
cerrar período
solicitar reapertura
autorizar reapertura
registrar ajustes
ver auditoría
```

### Fase 16. Exportaciones

1. Conservar exportaciones actuales.
2. Conservar Nómina Proyectada sin cambios.
3. Crear exportaciones separadas de mora, deuda, exclusiones y auditoría.

### Fase 17. Pruebas

#### Mora

- saldo completo;
- saldo parcial;
- factura pagada;
- factura no vencida;
- factura vencida;
- factura anulada;
- redondeo;
- cambio de saldo.

#### Recurrencia

- misma factura en varios períodos;
- una sola penalización por factura y período;
- reducción por abono;
- salida al quedar pagada.

#### Asesores

- activo;
- inactivo;
- sin comisión;
- con deuda anterior;
- cambio del asesor actual del cliente;
- vendedor histórico de factura.

#### Exclusiones

- factura por período;
- cliente por período;
- factura global;
- cliente global;
- revocación;
- facturas futuras;
- exclusión posterior al borrador.

#### Cierre

- comisión suficiente;
- comisión insuficiente;
- deuda trasladada;
- intento de cierre duplicado;
- cambios posteriores;
- reapertura;
- ajuste posterior.

#### Regresión

- totales actuales;
- política anterior;
- retención actual;
- exportaciones;
- formato de Nómina Proyectada.

### Fase 18. Puesta en producción

#### Etapa 1. Simulación

- habilitar cálculo;
- mostrar resumen;
- mostrar cartera;
- probar exclusiones;
- no permitir cierres reales.

#### Etapa 2. Comparación

- realizar cálculo manual;
- comparar contra el sistema;
- revisar saldos;
- revisar asesores;
- revisar deuda trasladada.

#### Etapa 3. Carga histórica

- configurar corte;
- generar universo;
- revisar totales;
- obtener decisión;
- registrar incorporación o rechazo.

#### Etapa 4. Primer cierre controlado

- respaldo;
- revisión de Recursos Humanos;
- revisión contable;
- autorización;
- ejecución;
- verificación posterior.

---

## 32. Orden recomendado de desarrollo

```text
1. Pruebas de regresión de proyección actual
2. Migraciones y modelos nuevos
3. Servicio unificado de saldo pendiente
4. Calculador de mora global
5. Configuración y decisión histórica
6. Exclusiones globales
7. Exclusiones por período
8. Consolidación por asesor
9. Pantalla de Resumen
10. Pantalla de Mora Global
11. Pantalla de Exclusiones
12. Persistencia del borrador oficial
13. Detección de cambios
14. Cuenta corriente de deuda
15. Pantalla de Cierre
16. Aplicación transaccional del cierre
17. Reapertura y ajustes
18. Permisos
19. Exportaciones nuevas
20. Pruebas integrales
21. Simulación en ambiente de pruebas
22. Primer cierre controlado
```

No se comenzará por el botón de cierre. Primero debe quedar confiable:

1. la fuente del saldo;
2. el cálculo de mora;
3. el snapshot;
4. las exclusiones;
5. la consolidación por asesor;
6. la deuda acumulada;
7. finalmente, el cierre.

---

## 33. Principios de implementación

1. No modificar las fórmulas actuales de Proyecciones.
2. No modificar el formato actual de Nómina Proyectada.
3. Calcular la mora global en un servicio separado.
4. Unir resultados únicamente por asesor.
5. No distribuir mora entre productos.
6. No cerrar directamente desde una simulación.
7. Cerrar siempre una versión oficial congelada.
8. No recalcular silenciosamente durante el cierre.
9. Mantener idempotencia por factura, asesor y período.
10. Registrar deuda mediante movimientos auditables.
11. No eliminar cierres, exclusiones ni autorizaciones históricas.
12. Usar contramovimientos y nuevas versiones para correcciones.
13. Implementar primero en modo simulación.
14. Comparar contra resultados manuales antes del primer cierre real.

