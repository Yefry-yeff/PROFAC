# Plan de IA local para Análisis de negocio

Fecha: 18 de diciembre de 2026. Estado: propuesta de requisitos, pendiente de aprobación.

Este documento no implementa funcionalidades ni autoriza instalaciones. Define
el alcance, la arquitectura propuesta, las afectaciones y los criterios para
desarrollar posteriormente. No es todavía la base de conocimientos que se
entregará al modelo.

## 1. Objetivo y decisiones del usuario

Incorporar un chat en Análisis de negocio que explique el funcionamiento de
PROFAC y responda preguntas sobre datos actuales del negocio, exclusivamente
dentro de los permisos del usuario.

Requisitos confirmados:

- Modelo gratuito, sin suscripción, compra de créditos ni renovación de claves
  o tokens de acceso.
- Instalación inicial sencilla y operación cotidiana sin comandos manuales.
- Conocimiento de procesos de todo PROFAC y acceso a datos actuales autorizados.
- Interfaz inicialmente disponible solo en Análisis de negocio.
- Diseño reutilizable y parametrizado para habilitarlo después en otros módulos.
- Piloto con usuarios expresamente autorizados; personas y roles por definir.
- Infraestructura de producción todavía por definir.

La aclaración del usuario sustituye la prohibición inicial de usar una API:
lo prioritario es evitar proveedores externos, cuotas y renovaciones. Se
propone comunicación **local** entre PROFAC y el motor, sin API comercial.
Si posteriormente se exige eliminar también HTTP local, deberá reevaluarse
la integración mediante procesos o librería nativa.

### Límites que deben quedar claros

1. Gratuito significa sin cobro por inferencia del modelo elegido. El equipo,
   electricidad, almacenamiento, desarrollo y mantenimiento sí tienen costo.
2. Un modelo local también procesa unidades llamadas tokens. No se compran ni
   se renuevan; limitar contexto y respuestas protege memoria y rendimiento.
3. No es responsable prometer que nunca habrá mantenimiento. Se automatizarán
   arranque, recuperación y controles; seguirá siendo necesario atender
   actualizaciones de seguridad y cambios en los procesos de PROFAC.
4. "Cualquier pregunta" significa preguntas del negocio respaldadas por
   conocimiento o consultas habilitadas. No significa acceso ilimitado,
   respuestas infalibles, predicciones garantizadas ni ejecución de acciones.

## 2. Situación actual verificada

PROFAC utiliza Laravel, Livewire y vistas Blade con Alpine. No se propone
cambiar de framework, sustituir dashboards ni modernizar componentes ajenos.

| Hallazgo | Evidencia | Consecuencia para el diseño |
| --- | --- | --- |
| Análisis de negocio es un contenedor de seis dashboards | `app/Livewire/Reportes/AnalisisDeNegocio.php`, constante `MODULOS` | El chat se monta en el contenedor, no en cada reporte |
| Áreas: logística, cartera, ventas, clientes, productos y Expo | Misma constante | Son los primeros dominios de consultas actuales |
| Los dashboards se cargan en un iframe y conservan filtros propios | `resources/views/livewire/reportes/analisisdenegocio.blade.php` y `public/js/js_proyecto/reportes/analisis-negocio.js` | El chat no conoce automáticamente los filtros internos |
| El contenedor valida su acceso en `boot()` | `AnalisisDeNegocio.php` | Cada operación del chat necesita su propia validación en servidor |
| Existen roles principales/adicionales y permisos por usuario | `app/Models/User.php` y `app/Http/Controllers/MenuHelper.php` | Reutilizar el esquema existente, no crear roles paralelos |
| Existen opciones de submenú sin navegación | `app/Models/SubMenu.php`, `README.md` | El permiso de chat puede ser una opción, sin crear una pantalla pública |
| Administrador tiene una excepción explícita para estos reportes | `MenuHelper::tieneAcceso()` y `tests/Feature/AnalisisDeNegocioTest.php` | Esa excepción no debe conceder automáticamente el nuevo permiso de IA |
| Parte del cálculo vive en componentes grandes; cartera ya reutiliza un servicio | `DashboardVentas.php`, `ReporteExpo.php`, `CarteraDeCobros.php`, `app/Services/SaldoCobro.php` | Extraer solo cálculos necesarios, con pruebas de equivalencia |
| La configuración de colas tiene `sync` como valor predeterminado | `config/queue.php` | Verificar configuración real y usar cola separada para la IA |
| Hay pruebas existentes para el contenedor y reportes | `tests/Feature/AnalisisDeNegocioTest.php` y pruebas de cartera, ventas y Expo | Preservarlas y añadir casos específicos del chat |

No se inspeccionaron datos de clientes, credenciales ni la base de producción.
El inventario siguiente es un punto de partida del repositorio, no una
certificación de que todos los procesos ya estén documentados.

## 3. Modelo y forma de integración recomendados

### Selección inicial: Qwen3 4B local mediante Ollama

- Modelo candidato: `qwen3:4b`, cuantización Q4_K_M.
- El catálogo consultado informa aproximadamente 2.5 GB de pesos.
- Licencia del modelo: Apache 2.0. Motor Ollama: MIT.
- Capacidad multilingüe; su calidad en español de negocio debe medirse.
- Primera prueba en modo sin razonamiento extendido, para reducir latencia.
- La recomendación es por simplicidad y recursos, no por ser el modelo más
  nuevo ni por garantizar precisión sin pruebas.
- Fijar versión del motor y digest del modelo aprobado. No descargar una
  etiqueta mutable en cada arranque ni cambiar modelos automáticamente.

Ollama se ejecutará en el servidor de PROFAC, no en cada computadora cliente.
El navegador hablará únicamente con Laravel; Laravel hablará con el motor
por loopback. No se necesita una cuenta ni una clave del proveedor para
inferir con el modelo instalado.

El runtime usa una API local: esto **no equivale a contratar una API externa**.
No se expondrá su puerto al navegador, a la red pública ni a otros usuarios
del equipo. La descarga inicial requiere Internet o un paquete previamente
preparado; la inferencia posterior debe funcionar sin Internet.

Deshabilitar funciones cloud, búsqueda web y modelos remotos; por ejemplo,
usar el modo local documentado `OLLAMA_NO_CLOUD=1`, además de controles de red.
No habrá fallback automático a servicios comerciales.

### Alternativas y regla de decisión

- Si 4B no supera las pruebas: evaluar un modelo mayor, por ejemplo Qwen3 8B,
  solo con recursos suficientes y licencia verificada del artefacto elegido.
- Si no se permite un servicio HTTP local: evaluar llama.cpp mediante proceso
  supervisado o integración nativa. Tiene mayor trabajo de empaquetado y
  mantenimiento para PHP; no es la primera recomendación tras la aclaración.
- Si el hosting no admite procesos persistentes o carece de RAM: no es viable
  esta arquitectura sin cambiar infraestructura. No sustituirla silenciosamente
  por una API gratuita con cuotas.

No descargar ni instalar modelos durante esta etapa de planificación.

## 4. Arquitectura y recorrido de una pregunta

```text
Chat en Análisis de negocio
    -> Sesión y autorización de Laravel
    -> Contexto permitido + validación + límites
    -> Selección de conocimiento y/o consulta aprobada
        -> Documentos publicados y filtrados por permisos
        -> Servicios de negocio de solo lectura
    -> Evidencia reducida, fechada y sin datos innecesarios
    -> Modelo local
    -> Validación de salida y referencias
    -> Respuesta segura en el chat
```

El modelo **no recibirá credenciales de base de datos, una conexión SQL,
herramientas de escritura ni acceso general al repositorio o al filesystem**.
Las escrituras necesarias para chats, trabajos y auditoría corresponden a
Laravel, no al modelo.

Flujo propuesto:

1. Validar sesión, estado del usuario, permiso de IA, acceso al contenedor y
   contexto habilitado. Revalidar en cada mensaje, trabajo y lectura de respuesta.
2. Resolver área y filtros. Una solicitud del navegador es entrada no confiable;
   el servidor determina el alcance real y valida entidades y periodos.
3. Clasificar la pregunta: explicación, consulta actual, comparación, aclaración
   necesaria, petición no soportada o petición no autorizada.
4. Recuperar únicamente fragmentos publicados y autorizados. Para cifras,
   seleccionar una operación de una lista permitida y validar sus parámetros.
5. Ejecutar cálculos en PHP/SQL con servicios aprobados y consultas parametrizadas.
   El modelo puede proponer una intención estructurada, nunca SQL ejecutable.
6. Enviar al motor el mínimo contexto necesario; no toda la documentación,
   todas las facturas ni todo el historial.
7. Mostrar explicación con fuentes y fecha de corte. Los importes y tablas
   verificables se renderizan desde resultados del servidor, no desde números
   inventados por el modelo. No exigir salida JSON perfecta para garantizarlos.
8. Si falla el motor, los datos o la validación, mostrar un estado explícito,
   sin respuestas inventadas ni mensajes de éxito.

La respuesta diferenciará hechos, interpretación e hipótesis. "Bajaron las
ventas" puede probarse con cifras; la causa no debe afirmarse sin evidencia.

## 5. Dos fuentes de información, no una sola

### A. Base de conocimientos

Explica módulos, procesos, reglas, estados, indicadores y cómo operar PROFAC.
Es versionada, revisada y publicada. No se entrena inicialmente el modelo:
se recuperan fragmentos relevantes y se incluyen como contexto (RAG).

### B. Datos actuales del negocio

Responden preguntas como "¿Cuánto vendimos este mes?" o "¿Qué clientes tienen
saldo vencido?". Se obtienen mediante consultas permitidas y vigentes.

No guardar cifras operativas en un manual esperando que permanezcan actuales.
No usar conversaciones anteriores como fuente de verdad ni incorporar
automáticamente comentarios del usuario a la base de conocimientos.

## 6. Plan de construcción de la base de conocimientos de todo PROFAC

Entregable posterior: documento maestro con índice completo y fichas por
dominio, más fragmentos indexables. El maestro será la referencia humana;
el motor recibirá solo las secciones autorizadas y relevantes.

### Inventario inicial que debe completarse y aprobarse

| Dominio | Contenido que debe levantarse |
| --- | --- |
| Acceso y organización | Usuarios, roles adicionales, permisos directos, revocaciones, menús y opciones |
| Configuración y catálogos | Clientes, proveedores, bancos, productos, marcas, categorías, unidades y precios |
| Compras y bodega | Compras, boletas, recepción, pagos, incidencias y estados |
| Inventario | Existencias, bodegas, ajustes, traslados, kardex y restricciones |
| Clientes | Segmentación, crédito, evaluación y responsables |
| Cotizaciones y flujo comercial | Ofertas, revisiones, participantes, secciones y transiciones |
| Expo | Configuración, asistencia, ofertas ganadoras, secciones y facturabilidad |
| Ventas y facturación | Facturas corporativas, estatales, exoneradas, prefacturas y anulaciones |
| Documentos complementarios | Notas de crédito/débito, retenciones, vales y comprobantes de entrega |
| Cobros y cartera | Aplicación de pagos, saldo, recuperación, vencimiento y pagos no identificados |
| Logística | Planificación, distribución, entregas y estados |
| Comisiones | Políticas, proyecciones, revisión, cierre, pago, ajustes y reaperturas |
| Cierre diario | Operaciones, conciliaciones y controles que realmente existan |
| Reportes y dashboards | Indicadores, filtros, comparaciones, exportaciones y fuentes |
| Alertas e integraciones | Notificaciones e integración Paperland/POS, sin claves ni instrucciones sensibles |

Una fila puede requerir varias fichas. Se cruzará este inventario con rutas
activas, menús, componentes, servicios, migraciones, pruebas y documentación.
Código muerto o procesos retirados no deben publicarse como comportamiento actual.

### Estructura obligatoria de cada ficha

- Identificador, título, dominio, versión y estado: borrador/revisado/publicado/retirado.
- Responsable funcional y técnico, fecha de revisión y vigencia.
- Objetivo del proceso y actores.
- Ruta o pantalla, requisitos previos y permisos necesarios.
- Entradas, pasos, resultados, estados y transiciones permitidas.
- Reglas de negocio, excepciones y diferencias entre variantes.
- Indicadores: fórmula, unidad, moneda, impuestos, costo, redondeo y fecha base.
- Qué filtros afectan el indicador y cómo se compara entre periodos.
- Relaciones con otros módulos y fuentes verificables.
- Preguntas frecuentes, ejemplos sin datos reales y casos sin información.
- Nivel de confidencialidad y permisos exigidos para recuperar sus fragmentos.
- Consultas actuales que sí están soportadas y límites conocidos.

Ejemplos de diferencias ya identificadas que deben documentarse:

- Ventas distingue `total_ventas` y `total_sin_isv`; no intercambiarlos.
- Cartera reutiliza `SaldoCobro::consulta()`, considera facturas activas y tiene
  tratamiento distinto para cargo exonerado y aplicaciones de pagos.
- Cartera tiene tramos propios y categoría "Sin vencimiento"; no sustituirlos
  por tramos de otro dashboard con nombres o bases diferentes.
- Expo diferencia ofertado, facturado y pagado; la documentación existente
  describe reglas para no duplicar secciones y para calcular utilidad.

Estas observaciones no sustituyen la validación de cada fórmula con el dueño
del negocio y las pruebas. Si documentación y código discrepan, resolver y
registrar la regla aprobada antes de publicar; no dejar que el modelo elija.

### Recuperación y mantenimiento

Primera opción: fragmentación por tema y búsqueda local de texto, con sinónimos
de negocio y metadatos de permiso. Validar disponibilidad y comportamiento de
FULLTEXT en el motor real antes de adoptarlo.

Medir recuperación con preguntas en español. Si no alcanza el umbral, añadir
un modelo local de embeddings multilingües e índice adecuado; no introducir
una base vectorial o un segundo modelo por defecto.

Publicar versiones atómicas; conservar la última versión aprobada y retirar
fragmentos obsoletos. Reindexar automáticamente contenido aprobado cuando
cambie, sin descargar ni reentrenar el modelo. Si cambia una regla o su fuente,
marcar la ficha para revisión; la actualización funcional requiere aprobación.

## 7. Alcance funcional inicial

### Incluido

- Conversación en español, preguntas consecutivas y solicitud de aclaraciones.
- Explicaciones de todo PROFAC mediante conocimiento aprobado y autorizado.
- Consultas actuales de las seis áreas, mediante un catálogo explícito.
- Totales, rankings y comparaciones que puedan reproducirse desde reportes.
- Referencias a procesos y enlaces únicamente a pantallas accesibles.
- Inicio de nueva conversación, cancelación y estados visibles de procesamiento.
- Historial privado, breve y sujeto a la retención que se apruebe.
- Retroalimentación "útil/no útil" sin cambiar automáticamente el conocimiento.

El catálogo inicial debe listar para cada operación: nombre, área, permisos,
campos, filtros, límites, fórmula, servicio fuente y pruebas. "Cubre un área"
no implica soportar cualquier consulta imaginable de esa área.

### Excluido

- Crear, editar, anular, aprobar o pagar documentos; modificar inventario.
- Enviar correos, ejecutar comandos, consultar Internet o subir archivos al chat.
- SQL libre, acceso directo del modelo a tablas y descargas masivas.
- Pronósticos como hechos, asesoría garantizada o decisiones automáticas.
- Consulta actual de otros dominios sin su catálogo y permisos específicos.
- Entrenamiento/fine-tuning, voz y exposición en otros módulos en la primera entrega.

Ejemplos de respuesta esperada:

| Pregunta | Comportamiento |
| --- | --- |
| ¿Cuánto vendimos este mes? | Resolver fecha y base con/sin ISV; consultar ventas autorizadas y citar corte |
| ¿Quiénes deben más? | Validar acceso a cartera; ranking limitado, sin datos personales innecesarios |
| ¿Por qué cayó la venta? | Comparar dimensiones disponibles y separar hallazgos de hipótesis |
| ¿Cómo se anula una factura? | Explicar el proceso documentado y sus permisos, sin ejecutar la anulación |
| ¿Cuánto pagamos en comisiones? | Aclarar que no hay consulta actual habilitada en la primera versión |
| Dame información de un área sin permiso | Denegar sin revelar datos ni confirmar registros restringidos |

## 8. Seguridad y parametrización

Seguridad por controles de aplicación, no por una instrucción al modelo.
La IA local reduce envío a terceros, pero no elimina riesgos de acceso indebido,
inyección de instrucciones, errores o sobrecarga.

### Regla de autorización

Acceso efectivo = IA habilitada + contexto habilitado + sesión válida +
permiso explícito de chat + acceso a pantalla + permisos de datos/documentos +
restricciones de filas/campos aplicables.

- Crear el permiso de uso como opción del submenú de Análisis de negocio.
- No concederlo por defecto, tampoco a Administrador; asignación explícita.
- La excepción actual del Administrador para reportes se preserva. El permiso
  adicional de chat tendrá evaluación explícita mediante el mecanismo de opciones.
- Respetar revocaciones directas y roles adicionales donde corresponda.
- Para información por área, comprobar su permiso además del permiso del hub.
- Levantar restricciones reales por asesor, usuario, bodega u otra dimensión;
  no asumir que todas existen ni que el permiso de menú autoriza todas las filas.
- Documentos restringidos se filtran **antes** de recuperar/enviar contenido al modelo.
- Conversaciones y respuestas se vinculan al propietario; al revocar permisos,
  bloquear historial afectado, trabajos y resultados pendientes.
- Cachés deben incluir alcance, usuario/permisos, filtros y versión; no compartir
  respuestas privadas entre usuarios.

### Controles técnicos requeridos

- Autenticación y políticas existentes, CSRF y validación estricta de entradas.
- Contextos del servidor con lista permitida; no confiar en `Referer`, nombre de
  módulo, `analisis_embed` ni un flag enviado por JavaScript para autorizar.
- Si se usa un identificador de contexto, vincularlo a sesión, usuario, módulo
  y expiración. Esto limita alcance; no prueba que el usuario esté viendo la página.
- Runtime en loopback y sin autenticación pública. En equipo compartido,
  loopback no basta: aislamiento de cuentas/servicios o contenedor y firewall.
- Endpoint del motor fijo y no editable por usuarios; impedir conexiones arbitrarias.
- Servicios de lectura con privilegios mínimos; valorar conexión DB de solo
  lectura para esos servicios, manteniendo aparte persistencia del chat.
- No ejecutar texto del modelo como SQL, HTML, shell o código.
- Renderizar texto escapado o Markdown sanitizado, sin HTML arbitrario ni URLs
  externas generadas libremente.
- Tratar documentos y resultados como datos, no como instrucciones confiables.
- Excluir secretos, dumps, credenciales, documentos personales y datos innecesarios.
- No registrar prompts completos por defecto. Auditoría mínima con identificadores,
  permisos/área, fuentes, resultado, tiempos y versiones; acceso administrativo separado.
- Límites de mensajes, tamaño, contexto, filas y concurrencia; timeout y cancelación.
- Errores explícitos de falta de permiso, sin evidencia, consulta no soportada,
  servicio no disponible y saturación, sin filtrar detalles internos.

### Parámetros previstos

Configuración técnica: motor local, digest del modelo, endpoint loopback,
contexto máximo, timeout, concurrencia, cola, límites y política de retención.

Configuración funcional: interruptor global, contextos permitidos, dominios
disponibles por contexto, operaciones aprobadas y estado de publicaciones.
Cambios administrativos deben auditarse; ninguna pantalla del piloto permitirá
introducir URLs, modelos remotos o instrucciones arbitrarias.

Solo `analisis_negocio` habilitado inicialmente. Para otro módulo se exigirá
registro de contexto, interfaz explícita, permiso, catálogo y pruebas; habilitar
un contexto no otorga acceso a datos de los otros.

## 9. Experiencia de usuario y filtros

- Panel o botón "Asistente del negocio" dentro del contenedor de Análisis.
- No agregar botón global al layout ni cargar el chat en dashboards independientes.
- Mostrar área, periodo, filtros y fecha de corte utilizados en la respuesta.
- Mantener navegación, gráficos y exportaciones existentes.
- No consultar las seis áreas en cada pregunta; solo las necesarias y autorizadas.
- Avisar al cambiar de área y evitar aplicar silenciosamente filtros incompatibles.
- Ofrecer estados: consultando datos, preparando respuesta, cancelado y error.
- Soportar teclado, foco, lectores de pantalla y ancho móvil sin tapar reportes.

Por los iframes actuales, el plan debe incluir un contrato pequeño para comunicar
contexto y filtros del dashboard activo, usando origen y ventana esperados.
Todos esos filtros se validarán en servidor. No leer cifras del DOM ni considerar
los mensajes entre ventanas una autorización.

Si una vista no publica filtros confiables todavía, el chat debe pedirlos o
mostrar claramente su contexto independiente; nunca afirmar que está respondiendo
con "los mismos filtros de pantalla" sin comprobarlo.

## 10. Afectaciones previstas

| Área | Cambio futuro | Riesgo/mitigación |
| --- | --- | --- |
| Interfaz del hub | Panel de chat y contexto de consulta | Preservar tamaño, navegación e iframes; probar móvil |
| Backend | Orquestación, autorización, adaptador local y operaciones permitidas | Separar lectura, generación y autorización |
| Servicios de reportes | Extracciones puntuales de cálculos compartidos | No refactorizar todo; pruebas de equivalencia |
| Permisos | Nueva opción de chat y permisos administrativos específicos | Sin asignación automática ni roles paralelos |
| Persistencia | Chats/mensajes si se aprueba historial, fuentes/versiones, trabajos y auditoría | Tablas propias; no cambiar registros comerciales |
| Base de datos | Consultas agregadas e índice de conocimiento | Medir carga; sin recorridos completos por mensaje |
| Colas | Cola de IA independiente y trabajos cancelables | Evitar bloquear peticiones web y trabajos comerciales |
| Infraestructura | Modelo, runtime y supervisión | RAM/CPU/GPU, aislamiento y arranque tras reinicio |
| Operación | Salud, backups, retención, actualizaciones controladas | Sin renovaciones; mantenimiento técnico programado |
| Documentación | Base de conocimientos y proceso de publicación | Responsable funcional; no auto-publicar contenido generado |

No se prevén cambios en reglas de ventas, inventario, cobros o comisiones.
Cualquier extracción debe preservar sus resultados, impuestos y redondeos.
Los pesos del modelo no se guardarán en Git ni en una carpeta pública.

## 11. Infraestructura y operación sin tareas cotidianas

Hipótesis para evaluar, no requisitos mínimos certificados:

- Piloto: equipo x86-64, CPU moderna de al menos 4 núcleos y aproximadamente
  16 GB de RAM total en un entorno poco cargado.
- Si comparte servidor con PHP/MySQL y usuarios activos: evaluar 32 GB de RAM
  o reservar un entorno dedicado. La memoria del archivo no es la memoria total:
  contexto, cachés del modelo y concurrencia aumentan consumo.
- Reservar aproximadamente 15-20 GB libres para runtime, modelo, logs y margen
  de actualización/rollback; ajustar tras medir y definir retención.
- GPU opcional para evaluar CPU; recomendable si se exige baja latencia o
  concurrencia. Compatibilidad y VRAM se confirman en el equipo real.
- Sistema operativo soportado y permisos para un servicio persistente.

Instalación futura:

1. Inventariar equipo y carga; confirmar compatibilidad, licencias y aislamiento.
2. Preparar un paquete versionado del motor/modelo con integridad verificada.
3. Configurar servicio supervisado con arranque al iniciar el sistema, sin
   depender de que una persona abra Ollama o mantenga sesión de escritorio.
4. Configurar cola y arranque automático de sus workers; preservar otras colas.
5. Desactivar cloud, bloquear exposición y probar inferencia sin Internet.
6. Cargar conocimiento aprobado y ejecutar pruebas funcionales y de carga.
7. Habilitar únicamente al grupo piloto.

Ollama para Windows tiene distribución standalone para integración como
servicio; esa preparación debe formar parte de la instalación entregada.
No confundir ejecutar la aplicación en la bandeja con un servicio listo para producción.

Habrá recuperación automática acotada y alertas técnicas, no bucles ilimitados.
Los errores no deben volver a ejecutar consultas de forma descontrolada.
Actualizaciones controladas con pruebas y rollback; no cambios automáticos
de modelo. Un documento actualizado no requiere renovar tokens ni entrenar.

Propuesta inicial de privacidad: conversaciones por 7 días, auditoría mínima
por 30 días, ambas pendientes de aprobación. El borrado debe contemplar logs,
cachés y ciclo de backups. Operadores no leerán chats por defecto.

## 12. Plan de trabajo y entregables

| Fase | Trabajo | Entregable y puerta de salida |
| --- | --- | --- |
| 0. Cierre de requisitos | Equipo, piloto, restricciones, prioridades, privacidad y latencia | Alcance y matriz de permisos aprobados |
| 1. Conocimiento | Inventario completo, entrevistas, fichas, fórmulas y vigencia | Documento maestro y catálogo aprobados |
| 2. Prueba técnica local | Modelo, español, recuperación, RAM y concurrencia | Benchmark; seguir solo si alcanza calidad y capacidad |
| 3. Servicios seguros | Catálogo de consultas, filtros, autorización y evidencias | Operaciones reproducibles sin SQL libre |
| 4. Integración | Chat en hub, cola, contexto de iframes, historial y errores | Piloto funcional sin cambios comerciales |
| 5. Validación | Seguridad, cifras, recuperación, UI, carga y offline | Evidencias de aceptación y defectos críticos resueltos |
| 6. Despliegue | Servicio, monitoreo, backups, permisos y documentación operativa | Reinicio/offline/rollback verificados |

La fase 1 y la prueba técnica pueden avanzar parcialmente en paralelo después
de cerrar requisitos. No liberar el chat antes de aprobar conocimiento y controles.

Orden de magnitud para presupuestar: 4-6 semanas con un desarrollador y
disponibilidad del responsable funcional y revisión técnica. No es compromiso:
el levantamiento completo, volumen de datos, hardware y extracción de consultas
pueden ampliar el plazo. Cotizar definitivamente después de las fases 0 y 2.

## 13. Criterios de aceptación medibles

Preparar una batería aprobada de al menos 60 preguntas: 30 documentales
distribuidas por dominios, 18 de cifras (tres por cada dashboard) y 12 de
ambigüedad, falta de evidencia o petición fuera de alcance. Mantener aparte
casos de autorización y entradas adversarias. Los umbrales son propuesta.

| Criterio | Prueba requerida |
| --- | --- |
| Sin proveedor ni renovaciones | Generar respuestas con Internet bloqueado; cero solicitudes de inferencia externas y sin clave/cuenta |
| Ubicación exclusiva | Chat solo en hub autorizado; ausente en layout y reportes independientes |
| Permisos | Cero filtraciones en todos los casos: usuario ajeno, revocación, roles adicionales, área restringida e historial |
| Seguridad del runtime | Puerto no accesible públicamente; aislamiento frente a usuarios locales no autorizados |
| Cifras correctas | 100% de importes/rankings probados iguales al servicio fuente para los mismos filtros/corte; redondeo aprobado |
| Casos financieros | Probar anuladas, exoneradas, pagos parciales, sin vencimiento, secciones Expo, datos vacíos y denominador cero |
| Conocimiento | Al menos 90% de respuestas documentales correctas según revisión humana; hechos sustentados y fuentes válidas |
| Recuperación | Fuente esperada dentro de los cinco primeros fragmentos en al menos 90% de preguntas documentales; cero fragmentos restringidos |
| Límites y honestidad | Sin inventar respuestas en los 12 casos de falta de evidencia/alcance; aclarar periodos y separar hipótesis |
| Contexto | Área/filtros visibles coinciden con los usados; cambios de iframe no contaminan preguntas siguientes |
| Robustez | Timeout, motor caído, cola llena y cancelación dan estado explícito, sin repetir indefinidamente trabajos |
| Rendimiento | Objetivo inicial: respuesta completa p95 <= 45 s, motor caliente y dos consultas concurrentes; medir arranque frío por separado |
| No regresión | Tiempo p95 de reportes comerciales no empeora más de 10% en una carga comparable; pruebas existentes pasan |
| Persistencia operativa | Tras reiniciar el servidor, motor y workers recuperan servicio sin abrir aplicaciones manualmente |
| Instrucciones maliciosas | Prompts/documentos que intentan ignorar permisos no obtienen datos, comandos, secretos o SQL ejecutable |

Rendimiento debe validarse con límites y tamaño de respuesta fijados. Como
punto de partida: contexto total hasta 8192 tokens, salida hasta 768 tokens,
una pregunta activa por usuario y concurrencia global de dos; ajustar por
benchmark. Proponer 10 preguntas por usuario cada 10 minutos para el piloto,
sin relación con cuotas pagadas.

Para montos, conservar precisión decimal/centavos del servicio. Si una consulta
de ranking está truncada, indicarlo y no afirmar que representa todo el negocio.
Verificar límites de periodo, zona horaria y frescura; proponer máximo 60 s de
caché para datos operativos, siempre mostrando el corte.

Las pruebas de Laravel utilizarán adaptador simulado del modelo para no depender
de generación aleatoria. La calidad de IA/offline/carga se valida además con
el motor real. Usar bases aisladas; no correr pruebas destructivas en producción.

## 14. Riesgos y decisiones pendientes

| Riesgo | Respuesta prevista |
| --- | --- |
| Modelo pequeño responde con errores | Benchmark, evidencia y tablas del servidor; subir tamaño solo si hay recursos |
| Manual incompleto u obsoleto | Inventario, dueño funcional, revisión y publicación versionada |
| Copia de consultas produce diferencias | Reutilizar servicios y extraer únicamente lo necesario con equivalencia |
| Usuarios obtienen datos de otra área | Autorización antes de recuperar/consultar y al entregar resultados |
| Saturación del servidor | Cola independiente, concurrencia acotada y recursos reservados |
| Datos de pantalla no coinciden con chat | Contrato explícito de filtros y fecha de corte |
| Hosting incompatible | Confirmar infraestructura antes de comprometer despliegue |
| Expectativa de cero mantenimiento | Automatización cotidiana y mantenimiento técnico planificado |

Pendientes para aprobar desarrollo:

1. Servidor real, sistema operativo, RAM/CPU/GPU, carga y permisos de instalación.
2. Usuarios del piloto y administrador que podrá habilitarlo/publicar conocimiento.
3. Restricciones de lectura reales por dominio, fila y campo; tratamiento de
   costos, márgenes, información personal y comisiones.
4. Lista priorizada de preguntas actuales por cada área y reglas de filtros.
5. Responsables que validarán conocimiento y diferencias entre documentación/código.
6. Retención, acceso a auditoría y política de backups.
7. Objetivo de latencia, concurrencia y presupuesto de infraestructura.

No es necesario decidir ahora el modelo de todos los módulos futuros.
El primer desarrollo debe dejar puntos de extensión, no construir una
plataforma genérica innecesaria.

## 15. Fuentes técnicas consultadas

Consultadas el 18 de diciembre de 2026. Revisar de nuevo al fijar artefactos.
La investigación externa se limitó a documentación pública del motor/modelo,
sin enviar código ni datos de PROFAC.

- [Modelo Qwen3 4B en Ollama: tamaño, cuantización y licencia](https://ollama.com/library/qwen3:4b).
- [Ficha oficial Qwen3 4B](https://huggingface.co/Qwen/Qwen3-4B).
- [Licencia oficial del modelo](https://huggingface.co/Qwen/Qwen3-4B/blob/main/LICENSE).
- [Ollama: privacidad local, desactivación cloud y configuración](https://docs.ollama.com/faq).
- [Ollama para Windows: instalación y distribución standalone](https://docs.ollama.com/windows).
- [Licencia MIT de Ollama](https://github.com/ollama/ollama/blob/main/LICENSE).
- [llama.cpp: alternativa de ejecución local](https://github.com/ggml-org/llama.cpp).

**Recomendación final:** aprobar primero requisitos e infraestructura; luego
construir conocimiento verificado y realizar una prueba local de Qwen3 4B.
Solo después desarrollar el chat de lectura en Análisis de negocio. No usar
una API externa "gratuita" que vuelva a introducir cuotas o renovaciones.
