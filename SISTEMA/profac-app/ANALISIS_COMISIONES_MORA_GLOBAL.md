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

