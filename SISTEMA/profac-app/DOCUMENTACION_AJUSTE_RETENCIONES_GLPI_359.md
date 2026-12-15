# Ajuste de retenciones de Gobierno - GLPI-359

## 1. Objetivo

Este ajuste corrige el registro de retenciones de Gobierno en Aplicacion de Pagos para que:

1. El monto de la retencion considere las notas de credito aplicadas a la factura.
2. La retencion nunca supere el saldo pendiente real.
3. La fecha usada para comisiones sea la fecha y hora en que la retencion se registra en el sistema.
4. Una factura solo se cierre y genere comisiones cuando su saldo llegue a cero.

## 2. Fecha utilizada para la retencion

No se solicita una fecha manual al usuario y no se agregaron campos nuevos a la base de datos para guardar una fecha de comprobante.

Al confirmar la retencion, el sistema obtiene automaticamente la fecha y hora actual mediante `now()`. Esa fecha actualiza `aplicacion_pagos.updated_at`.

Si la retencion termina de cancelar el saldo de la factura, la misma fecha tambien se utiliza para:

- `fecha_cierre_factura`: fecha en que la factura queda cerrada.
- `fecha_evento_comision`: fecha real del evento que ocasiono el cierre.
- `fecha_comision_efectiva`: fecha con la que la operacion entra al periodo de comisiones.
- `origen_fecha_comision`: se registra como `retencion_gobierno`.

Por lo tanto, la fecha del ultimo abono y la fecha de pago original de la factura no determinan el periodo de la comision cuando el cierre ocurre por una retencion.

## 3. Calculo del monto de retencion

El monto ya no se toma directamente del valor almacenado en el listado. Al abrir el formulario, el navegador consulta nuevamente al servidor para obtener:

- El monto actualizado de retencion.
- El saldo pendiente actual de la factura.

El calculo se realiza en unidades de centavos para evitar diferencias por decimales:

```text
ISV de la factura
- ISV de notas de credito validas y aplicadas
= ISV pendiente para retener
```

### Ejemplo

```text
ISV original de la factura:        L 150.00
ISV de nota de credito aplicada:   L  20.00
Retencion pendiente:               L 130.00
```

Solo se descuentan notas de credito que:

- Esten activas.
- Correspondan a la factura.
- Esten aplicadas.
- Tengan un valor de ISV valido.
- No hayan sido aplicadas parcialmente o distribuidas a otra factura de una forma que impida determinar el ISV correspondiente.

Si una nota de credito requiere revision, el sistema no aplica una estimacion. La operacion se detiene y muestra un mensaje para que el caso sea revisado.

## 4. Validaciones al guardar

El monto mostrado en el formulario es informativo. Al guardar, el servidor repite el calculo dentro de una transaccion y bloquea temporalmente la cuenta para evitar cambios simultaneos.

Antes de aplicar la retencion valida que:

1. La cuenta y la factura correspondan entre si.
2. La factura siga abierta.
3. La retencion no haya sido gestionada anteriormente.
4. El monto calculado coincida con el monto mostrado al usuario.
5. El monto sea mayor que cero.
6. La retencion no sea mayor que el saldo pendiente.
7. Las notas de credito involucradas sigan activas y aplicadas correctamente.

Si otro usuario o proceso modifica el saldo mientras el formulario esta abierto, el sistema rechaza el monto desactualizado y solicita volver a abrir el formulario.

## 5. Actualizacion del saldo

Cuando la retencion aplica:

```text
Nuevo saldo = saldo pendiente - retencion calculada
```

El monto recalculado se guarda en `retencion_isv_factura` y la cuenta se marca con la retencion gestionada.

### Retencion parcial respecto al saldo

Si despues de aplicar la retencion queda saldo pendiente:

- La factura permanece abierta.
- No se genera la comision por cierre.
- La retencion aplicada se conserva.
- Los pagos posteriores no reemplazan el monto ajustado de la retencion.

### Retencion que cancela el saldo

Si el saldo llega a cero:

- El saldo se normaliza a cero.
- La factura se cierra.
- Se registra la fecha automatica de cierre.
- Se determina el periodo de comision.
- Se generan y procesan las comisiones correspondientes.

## 6. Tratamiento en comisiones

Cuando la retencion cierra la factura, el sistema envia dos conceptos de fecha al proceso de comisiones:

### Fecha real del evento

Corresponde al momento exacto en que la retencion se registro.

Se utiliza para:

- Trazabilidad.
- Calculo de mora.
- Explicar cuando ocurrio realmente el cierre.

### Fecha efectiva de comision

Determina en que periodo aparece la comision.

El servicio de fechas revisa el mes de la fecha de registro:

1. Si el periodo esta abierto, utiliza la fecha real del registro.
2. Si el periodo ya esta conciliado, busca el siguiente periodo abierto.
3. En caso de traslado, utiliza el primer dia del siguiente periodo abierto.
4. La fecha real se conserva para que el traslado contable no agregue mora artificial.

### Ejemplo con periodo abierto

```text
Registro de retencion: 18 de diciembre
Periodo de diciembre: abierto

Fecha del evento:          18 de diciembre
Fecha efectiva comision:   18 de diciembre
Periodo de comision:       diciembre
```

### Ejemplo con periodo conciliado

```text
Registro de retencion: 18 de diciembre
Periodo de diciembre: conciliado
Periodo de enero: abierto

Fecha del evento:          18 de diciembre
Fecha efectiva comision:   1 de enero
Periodo de comision:       enero
Mora calculada hasta:      18 de diciembre
```

## 7. Atomicidad de la operacion

El registro completo se ejecuta dentro de una transaccion de base de datos.

La transaccion incluye:

- Recalculo de la retencion.
- Actualizacion del saldo.
- Registro del estado de retencion.
- Cierre de la factura, cuando corresponda.
- Registro de fechas para comisiones.
- Generacion y procesamiento de comisiones.
- Seguimiento de la retencion.

Si falla cualquier paso, se revierten los cambios. La factura no queda con un saldo modificado ni con una retencion aplicada parcialmente.

Si se habia cargado un archivo de soporte y la operacion falla, el archivo tambien se elimina.

## 8. Compatibilidad con registros anteriores

El ajuste no recalcula retenciones, saldos ni comisiones historicas.

Las operaciones anteriores continúan utilizando los datos existentes. Las nuevas reglas se aplican cuando se registra una nueva gestion de retencion.

No se agregaron columnas nuevas exclusivamente para la fecha de retencion. Se reutilizan las fechas existentes de actualizacion, cierre y evento de comision.

## 9. Casos recomendados para pruebas

### Caso 1: Factura sin nota de credito

- Abrir el formulario de retencion.
- Confirmar que muestre el ISV pendiente completo.
- Aplicar la retencion.
- Verificar el nuevo saldo.

### Caso 2: Factura con nota de credito aplicada

- Crear una factura con ISV.
- Aplicar una nota de credito con ISV.
- Abrir el formulario de retencion.
- Confirmar que el monto sea el ISV de la factura menos el ISV de la nota.
- Comparar el saldo con el estado de cuenta.

### Caso 3: Retencion mayor que el saldo

- Usar una factura cuyo saldo sea menor al ISV pendiente.
- Intentar aplicar la retencion.
- Confirmar que la operacion sea rechazada y no modifique la cuenta.

### Caso 4: Retencion que deja saldo pendiente

- Aplicar una retencion menor que el saldo.
- Confirmar que la factura permanezca abierta.
- Confirmar que no se genere comision por cierre.

### Caso 5: Retencion que cancela la factura

- Aplicar una retencion igual al saldo.
- Confirmar que la factura quede cerrada.
- Verificar `fecha_cierre_factura`, `fecha_evento_comision` y `origen_fecha_comision`.
- Confirmar que la fecha corresponda al momento del registro.

### Caso 6: Periodo conciliado

- Conciliar el periodo de la fecha de registro.
- Aplicar una retencion que cierre la factura.
- Confirmar que la comision pase al siguiente periodo abierto.
- Confirmar que la mora use la fecha real del registro.

### Caso 7: Monto desactualizado

- Abrir el formulario de retencion.
- Modificar el saldo o aplicar una nota de credito desde otro proceso.
- Intentar guardar la retencion abierta anteriormente.
- Confirmar que el servidor rechace el monto y solicite volver a revisar.

## 10. Resultado esperado

Despues del ajuste:

- El modal muestra el saldo y la retencion calculados con datos actuales.
- Las notas de credito reducen correctamente el ISV pendiente.
- La retencion no puede superar el saldo de la factura.
- No se solicita una fecha manual.
- La fecha de registro del sistema determina el evento de comision.
- Los periodos conciliados se respetan.
- Los cierres y comisiones se revierten completamente si ocurre un error.
