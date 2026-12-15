# Solucion GLPI-359

## 1. Resumen

GLPI-359 corrige la fecha utilizada para generar y proyectar comisiones cuando una factura queda cerrada por alguno de estos eventos:

1. Aplicacion de un pago no identificado.
2. Registro de una retencion del Gobierno.
3. Aplicacion o creacion de una nota de credito.

Anteriormente, estos cierres podian tomar fechas financieras anteriores, como la fecha original del deposito o la fecha del ultimo abono. Esto provocaba que una comision apareciera en un mes que ya habia sido conciliado y pagado.

La solucion separa:

- La fecha real del evento que cerro la factura.
- La fecha contable en la que la comision debe aparecer en Proyecciones.
- La fecha financiera original del deposito, que se conserva para auditoria.

El cambio aplica solamente a operaciones nuevas. No se recalcularon ni modificaron comisiones historicas.

## 2. Reglas implementadas

### 2.1 Pago no identificado

- La fecha original del deposito permanece en `abonos_creditos.fecha_pago`.
- Si la aplicacion del pago cierra la factura, la fecha real de comision es la fecha y hora en que el pago fue identificado y aplicado.
- La fecha original del deposito no se usa para devolver la comision a un mes anterior.
- En aplicaciones parciales, las fechas de comision se registran solamente cuando una aplicacion termina de cerrar la factura.
- Por lo tanto, si varias aplicaciones parciales participan en el pago, la aplicacion que finalmente cierra la factura determina la fecha del evento.

### 2.2 Retencion del Gobierno

- Si la retencion termina de cerrar la factura, la fecha real de comision es la fecha y hora en que la retencion fue posteada en el sistema.
- Ya no se usa la fecha del ultimo abono para fechar ese cierre.
- La informacion original del comprobante y el seguimiento de la retencion permanecen disponibles para auditoria.
- El monto sugerido es el ISV documentado de la factura menos el ISV de sus notas de credito aplicadas. Se calcula nuevamente al guardar; si excede el saldo pendiente, se rechaza y se informa la diferencia para revision.
- Si existen notas con aplicaciones parciales o a otras facturas, el sistema solicita revision y no calcula la retencion hasta definir como distribuir su ISV.
- Si queda saldo despues de aplicar la retencion, la factura permanece abierta. El monto de retencion aplicado se conserva al registrar movimientos posteriores.
- La fecha del comprobante se captura en el formulario. La fecha y hora de registro se asignan automaticamente al confirmar, y determinan la fecha real para comisiones cuando la retencion cancela la factura.
- Los historicos anteriores no se modifican. Sus nuevas fechas permanecen vacias.

### 2.3 Nota de credito

- Si una nota de credito cierra la factura, la fecha real de comision es `nota_credito.created_at`.
- Los ajustes de una comision ya generada tambien se aplican en el periodo correspondiente a la creacion de la nota.
- Si ese periodo ya esta conciliado, el ajuste se lleva al siguiente periodo abierto.

### 2.4 Periodos conciliados

El servicio revisa `comision_periodo` desde el mes del evento:

1. Si el periodo esta abierto, la fecha efectiva conserva la fecha real del evento.
2. Si el periodo esta conciliado, busca el siguiente mes abierto.
3. La fecha efectiva se establece en el primer dia del periodo abierto encontrado.
4. La busqueda admite hasta 24 meses consecutivos.
5. Si no existe un periodo abierto en ese rango, la operacion falla explicitamente.

En Pagos No Identificados, la interfaz informa el traslado y exige confirmacion antes de completar la aplicacion.

### 2.5 Mora y reduccion mensual

El traslado contable no debe aumentar artificialmente la mora.

Por esa razon:

- Proyecciones filtra y agrupa usando la fecha efectiva.
- La mora se calcula usando la fecha real del evento.
- Para facturas de credito se conserva la regla configurada de dias de gracia y porcentaje de retencion.
- La cantidad de periodos vencidos se calcula con:

```text
ceil((dias transcurridos - dias de gracia) / dias de gracia)
```

- El porcentaje se aplica sobre la comision original de la linea.
- La retencion nunca puede superar la comision calculada.

Ejemplo:

- El pago se identifica el 30 de noviembre.
- Noviembre ya esta conciliado.
- La comision aparece en Proyecciones de diciembre.
- La mora se calcula hasta el 30 de noviembre, no hasta el 1 de diciembre.

## 3. Datos agregados a `aplicacion_pagos`

La migracion `2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php` agrega:

| Campo | Tipo | Uso |
|---|---|---|
| `fecha_evento_comision` | `datetime`, nullable | Fecha real de identificacion, posteo o creacion. Se usa para mora. |
| `fecha_comision_efectiva` | `datetime`, nullable | Fecha utilizada para incluir el cierre en el periodo de Proyecciones. |
| `origen_fecha_comision` | `varchar(50)`, nullable | Identifica el evento que definio las fechas. |

Valores posibles de `origen_fecha_comision`:

- `pago_no_identificado`
- `retencion_gobierno`
- `nota_credito`

Tambien se agrego el indice:

```text
idx_ap_fecha_comision_efectiva
```

El indice ayuda a las consultas que filtran cierres por periodo efectivo.

La migracion `2026_12_15_000001_add_fechas_retencion_to_aplicacion_pagos.php` agrega los campos anulables `fecha_comprobante_retencion` (fecha del documento) y `fecha_registro_retencion` (fecha y hora real en el sistema), sin rellenar registros anteriores. El historico muestra ambas fechas cuando estan disponibles.

## 4. Compatibilidad historica

Los campos nuevos son anulables y no se realizo ningun llenado masivo.

Cuando una fila historica no tiene fechas explicitas, Proyecciones mantiene el calculo anterior:

- Usa el ultimo abono activo.
- Considera la fecha de cierre cuando corresponde a una nota de credito activa.
- Conserva el tratamiento anterior de otros movimientos reductores.
- Mantiene las excepciones especificas que ya existian en el reporte.

La seleccion se realiza conceptualmente asi:

```text
fecha para Proyecciones =
    fecha_comision_efectiva, si existe;
    calculo historico, si no existe.

fecha para mora =
    fecha_evento_comision, si existe;
    calculo historico, si no existe.
```

Esto permite desplegar el cambio sin alterar resultados de cierres anteriores.

## 5. Flujo tecnico

### 5.1 Servicio central

`app/Services/Comisiones/FechaEfectivaComision.php`

Centraliza las reglas para evitar que PNI, retenciones y notas de credito implementen criterios diferentes.

Metodos principales:

- `resolver($fechaEvento)`: obtiene el periodo original, el periodo asignado, la fecha efectiva y si existio traslado.
- `marcarCierre($aplicacionPagoId, $origen, $fechaEvento)`: resuelve el periodo y guarda las fechas y el origen en `aplicacion_pagos`.

### 5.2 Proyecciones

`app/Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php`

La consulta principal de cierres devuelve dos valores:

- `fecha_pago_cierre`: fecha efectiva utilizada para filtros y periodo proyectado.
- `fecha_pago_real`: fecha del evento utilizada para mora.

La consulta usa `COALESCE` para preferir las fechas nuevas y ejecutar la expresion historica cuando estas sean nulas.

El detalle de Proyecciones tambien prefiere `fecha_comision_efectiva`, conservando su expresion historica anterior como respaldo.

### 5.3 Generacion y procesamiento

Cuando uno de los eventos nuevos cierra una factura:

1. Se guarda la fecha real y se resuelve el periodo efectivo.
2. `GeneradorFacturasComision` recibe la fecha efectiva.
3. `AplicadorRetencionesMora` recibe la fecha real del evento.
4. `ProcesadorComisiones` acredita el resultado conforme al periodo permitido.

Esta separacion evita que el traslado contable agregue un periodo adicional de penalizacion.

## 6. Archivos creados

### Codigo

- `app/Services/Comisiones/FechaEfectivaComision.php`
  - Servicio comun para resolver fechas y periodos.

- `database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php`
  - Agrega las tres columnas de trazabilidad y el indice.

### Documentacion

- `SOLUCION GLPI-359.md`
  - Documento integral de la solucion.

## 7. Archivos modificados

### Modelo y base de datos

- `app/Models/AplicacionPagos/Modelaplicacion_pagos.php`
  - Habilita los nuevos campos en el modelo.

### Pagos no identificados

- `app/Services/PagosNoIdentificadosService.php`
  - Usa la fecha de identificacion para comisiones.
  - Conserva la fecha original del deposito en el abono.
  - Registra fechas explicitas solo cuando la factura queda cerrada.

- `app/Livewire/CuentasPorCobrar/PagosNoIdentificados.php`
  - Calcula la vista previa del periodo desde la fecha de identificacion.
  - Mantiene la confirmacion cuando el periodo debe trasladarse.

- `resources/views/livewire/cuentasporcobrar/pagosnoidentificados.blade.php`
  - Explica al usuario que el periodo de identificacion esta conciliado.
  - Indica el periodo abierto de destino y que la fecha del deposito se conserva.

### Retenciones

- `app/Livewire/CuentasPorCobrar/Pagos.php`
  - En cierres por retencion del Gobierno usa la fecha de posteo.
  - Registra el origen `retencion_gobierno`.
  - Separa la fecha enviada al generador de la fecha enviada al calculo de mora.

### Notas de credito

- `app/Services/NotaCredito/GestorCreditoNota.php`
  - Usa `nota_credito.created_at` cuando la nota cierra la factura.
  - Registra el origen `nota_credito`.
  - Separa fecha efectiva y fecha de mora.

- `app/Services/Comisiones/AjustadorComisionNotaCredito.php`
  - Aplica la reduccion en el periodo de creacion de la nota.
  - Si el periodo esta conciliado, usa el siguiente periodo abierto.

### Proyecciones

- `app/Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php`
  - Prefiere fechas explicitas para operaciones nuevas.
  - Mantiene la expresion anterior para datos historicos.
  - Usa la fecha real para calcular mora.
  - Usa la fecha efectiva para filtros, agrupacion y visualizacion del periodo.

### Pruebas

- `tests/Feature/PagosNoIdentificadosTest.php`
  - Verifica la fecha de identificacion.
  - Verifica el traslado desde un periodo conciliado.
  - Verifica que se conserve la fecha original del deposito.
  - Restablece el reloj simulado despues de cada prueba.

- `tests/Feature/Comisiones/ComisionesRulesTest.php`
  - Verifica notas de credito en su periodo de creacion.
  - Verifica el siguiente periodo abierto.
  - Verifica fechas explicitas y compatibilidad historica en Proyecciones.

### Documentacion existente

- `ESPECIFICACION_FUNCIONAL_PAGOS_NO_IDENTIFICADOS.md`
  - Aclara la diferencia entre fecha financiera y fecha de comision.

- `DOC_CONFIGURACION_COMISIONES_Y_PAGOS.md`
  - Documenta las fechas efectivas, los origenes y las reglas R16 a R20.

## 8. Migracion aplicada

La migracion fue aplicada el 2 de diciembre de 2026 sobre la base configurada:

```text
profac_app
```

Comando utilizado:

```bash
php artisan migrate --path=database/migrations/2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos.php --force
```

Resultado:

```text
2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos DONE
```

Despues de aplicarla se verifico:

- Las tres columnas existen.
- El indice `idx_ap_fecha_comision_efectiva` existe.
- No se actualizaron filas historicas.
- No se recalcularon comisiones anteriores.

No debe ejecutarse manualmente un `UPDATE` para llenar estas columnas en registros anteriores, porque eso eliminaria la compatibilidad historica prevista.

## 9. Validaciones realizadas

- Validacion de sintaxis PHP en todos los archivos modificados.
- Vista previa SQL de la migracion antes de aplicarla.
- Aplicacion y verificacion de la migracion.
- Pruebas de PNI para identificacion y traslado de periodo: aprobadas.
- Pruebas de reglas de comision para notas de credito, mora y periodos: aprobadas.
- Prueba de Proyecciones con fecha efectiva, fecha real y respaldo historico: aprobada.

La validacion de comisiones se ejecuto con bases temporales de pruebas. Estas bases se eliminaron al finalizar y no alteraron `profac_app`.

## 10. Ejemplos funcionales

### Ejemplo A: PNI en periodo abierto

- Deposito: 5 de octubre.
- Identificacion y cierre: 20 de noviembre.
- Noviembre esta abierto.

Resultado:

- `abonos_creditos.fecha_pago`: 5 de octubre.
- `fecha_evento_comision`: 20 de noviembre.
- `fecha_comision_efectiva`: 20 de noviembre.
- Proyecciones: noviembre.
- Mora: calculada hasta el 20 de noviembre.

### Ejemplo B: PNI en periodo conciliado

- Deposito: 5 de octubre.
- Identificacion y cierre: 30 de noviembre.
- Noviembre esta conciliado.
- Diciembre esta abierto.

Resultado:

- `abonos_creditos.fecha_pago`: 5 de octubre.
- `fecha_evento_comision`: 30 de noviembre.
- `fecha_comision_efectiva`: 1 de diciembre.
- Proyecciones: diciembre.
- Mora: calculada hasta el 30 de noviembre.

### Ejemplo C: Retencion del Gobierno

- Ultimo abono: 10 de agosto.
- Retencion posteada y factura cerrada: 18 de octubre.
- Octubre esta abierto.

Resultado:

- Fecha real y efectiva: 18 de octubre.
- La comision no regresa a agosto.
- La mora se calcula hasta el posteo del 18 de octubre.

### Ejemplo D: Nota de credito

- Comision original: julio.
- Nota creada: 12 de septiembre.
- Septiembre esta conciliado.
- Octubre esta abierto.

Resultado:

- El ajuste corresponde al evento de septiembre.
- El movimiento contable se aplica en octubre.
- No se modifica directamente la comision acumulada de julio.

## 11. Consideraciones para soporte

Ante una diferencia en Proyecciones, revisar en este orden:

1. La fila de `aplicacion_pagos` correspondiente a la factura.
2. `origen_fecha_comision`.
3. `fecha_evento_comision`.
4. `fecha_comision_efectiva`.
5. El estado del mes en `comision_periodo`.
6. La fecha original del deposito en `abonos_creditos`, si el origen es PNI.
7. `nota_credito.created_at`, si el origen es nota de credito.
8. La fecha de posteo o resolucion, si el origen es retencion.

Interpretacion:

- Campos nuevos con valores: se aplico GLPI-359.
- Campos nuevos nulos: Proyecciones usa la logica historica.
- Fecha efectiva en un mes posterior: el periodo original estaba conciliado.
- Fecha del evento anterior a la efectiva: el traslado contable no debe sumar mora adicional.

## 12. Alcance excluido

GLPI-359 no:

- Cambia la fecha financiera original de los depositos.
- Recalcula comisiones historicas.
- Llena retrospectivamente los campos nuevos.
- Modifica porcentajes, escalas o roles de comision.
- Cambia las reglas configuradas de dias de gracia.
- Elimina excepciones historicas existentes en Proyecciones.
- Corrige otros reportes o exportaciones no relacionados.

## 13. Resultado final

Las operaciones nuevas quedan registradas en el periodo correcto y con trazabilidad suficiente para explicar:

- Que evento cerro la factura.
- Cuando ocurrio realmente.
- En que periodo fue proyectada la comision.
- Por que pudo trasladarse a otro mes.
- Hasta que fecha se calculo la mora.

Al mismo tiempo, las operaciones anteriores continúan usando la logica historica sin recálculo.
