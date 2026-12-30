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

### 18.1. Proyecciones como única fuente oficial de pago

Se confirmó que la empresa actualmente paga utilizando los resultados obtenidos en Proyecciones y omite los demás acumulados o reportes para determinar el monto pagable.

Por lo tanto:

> Proyecciones será la única fuente oficial para determinar la comisión base.

La regla será:

```text
Lo que no esté incluido en la Proyección Oficial
no forma parte del pago de comisiones.
```

El cierre:

- no volverá a calcular comisiones;
- no reemplazará el resultado con `comision_empleado`;
- no realizará una suma independiente de `facturas_comision`;
- no utilizará otro reporte como fuente alternativa;
- tomará exactamente la versión oficial congelada de Proyecciones.

Las demás tablas y módulos podrán:

- alimentar los cálculos internos de Proyecciones;
- conservar compatibilidad;
- registrar auditoría;
- guardar movimientos históricos;
- presentar consultas.

No podrán modificar el monto base aprobado después de congelar la Proyección Oficial.

La nueva mora se aplicará así:

```text
Comisión base oficial de Proyecciones
- descuento aplicable por mora y deuda
= comisión final pagable
```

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

---

## 34. Roadmap revisado con Proyecciones como fuente oficial

Esta revisión reemplaza el orden operativo anterior cuando exista cualquier diferencia de interpretación. Las fases técnicas previas siguen siendo referencia, pero la ejecución deberá respetar el siguiente orden.

### Fase 1. Proteger la proyección completa actual

Objetivo:

> Identificar y proteger exactamente el resultado que la empresa utiliza actualmente para pagar.

Se deberán probar:

1. Universo de facturas:
   - pagadas;
   - cerradas;
   - saldo cero;
   - fecha efectiva;
   - filtros de rango.
2. Cálculo por producto:
   - cantidad vendida;
   - devoluciones;
   - precio ingresado;
   - precio seleccionado;
   - categoría;
   - escala;
   - porcentaje;
   - base comisionable;
   - comisión por línea.
3. Cálculo por actor:
   - asesor;
   - teleasesor;
   - gestor;
   - roles deshabilitados;
   - prevención de duplicados.
4. Reglas especiales:
   - política anterior;
   - nueva política;
   - facturas SR;
   - categorías EXPO;
   - notas de crédito;
   - devoluciones;
   - fechas excepcionales;
   - ajustes de centavos.
5. Retención por pago tardío existente:
   - contado;
   - crédito;
   - días de gracia;
   - períodos;
   - porcentajes;
   - idempotencia.
6. Totales:
   - comisión escala;
   - comisión política anterior;
   - comisión total;
   - facturas;
   - líneas;
   - bases;
   - excluidas;
   - totales por rol y usuario.
7. Nómina Proyectada:
   - hojas;
   - filas;
   - columnas;
   - etiquetas;
   - fórmulas;
   - orden;
   - nombre de archivo;
   - formato actual.

Resultado requerido:

```text
Proyección antes de la mora global
=
Proyección base después de implementar la mora global
```

### Fase 2. Definir la salida oficial

Proyecciones deberá producir un consolidado oficial por asesor:

```text
asesor_id
nombre
estado
comisión escala
comisión política anterior
retención actual
comisión base oficial
facturas incluidas
```

La comisión base oficial será el resultado final actual de Proyecciones.

### Fase 3. Crear la Proyección Oficial versionada

Estados:

```text
SIMULACIÓN
BORRADOR
EN REVISIÓN
LISTA PARA CIERRE
CERRADA
REABIERTA
ANULADA
```

Guardar:

- período;
- rango;
- filtros;
- versión;
- totales;
- facturas;
- productos;
- usuarios;
- roles;
- escalas;
- porcentajes;
- comisiones;
- retenciones actuales;
- políticas;
- exclusiones técnicas.

### Fase 4. Unificar el saldo pendiente

Crear una fuente compartida para obtener el saldo real considerando:

- abonos;
- notas de crédito;
- notas de débito;
- retenciones;
- anulaciones;
- ajustes;
- facturas todavía no sincronizadas.

### Fase 5. Calcular mora global en modo lectura

Proceso:

1. recibir fecha de corte;
2. consultar facturas activas;
3. calcular saldo;
4. filtrar vencidas;
5. resolver `factura.vendedor`;
6. identificar estado del asesor;
7. clasificar histórica o corriente;
8. calcular saldo × 1%;
9. agrupar por factura, cliente y asesor.

Esta fase no modificará comisiones ni creará deuda oficial.

### Fase 6. Resolver la cartera histórica

Universo inicial:

```text
fecha_emision < 2026-12-01
```

Registrar la decisión de incorporar o no incorporar ese universo, con sus totales y auditoría.

### Fase 7. Implementar exclusiones

Permitir:

- factura por período;
- cliente por período;
- factura global;
- cliente global;
- alcance sobre facturas futuras;
- revocación;
- historial.

### Fase 8. Crear la cuenta corriente del asesor

Registrar movimientos de:

- penalización;
- descuento;
- reversión;
- ajuste;
- pago administrativo.

No depender de un único saldo editable.

### Fase 9. Consolidar Proyecciones, mora y deuda

```text
comisión_base =
    monto oficial de Proyecciones

penalización_nueva =
    mora global no excluida

total_por_descontar =
    deuda_anterior + penalización_nueva

descuento_aplicado =
    mínimo(comisión_base, total_por_descontar)

comisión_final =
    comisión_base - descuento_aplicado

deuda_siguiente =
    total_por_descontar - descuento_aplicado
```

### Fase 10. Reorganizar la pantalla

Subpestañas:

1. Resumen.
2. Comisiones proyectadas.
3. Mora global.
4. Exclusiones.
5. Cierre del período.

La Nómina Proyectada conservará su formato.

### Fase 11. Crear el borrador oficial completo

Guardar en una misma versión:

- resultado oficial de Proyecciones;
- mora calculada;
- exclusiones;
- deuda anterior;
- consolidado por asesor;
- comisión final proyectada;
- deuda siguiente proyectada.

### Fase 12. Detectar cambios posteriores

Comparar contra datos actuales:

- pagos;
- saldos;
- notas;
- anulaciones;
- comisiones;
- reversiones;
- vendedores;
- exclusiones.

Una versión desactualizada no podrá cerrarse silenciosamente.

### 08/12/2026 - Ejecución de Fase 11

Se implementó la persistencia del borrador oficial completo sin habilitar el cierre real.

Cada versión completa conserva:

- snapshot de la Proyección Oficial y Política Anterior;
- parámetros, resumen e incidencias de mora;
- detalle congelado por factura, incluyendo exclusiones aplicadas;
- decisión histórica utilizada;
- saldo, deuda y crédito anterior por asesor;
- penalización autorizada y excluida;
- comisión final proyectada;
- deuda y crédito siguiente proyectados.

La creación es transaccional e idempotente por período y hash completo. Repetir exactamente
la misma solicitud devuelve la versión ya guardada; un cambio real crea una versión nueva.
El borrador no registra movimientos en la cuenta corriente y el botón de cierre real continúa
deshabilitado.

### Fase 13. Revisar y autorizar

Transiciones:

```text
BORRADOR → EN REVISIÓN → LISTA PARA CIERRE
```

Validar alcance, histórico, exclusiones, asesores inactivos, diferencias y permisos.

### 08/12/2026 - Ejecución de Fase 12

Se implementó la detección de cambios posteriores sobre cada versión oficial completa.

La verificación regenera el cálculo usando los filtros congelados y compara huellas separadas
para:

- Proyecciones, Política Anterior y estado de los usuarios;
- mora, pagos, saldos y vendedor histórico;
- exclusiones aplicadas;
- cuenta corriente anterior;
- decisión histórica;
- consolidado final.

Cada verificación queda registrada de forma inmutable con el hash oficial, hash actual,
componentes modificados, usuario y fecha. Una versión completa no puede pasar a
`LISTA PARA CIERRE` si no tiene una verificación vigente y sin diferencias. La verificación
no registra deuda, descuentos ni cierres.

### 08/12/2026 - Ejecución de Fase 13

Se implementó el flujo visual y auditable:

```text
BORRADOR → EN REVISIÓN → LISTA PARA CIERRE
```

La revisión muestra el snapshot consolidado, diferencias posteriores, asesores inactivos,
exclusiones congeladas e historial de estados. Devolver una versión a borrador y autorizarla
requieren una observación.

La autorización:

- requiere el permiso específico de autorización;
- regenera y verifica nuevamente la versión;
- se bloquea si detecta cualquier cambio;
- registra usuario, fecha, observación y transición;
- no crea cierres ni movimientos de cuenta corriente.

Se agregaron permisos configurables para revisar y autorizar la Proyección Oficial. Ambos se
asignan inicialmente al rol Administrador y pueden administrarse mediante las opciones del
menú. La migración `000007` fue aplicada individualmente sobre `profac_app` y quedó registrada
en el lote 10.

El botón de cierre real continúa deshabilitado.

### Fase 14. Cerrar desde la Proyección Oficial

El cierre tomará exactamente la comisión congelada.

Dentro de una transacción:

1. bloquear período y proyección;
2. verificar versión y estado;
3. impedir doble cierre;
4. tomar comisión oficial;
5. tomar mora, exclusiones y deuda;
6. registrar penalizaciones;
7. registrar descuentos;
8. registrar deuda siguiente;
9. guardar comisión final;
10. conciliar período;
11. cerrar versión;
12. registrar auditoría.

### 08/12/2026 - Ejecución de Fase 14

Se implementó el cierre oficial transaccional e idempotente por período.

El cierre:

- exige una versión en estado `LISTA PARA CIERRE`;
- requiere el permiso específico de cierre y una observación;
- regenera y verifica nuevamente la vigencia antes de iniciar;
- bloquea la proyección y el período;
- impide cerrar dos versiones para el mismo período;
- valida que la cuenta corriente de cada asesor coincida con el snapshot;
- registra la penalización autorizada como cargo;
- registra el descuento aplicado como abono;
- valida el saldo final contra la deuda o crédito siguiente congelado;
- persiste la comisión final por asesor;
- concilia `comision_periodo` usando la comisión final oficial;
- marca la versión como `CERRADA`;
- registra auditoría en el historial de la proyección y del período.

Las tablas de cierre conservan la cabecera y el detalle inmutable por asesor, incluyendo las
referencias a los movimientos contables generados. Un reintento sobre la misma versión devuelve
el cierre existente sin duplicar movimientos.

Se agregó un permiso configurable para cerrar desde la Proyección Oficial, asignado inicialmente
al rol Administrador. La migración `000008` fue revisada con `--pretend`, aplicada
individualmente sobre `profac_app` y registrada en el lote 11.

La aplicación de la migración no creó cierres ni detalles funcionales reales.

### Fase 15. Documentos

Mantener sin cambios:

```text
Nómina Proyectada actual
```

Agregar por separado:

```text
Anexo de aplicación de mora
```

### 08/12/2026 - Ejecución de Fase 15

Se mantuvo sin cambios la descarga de la Nómina Proyectada y se agregó un documento Excel
independiente para cada cierre oficial.

El anexo contiene:

1. **Resumen aplicado**
   - período, versión y hash del snapshot;
   - usuario, fecha y observación del cierre;
   - comisión base, penalización autorizada, descuento y comisión final;
   - deuda y crédito siguientes;
   - detalle por asesor;
   - referencias de los movimientos de penalización y descuento.
2. **Mora por factura**
   - factura, cliente y asesor histórico;
   - estado del asesor;
   - fechas y días de mora;
   - cartera y saldo congelado;
   - penalización potencial, excluida y autorizada;
   - identificadores de exclusión;
   - indicador de revisión.

El archivo solo puede descargarse cuando existe un cierre oficial y requiere el permiso de
cierre. Se genera exclusivamente desde los snapshots y detalles inmutables del cierre, sin
recalcular datos actuales.

### Fase 16. Reapertura y ajustes

- Antes del pago: reapertura controlada con contramovimientos y nueva versión.
- Después del pago: ajuste en un período posterior.

### 08/12/2026 - Ejecución de Fase 16

Se definió un ciclo explícito para la comisión oficial:

1. **Presentada**
   - La presentación aplica los movimientos del snapshot y reserva el rango mensual.
   - Mientras permanezca presentada no puede generarse otra comisión oficial para ese rango.
   - Antes del pago puede reabrirse con una observación obligatoria.
2. **Reabierta**
   - No elimina el cierre ni sus movimientos originales.
   - Registra contramovimientos idempotentes, reabre la conciliación y libera el período.
   - Permite generar una versión nueva incluso cuando el snapshot recalculado coincide.
3. **Pagada**
   - Se marca explícitamente por una persona autorizada y conserva usuario, fecha y observación.
   - Ya no admite reapertura.
   - Las correcciones se registran como cargos o créditos en el siguiente período abierto.

Los ajustes posteriores conservan el cierre de origen, asesor, período original, período de
aplicación, naturaleza, monto, movimiento de cuenta corriente, usuario y motivo. Cada
operación utiliza una clave idempotente y todo el historial permanece append-only.

### Fase 17. Permisos

Separar permisos para simulación, borrador, exclusiones, histórico, revisión, autorización, cierre, reapertura, ajustes y auditoría.

### 08/12/2026 - Ejecución de Fase 17

Se separaron permisos efectivos, asignados inicialmente al rol Administrador, para:

1. ver Proyección Oficial;
2. generar simulaciones de comisión y mora;
3. crear el borrador oficial;
4. administrar exclusiones por período;
5. administrar exclusiones globales;
6. decidir la cartera histórica;
7. revisar y devolver versiones;
8. autorizar versiones;
9. presentar la comisión;
10. marcar la comisión como pagada;
11. solicitar reapertura;
12. autorizar reapertura;
13. registrar ajustes posteriores;
14. consultar auditoría.

Los endpoints de simulación, borrador, revisión, autorización, presentación, pago,
reapertura, ajustes, documentos y auditoría validan su permiso en el servidor. La interfaz
solo habilita las acciones permitidas, sin sustituir la validación backend.

La reapertura quedó separada en dos pasos. La solicitud conserva usuario, fecha, motivo y
mantiene reservado el período sin crear contramovimientos. Solamente la autorización de
reapertura ejecuta las reversiones y libera el rango.

### Fase 18. Pruebas integrales

Cubrir:

- regresión completa de Proyecciones;
- mora recurrente;
- exclusiones;
- deuda;
- cierre;
- idempotencia;
- reapertura;
- documentos.

Resultado:

- se verificó la permanencia y reducción progresiva de una misma factura en mora hasta liquidar su saldo;
- se verificó el cierre con comisión insuficiente y el traslado de la deuda restante;
- la resolución por escala conserva la categoría original cuando el precio vendido no alcanza el mínimo;
- el Libro de Cobros conserva su contrato de 21 columnas base y las columnas adicionales de Promerica;
- matriz integral ejecutada sobre `profac_app_testing`: **65 pruebas aprobadas, 479 aserciones y 0 fallos**.

### Fase 19. Liberación gradual

1. Simulación.
2. Comparación manual.
3. Decisión histórica.
4. Borrador oficial sin cierre.
5. Primer cierre controlado.

Resultado técnico:

- se agregó un registro append-only de hitos por período para simulación validada, comparación manual, respaldo, revisión de Recursos Humanos y revisión contable;
- cada hito exige usuario, observación y el cumplimiento de los hitos anteriores;
- una confirmación idéntica es idempotente y la evidencia registrada no puede reemplazarse;
- la decisión histórica puede registrarse desde Proyecciones con su permiso independiente;
- cuando se selecciona un usuario en los filtros de Proyecciones, los KPI, asesores, clientes, incidencias y detalle de mora se limitan completamente a esa persona;
- la tarjeta de facturas vencidas permite descargar un XLSX fiscal con factura, CAI, correlativo, cliente, vendedor, cantidad de productos, bases gravada, exenta y exonerada, ISV, total, saldo, fechas, mora y notas de crédito activas;
- la generación de Proyecciones muestra progreso real por consulta, reglas de escala, Política Anterior, mora y consolidación; los cálculos independientes de Política Anterior y mora se ejecutan en paralelo;
- la interfaz muestra el avance y solamente ofrece el siguiente hito al usuario autorizado;
- mientras no exista ningún cierre oficial previo, la presentación queda bloqueada en el servicio de cierre hasta completar los cinco hitos;
- después del primer cierre controlado, los períodos siguientes conservan el flujo oficial normal de revisión, autorización y presentación;
- la migración `2026_12_08_000011_create_comision_liberacion_hito_table.php` fue aplicada individualmente en `profac_app`, batch 15;
- después de la migración, `profac_app` conserva **0 hitos y 0 cierres oficiales**: ninguna evidencia ni presentación real fue creada automáticamente;
- matriz integral ejecutada sobre `profac_app_testing`: **67 pruebas aprobadas, 494 aserciones y 0 fallos**;
- la compilación de vistas Blade y la validación de sintaxis JavaScript finalizaron correctamente.

Estado operativo:

> La implementación técnica está completa. El primer cierre real permanece pendiente y solo podrá ejecutarse cuando los responsables registren evidencia auténtica de simulación, comparación, respaldo y revisiones.

---

## 35. Bitácora de ejecución

### 08/12/2026 - Inicio de Fase 1

Acciones realizadas:

1. Se revisó la infraestructura de PHPUnit.
2. Se identificó la suite existente de reglas de comisiones.
3. Se agregaron regresiones para:
   - incluir únicamente cuentas cerradas sin saldo pendiente;
   - proteger el total de nómina basado en comisiones activas y cuentas válidas;
   - conservar la estructura y valores actuales de Nómina Proyectada;
   - conservar títulos de hoja válidos para Excel.
4. Las dos pruebas unitarias del formato de Nómina Proyectada finalizaron correctamente.
5. La ejecución de las pruebas de integración fue bloqueada por la protección del proyecto porque la base configurada `profac_app_pruebas` no termina en `_testing`.
6. No se modificó ni se utilizó destructivamente `profac_app_pruebas`.

Continuación:

1. Se creó la base vacía y aislada `profac_app_testing`, respetando la protección que exige el sufijo `_testing`.
2. La suite continuó creando y eliminando únicamente bases temporales aleatorias para cada caso.
3. Las cuatro regresiones nuevas finalizaron correctamente:
   - cuentas cerradas sin saldo pendiente;
   - total válido de nómina;
   - estructura y valores de Nómina Proyectada;
   - título de hoja compatible con Excel.
4. Se ejecutó la suite relacionada completa:

```text
22 pruebas aprobadas
124 aserciones
```

La suite validada incluye:

- categorías y escalas;
- resolución de precio;
- notas de crédito;
- fechas efectivas;
- facturas excepcionales;
- roles deshabilitados;
- retención de contado;
- retención de crédito;
- límites de períodos de gracia;
- normalización y consolidación de detalle de nómina;
- formato actual de Nómina Proyectada.

No se modificó código funcional de producción.

Siguiente bloque de la Fase 1:

> Proteger el contrato completo de respuesta de Proyecciones, identificar explícitamente el total oficial que consume la empresa y establecer una muestra de referencia del libro Excel generado.

### 08/12/2026 - Ejecución de Fase 2

Se trazó el consumo actual de Proyecciones y se confirmó:

1. La pantalla muestra como comisión de escala la suma recalculada de `comision_proyectada`.
2. Política Anterior se calcula posteriormente como un proceso separado.
3. El total que consume la empresa corresponde conceptualmente a:

```text
comisión neta de escala
+ comisión de política anterior
= comisión base oficial
```

4. `comision_proyectada_total`, obtenido de registros almacenados, se mantiene como referencia alternativa, pero no sustituye la suma recalculada que utiliza la pantalla.
5. La Nómina Proyectada vuelve a utilizar las filas de Proyecciones y suma por rol el campo `comision_proyectada`.
6. La Política Anterior se incorpora por separado al documento.

Implementación realizada:

1. Se creó el contrato `ProyeccionOficial`.
2. El contrato consolida por usuario:
   - roles;
   - facturas;
   - registros;
   - comisión de escala bruta;
   - retención por pago tardío;
   - comisión de escala neta;
   - comisión de política anterior;
   - comisión base oficial.
3. Se agregó el campo aditivo `oficial` a la respuesta de Proyecciones.
4. No se modificaron ni reemplazaron los campos existentes:
   - `data`;
   - `excluidas`;
   - `totales`.
5. Mientras Política Anterior no haya sido resuelta, el contrato devuelve:

```text
estado = pendiente_politica_anterior
comision_base_oficial = null
```

Esto impide que una proyección parcial sea interpretada como el monto final pagable.

Cuando Política Anterior ha sido resuelta:

```text
estado = completo
comision_base_oficial =
    comision_escala_neta
    + comision_politica_anterior
```

Validación:

```text
24 pruebas aprobadas
151 aserciones
```

Se conservaron correctamente:

- cálculos actuales;
- reglas de comisiones;
- retenciones;
- notas de crédito;
- fechas excepcionales;
- Nómina Proyectada;
- compatibilidad de la respuesta existente.

No se modificaron fórmulas actuales de Proyecciones ni el formato de Nómina Proyectada.

### 08/12/2026 - Ejecución de Fase 3

Se implementó la persistencia versionada de la Proyección Oficial.

Estructuras agregadas:

```text
comision_proyeccion_periodo
comision_proyeccion_detalle
comision_proyeccion_estado_log
```

#### Cabecera versionada

Registra:

- período;
- fecha inicial y final;
- versión consecutiva;
- estado;
- versión del contrato;
- filtros;
- resumen oficial;
- hash del snapshot;
- cantidades de usuarios, facturas y registros;
- comisión de escala bruta;
- retención por pago tardío;
- comisión de escala neta;
- comisión de política anterior;
- comisión base oficial;
- usuarios de creación, autorización y cierre;
- fechas y observaciones.

Restricción:

```text
período + versión = único
```

#### Detalle estructurado

Registra:

- filas incluidas de escala;
- filas de Política Anterior;
- exclusiones técnicas;
- asesor;
- rol;
- factura;
- producto;
- cliente;
- base;
- porcentaje;
- comisión bruta;
- retención actual;
- comisión neta;
- motivo de exclusión;
- payload original congelado.

#### Historial de estados

Cada transición conserva:

- estado anterior;
- estado nuevo;
- usuario;
- nombre del usuario;
- fecha;
- observación.

#### Servicio transaccional

Se creó `GestorProyeccionOficial`.

Responsabilidades actuales:

1. Crear un borrador oficial completo.
2. Asignar una versión consecutiva por período.
3. Generar un hash estable del snapshot.
4. Guardar cabecera, detalle y primer estado en una transacción.
5. Enviar el borrador a revisión.
6. Marcar la versión lista para cierre.
7. Devolver una versión en revisión a borrador.
8. Rechazar transiciones no permitidas.

Transiciones habilitadas en esta fase:

```text
BORRADOR → EN REVISIÓN
EN REVISIÓN → BORRADOR
EN REVISIÓN → LISTA PARA CIERRE
LISTA PARA CIERRE → EN REVISIÓN
```

El cierre real no se implementó en esta fase.

Una Proyección Oficial solamente puede guardarse cuando el contrato está completo y Política Anterior ha sido resuelta explícitamente. Un arreglo vacío significa que se confirmó que no existe monto de Política Anterior para los usuarios del borrador.

Validaciones ejecutadas:

- creación de versión 1;
- creación de versión 2 para el mismo período;
- unicidad período/versión;
- hash estable aunque cambie el orden de entrada;
- snapshot de filas de escala;
- snapshot de exclusiones técnicas;
- snapshot de Política Anterior;
- totales oficiales;
- log inicial;
- transiciones válidas;
- rechazo de transición inválida;
- autorización de versión lista para cierre.

Resultado:

```text
26 pruebas aprobadas
178 aserciones
```

Durante la validación original de esta fase, la migración se ejecutó únicamente dentro de bases temporales de prueba. Su aplicación posterior sobre `profac_app` se registra en la entrada de despliegue correspondiente.

### 08/12/2026 - Ejecución de Fase 4

Se unificó la fuente utilizada para calcular el saldo pendiente real de las facturas.

Durante la revisión se identificaron dos implementaciones:

1. `SaldoCobro`, utilizada por correos de cobro y otros consumidores.
2. Una fórmula duplicada dentro de Cartera de Cobros.

La fórmula de Cartera de Cobros no descontaba los pagos activos de `pago_venta` cuando una factura todavía no tenía un registro en `aplicacion_pagos`. Esto podía provocar que una factura parcialmente pagada apareciera con su cargo completo en esa pantalla.

Implementación realizada:

1. `SaldoCobro` expone ahora una consulta común mediante:

```text
consulta(soloPendiente)
```

2. Se conservó `pendientes()` como entrada compatible para todos los consumidores existentes.
3. La fuente común considera:
   - únicamente facturas activas;
   - cargo `total` para ventas normales;
   - cargo `sub_total` para ventas exoneradas;
   - suma de pagos activos cuando no existe aplicación de pagos;
   - última aplicación de pagos activa por factura;
   - corrección cuando el cargo actual difiere de `total_factura_cargo`;
   - exclusión de cuentas cerradas y saldos no positivos cuando se solicitan únicamente pendientes.
4. Cuando se solicita el universo completo, la consulta mantiene las facturas activas aunque estén pagadas o cerradas. Esta modalidad continúa soportando los análisis de recuperación.
5. Cartera de Cobros dejó de construir una fórmula propia y ahora consume la misma consulta de `SaldoCobro`.
6. Se conservaron sus datos enriquecidos de:
   - cliente;
   - asesor;
   - teleasesor;
   - gestor;
   - fechas de emisión y vencimiento.
7. El cálculo permanece en modo lectura y no crea ni modifica aplicaciones de pagos.

Regresiones agregadas y verificadas:

- factura sin aplicación de pagos y con abono parcial;
- pago inactivo que no debe disminuir el saldo;
- factura exonerada sin aplicación de pagos;
- cambio del cargo después de crear la aplicación de pagos;
- selección de la última aplicación activa;
- cuentas cerradas y saldos pagados;
- universo completo para recuperación;
- ausencia de escrituras durante el cálculo.

Resultado de la suite completa de Cartera de Cobros:

```text
35 pruebas aprobadas
292 aserciones
```

Resultado de la regresión relacionada de Proyecciones y Fases 1 a 3:

```text
22 pruebas aprobadas
167 aserciones
```

No se modificaron:

- las fórmulas de Proyecciones;
- la Proyección Oficial versionada;
- el formato de Nómina Proyectada;
- los datos de `profac_app_pruebas`.

La fuente común `SaldoCobro` queda preparada para ser consumida por la Fase 5, que calculará la mora global en modo lectura.

### 08/12/2026 - Configuración y migración sobre `profac_app`

Por instrucción del responsable del proyecto:

1. El entorno normal de la aplicación se cambió de `profac_app_pruebas` a `profac_app`.
2. Las pruebas automatizadas continuarán utilizando exclusivamente `profac_app_testing` y sus bases temporales.
3. Se limpió la caché de configuración antes de verificar la conexión.
4. Se confirmó que Laravel reportaba 182 migraciones pendientes en `profac_app`, incluyendo migraciones iniciales de tablas ya existentes.
5. Para evitar intentar recrear o alterar de forma masiva la estructura existente, no se ejecutó `artisan migrate` de forma general.
6. Se verificó previamente que no existieran las tablas:
   - `comision_proyeccion_periodo`;
   - `comision_proyeccion_detalle`;
   - `comision_proyeccion_estado_log`.
7. Se aplicó únicamente la migración:

```text
2026_12_08_000001_create_comision_proyeccion_oficial_tables
```

8. La migración finalizó correctamente.
9. Se confirmó que las tres tablas existen en `profac_app`.

Para futuras migraciones deberá mantenerse la ejecución dirigida mientras no se regularice el historial completo de la tabla `migrations` de `profac_app`.

### 08/12/2026 - Auditoría integral de Fases 1 a 4

Se revisaron nuevamente:

- las reglas protegidas de Proyecciones;
- el formato de Nómina Proyectada;
- el contrato de salida oficial;
- la persistencia versionada;
- los modelos y relaciones;
- las transiciones previas al cierre;
- la migración aplicada en `profac_app`;
- la fuente unificada de saldo;
- la integración de Cartera de Cobros.

#### Corrección encontrada

El hash del snapshot debía ser estable aunque las filas equivalentes llegaran en distinto orden.

Se encontró que:

- los roles de un mismo usuario conservaban el orden de entrada;
- usuarios con el mismo nombre no tenían un desempate determinista.

Esto podía producir hashes diferentes para snapshots funcionalmente iguales.

Se corrigió el contrato para:

1. ordenar usuarios por nombre y luego por identificador;
2. ordenar roles por identificador;
3. conservar el mismo resultado al invertir el orden de las filas.

Se agregaron regresiones específicas para:

- usuarios con el mismo nombre;
- usuarios con varios roles;
- filas invertidas;
- hash estable con roles en diferente orden.

#### Cobertura adicional de Fase 2

Se agregó una prueba de integración sobre la respuesta real de Proyecciones.

La prueba confirma que:

- `data` se conserva;
- `excluidas` se conserva;
- `totales` se conserva;
- `oficial` se agrega sin reemplazar los campos anteriores;
- el total oficial permanece pendiente mientras Política Anterior no haya sido resuelta.

#### Validación sobre `profac_app`

La verificación fue únicamente de lectura.

Resultados:

```text
facturas activas: 30,365
filas devueltas por consulta completa: 30,365
facturas distintas en consulta completa: 30,365
saldos pendientes: 2,529
facturas distintas con saldo pendiente: 2,529
saldo pendiente mínimo: L 0.01
```

Esto confirma que la consulta común no duplica facturas en los datos actuales.

También se verificó:

- `comision_proyeccion_periodo` existe;
- `comision_proyeccion_detalle` existe;
- `comision_proyeccion_estado_log` existe;
- el índice único `período + versión` contiene sus dos columnas;
- existen las seis llaves foráneas esperadas;
- la migración oficial figura ejecutada en el lote 4.

No se crearon proyecciones durante la auditoría y no se ejecutaron pruebas automatizadas sobre `profac_app`.

#### Resultado final

Todas las regresiones de las Fases 1 a 4 se ejecutaron juntas sobre el entorno aislado:

```text
59 pruebas aprobadas
469 aserciones
```

Resultado de la auditoría:

```text
Fase 1: correcta
Fase 2: correcta y con integración protegida
Fase 3: correcta después de normalizar el orden del snapshot
Fase 4: correcta sobre pruebas y datos reales en modo lectura
```

### 08/12/2026 - Ejecución de Fase 5

Se implementó el cálculo de mora global en modo estrictamente de lectura mediante:

```text
CalculadorMoraGlobalComisiones
```

El servicio recibe obligatoriamente:

1. fecha de corte;
2. porcentaje;
3. fecha de corte histórico.

No utiliza valores implícitos para estos parámetros, de manera que posteriormente puedan provenir de una configuración versionada.

#### Reglas implementadas

1. Utiliza `SaldoCobro` como única fuente del saldo pendiente.
2. Considera únicamente facturas activas con saldo positivo.
3. Una factura se considera vencida cuando:

```text
fecha_vencimiento < fecha_corte
```

Una factura cuyo vencimiento sea igual a la fecha de corte todavía no entra en mora para ese corte.

4. El responsable siempre se obtiene de:

```text
factura.vendedor
```

5. El estado actual del asesor se obtiene de `users.estado_id`:
   - `1`: activo;
   - cualquier otro valor: inactivo;
   - usuario inexistente o vendedor vacío: no encontrado y requiere revisión.
6. La cartera se clasifica por fecha de emisión:

```text
fecha_emision < fecha_corte_historico = histórica
fecha_emision >= fecha_corte_historico = corriente
```

7. La penalización se calcula por factura:

```text
penalización = redondear(saldo × porcentaje / 100, 2)
```

8. Primero se redondea cada factura y después se agregan los resultados.
9. El resultado se agrupa por:
   - factura;
   - cliente dentro del asesor histórico;
   - asesor histórico.
10. Los asesores inactivos se conservan dentro del cálculo.
11. Las facturas vencidas sin asesor, con usuario inexistente o sin fecha de emisión se mantienen visibles como casos que requieren revisión.
12. Las facturas sin fecha de vencimiento no se clasifican silenciosamente como vencidas; se reportan como incidencia técnica.

#### Contrato de salida

El resultado contiene:

```text
contrato_version
modo = lectura
parametros
resumen
incidencias
por_asesor
por_cliente
detalle
```

El resumen separa:

- cartera histórica;
- cartera corriente;
- cartera sin clasificar;
- asesores activos;
- asesores inactivos;
- asesores no encontrados;
- saldo total en mora;
- penalización potencial.

Esta fase no:

- autoriza la cartera histórica;
- aplica exclusiones;
- modifica comisiones;
- crea deuda del asesor;
- guarda snapshots;
- genera movimientos;
- ejecuta cierres.

#### Pruebas agregadas

Se verificó:

- factura histórica;
- factura corriente;
- vencimiento igual al corte;
- factura no vencida;
- factura pagada;
- factura anulada;
- asesor activo;
- asesor inactivo;
- vendedor inexistente;
- factura sin vendedor;
- factura sin fecha de emisión;
- factura sin fecha de vencimiento;
- saldo obtenido de pago directo sin aplicación de pagos;
- redondeo por factura;
- agrupación por cliente y asesor;
- rechazo de fechas inválidas;
- rechazo de porcentajes inválidos;
- ausencia de escrituras durante el cálculo.

Resultado conjunto de las Fases 1 a 5:

```text
62 pruebas aprobadas
505 aserciones
```

#### Simulación de lectura sobre `profac_app`

Parámetros:

```text
fecha de corte: 2026-12-08
porcentaje: 1%
corte histórico: 2026-12-01
```

Resultado potencial:

```text
facturas vencidas: 1,948
clientes: 288
asesores: 25
saldo total en mora: L 15,177,641.24
penalización potencial: L 151,776.69
```

Clasificación:

```text
histórica:
    1,929 facturas
    saldo L 15,077,452.74
    penalización L 150,774.80

corriente:
    19 facturas
    saldo L 100,188.50
    penalización L 1,001.89
```

Estado de asesores:

```text
activos: 13
inactivos: 12
no encontrados: 0
```

No se encontraron facturas pendientes:

- sin fecha de vencimiento;
- sin fecha de emisión;
- sin vendedor;
- con vendedor inexistente.

La simulación no guardó información en `profac_app`. El bloque histórico permanece únicamente como cálculo potencial hasta que la Fase 6 registre la decisión de incorporarlo o no incorporarlo.

### 08/12/2026 - Ejecución de Fase 6

Se implementó el registro versionado e inmutable de la decisión sobre la cartera histórica.

#### Estructuras agregadas

```text
comision_mora_historica_decision
comision_mora_historica_decision_detalle
```

La cabecera registra:

- fecha de cálculo;
- fecha de corte histórico;
- porcentaje;
- versión;
- decisión;
- hash del universo;
- cantidad de facturas;
- cantidad de clientes;
- cantidad de asesores;
- saldo histórico;
- penalización potencial;
- penalización incorporada;
- usuario decisor;
- nombre congelado del usuario;
- motivo obligatorio;
- fechas de creación.

El detalle congela por factura:

- factura;
- cliente;
- asesor histórico;
- estado del asesor;
- fecha de emisión;
- fecha de vencimiento;
- días de mora;
- saldo;
- porcentaje;
- penalización;
- indicador de incorporación;
- indicador de revisión;
- payload completo del cálculo original.

#### Decisiones permitidas

```text
incorporar
no_incorporar
```

Cuando se decide incorporar:

```text
penalización incorporada = penalización potencial histórica
```

Cuando se decide no incorporar:

```text
penalización incorporada = 0
```

Esta decisión afecta únicamente al bloque:

```text
fecha_emision < fecha_corte_historico
```

La cartera corriente no forma parte del snapshot de decisión histórica.

#### Versionamiento e inmutabilidad

La combinación:

```text
fecha_corte_historico + versión
```

es única.

No existe una operación para editar una decisión ya registrada. Si posteriormente se autoriza un cambio:

1. se conserva la versión anterior;
2. se vuelve a calcular el universo;
3. se registra una nueva versión;
4. la versión más reciente pasa a ser la decisión vigente.

Una versión idéntica en datos y decisión es rechazada para evitar duplicados sin contenido nuevo.

El hash incluye:

- parámetros;
- decisión;
- resumen histórico;
- detalle histórico completo.

#### Servicio agregado

Se creó:

```text
GestorDecisionMoraHistorica
```

Responsabilidades:

1. validar decisión;
2. validar usuario;
3. exigir motivo;
4. ejecutar el cálculo de Fase 5;
5. aislar únicamente la cartera histórica;
6. calcular hash;
7. asignar versión;
8. guardar cabecera y detalle dentro de una transacción;
9. consultar la decisión vigente.

El servicio no:

- modifica facturas;
- modifica aplicaciones de pagos;
- modifica pagos;
- crea deuda del asesor;
- descuenta comisiones;
- cierra períodos.

#### Validación

Se verificó:

- decisión de incorporar;
- decisión de no incorporar;
- versión 1;
- versión 2;
- conservación de la versión anterior;
- penalización potencial;
- penalización incorporada;
- detalle exclusivo de facturas históricas;
- asesor activo;
- asesor inactivo;
- usuario y nombre de autorización;
- motivo obligatorio;
- rechazo de usuario inexistente;
- rechazo de decisión inválida;
- rechazo de versión idéntica;
- ausencia de cambios en las tablas fuente.

Resultado conjunto de Fases 1 a 6:

```text
65 pruebas aprobadas
531 aserciones
```

#### Aplicación sobre `profac_app`

Se aplicó únicamente la migración:

```text
2026_12_08_000002_create_comision_mora_historica_decision_tables
```

Se confirmó:

- tabla de decisión creada;
- tabla de detalle creada;
- índice único de corte y versión con sus dos columnas;
- dos llaves foráneas;
- cero decisiones guardadas;
- cero detalles guardados.

No se registró una decisión real durante esta fase.

Los valores calculados en la Fase 5 continúan siendo potenciales hasta que un usuario autorizado elija explícitamente:

```text
incorporar
```

o:

```text
no_incorporar
```

### 08/12/2026 - Ejecución de Fase 7

Se implementaron las exclusiones de mora globales y por período, con revocación e historial.

#### Modalidades disponibles

```text
factura global
cliente global
factura por período
cliente por período
```

Toda exclusión requiere:

- usuario válido;
- motivo obligatorio;
- objeto existente;
- alcance válido;
- período válido cuando corresponda.

#### Estructuras agregadas

```text
comision_mora_exclusion
comision_mora_exclusion_factura
comision_mora_exclusion_log
```

La cabecera registra:

- alcance;
- tipo de objeto;
- período;
- factura;
- cliente;
- aplicación sobre facturas futuras;
- cantidad de facturas congeladas;
- estado;
- clave activa única;
- motivo;
- usuario creador;
- usuario revocador;
- fecha y motivo de revocación.

La tabla de facturas congeladas se utiliza para las exclusiones globales de cliente que no deben alcanzar facturas futuras.

El historial registra:

- creación;
- revocación;
- usuario;
- nombre del usuario;
- motivo;
- payload del estado de la exclusión.

#### Exclusión global de factura

Excluye una factura específica en todos los cálculos posteriores mientras permanezca activa.

No afecta otras facturas del mismo cliente.

#### Exclusión de factura por período

Excluye una factura únicamente para el período indicado.

En períodos posteriores vuelve a participar, salvo que exista otra exclusión aplicable.

#### Exclusión de cliente por período

Excluye todas las facturas vencidas del cliente dentro del período indicado.

La exclusión se evalúa dinámicamente mientras el período permanezca abierto.

#### Exclusión global de cliente

Permite decidir si incluye facturas futuras.

##### Sin facturas futuras

Al crear la exclusión:

1. se obtienen las facturas existentes del cliente;
2. se congelan sus identificadores;
3. solamente esas facturas quedan cubiertas;
4. las facturas creadas posteriormente no se excluyen.

##### Con facturas futuras

La exclusión se aplica dinámicamente por cliente.

Toda factura actual o futura del cliente queda cubierta mientras la exclusión permanezca activa.

#### Prevención de duplicados

Cada exclusión activa genera una clave única compuesta conceptualmente por:

```text
alcance + tipo + período + objeto
```

La base de datos impide dos exclusiones activas equivalentes incluso ante solicitudes simultáneas.

Al revocar una exclusión, la clave activa se libera y permite crear una nueva exclusión futura conservando el historial anterior.

#### Revocación

Una exclusión:

- no se elimina;
- cambia de `activa` a `revocada`;
- registra usuario;
- registra fecha;
- exige motivo;
- agrega un evento al historial.

Una exclusión ya revocada no puede revocarse nuevamente.

#### Períodos cerrados

No se permite:

- crear exclusiones por período;
- revocar exclusiones por período;

cuando exista una Proyección Oficial cerrada para ese período.

Las exclusiones globales pueden revocarse posteriormente porque la revocación afecta cálculos futuros y no modifica snapshots históricos ya congelados.

#### Aplicación al cálculo

El servicio `GestorExclusionesMora` recibe el resultado de la Fase 5 y:

1. consulta exclusiones activas globales;
2. consulta exclusiones activas del período;
3. identifica coincidencias por factura o cliente;
4. permite múltiples motivos coincidentes;
5. conserva la penalización original;
6. calcula penalización excluida;
7. calcula penalización autorizada;
8. actualiza los resúmenes por asesor y cliente.

Por factura se agregan:

```text
excluida
exclusion_ids
exclusiones
penalizacion_excluida
penalizacion_autorizada
```

Fórmula:

```text
si la factura está excluida:
    penalización autorizada = 0

si no está excluida:
    penalización autorizada = penalización calculada
```

Esta fase continúa en modo de simulación. Aplicar una exclusión al cálculo no crea deuda ni descuentos.

#### Validación

Se verificó:

- factura global;
- cliente global sin facturas futuras;
- cliente global con facturas futuras;
- factura por período;
- cliente por período;
- congelamiento de facturas existentes;
- factura creada después de la exclusión;
- superposición de exclusiones;
- suma excluida;
- suma autorizada;
- agrupación por asesor;
- agrupación por cliente;
- revocación;
- historial de creación y revocación;
- rechazo de duplicados;
- unicidad bajo concurrencia;
- bloqueo de período cerrado.

Resultado conjunto de Fases 1 a 7:

```text
68 pruebas aprobadas
552 aserciones
```

#### Aplicación sobre `profac_app`

Se aplicó únicamente:

```text
2026_12_08_000003_create_comision_mora_exclusion_tables
```

Se confirmó:

- tres tablas creadas;
- clave única activa;
- cinco llaves foráneas;
- cero exclusiones;
- cero facturas congeladas;
- cero eventos de historial.

No se creó ninguna exclusión real durante la implementación.

### 08/12/2026 - Ejecución de Fase 8

Se implementó la cuenta corriente de deuda del asesor como un libro mayor inmutable.

#### Estructura agregada

```text
comision_asesor_deuda_movimiento
```

Cada movimiento registra:

- asesor;
- nombre congelado del asesor;
- estado del asesor;
- período;
- tipo;
- naturaleza;
- monto;
- saldo anterior;
- saldo posterior;
- tipo e identificador de referencia;
- clave de idempotencia;
- movimiento de origen;
- usuario que registra;
- nombre del usuario;
- motivo;
- fecha del movimiento.

#### Tipos de movimiento

```text
penalizacion
descuento_aplicado
ajuste
reversion
pago_administrativo
```

#### Naturalezas

```text
cargo
abono
```

Fórmula:

```text
cargo:
    saldo posterior = saldo anterior + monto

abono:
    saldo posterior = saldo anterior - monto
```

#### Penalización

Una penalización aumenta la deuda.

La misma mora puede generar una penalización nueva en períodos posteriores utilizando una clave diferente por cierre o versión.

Esto permite la recurrencia mensual confirmada por el negocio.

#### Descuento aplicado

El descuento aplicado disminuye la deuda.

Un descuento ordinario no puede superar la deuda disponible del asesor.

Esta regla es consistente con:

```text
descuento aplicado =
    mínimo(comisión disponible, deuda total)
```

#### Pago administrativo

Registra un pago directo del asesor hacia la empresa.

También se maneja como abono y no puede superar la deuda disponible.

#### Ajustes

Un ajuste puede ser:

- cargo;
- abono.

Requiere referencia, usuario y motivo.

Los ajustes no modifican movimientos anteriores.

#### Reversiones

Una reversión:

1. referencia el movimiento original;
2. utiliza la naturaleza contraria;
3. conserva el movimiento original;
4. crea un contramovimiento;
5. es idempotente;
6. solamente puede existir una por movimiento original.

No se permite revertir una reversión.

Si una corrección autorizada supera la deuda actual, el libro puede quedar con saldo negativo.

Este saldo negativo representa un crédito contable a favor del asesor, no una comisión mensual negativa. La Fase 9 deberá tratar:

```text
deuda anterior = máximo(saldo de cuenta, 0)
crédito anterior = máximo(-saldo de cuenta, 0)
```

#### Idempotencia

Cada movimiento requiere una clave única.

Si se repite exactamente la misma operación con la misma clave:

- se devuelve el movimiento existente;
- no se duplica el cargo o abono.

Si la misma clave se intenta utilizar con datos diferentes:

- la operación se rechaza.

La base de datos también protege:

- unicidad de la clave de idempotencia;
- una sola reversión por movimiento de origen.

#### Concurrencia

Antes de registrar un movimiento se bloquea la fila del asesor.

Esto serializa los movimientos de una misma cuenta y evita que dos operaciones calculen el mismo saldo anterior.

#### Asesores inactivos

La cuenta corriente acepta asesores inactivos.

Se conserva:

- identificador;
- nombre;
- estado al momento del movimiento.

El hecho de que el asesor esté inactivo no elimina ni perdona la deuda.

#### Servicio agregado

Se creó:

```text
CuentaCorrienteAsesor
```

Responsabilidades:

- registrar penalización;
- registrar descuento;
- registrar pago administrativo;
- registrar ajuste;
- registrar reversión;
- obtener saldo actual;
- obtener estado de cuenta completo.

La cuenta no depende de un campo editable de saldo. El saldo se obtiene de la suma de todos los cargos y abonos.

#### Validación

Se verificó:

- asesor activo;
- asesor inactivo;
- penalización recurrente en dos períodos;
- descuento aplicado;
- pago administrativo;
- ajuste de cargo;
- ajuste de abono;
- reversión;
- conservación del movimiento original;
- idempotencia;
- conflicto de clave;
- rechazo de pago mayor a la deuda;
- rechazo de reversión de reversión;
- crédito contable excepcional;
- saldo anterior y posterior.

Resultado conjunto de Fases 1 a 8:

```text
72 pruebas aprobadas
576 aserciones
```

#### Aplicación sobre `profac_app`

Se aplicó únicamente:

```text
2026_12_08_000004_create_comision_asesor_deuda_movimiento_table
```

Se confirmó:

- tabla creada;
- dos índices únicos;
- dos llaves foráneas;
- cero movimientos registrados.

No se creó deuda real durante esta fase.

### 08/12/2026 - Ejecución de Fase 9

Se implementó la consolidación en modo lectura de:

- Proyección Oficial;
- mora global;
- decisión histórica;
- exclusiones;
- deuda anterior;
- crédito anterior.

#### Servicio agregado

```text
ConsolidadorProyeccionMora
```

El servicio no recalcula la comisión.

La comisión base se obtiene exclusivamente de:

```text
ProyeccionOficial.comision_base_oficial
```

#### Requisitos previos

La consolidación se bloquea cuando:

1. la Proyección Oficial no está completa;
2. Política Anterior no está resuelta;
3. la mora no pasó por el control de exclusiones;
4. el período no coincide con la fecha de corte;
5. existe cartera histórica sin decisión vigente;
6. existe penalización autorizada sin asesor histórico;
7. la comisión oficial es negativa.

#### Decisión histórica

Cuando la decisión vigente es:

```text
incorporar
```

se utiliza la penalización histórica no excluida.

Cuando es:

```text
no_incorporar
```

la penalización histórica autorizada es cero.

La cartera corriente continúa aplicándose automáticamente en ambos casos.

#### Fórmulas por asesor

Saldo previo:

```text
deuda_anterior =
    máximo(saldo_cuenta_anterior, 0)

credito_anterior =
    máximo(-saldo_cuenta_anterior, 0)
```

Mora nueva:

```text
penalizacion_nueva_autorizada =
    penalizacion_historica_autorizada
    + penalizacion_corriente
    + penalizacion_sin_clasificar
```

Aplicación del crédito:

```text
credito_aplicado_mora =
    mínimo(credito_anterior, penalizacion_nueva_autorizada)

penalizacion_despues_credito =
    penalizacion_nueva_autorizada
    - credito_aplicado_mora
```

Monto a descontar:

```text
total_por_descontar =
    deuda_anterior
    + penalizacion_despues_credito
```

Aplicación sobre comisión:

```text
descuento_aplicado =
    mínimo(comision_base_oficial, total_por_descontar)

comision_final =
    comision_base_oficial
    - descuento_aplicado
```

Arrastre:

```text
deuda_siguiente =
    total_por_descontar
    - descuento_aplicado

credito_siguiente =
    credito_anterior
    - credito_aplicado_mora
```

La comisión final nunca queda negativa.

El crédito anterior:

- primero neutraliza mora nueva;
- no aumenta automáticamente la comisión base;
- continúa acumulado si no fue utilizado.

#### Universo de asesores

La consolidación incluye la unión de:

1. usuarios con comisión oficial;
2. asesores con mora;
3. asesores con movimientos en cuenta corriente.

Por lo tanto se conservan:

- asesores con comisión y sin mora;
- asesores con mora y sin comisión;
- asesores con deuda y sin comisión;
- asesores inactivos;
- asesores con crédito.

#### Contrato de salida

El resultado contiene:

```text
contrato_version
estado
periodo
fuente_comision
decision_historica
resumen
por_asesor
```

Por asesor se informa:

- comisión base oficial;
- saldo de cuenta anterior;
- deuda anterior;
- crédito anterior;
- penalización histórica potencial;
- penalización histórica autorizada;
- penalización corriente;
- penalización excluida;
- crédito aplicado;
- total por descontar;
- descuento aplicado;
- comisión final;
- deuda siguiente;
- crédito siguiente;
- facturas en mora;
- facturas excluidas;
- indicador de revisión.

#### Precisión

Se conserva la precisión de cuatro decimales de la Proyección Oficial para:

- comisión base;
- descuento aplicado;
- comisión final.

La mora y la cuenta corriente se manejan a dos decimales.

Esto evita sustituir o redondear prematuramente el valor oficial de Proyecciones.

#### Validación

Se verificó en una integración completa:

- decisión histórica de incorporar;
- decisión histórica de no incorporar;
- exclusión de factura;
- deuda anterior;
- crédito anterior;
- crédito aplicado a mora;
- comisión suficiente;
- comisión insuficiente;
- asesor sin comisión;
- asesor inactivo;
- arrastre de deuda;
- arrastre de crédito;
- comisión final igual a cero;
- ausencia de comisión negativa;
- ausencia de escrituras durante la consolidación;
- bloqueo sin decisión histórica;
- bloqueo de Proyección Oficial incompleta;
- bloqueo de mora sin procesar por exclusiones.

Ejemplo validado:

```text
comisión base oficial: L 190.00
deuda anterior: L 90.00
crédito anterior: L 15.00
penalización nueva autorizada: L 4.00
penalización excluida: L 2.00
crédito aplicado a mora: L 1.00
total por descontar: L 93.00
descuento aplicado: L 71.00
comisión final: L 119.00
deuda siguiente: L 22.00
crédito siguiente: L 14.00
```

Resultado conjunto de Fases 1 a 9:

```text
75 pruebas aprobadas
613 aserciones
```

#### Estado en `profac_app`

Esta fase no requirió migraciones.

No se ejecutó una consolidación oficial real porque todavía no existe:

- una decisión histórica autorizada;
- una Proyección Oficial completa guardada;
- un cierre en proceso.

El servicio queda preparado para alimentar la reorganización visual de la Fase 10.

### 08/12/2026 - Ejecución de Fase 10

Se reorganizó la pantalla de comisiones para que **Proyecciones** sea la única pestaña principal visible.

El código y los paneles heredados se conservaron internamente para no romper funciones existentes, pero ya no forman parte de la navegación principal.

#### Subpestañas del flujo

La pantalla ahora contiene:

1. **Resumen**.
2. **Comisiones proyectadas**.
3. **Mora global**.
4. **Exclusiones**.
5. **Cierre del período**.

Los filtros y los identificadores existentes de Proyecciones se conservaron. No se modificaron:

- el cálculo actual de escala;
- el cálculo de Política Anterior;
- las exportaciones actuales;
- el contenido de la tabla de proyecciones;
- el formato de Nómina Proyectada.

#### Simulación de mora

Se agregó un endpoint de lectura:

```text
GET /comision/reporte/proyecciones/mora
```

El endpoint recibe:

- fecha de corte;
- porcentaje;
- corte histórico por fecha de emisión;
- asesor seleccionado, cuando existe.

La respuesta utiliza directamente:

- `CalculadorMoraGlobalComisiones`;
- `GestorExclusionesMora`;
- `CuentaCorrienteAsesor`;
- decisión histórica vigente;
- versión más reciente de Proyección Oficial para el período.

No recalcula ni reemplaza la comisión base de Proyecciones.

La interfaz muestra:

- facturas vencidas;
- saldo vencido;
- penalización potencial;
- penalización autorizable después de exclusiones;
- asesores activos e inactivos;
- decisión histórica vigente o pendiente;
- exclusiones globales y del período;
- deuda o crédito anterior del asesor;
- resultado preliminar;
- lista de requisitos para el cierre.

#### Protección contra escrituras

La Fase 10 permanece en modo simulación.

La interfaz:

- no crea una Proyección Oficial;
- no registra una decisión histórica;
- no crea ni revoca exclusiones;
- no registra deuda;
- no aplica descuentos;
- no crea un cierre.

El botón de cierre permanece deshabilitado y explica que el cierre real todavía no está habilitado.

#### Validación

Se verificó:

- Proyecciones como única pestaña principal visible;
- presencia de las cinco subpestañas;
- conservación de los IDs usados por el JavaScript existente;
- ruta de simulación registrada;
- sintaxis PHP;
- sintaxis JavaScript;
- compilación de las vistas Blade;
- respuesta real del endpoint contra `profac_app` únicamente en lectura.

La simulación real al 08/12/2026 devolvió:

```text
1,948 facturas vencidas
25 asesores
L 151,776.69 de penalización autorizable antes de decisión histórica
```

Regresión limpia del módulo:

```text
47 pruebas aprobadas
349 aserciones
```

Las tres pruebas visuales nuevas aportan 17 aserciones y se ejecutaron exclusivamente con `profac_app_testing`.

### Alcance individual de la revisión oficial

Cuando la proyección se genera para un usuario, todo el contrato oficial queda limitado a ese asesor:

- la mora se recalcula y congela únicamente para el usuario seleccionado;
- los saldos anteriores de otros asesores no se incorporan al consolidado;
- la versión oficial recuperada debe coincidir con el `usuario_id` de los filtros actuales;
- el snapshot, las alertas de estado, las exclusiones, los detalles de cierre y los ajustes
  se serializan únicamente para ese asesor;
- las proyecciones globales conservan el comportamiento agregado existente.

Esta regla evita que una revisión individual muestre o contabilice asesores inactivos, mora,
deuda o ajustes pertenecientes a otras personas.

### Comisión preliminar, reservas y cierre

El flujo oficial se simplifica a dos estados operativos:

1. `preliminar`;
2. `cerrada`.

Al guardar una comisión preliminar se congela de forma auditable:

- el rango y la persona proyectada;
- las facturas y líneas de producto;
- el rol y la capacidad con que participa la persona;
- la escala, categoría, porcentajes y demás reglas aplicadas;
- las exclusiones técnicas;
- la Política Anterior;
- la mora, sus exclusiones y la decisión histórica aplicable;
- los saldos anteriores, descuentos, deuda siguiente y totales;
- el hash integral del snapshot.

Cada participación `persona + factura + rol + capacidad` queda reservada. Una participación
activa no puede incorporarse a otro rango para la misma persona. También se bloquean rangos
solapados de una misma persona.

Las correcciones del preliminar crean una nueva versión activa. La versión anterior y su
evidencia permanecen para auditoría, pero sus reservas se desactivan y se trasladan a la nueva
versión.

El cierre se ejecuta directamente desde la versión preliminar vigente por un usuario con
permiso. Antes de registrar movimientos, el backend vuelve a verificar el snapshot. Marcar
como pagada registra usuario, fecha y observación sin crear un tercer estado. Una reapertura
autorizada devuelve la comisión a `preliminar`, conserva el cierre histórico y exige una nueva
versión antes del siguiente cierre.

El cierre puede ejecutarse inmediatamente después de guardar el preliminar. Los hitos de
liberación gradual anteriores se conservan como evidencia histórica, pero ya no bloquean el
botón ni el servicio de cierre.

Cuando una comisión está `cerrada`, las acciones de guardar preliminar, verificar cambios y
cerrar nuevamente quedan deshabilitadas. Solo permanecen las operaciones posteriores
permitidas: pago, ajustes, anexo de mora y reapertura controlada.

El término funcional oficial es **Penalización por mora aplicada**. No representa un descuento
comercial. Los campos históricos `descuento_aplicado` se conservan únicamente por
compatibilidad técnica, mientras que interfaces, anexos, auditoría y nuevos movimientos usan
`penalizacion_mora_aplicada`.

El modal de progreso se cierra inmediatamente cuando todas las etapas terminan correctamente.
Solo permanece abierto cuando existe un error u observación que el usuario debe revisar.

La pestaña Mora global diferencia el saldo vencido de clientes de la deuda acumulada del
asesor. Para la persona seleccionada muestra deuda actual, penalización considerada en el
corte, deuda proyectada antes de aplicar la comisión y hasta doce meses de evolución real:
saldo inicial, penalización generada, penalización aplicada a comisión, ajustes y saldo final.
También explica en pantalla que la fecha de corte evalúa la cartera a ese día y que el corte
histórico separa facturas por su fecha de emisión.

El botón de decisión permanece disponible para usuarios autorizados aunque ya exista una
decisión. En ese caso permite crear una nueva versión, muestra marcada la opción vigente y
aclara que no aplicar la penalización en el corte no elimina las facturas vencidas.

La versión de una comisión preliminar es consecutiva por período y asesor. La primera
preliminar de cada persona comienza en versión 1, independientemente de las preliminares
guardadas para otros asesores durante el mismo mes.

## Preparación para recibir una copia local de producción

El paquete de base de datos del módulo está compuesto por estas migraciones, que deben
evaluarse y aplicarse en este orden:

1. `2026_12_08_000001_create_comision_proyeccion_oficial_tables.php`
2. `2026_12_08_000002_create_comision_mora_historica_decision_tables.php`
3. `2026_12_08_000003_create_comision_mora_exclusion_tables.php`
4. `2026_12_08_000004_create_comision_asesor_deuda_movimiento_table.php`
5. `2026_12_08_000005_create_comision_proyeccion_snapshot_completo_tables.php`
6. `2026_12_08_000006_create_comision_proyeccion_verificacion_table.php`
7. `2026_12_08_000007_add_comision_proyeccion_review_permissions.php`
8. `2026_12_08_000008_create_comision_proyeccion_cierre_tables.php`
9. `2026_12_08_000009_add_presentacion_pago_reapertura_ajustes.php`
10. `2026_12_08_000010_separate_comision_workflow_permissions.php`
11. `2026_12_08_000011_create_comision_liberacion_hito_table.php`
12. `2026_12_08_000012_simplify_commission_preliminary_flow.php`
13. `2026_12_08_000013_rename_mora_discount_movement.php`
14. `2026_12_08_000014_scope_commission_version_by_advisor.php`

### Protocolo obligatorio después de restaurar la copia

1. Confirmar que `DB_DATABASE` apunta a `profac_app`.
2. Consultar `php artisan migrate:status` y comparar exclusivamente las catorce migraciones
   anteriores.
3. Revisar tablas, columnas, índices y restricciones ya presentes en la copia para detectar
   cambios aplicados manualmente en producción.
4. Respaldar la base restaurada antes de modificarla.
5. Ejecutar cada migración pendiente con su `--path` exacto y primero con `--pretend --force`.
6. Si la simulación coincide con el estado esperado, ejecutar el mismo `--path` sin
   `--pretend`.
7. Verificar el estado de cada migración, las restricciones y los datos normalizados.
8. Ejecutar las pruebas automatizadas solamente contra `profac_app_testing` o una base
   temporal, nunca contra la copia `profac_app`.

No se debe ejecutar `php artisan migrate` sin `--path`: este repositorio conserva
migraciones antiguas pendientes que no pertenecen al despliegue de comisiones y podrían
alterar tablas existentes.

Estado de referencia antes de reemplazar la base local: las migraciones 000001 a 000014
figuran aplicadas en `profac_app`. La migración 000014 normalizó el preliminar activo de
Erling Peralta para noviembre de 2026 como versión 1.

### 28/12/2026 - Corrección de acceso a Proyección en `profac_app`

Esta revisión reemplaza el estado de migraciones descrito en la referencia anterior cuando
se trabaje con la copia local actual. No asumir que el historial de migraciones continúa
sincronizado después de restaurar o importar una base de datos.

#### Causa del error 403

La aplicación local estaba conectada mediante `.env` a:

```text
DB_DATABASE=profac_app
```

En esa base:

- existía y estaba activo el submenú padre `comisiones/general`;
- el rol `1` era `Administrador` y tenía acceso al submenú padre;
- no existía ninguna de las opciones hijas `comisiones/general/opcion/*`;
- no había permisos `rol_submenu` para esas opciones;
- la migración `2026_12_08_000010_separate_comision_workflow_permissions` figuraba
  pendiente;
- la tabla `comision_proyeccion_cierre`, las cuatro columnas de solicitud de reapertura
  y su llave foránea ya existían, aunque la migración que las registra no figuraba en
  `migrations`.

La pantalla exige `ver-proyecciones` en el servidor y el botón Generar Proyección exige
`simular-proyeccion`. Por eso contar únicamente con el permiso del submenú padre no evitaba
el 403.

#### Corrección realizada

1. Se confirmó el estado real de `profac_app` y se inspeccionó la estructura antes de tocarla.
2. Se creó un respaldo SQL completo de `profac_app` fuera del repositorio, antes de modificar
   la base.
3. Se hizo idempotente la parte estructural de la migración `000010`: comprueba cada columna
   y la llave foránea antes de intentar crearlas. Así puede completar una base cuyo esquema
   existe, pero cuyo historial de migraciones está incompleto.
4. Se aplicó únicamente la migración requerida:

   ```text
   php artisan migrate --path=database/migrations/2026_12_08_000010_separate_comision_workflow_permissions.php --force
   ```

   No se ejecutó `php artisan migrate` general ni se aplicaron automáticamente las demás
   migraciones pendientes.
5. La migración creó las ocho opciones que administra y asignó cada una al rol Administrador
   (`rol_id = 1`), incluido `ver-proyecciones` y `simular-proyeccion`.
6. La migración quedó registrada como ejecutada en `profac_app`, lote 4.

#### Validación posterior

- Los 20 usuarios actuales con el rol Administrador muestran el submenú `comisiones/general`.
- Los 20 tienen efectivos los permisos de ver y generar Proyección.
- El componente de la pantalla renderiza correctamente para el usuario Administrador.
- La prueba se realizó contra `profac_app`, no contra `profac_app_desarrollo`.

#### Procedimiento para volver a subir esta base

1. Exportar ahora la base local corregida `profac_app`; no reutilizar un respaldo anterior a
   esta corrección ni exportar accidentalmente `profac_app_desarrollo`.
2. Importar el respaldo en la base destinada a pruebas y confirmar que el Laravel remoto
   apunta a esa base en su propio `.env`.
3. Después de cambiar `.env` o restaurar una base, limpiar la configuración cacheada del
   Laravel remoto con `php artisan config:clear` y volver a generar la caché si el servidor
   usa `config:cache`.
4. En el servidor, verificar que exista `comisiones/general/opcion/ver-proyecciones`, que
   esté asignada a `rol_id = 1` y que el usuario autenticado tenga el rol Administrador.
5. Confirmar con `php artisan migrate:status --path=database/migrations/2026_12_08_000010_separate_comision_workflow_permissions.php`.
   Si la base restaurada tiene las opciones pero no registra la migración, ejecutar únicamente
   ese `--path`; la migración ahora comprueba columnas y llave foránea antes de crearlas.
6. No ejecutar migraciones generales sobre esta copia. Las migraciones antiguas pendientes
   deben revisarse individualmente contra el esquema antes de aplicarse.

Nota de validación: `--pretend` no representa correctamente las consultas de introspección
`Schema::hasColumn()` de esta migración y puede mostrar `ALTER TABLE` aunque las columnas ya
existan. Antes de aplicarla sobre una copia con historial incompleto, consultar el esquema
real; no usar la salida de `--pretend` como única prueba de que esas columnas faltan.

#### 28/12/2026 - Fechas efectivas de comisión faltantes en `profac_app`

Después de corregir los permisos, la pantalla aún devolvía un error SQL al generar la
proyección:

```text
Unknown column 'ap.fecha_comision_efectiva' in 'field list'
```

La causa era una diferencia de esquema en la misma base local `profac_app`: faltaban las
columnas `fecha_evento_comision`, `fecha_comision_efectiva` y `origen_fecha_comision`, y la
migración
`2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos` figuraba pendiente.
La consulta de Proyecciones utiliza esas fechas para asignar correctamente las comisiones a
su período efectivo.

Antes de modificar la base se generó otro respaldo SQL completo de `profac_app`. Se simuló y
aplicó únicamente esta migración:

```text
php artisan migrate --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php --force
```

No se ejecutaron migraciones generales ni se modificaron las fórmulas de comisión.

Verificación posterior sobre la base real `profac_app`:

- las tres columnas existen;
- existe el índice `idx_ap_fecha_comision_efectiva`;
- la migración figura ejecutada;
- la proyección del 01/11/2026 al 30/11/2026 respondió HTTP 200;
- resultado: 5,154 filas incluidas y 537 excluidas.

Al exportar una copia para el servidor de pruebas, usar el respaldo actualizado de `profac_app`
posterior a ambas correcciones. La copia debe incluir las opciones de permisos y la asignación
al rol Administrador, la fila de la migración `000010`, las tres columnas de fechas efectivas,
el índice y la fila de `2026_12_02_000001` en `migrations`. No subir una exportación anterior a
estas dos reparaciones.

#### Script de aplicación directa en servidor

Después de subir al servidor las versiones actuales de ambas migraciones, respaldar la base y
ejecutar desde la raíz del proyecto. El control inicial cancela la operación si Laravel no está
conectado a `profac_app`.

```bash
set -e

php artisan config:clear

php artisan tinker --execute='
if (DB::connection()->getDatabaseName() !== "profac_app") {
    throw new RuntimeException("Base inesperada; se cancela la operación.");
}
echo "Base verificada: profac_app" . PHP_EOL;
'

php artisan migrate \
  --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php \
  --force

php artisan migrate \
  --path=database/migrations/2026_12_08_000010_separate_comision_workflow_permissions.php \
  --force

php artisan migrate:status \
  --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php

php artisan migrate:status \
  --path=database/migrations/2026_12_08_000010_separate_comision_workflow_permissions.php
```

Ambas migraciones son idempotentes para columnas, índice y llave foránea existentes. No ejecutar
`php artisan migrate` sin `--path`: el estado histórico de esta base puede mostrar otras
migraciones pendientes que no forman parte de esta corrección. Si la verificación muestra que
una migración ya figura `Ran` pero faltan sus objetos o permisos, detenerse y comparar el esquema
antes de alterar manualmente la tabla `migrations`.

### 30/12/2026 - Correcciones funcionales de mora, cierre y Nómina Proyectada

Esta sesión se concentró en comprobar el comportamiento real de la mora global dentro de
Proyecciones, corregir el alcance de las decisiones históricas, sincronizar la Nómina
Proyectada con el resultado oficial y hacer más claro el estado del proceso para el usuario.

#### Diferencia entre exclusión y decisión histórica

Se confirmó que son mecanismos diferentes:

- Una **exclusión** retira una factura o cliente del monto autorizable según su alcance y
  vigencia.
- La decisión **Aplicar / No aplicar mora histórica** determina si la cartera emitida antes
  del corte histórico se incorpora a la penalización del mes consultado.
- Seleccionar **No aplicar** no elimina facturas ni crea una exclusión. Por eso no debe aparecer
  en la lista de exclusiones.
- La mora corriente no depende de la decisión sobre la cartera histórica.

La interfaz fue ajustada para distinguir ambos conceptos. En la subpestaña Exclusiones ahora
se muestra también un panel informativo de la decisión histórica con:

- decisión aplicada;
- versión;
- mora histórica potencial;
- mora histórica aplicada;
- mora corriente aplicada;
- usuario;
- fecha;
- motivo.

#### Alcance mensual de la decisión histórica

Se detectó que la consulta de la decisión utilizaba únicamente la fecha de corte histórico.
Esto provocaba que una decisión registrada para noviembre pudiera reutilizarse al consultar
diciembre.

Se corrigió el comportamiento para que la decisión sea propia de cada mes de cálculo:

```text
mes de noviembre + No aplicar = no se cobra la histórica en noviembre
mes de diciembre = requiere su propia decisión
```

La decisión de noviembre no elimina definitivamente la cartera ni impide que vuelva a
evaluarse en diciembre. Las versiones continúan siendo auditables por corte histórico, sin
alterar el esquema ni el índice existente.

Los cambios principales se realizaron en:

- `app/Services/Comisiones/GestorDecisionMoraHistorica.php`;
- `app/Services/Comisiones/ConsolidadorProyeccionMora.php`;
- `app/Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php`.

Se añadieron pruebas que confirman que una decisión de noviembre no satisface la decisión
requerida para diciembre.

#### Explicación de la diferencia entre noviembre y diciembre

La diferencia de penalización no correspondía a una duplicación. Se verificó con datos reales
que la fecha de corte de diciembre alcanzaba muchas más facturas vencidas.

Para Erling se comprobó:

```text
Noviembre:
  Facturas consideradas:       8
  Saldo vencido:               L 32,550.65
  Penalización potencial:      L    325.50

Diciembre:
  Facturas consideradas:      50
  Saldo vencido:               L 756,064.89
  Penalización potencial:      L   7,560.65
```

De las 50 facturas de diciembre:

- 8 continuaban desde noviembre;
- 35 habían sido emitidas antes de diciembre, pero vencieron durante diciembre, generando
  L 6,523.38 de penalización;
- 7 fueron emitidas y vencieron en diciembre, generando L 711.77.

También se confirmó que las líneas identificadas como Retención Mora y la penalización global
no estaban cobrando dos veces las mismas facturas: correspondían a conjuntos y conceptos
diferentes.

#### Interpretación de la mora de Sulay en diciembre

Para Sulay se verificaron 47 facturas de 25 clientes, con el siguiente resultado:

```text
Saldo vencido:                 L 727,230.99
Penalización autorizable:      L   7,272.34
Mora histórica:
  46 facturas                  L   7,260.68
Mora corriente:
   1 factura                   L      11.66
Exclusiones:                   L       0.00
```

Los conceptos se interpretan así:

- **Mora histórica potencial:** penalización calculada sobre toda la cartera histórica antes
  de decidir si se incorpora.
- **Mora histórica aplicada:** parte de la histórica que efectivamente se autoriza para el mes.
- **Mora corriente aplicada:** penalización correspondiente a cartera corriente; no depende de
  la decisión histórica.
- **Penalización autorizable:** suma que puede consolidarse después de decisiones y exclusiones.

La pantalla ahora conserva visible el valor potencial, aunque la comisión preliminar permanezca
pendiente hasta que se tome la decisión del mes.

#### Deuda pendiente y momento en que se oficializa

Para Sulay en noviembre se comprobó una versión preliminar con:

```text
Comisión base:                 L 3,172.41
Penalización aplicada:         L 5,654.14
Comisión final:                L     0.00
Saldo pendiente:               L 2,481.73
```

La deuda no se registra como movimiento oficial al guardar solamente un preliminar. Se
oficializa al cerrar el período. El preliminar funciona como una simulación congelada para
revisión, mientras que el cierre crea el efecto definitivo en la cuenta corriente del asesor.

La fórmula consolidada quedó documentada y aplicada así:

```text
penalización nueva =
    mora histórica autorizada
  + mora corriente
  + mora sin clasificar

total por descontar =
    deuda anterior
  + penalización nueva después de créditos

descuento aplicado = mínimo(comisión base, total por descontar)
comisión final      = comisión base - descuento aplicado
deuda siguiente     = total por descontar - descuento aplicado
```

#### Corrección de permisos del flujo oficial

El usuario Yefry Ortiz podía crear preliminares, pero inicialmente no tenía permisos para
revisar ni cerrar. Además, en la base existían solamente 8 de las 14 opciones del flujo de
Proyecciones.

Se crearon idempotentemente las seis opciones faltantes:

- revisar;
- autorizar;
- cerrar;
- pagar;
- reabrir;
- ajustar.

Las 14 opciones del módulo quedaron asignadas:

- directamente a Yefry Ortiz, usuario ID 2;
- al rol Administrador, rol ID 1.

De esta forma, cualquier usuario que tenga el rol Administrador recibe el conjunto completo de
permisos del flujo. Se verificó en la base que las 14 comprobaciones de permiso fueran
verdaderas.

Para que el módulo funcione correctamente, el rol Administrador debe tener asignado primero el
acceso al submenú padre:

```text
comisiones/general
```

También debe tener asignadas las siguientes 14 opciones:

```text
comisiones/general/opcion/ver-proyecciones
comisiones/general/opcion/simular-proyeccion
comisiones/general/opcion/crear-borrador
comisiones/general/opcion/exclusiones-periodo
comisiones/general/opcion/exclusiones-globales
comisiones/general/opcion/decidir-mora-historica
comisiones/general/opcion/revisar-proyeccion
comisiones/general/opcion/autorizar-proyeccion
comisiones/general/opcion/cerrar-proyeccion
comisiones/general/opcion/pagar-proyeccion
comisiones/general/opcion/solicitar-reapertura
comisiones/general/opcion/reabrir-proyeccion
comisiones/general/opcion/ajustar-proyeccion
comisiones/general/opcion/ver-auditoria
```

Estos permisos cubren la consulta, simulación, creación de preliminares, administración de
exclusiones, decisión mensual de mora histórica, revisión, autorización, cierre, pago,
solicitud de reapertura, reapertura, ajustes y auditoría.

La asignación debe realizarse en `rol_submenu` para el rol Administrador, no solamente como
permiso directo de un usuario. Así, cualquier usuario actual o futuro que reciba dicho rol
heredará automáticamente el flujo completo. Una excepción directa en `usuario_submenu` con
`permitido = 0` revoca el permiso heredado, por lo que no deben existir revocaciones de estas
opciones para usuarios Administrador si se espera acceso completo.

Validación realizada sobre `profac_app` el 30/12/2026:

- acceso padre asignado al rol Administrador;
- 14 opciones existentes;
- 14 opciones asignadas al rol Administrador;
- 20 usuarios con el rol Administrador comprobados;
- todos los usuarios comprobados recibieron 14 de 14 permisos;
- no se encontraron revocaciones directas sobre estas opciones.

#### Sincronización de la Nómina Proyectada con la comisión oficial

La exportación mostraba inicialmente la comisión base completa, aun cuando la mora consumía
toda la comisión y el resultado oficial era L 0.00.

Se integró el mismo consolidado de mora utilizado por el cierre. La Nómina Proyectada ahora
incluye:

- deuda anterior;
- mora histórica aplicada;
- mora corriente aplicada;
- total de deuda y mora;
- deducción utilizada contra la comisión;
- comisión después de mora;
- total a pagar;
- saldo de mora que continúa al siguiente mes.

En la pantalla también se añadió la línea **Deducción por mora global** debajo de la comisión
base, para explicar visualmente cómo se obtiene la comisión final.

Por solicitud del usuario, el valor **Saldo a trasladar** fue retirado de la tarjeta Resumen.
Esto no elimina la deuda ni modifica el cálculo; únicamente evita mostrar ese concepto en esa
tarjeta.

#### Uso del snapshot oficial en períodos ya gestionados

Se encontró un caso importante al volver a consultar un período cerrado: si se recalculaba con
los saldos actuales, la deuda creada por ese mismo cierre podía aparecer como deuda anterior y
duplicar visualmente el importe.

Para impedirlo, la exportación ahora utiliza el snapshot activo de
`comision_proyeccion_asesor_resumen` cuando el período ya tiene una versión preliminar o
cerrada. Así, la Nómina Proyectada reproduce los montos oficiales congelados y no vuelve a
consolidar contra movimientos posteriores.

La Nómina real de Sulay para noviembre quedó verificada con:

```text
Comisión base:                 L 3,172.4106
Deuda anterior:                L     0.00
Mora histórica aplicada:       L 5,654.14
Deducción contra comisión:     L 3,172.4106
Comisión a pagar:              L     0.00
Saldo pendiente siguiente:     L 2,481.73
```

#### Estados visibles de la proyección

Se añadieron indicadores de estado en Resumen y Exclusiones:

- **SIN GESTIONAR:** no existe una versión oficial para el período;
- **PRELIMINAR GUARDADA:** existe una versión activa en estado preliminar;
- **CERRADA:** el período fue cerrado y todavía no registra pago;
- **PAGADA:** el cierre tiene fecha de pago.

El propósito es que el usuario pueda identificar inmediatamente si está observando un cálculo
sin guardar, un preliminar, un cierre oficial o una comisión ya pagada.

#### Estado y auditoría en el archivo Excel

La Nómina Proyectada incorpora el estado oficial existente al momento de la descarga, el
usuario que realizó la descarga y la fecha y hora. La presentación final quedó simplificada a
una sola línea:

```text
ESTADO: CERRADA | DESCARGADA POR: Yefry Ortiz | FECHA: 30/12/2026 11:32
```

La hoja Excel queda protegida para impedir cambios accidentales en el estado y en los montos
oficiales. Solamente la celda manual de retención en la fuente permanece desbloqueada para
edición.

Los cambios de la exportación se implementaron principalmente en:

- `app/Exports/Comisiones/ProyeccionNominaSheet.php`;
- `app/Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php`.

#### Cambios de interfaz

Se modificaron:

- `resources/views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php`;
- `public/js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js`.

Los cambios incluyen:

- etiquetas más claras para mora potencial y aplicada;
- desglose de mora histórica y corriente;
- panel de decisión histórica en Exclusiones;
- banners de estado oficial;
- estado visible también en Resumen;
- deducción por mora global debajo de la comisión base;
- envío de los valores consolidados al exportador de Excel.

#### Pruebas y verificaciones realizadas

Se actualizaron o añadieron pruebas en:

- `tests/Feature/Comisiones/DecisionMoraHistoricaTest.php`;
- `tests/Feature/Comisiones/ConsolidadorProyeccionMoraTest.php`;
- `tests/Feature/Comisiones/ProyeccionesWorkflowViewTest.php`;
- `tests/Unit/ProyeccionNominaSheetTest.php`.

Se verificó:

- que una decisión histórica solo sea válida para su mes;
- que noviembre no satisfaga la decisión requerida en diciembre;
- que los estados y detalles de decisión aparezcan en la interfaz;
- que la exportación use los montos oficiales después de mora;
- que el Excel contenga estado, descargador y fecha en una sola fila;
- que la hoja permanezca protegida;
- que la retención en la fuente continúe editable;
- que el archivo real de Sulay reproduzca la comisión final L 0.00 y el saldo pendiente
  L 2,481.73.

La validación final de `ProyeccionNominaSheetTest` terminó correctamente con:

```text
2 pruebas aprobadas
66 aserciones
```

También se validó la sintaxis PHP del exportador y la sintaxis JavaScript de los cambios de
interfaz. Las pruebas que requieren base de datos se ejecutaron únicamente sobre
`profac_app_testing` o bases temporales protegidas, nunca sobre la copia operativa
`profac_app`.

#### 30/12/2026 - Auditoría y reparación de `profac_app_desarrollo`

Se confirmó que la aplicación estaba conectada realmente a:

```text
DB_DATABASE=profac_app_desarrollo
```

La configuración de Laravel no estaba cacheada, por lo que el valor activo coincidía con el
archivo `.env`.

Antes de modificar la base se creó un respaldo SQL completo de `profac_app_desarrollo` fuera
del repositorio. El respaldo terminó correctamente con un tamaño aproximado de 542 MB.

La auditoría inicial encontró:

- las 18 tablas del flujo oficial de Comisiones ya existían;
- las 14 migraciones históricas de Comisiones no figuraban en `migrations`;
- faltaban `fecha_evento_comision`, `fecha_comision_efectiva` y
  `origen_fecha_comision` en `aplicacion_pagos`;
- faltaba el índice `idx_ap_fecha_comision_efectiva`;
- no existían las 14 opciones de Proyecciones en `sub_menu`;
- por lo anterior, los usuarios Administrador no recibían los permisos de Proyecciones.

No se ejecutó `REPARAR_FECHAS_EFECTIVAS_COMISION.sql`, porque ese archivo contiene
`USE profac_app` y habría modificado una base diferente a la seleccionada.

Se aplicó únicamente la migración oficial de fechas efectivas:

```text
2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos
```

Quedó registrada en el lote 4. Se verificaron las tres columnas y el índice.

También se creó y aplicó la migración idempotente:

```text
2026_12_30_124800_ensure_admin_commission_permissions
```

Esta migración:

- exige que exista el submenú padre `comisiones/general`;
- localiza el rol por el nombre `Administrador`;
- asigna el submenú padre al rol;
- crea las 14 opciones faltantes sin duplicarlas;
- asigna las 14 opciones al rol Administrador;
- sirve para usuarios actuales y futuros que reciban ese rol.

La migración quedó registrada en el lote 5.

Después se comparó el esquema existente con los objetos requeridos por las 14 migraciones
históricas. Se comprobaron:

- las 18 tablas;
- las columnas de snapshot, verificación, cierre, pago, reapertura y versiones;
- todos los índices esperados;
- todas las llaves foráneas esperadas;
- el índice único de versión por período y asesor;
- ausencia de versiones duplicadas;
- ausencia de más de una versión activa por período y asesor;
- ausencia de movimientos con el tipo anterior `descuento_aplicado`.

Como el esquema y la transformación de datos ya estaban materializados, las 14 migraciones
históricas se registraron como baseline en el lote 6. Esto evita que Artisan intente volver a
crear tablas y columnas existentes. No se ejecutó `php artisan migrate` general.

Validación final en `profac_app_desarrollo`:

```text
Opciones esperadas:                   14
Opciones existentes y activas:        14
Opciones asignadas al Administrador:  14
Usuarios Administrador comprobados:   20
Usuarios con permisos faltantes:       0
Revocaciones directas encontradas:     0
```

La proyección real de noviembre de 2026 respondió HTTP 200 sin errores SQL. Esta base no
contenía proyecciones ni cierres guardados al momento de la revisión, por lo que el resultado
del cálculo fue vacío, pero confirmó que la consulta completa puede ejecutarse con el esquema
reparado.

La suite focalizada se ejecutó contra `profac_app_testing`, no contra desarrollo:

```text
19 pruebas aprobadas
186 aserciones
```

La primera ejecución de pruebas fue bloqueada correctamente por la protección de
`tests/CreatesApplication.php` al detectar `profac_app_desarrollo`; luego se repitió con
`DB_DATABASE=profac_app_testing`.

##### Procedimiento exacto de ejecución

###### Estado actual de `profac_app_desarrollo`

No se debe ejecutar ninguna reparación adicional. Esta base ya tiene:

- las columnas e índice de fechas efectivas;
- la migración oficial de fechas efectivas registrada;
- las 14 opciones de Proyecciones;
- las 14 opciones asignadas al rol Administrador;
- la migración de garantía de permisos registrada;
- las 14 migraciones históricas de Comisiones registradas como baseline.

No volver a ejecutar `REPARAR_FECHAS_EFECTIVAS_COMISION.sql` ni intentar aplicar manualmente
las mismas columnas.

###### Procedimiento para una nueva copia de base de datos

1. Configurar `.env` con el nombre exacto de la base que se revisará:

   ```text
   DB_DATABASE=nombre_de_la_base
   ```

2. Limpiar la configuración de Laravel:

   ```bash
   php artisan config:clear
   ```

3. Confirmar la base real antes de modificarla:

   ```bash
   php artisan tinker --execute='
   echo DB::connection()->getDatabaseName() . PHP_EOL;
   '
   ```

4. Crear un respaldo SQL completo de esa base.

5. Consultar el estado de las migraciones específicas:

   ```bash
   php artisan migrate:status \
     --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php

   php artisan migrate:status \
     --path=database/migrations/2026_12_30_124800_ensure_admin_commission_permissions.php
   ```

6. Si la migración de fechas efectivas figura `Pending` y las tres columnas no existen,
   ejecutar solamente:

   ```bash
   php artisan migrate \
     --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php \
     --force
   ```

7. Si la migración de permisos figura `Pending`, ejecutar:

   ```bash
   php artisan migrate \
     --path=database/migrations/2026_12_30_124800_ensure_admin_commission_permissions.php \
     --force
   ```

8. Verificar:

   - las tres columnas de fechas efectivas;
   - el índice `idx_ap_fecha_comision_efectiva`;
   - el submenú padre `comisiones/general`;
   - las 14 opciones `comisiones/general/opcion/*`;
   - las 14 asignaciones en `rol_submenu` para el rol Administrador;
   - ausencia de revocaciones directas para usuarios Administrador.

9. Ejecutar las pruebas únicamente contra una base terminada en `_testing`:

   ```bash
   DB_DATABASE=profac_app_testing php artisan test \
     --filter=ProyeccionesWorkflowViewTest
   ```

   En Windows PowerShell:

   ```powershell
   $env:DB_DATABASE = 'profac_app_testing'
   php artisan test --filter=ProyeccionesWorkflowViewTest
   ```

###### Casos que requieren detenerse

Detener el procedimiento y revisar el esquema antes de continuar si ocurre cualquiera de
estos casos:

- la migración figura `Ran`, pero falta alguna columna, índice, tabla u opción;
- la migración figura `Pending`, pero sus tablas o columnas ya existen;
- la base conectada no coincide con la indicada por el usuario;
- no se pudo generar un respaldo;
- existen versiones activas duplicadas para el mismo período y asesor;
- algún usuario Administrador tiene una revocación directa de las opciones de Comisiones.

Si las 18 tablas existen, pero las 14 migraciones históricas figuran `Pending`, no se deben
ejecutar esas migraciones directamente porque intentarían volver a crear objetos existentes.
Primero se debe comparar completamente el esquema, los índices, las llaves foráneas y las
transformaciones de datos. Solo después de validar todos los objetos se pueden registrar como
baseline en `migrations`.

###### Comandos y archivos que no deben ejecutarse de forma general

No ejecutar:

```bash
php artisan migrate
```

Este repositorio puede contener migraciones antiguas pendientes que no pertenecen a la
reparación actual.

Tampoco ejecutar `REPARAR_FECHAS_EFECTIVAS_COMISION.sql` sin revisar primero su instrucción
`USE`. El archivo actualmente apunta a:

```sql
USE `profac_app`;
```

Por eso no corresponde a `profac_app_desarrollo`. El método recomendado es siempre la
migración oficial con su `--path` exacto. El script SQL se reserva únicamente para una
reparación manual extraordinaria, después de respaldar la base y cambiar explícitamente
`USE` al nombre correcto.

