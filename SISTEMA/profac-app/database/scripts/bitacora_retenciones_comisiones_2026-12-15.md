# Bitácora de retenciones, cierres y comisiones

**Fecha:** 15 de diciembre de 2026  
**Base de datos revisada:** `profac_app_desarrollo`

## Objetivo

Analizar el efecto de las retenciones de ISV sobre el saldo y cierre de las
facturas, determinar cuándo se generan las comisiones en Proyecciones y corregir
los casos nuevos que podían quedar con saldo cero pero sin cierre ni comisión.

## Flujo identificado

1. Una retención con estado **APLICA** reduce el saldo de la aplicación de pagos
   por el monto retenido.
2. Cuando el saldo llega a cero, la aplicación debe:
   - Normalizar el saldo.
   - Marcar `estado_cerrado = 2`.
   - Registrar usuario y fecha de cierre.
   - Generar los registros de comisión.
   - Aplicar la mora cuando corresponda.
   - Procesar las comisiones de los participantes.
3. Proyecciones muestra aplicaciones activas técnicamente cerradas, con saldo
   cero y fecha efectiva dentro del rango consultado.
4. La base de comisión se obtiene de las líneas de producto. La retención de ISV
   no reduce directamente la base comisionable.

## Problema del residuo de un centavo

Se analizó la factura `000-001-01-00045618`:

- Subtotal: L 3,808.50.
- ISV: L 571.27.
- Total: L 4,379.78.
- Saldo previo a la retención: L 571.28.
- Saldo resultante al aplicar la retención: L 0.01.

El cierre exigía que el saldo llegara prácticamente a cero. La diferencia de un
centavo impedía cerrar la factura y, por consecuencia, generar sus comisiones.

### Corrección aplicada

En `Pagos::gestionRetencion` se estableció una tolerancia contable estricta:

```php
abs(round($saldoPost, 2)) <= 0.01
```

Cuando el saldo final está entre L -0.01 y L 0.01:

1. Se normaliza a L 0.00.
2. Continúa el cierre normal.
3. Se generan y procesan las comisiones según las reglas vigentes.

La tolerancia solo cubre diferencias máximas de un centavo. No perdona saldos
mayores ni altera facturas históricas automáticamente.

## Factura `000-001-01-00043338`

### Datos principales

- Factura ID: 28422.
- Aplicación de pagos: 35713.
- Total: L 18,457.50.
- Retención aplicada: L 2,407.50.
- Fecha de retención: 11/11/2026.
- Abono activo: L 16,050.00.
- Fecha real de pago: 26/11/2026.
- Fecha de registro del abono: 04/12/2026.

La retención no debía cerrar por sí sola la factura porque todavía quedaba
pendiente el subtotal de L 16,050.00. El cierre debía producirse al registrar el
abono final.

### Participantes identificados

- Facturadora: Yosselin Palma, usuario 83, Teleaseasor.
- Gestora: Yosselin Palma, usuario 83, Gestor de Entrega.
- Vendedor: OFICINA, usuario 24, Asesor Comercial.
- Yosselin Vendedor, usuario 99, no participa en esta factura.

### Comisión estimada

- OFICINA: aproximadamente L 272.45 netos.
- Yosselin Palma como Teleaseasor: L 116.76.
- Yosselin Palma como Gestora: L 62.27.
- Total neto aproximado: L 451.48.

La mora estimada considera el período entre el vencimiento del 27/08/2026 y el
pago del 26/11/2026.

## Causa del cierre incompleto

El cliente tenía un crédito disponible negativo:

```text
Crédito inicial:  L 65,000.00
Crédito actual:  -L 44,706.60
```

El proceso de registro ejecutaba las operaciones en este orden:

1. Guardaba el abono.
2. El procedimiento almacenado reducía el saldo.
3. Intentaba convertir el crédito del cliente a centavos.
4. Cerraba la factura y generaba las comisiones.

El conversor original aceptaba únicamente montos positivos. Al recibir
`-44706.60`, lanzaba una `InvalidArgumentException`. El abono y el saldo cero ya
habían sido persistidos, pero la ejecución se detenía antes del cierre y de la
generación de comisiones.

El método capturaba solamente `QueryException`, por lo que este error no se
presentaba correctamente al usuario y podía producir un modal vacío o una
respuesta HTTP 500.

### Estado incompleto encontrado

Inicialmente:

```text
saldo = 0.00
estado_cerrado = 0
fecha_cierre_factura = NULL
comisiones activas = 0
```

Durante la investigación, `estado_cerrado` cambió externamente a `2`, pero quedó
con `usr_cerro = 0`, `fecha_cierre_factura = NULL` y sin comisiones. Ese cambio
no fue realizado durante esta sesión.

## Corrección preventiva para créditos negativos

Se agregó `ComisionDepositoPromerica::centavosConSigno()` para convertir saldos
contables positivos o negativos sin relajar la validación de los pagos.

También se corrigió `ComisionDepositoPromerica::decimal()` para representar
correctamente cantidades negativas.

`Pagos::guardarCreditos` utiliza el conversor firmado exclusivamente para el
crédito disponible del cliente.

Ejemplo cubierto:

```text
-L 44,706.60 + L 16,050.00 = -L 28,656.60
```

Los abonos y depósitos continúan usando `centavos()`, que rechaza importes
negativos. No se modificaron porcentajes, escalas, fórmulas ni reglas de mora.

### Resultado esperado para casos nuevos

Si un cliente tiene crédito negativo, su actualización ya no debe interrumpir
el flujo. Cuando el saldo de la factura llegue a cero, el sistema podrá continuar
con el cierre y la generación de las comisiones.

Esta corrección no recupera automáticamente las facturas históricas incompletas.

## Histórico de retenciones de Banco Atlántida

Se consultaron los seguimientos 11 al 14 mostrados en la pantalla:

| Seguimiento | Factura | Aplicación | Usuario que marcó | Fecha |
|---:|---|---:|---|---|
| 11 | `000-001-01-00042974` | 35294 | Graylin Quezada, ID 7 | 29/07/2026 11:19:41 |
| 12 | `000-001-01-00042977` | 35385 | Graylin Quezada, ID 7 | 29/07/2026 11:20:14 |
| 13 | `000-001-01-00042978` | 35314 | Graylin Quezada, ID 7 | 29/07/2026 11:20:45 |
| 14 | `000-001-01-00042975` | 35310 | Graylin Quezada, ID 7 | 29/07/2026 11:21:15 |

Todos continúan pendientes, con observación `ABONO 1`, sin fecha ni usuario de
resolución.

## Simulación de regularización histórica

Se creó un simulador SQL de solo lectura para facturas con fecha efectiva entre
noviembre y diciembre de 2026:

- 42 facturas candidatas sin comisión activa.
- 27 aplicables con la configuración disponible.
- 15 con problemas de configuración.
- Comisión bruta estimada: L 27,911.29.
- Mora estimada: L 97.66.
- Comisión neta estimada: L 27,813.63.

Acciones simuladas para las 27 aplicables:

- 23 requieren cierre y generación de comisión.
- 3 requieren completar fecha de cierre y generar comisión.
- 1 requiere generar la comisión faltante sin cambiar el cierre.

El simulador contiene un único `SELECT`. No actualiza, inserta ni elimina datos.
No se ejecutó ninguna regularización.

## Archivos modificados

- `app/Livewire/CuentasPorCobrar/Pagos.php`
  - Tolerancia de +/- L 0.01 al cerrar mediante retención.
  - Uso del conversor firmado para actualizar créditos negativos.
- `app/Services/ComisionDepositoPromerica.php`
  - Nuevo método `centavosConSigno()`.
  - Formato correcto de cantidades negativas en `decimal()`.
- `tests/Unit/ComisionDepositoPromericaTest.php`
  - Cobertura del crédito negativo del caso real.
  - Confirmación de que los pagos continúan rechazando montos negativos.
- `database/scripts/simular_regularizacion_cierres_comision_nov_dic_2026.sql`
  - Simulación histórica de solo lectura.

## Validaciones realizadas

- Sintaxis de `Pagos.php`: correcta con PHP 8.3.30.
- Sintaxis de `ComisionDepositoPromerica.php`: correcta con PHP 8.3.30.
- Cinco pruebas monetarias focalizadas: correctas.
- Once aserciones verificadas.
- La prueba completa del archivo presenta una falla preexistente y no relacionada
  en la exportación Excel: espera 20 columnas y actualmente recibe 21.

## Pendientes

1. No regularizar la factura `000-001-01-00043338` hasta recibir autorización.
2. No ejecutar todavía la regularización de las 27 facturas aplicables.
3. Revisar las 15 candidatas con problemas de configuración antes de cualquier
   procesamiento definitivo.
4. Para una regularización futura, reutilizar los servicios PHP existentes:
   `GeneradorFacturasComision`, `AplicadorRetencionesMora` y
   `ProcesadorComisiones`.
5. Evaluar una transacción integral para evitar que un pago pueda persistirse
   parcialmente si aparece una excepción después del procedimiento almacenado.

## Estado al cierre de esta bitácora

- La tolerancia de un centavo está implementada para nuevos cierres por retención.
- Los créditos negativos ya no bloquean ese punto del flujo de pagos.
- Las reglas y montos de comisión no fueron alterados.
- No se modificaron facturas ni comisiones históricas.
- No se ejecutaron actualizaciones sobre las candidatas del simulador.

## Columna de fecha de aplicación de retención

Se agregó **Fecha aplicación retención** inmediatamente después de **Retención
sin aplicar** exclusivamente en la exportación Excel del Libro de Cobros.

La tabla web y el PDF conservan su estructura anterior.

La fecha proviene de `factura_retencion_seguimiento.fecha_resolucion` cuando el
seguimiento tiene estado `aplicada`. Los registros históricos que no tengan esa
trazabilidad permanecen vacíos; no se utiliza una fecha aproximada.

También se conectó la columna **Retención sin aplicar** con
`aplicacion_pagos.retencion_isv_factura` cuando la aplicación está activa y
tiene un monto de retención. El monto se conserva en reportes históricos aunque
la retención ya haya sido aplicada; la columna **Fecha aplicación retención**
permite distinguir si sigue pendiente o cuándo fue resuelta.

Caso verificado: la factura `000-001-01-00043777` tiene una retención de
L 26,420.43, marcada el 19/11/2026 y aplicada el 14/12/2026. El Libro de Cobros
de noviembre debe conservar el monto y mostrar la fecha de aplicación.

### Corrección del monto de retención en reportes históricos

Se detectó que el Excel del Libro de Cobros de noviembre mostraba el movimiento
de la factura `000-001-01-00043777`, pero dejaba vacía la columna **Retención sin
aplicar**.

Datos verificados en `profac_app_desarrollo`:

- Factura ID: 28861.
- Aplicación de pagos: 36221.
- Abono ID: 30909.
- Fecha de pago: 18/11/2026.
- Monto del movimiento: L 222,101.22.
- Monto de retención ISV: L 26,420.43.
- Seguimiento marcado: 19/11/2026 11:46:02.
- Retención aplicada: 14/12/2026 11:31:19.
- Número de retención: `F01 DEVENGADO 00371`.

La primera implementación mostraba el monto únicamente cuando
`retencion_aplicada = 0`. Como la retención fue aplicada en diciembre, al
generar posteriormente el reporte histórico de noviembre el monto desaparecía,
aunque formaba parte del estado de la factura durante ese período.

Se corrigió la consulta para que:

1. El monto registrado en `aplicacion_pagos.retencion_isv_factura` se conserve
   en el Libro de Cobros aunque la retención ya haya sido aplicada.
2. `factura_retencion_seguimiento.fecha_resolucion` indique la fecha exacta de
   aplicación.
3. Una retención pendiente muestre el monto y deje vacía la fecha de aplicación.
4. Una retención aplicada muestre tanto el monto como su fecha de aplicación.
5. Los registros antiguos sin seguimiento no reciban fechas aproximadas.

Resultado esperado para la factura del caso:

| Monto movimiento | Retención sin aplicar | Fecha aplicación retención |
|---:|---:|---|
| L 222,101.22 | L 26,420.43 | 14/12/2026 |

El Excel presentado inicialmente había sido generado el 15/12/2026 a las 11:56,
antes de incorporar estas correcciones. Los archivos ya descargados no cambian;
deben generarse nuevamente después de publicar la versión corregida.

Validaciones de esta corrección:

- Consulta real del período 01/11/2026 al 30/11/2026: monto L 26,420.43 y fecha
  14/12/2026 devueltos correctamente.
- Seis pruebas unitarias aprobadas.
- Cuarenta y dos aserciones verificadas.
- Sintaxis PHP correcta.
- No se actualizaron facturas, aplicaciones de pagos, retenciones ni comisiones
  en la base de datos.

### Indicador de retención pendiente

Se agregó una columna **RETENCIÓN** junto al monto de retención exclusivamente
en el Excel del Libro de Cobros.

- Muestra `X` cuando `factura_retencion_seguimiento.estado = 'pendiente'`.
- Queda vacía cuando la retención está aplicada, descartada o anulada.
- La marca no depende únicamente de que exista un monto; representa que hay un
  seguimiento activo esperando gestión.
- **Retención sin aplicar** conserva el monto registrado.
- **Fecha aplicación retención** muestra cuándo fue aplicada, si corresponde.

### Restricción de alcance y alineación del Libro de Cobros

Los campos nuevos se limitan al Excel:

1. **EXPO**: muestra `SI` cuando la factura pertenece a un flujo asociado a
   `expo_cotizacion`; de lo contrario muestra `NO`.
2. **Retención sin aplicar**: monto de la retención registrada.
3. **RETENCIÓN**: marca `X` si el seguimiento está pendiente.
4. **Fecha aplicación retención**: fecha exacta de resolución cuando fue
   aplicada.

No se deben agregar estas nuevas columnas a la tabla web ni al PDF. Tampoco se
deben alterar cálculos, filtros, agrupaciones bancarias, totales, colores,
formatos monetarios, cuentas bancarias ni columnas fiscales existentes.

Para evitar descuadres se validan explícitamente:

- Excel general: 24 columnas base, de `A` a `X`.
- Hoja Promerica: 27 columnas por sus tres columnas bancarias adicionales.
- Hoja Promerica Paperland: 28 columnas por sus cuatro columnas adicionales.
- Posiciones consecutivas:
  - `I`: EXPO.
  - `J`: Monto movimiento.
  - `K`: Retención sin aplicar.
  - `L`: RETENCIÓN.
  - `M`: Fecha aplicación retención.
  - `N`: Estado.
  - `O`: Banco.
  - `P`: Cuenta.
  - `Q`: Observaciones.
- Los totales y la columna `OTRO` deben desplazarse de forma coordinada.
- Las cuentas bancarias deben conservarse como texto para no perder dígitos.

## Alineación del total cobrado en nóminas

Se corrigió el campo **Total cobrado** de las nóminas de proyección para que
incluya los movimientos de Promerica y Promerica Paperland.

La nómina excluía los bancos 12 y 13 al sumar `abonos_creditos`, aunque las
facturas sí se incluían en la cantidad de facturas y generaban sus comisiones.
También sumaba `monto_abonado` en lugar del **Monto movimiento** presentado en
el Libro de Cobros.

Las nóminas normal, especial y con facturas de política anterior ahora utilizan
un cálculo común que:

1. Incluye todos los bancos.
2. Conserva el monto abonado para Promerica Paperland y los demás bancos.
3. Para la cuenta directa de Promerica, aplica el mismo movimiento neto del
   Libro de Cobros.
4. Reconstruye los movimientos históricos de Promerica cuando no existen los
   campos de comisión.
5. Respeta los pagos procedentes de pagos no identificados.

Caso verificado para Belinda Lopez, período 01/11/2026 al 30/11/2026:

```text
Total anterior:                 L   911,337.15
Movimientos Promerica omitidos: L    95,398.91
Total corregido:                L 1,006,736.06
```

Validaciones:

- Sintaxis PHP correcta en los dos archivos de aplicación modificados.
- Cuatro pruebas monetarias focalizadas aprobadas.
- Diez aserciones verificadas.
- Consulta de solo lectura con datos reales: L 1,006,736.06.
- No se actualizaron facturas, pagos, cierres ni comisiones en la base de datos.

## Regla de comisión para facturas Expo

Se implementó una regla común para la proyección y la generación definitiva de
comisiones de facturas Expo.

La regla:

1. Identifica las líneas Expo mediante sus relaciones con `expo_cotizacion` y
   `expo_escala`; no depende de `tipo_venta`.
2. Obtiene el precio unitario neto realmente facturado:
   `subtotal_facturado / cantidad_facturada`.
3. Busca las escalas de precio activas de la categoría de cliente
   Codistribuidor para el mismo producto y columna de precio.
4. Selecciona la escala activa con el mayor precio que no supere el precio neto
   Expo.
5. Si el precio está debajo de todas las escalas activas, utiliza la escala
   mínima disponible.
6. Calcula la comisión sobre la base neta realmente facturada.

Ejemplo funcional cubierto:

```text
Precio neto Expo: L 100.00
Escala A:         L  90.00
Escala B:         L 101.00
Resultado: escala A
```

La proyección y `GeneradorFacturasComision` comparten ahora la detección de
categorías Expo para evitar diferencias entre lo proyectado y lo generado al
cerrar la factura.

Caso verificado de solo lectura, factura `000-001-01-00044833`:

| Producto | Precio neto Expo | Escala resultante |
|---:|---:|---|
| 2304 | L 297.6383 | G |
| 2477 | L 29.4083 | I |
| 4024 | L 51.8400 | G |

Comisión bruta simulada con la nueva regla:

```text
Asesor comercial:  L 75.1905
Teleasesor:         L 32.2245
Gestor de entrega:  L 15.4585
Total:              L 122.8735
```

La factura ya posee L 238.55 en comisiones históricas activas. La nueva regla
no recalcula ni reemplaza automáticamente comisiones existentes; cualquier
regularización histórica debe ejecutarse de forma controlada y autorizada.

Validaciones:

- Sintaxis PHP correcta.
- Diecisiete pruebas del módulo de reglas aprobadas.
- Cincuenta y siete aserciones verificadas.
- No se modificaron comisiones históricas ni datos transaccionales.
