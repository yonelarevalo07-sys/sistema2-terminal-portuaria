# Punto exacto de continuación de SISTEMA2

Entrega del 10/11/2026, después de terminar el manifiesto de llegada. Este documento es la guía vigente para quien recibe el ZIP. El usuario quiere desarrollar todo el sistema con un único responsable y continuar lo existente. No solicita informes para el docente.

## 1. Estado comprobado

Hay ocho módulos con funciones disponibles, de veinte planificados; no significa que el proyecto esté terminado al 40 %. Las funciones implementadas pasan **350 pruebas y 838 aserciones**. La base tiene 33 tablas: nueve de núcleo y tres por cada M02, M04, M05, M12, M13, M14, M15 y M19.

| Módulo / parte | Funciones disponibles | Archivos principales |
| --- | --- | --- |
| Núcleo, acceso y administración | JWT RS256, Argon2id, once roles, permisos por acción, CSRF, auditoría, validación, movimientos y vistas; ejemplo de desarrollo | app/Nucleo, app/Modulos/M00* |
| M02 Patio | 8.000 posiciones A-H, asignar/mover/liberar/bloquear, soporte por altura, una ubicación por contenedor, API 3D sin datos personales | app/Modulos/M02Patio |
| M04 Buques | Visitas, ETA/ETD, reservas sin cruces, estados, PBIP/profundidad para atraque, secuencia, confirmación en orden, bloqueo de zarpe con pendientes | app/Modulos/M04OperacionesBuque |
| M05 Gate | Entradas/salidas, horario Lima 06:00 inclusive a 22:00 excluida, presencia, anulación compensada y controles de salida | app/Modulos/M05Gate |
| M12 EIR | Daños por tipo/lugar/gravedad, informes cerrados inmutables, inspector/estadía fijados por servidor | app/Modulos/M12Eir |
| M13 PBIP | Controles e incidentes, nivel vigente, decisión de seguridad por visita, cierre y auditoría | app/Modulos/M13Pbip |
| M14 Batimetría | Lecturas por muelle/punto, reemplazo de la anterior, mínimo vigente menos margen inicial 0,5 m | app/Modulos/M14Batimetria |
| M15 Practicaje | Práctico y 1-3 remolcadores según eslora, conflictos de horario, profundidad, cierre/cancelación y auditoría | app/Modulos/M15Practicaje |
| M19 Precintos | QR SVG local, HMAC-SHA256, números irrepetibles, firma/vigencia/estadía, retiro y rechazo | app/Modulos/M19Precintos |

Recursos visuales en public/assets: CSS adaptable, iconos SVG y puerto ilustrado; JavaScript EIR local. No hay Three.js ni gemelo 3D implementado todavía.

## 2. Último hito: manifiesto de llegada

- `Manifiesto.php` guarda `datos_json.manifiesto` en la visita M04: estado, revisión, contenedores, confirmado_por y confirmado_en. No agregó tablas.
- Administrador y Planificador de buques agregan/retiran contenedores del catálogo en Borrador mientras la visita está Programada o Atracada. Máximo 500, sin duplicados. Jefe de operaciones consulta pero no declara.
- Confirmar fija una declaración inmutable con actor/hora del servidor. No se confirma vacía, con contenedores ya en terminal o registrados a bordo de otro buque.
- Solo se planifica una descarga de un contenedor del manifiesto confirmado de ESA visita. Se vuelve a validar al pasar a Operando y al ejecutar.
- El movimiento y la maniobra guardan manifiesto_revision. La pantalla marca recepción confirmada sin obligar a descargar todos los contenedores declarados; pueden continuar en tránsito.
- Las revisiones de manifiesto y secuencia son independientes y se comprueban dentro de la transacción para evitar pérdida de cambios/reenvíos.
- No hay importación masiva, alta de contenedores desde el manifiesto ni rectificaciones de manifiestos confirmados. Una visita anterior sin manifiesto conserva ese historial; no se inventan declaraciones para sus descargas antiguas. Operaciones históricas con descargas pendientes sin manifiesto se bloquean; no hay todavía flujo de regularización tardía.
- Controlador/Rutas: POST `/m04/{id}/manifiesto`; vista `app/vistas/m04/manifiesto.php`, incluida desde detalle.php; sección `#manifiesto-llegada`.

## 3. Contratos de integración que hay que conservar

### Presencia

`App/Nucleo/Presencia.php` proyecta eventos Gate activos y movimientos marítimos con `presencia_version=1`. Estados `fuera`, `terminal`, `buque`. Ingreso terrestre: `gate:<id_paso>`; descarga: `mar:<id_movimiento>`. Los buque_carga/buque_descarga históricos sin esa marca son documentales y no cambian ubicación.

Descargar abre estadía marítima; patio la admite sin inventar un paso de camión. Cargar exige presencia terminal, patio liberado, EIR de esa estadía sin graves abiertos y precinto vigente. Se retira el precinto y se registra a bordo en la misma transacción. No puede entrar por Gate ni ubicarse en patio mientras figure a bordo. Se bloquea anular un paso Gate anterior a una maniobra marítima integrada.

EIR/precintos usan estadia_id y conservan gate_entrada_id como compatibilidad con documentos anteriores. `Gate::entradaActivaId()` devuelve solo el ingreso terrestre vigente; `Gate::estaDentro()` conserva su firma pero consulta presencia en terminal de ambas vías. `VerificadorSalida::registrarSalida(int,string,int)` recibe estadía como segundo argumento.

### Seguridad y datos

- `Permisos::exigir` en servicios y rutas, `Csrf::verificar` para POST y `Contexto` fijado por el servidor. No aceptar usuario, inspector, fecha real o módulo enviados por el cliente.
- `Db::transaccion` usa BEGIN IMMEDIATE. Transacciones anidadas se unen a la exterior, sin savepoints. No capturar y silenciar un error interno dentro de una transacción que deba revertirse.
- Movimientos, estado y auditoría se confirman juntos. Cerrar/retirar conserva historial; no reactivar informes cerrados ni precintos consumidos.
- Plantillas escapan texto con e(). Vista usa EXTR_SKIP y el parámetro interno se llama variables para no ocultar datos del formulario.
- SQL parametrizado; JSON específico dentro de las tres tablas de cada módulo. Las migraciones se validan contra ALTER/UPDATE/DELETE.
- SQLCipher real en producción sigue pendiente de validar. La demo SQLite en desarrollo muestra aviso de base sin cifrar; no quitarlo ni simular cifrado.

## 4. Qué falta: alcance completo de las tres personas

| Parte original | Pendientes de módulos completos |
| --- | --- |
| Persona 1, base y dinero | M09 tasas/muellaje, M10 demoras/almacenamiento, M17 reportes operativos PDF firmados, M18 tickets Gate/VGM |
| Persona 2, operaciones | M16 vacíos, M06 Reefer, M07 HAZMAT, M08 CFS |
| Persona 3, marina y 3D | M03 máquinas/grúas/AGVs, M11 mantenimiento, M01 estiba/estabilidad, M20 tiempos; además patio y maquinaria 3D |

El M17 forma parte de la aplicación. No confundir sus reportes operativos con crear un PDF de avance para un docente, que el usuario descartó. Hay una inconsistencia histórica en la correspondencia entre reportes exigidos y módulos: leer la sección M17 del prompt original antes de implementarlo y mantener la decisión explícita, sin asumir que ya está resuelta.

También quedan integración del plan de estiba con presencia/manifiesto, mejoras de catálogos/configuración, pruebas integrales, SQLCipher y despliegue. El M15 no es todavía condición adicional obligatoria del cambio a Atracada; su propio servicio sí comprueba profundidad. Las vistas 3D deben leer los datos reales, no duplicar reglas ni simular cambios operativos.

## 5. Siguiente paso concreto: M16 Contenedores vacíos

La especificación está en `docs/Prompt Codex - Persona 2 (Operaciones).md`, sección 7.4. Un registro representa un vacío en stock: contenedor_id y datos_json con naviera_id, fecha_ingreso, fecha_entrega y condicion apto/no_apto. Estados En stock y Entregado; stock_minimo_por_naviera inicial 10; rol Planificador de patio.

Reglas mínimas: solo contenedores marcados vacíos; un no_apto no se entrega; aviso cuando la naviera baja del mínimo. Integrar presencia y patio/Gate existentes para impedir stock o entregas contradictorios y duplicados. Definir claramente qué hace la entrega de stock y qué hace la salida física Gate. No inventar una salida por camión al cambiar stock. Implementar migración de las tres tablas, reglas/servicios, permisos, rutas, formularios/lista/detalle, auditoría, CSS y pruebas útiles.

Después: Reefer/HAZMAT/CFS; máquinas/mantenimiento; cobros; documentos operativos; estiba y 3D; analítica y revisión final. Seguir las dependencias, no la división original por integrantes.

## 6. Reproducir en una máquina nueva

Para el arranque de la versión actual, consultar el [README](../README.md). Esta entrega incluía vendor. PHP no está incluido porque debe instalarse para el sistema operativo del receptor. `INICIAR-DEMO.cmd`/`.sh` verifican entorno y generan configuración/claves/datos base. `CARGAR-ESCENARIO.cmd` o `php database/escenario_portable.php` agregan un escenario ficticio opcional en una base nueva.

No se transfiere la base local del autor ni sus contraseñas. La reproducción crea DEMO-VIS-1 con el último flujo completo; no garantiza los mismos IDs/códigos que las capturas locales de DEMO-VIS-2/3. Es una diferencia de datos, no de versión de código. Las capturas en docs/capturas son referencias visuales, no fixtures a importar.

Pruebas de referencia: `php vendor/phpunit/phpunit/phpunit --colors=never`. Adaptador si el sandbox Windows falla con is_readable: `php -d disable_functions=is_readable herramientas/phpunit-sandbox.php --colors=never`. La suite no depende de la base local ni de credenciales del autor.

Las evidencias históricas en docs/evidencia tienen conteos anteriores; el último hito de esta entrega es 350/838. El [README histórico](AVANCES-HISTORICOS.md) conserva los apartados cronológicos de esa entrega.

## 7. Actualización de esta instalación: M16

Después de recibir el ZIP se inicializó una base local de desarrollo con claves nuevas. M16 Contenedores vacíos quedó integrado: migración 016 (36 tablas en total), stock por naviera con mínimo inicial de 10, ingreso de vacíos presentes en terminal, condición apto/no_apto, actualización de condición, entrega de stock y pantallas de lista y detalle. Una entrega no crea salida física: Gate sigue registrándola. Gate y la carga marítima bloquean la salida de un vacío que siga En stock; tampoco se anula el ingreso Gate de una estadía que participó en M16.

La suite completa pasó con 356 pruebas y 854 aserciones. La comprobación HTTP de `/m16` respondió 200 con la cuenta local Planificador de patio. Las claves y credenciales son propias de esta instalación y siguen fuera de Git.

Siguiente desarrollo: M06 Reefer y después M07 HAZMAT y M08 CFS, manteniendo presencia, Gate, patio y los controles de seguridad existentes. El resto de módulos de la sección 4 continúa pendiente.

## 8. Actualización: M06, M07 y M08

M06 Reefer, M07 HAZMAT y M08 CFS ya tienen migraciones, servicios, permisos por ruta, pantallas de lista y detalle, auditoría y pruebas funcionales. La base local tiene ahora 45 tablas: nueve de núcleo y tres por cada uno de los doce módulos M02, M04, M05, M06, M07, M08, M12, M13, M14, M15, M16 y M19.

- Reefer: conexión única por toma 1..300, lecturas con historial y alarma según margen configurable; desconexión antes de salida Gate o carga al buque.
- HAZMAT: declaración por clase IMO y ONU, zona de patio A-H, incompatibilidad entre columnas vecinas de la misma fila comprobada al declarar, asignar o mover; retirada antes de salida.
- CFS: órdenes de llenado/vaciado con bultos, estados consecutivos, reservas de capacidad y stock de almacén; movimiento al terminar. Una orden activa bloquea la salida.

Verificación de esta actualización: 364 pruebas y 878 aserciones; GET /m06 y /m07 respondió 200 con el rol Técnico Reefer y HAZMAT, y GET /m08 respondió 200 con el rol Operador de CFS. Las secciones históricas anteriores conservan sus conteos originales. El siguiente bloque pendiente, según dependencias, incluye M03 máquinas y M11 mantenimiento, además de M09/M10 cobros y el resto de la sección 4.

## 9. Actualización: M03 máquinas y M11 mantenimiento

M03 registra STS, RTG y AGV sin 3D todavía; controla máximos de 4, 10 y 12, números únicos por tipo, posición X/Z, horas acumuladas y disponibilidad. El Jefe de operaciones administra el registro; Mantenimiento e inspección lo consulta. M11 abre, inicia y cierra órdenes preventivas o correctivas. La apertura y el cierre cambian el estado de la máquina en la misma transacción. No hay dos órdenes activas para una máquina. El aviso preventivo compara horas de uso con el último preventivo cerrado y un intervalo inicial de 250 horas.

La base local tiene 51 tablas: nueve de núcleo y tres por cada uno de los catorce módulos disponibles. Pruebas funcionales nuevas cubren límites, horas, transición, duplicados y reversión de transacciones. GET /m03 respondió 200 para Jefe de operaciones y Mantenimiento; GET /m11 respondió 200 para Mantenimiento. El 3D de maquinaria y patio sigue pendiente. Próximo bloque: M09 tasas/muellaje y M10 demoras/almacenamiento, antes de documentos operativos y analítica.

## 10. Actualización: M09 tasas y M10 demoras

M09 liquida por naviera una visita que ya zarpó. El muellaje se calcula con eslora, segundos reales entre ATA y ATD y tarifa por metro-hora; se redondea una sola vez al centavo con aritmética entera. Los movimientos se cuentan desde pasos completados de la secuencia M04. Los importes, subtotales y total se guardan en centavos enteros. Un borrador se recalcula al emitir; una emisión queda inmóvil y solo se anula con motivo. Gerencia puede consultar M09 sin editar.

M10 calcula permanencia desde una entrada Gate vigente hasta su salida Gate, o hasta hoy si sigue sin salida. Usa días calendario de Lima, cinco días libres y tramos 6-10 / 11 en adelante. Un cobro Calculado se puede recalcular; uno Facturado conserva su importe. La anulación exige motivo. Un paso Gate con cobro activo no se anula hasta anular el cobro. Las estadías que cambiaron por maniobra marítima no se calculan como estancia Gate.

La base local tiene 57 tablas: nueve de núcleo y tres por cada uno de los dieciséis módulos disponibles. Verificación: 375 pruebas y 926 aserciones, incluidos los límites de 0, 5, 6, 10, 11 y 30 días. GET /m09 y /m10 respondió 200 para Facturación; Gerencia consultó /m09 con 200. Los siguientes bloques pendientes incluyen M18 tickets Gate/VGM, M01 estiba/estabilidad, M17 reportes, M20 tiempos y las vistas 3D.

## 11. Actualización: M18 tickets y M20 tiempos

M18 emite tickets Gate y VGM como archivos ESC/POS con vista previa, reimpresión auditada y anulación. La emisión Gate exige un paso registrado; un ticket activo impide anular ese paso hasta anular el ticket. La impresión directa a un dispositivo no está implementada: los archivos quedan en `storage/tickets` para enviarlos a una impresora compatible.

M20 mide intervalos cerrados de camión entre entrada y salida Gate, siempre que no medie una maniobra marítima, y de buque entre ATA y ATD de una visita zarpada. La sincronización la inicia Administración, es repetible sin duplicar registros, recalcula cambios e invalida mediciones cuyo origen deja de estar vigente. Al anular un paso Gate, su medición se invalida en la misma transacción. Gerencia puede consultar el resumen de hoy y de los últimos siete días, el porcentaje dentro de meta y el gráfico diario. Metas iniciales: 45 minutos por camión y 24 horas por buque. Los intervalos sin fin se omiten.

La base local tiene 63 tablas: nueve de núcleo y tres por cada uno de los dieciocho módulos implementados. La suite completa pasó con 381 pruebas y 950 aserciones. GET `/m18` respondió 200 con Gate y GET `/m20` respondió 200 con Gerencia. Siguen pendientes M01 estiba/estabilidad, M17 reportes operativos PDF y las vistas 3D de patio y maquinaria; luego corresponde una revisión integral y despliegue.

## 12. Actualización: icono M20 y reportes PDF M17

Se añadió el símbolo SVG `chart` que faltaba al menú de M20. M17 ya genera PDF con Dompdf en nueve tipos con fuente disponible, guarda el SHA-256 exacto del archivo y su firma HMAC, permite descargarlos y verifica archivos presentados como «Auténtico» o «Alterado». El archivo alterado en un byte se rechaza. Las opciones de Dompdf desactivan recursos remotos, JavaScript y PHP. Administración genera; Gerencia consulta y verifica. Los archivos se guardan en `storage/reportes` y quedan fuera de Git.

El tipo 1 necesita M01 y aparece deshabilitado. Los tipos 2, 5, 8 y 10 declaran límites de sus fuentes en el propio PDF. La correspondencia de módulos y la razón para mostrar el hash fuera del PDF se explican en `docs/DECISIONES.md`.

La migración 017 añade las tres tablas del módulo y `tbl_2_m17_pdf_log`: 67 tablas en total. Se incorporó `dompdf/dompdf` a Composer. La suite completa pasó con 384 pruebas y 974 aserciones. GET `/m17` respondió 200 para Administrador; una página PDF de muestra se renderizó y revisó visualmente. Próximo paso: M01 estiba/estabilidad para activar el reporte 1, seguido de las vistas 3D y pruebas integrales.

## 13. Actualización 11/11/2026: M01, gemelo 3D y cierre de pendientes de M17

Esta sección prevalece sobre las anteriores. Respuesta al reporte de revisión del 10/11/2026.

**Correcciones de M17.** Consultar, listar y descargar exigen el permiso del módulo de origen (antes solo generar). El reporte 6 lee `nivel_proteccion`. Los diez reportes usan `Fuentes.php`, que devuelve métricas calculadas y tablas; `Pdf::html` las presenta y se prueba sin Dompdf.

**M01 estiba y estabilidad** (`app/Modulos/M01Estiba`, migración `021_m01_estiba.sql`, 70 tablas). Plan por visita con estados Borrador/Aprobado/Cerrado, celdas bahía-fila-nivel con peso, revisión anti-pisado, auditoría y responsable. Reglas puras en `Reglas.php`. Integración con M04 (secuencia, manifiesto, Operando, zarpe y cancelación) y con presencia. Vista 2D/3D, `GET /api/3d/buque/{id}` y configuración versionada. Detalle en `docs/DECISIONES.md`.

**Gemelo 3D.** `/m01/{id}` (buque), `/m02/3d` (patio, refresco cada 5 s, filtro por bloque, ficha e historial vía `GET /api/3d/patio/contenedor/{id}`) y `/m03/3d` (STS, RTG y AGV; `GET /api/3d/maquinas`; mantenimiento en rojo; botón «Cargar escenario» solo Administración). JS en `public/assets/js/{visor3d,puerto3d,buque3d,patio3d,maquinas3d}.js`.

**Fuentes nuevas para métricas.** M04 guarda la STS que realiza cada maniobra; M06 registra lecturas del medidor kWh (`POST /m06/{id}/medidor`); M09 suma practicaje y remolque realizados de M15.

**Escenario portátil.** Añade 26 máquinas, un plan de estiba aprobado y maniobras con STS-01.

**Verificación.** 434 pruebas y 1136 aserciones, incluida `tests/Integral/RecorridoTest.php` (manifiesto → estiba → descarga con grúa → patio/3D → Reefer → mantenimiento → cobro → PDF → zarpe). Prueba manual en `docs/evidencia/prueba-manual-3d.md`.

**Sigue pendiente.**
- Validar con el equipo las decisiones marcadas en `docs/DECISIONES.md`: correspondencia de reportes, alcance de la factura, `exigir_plan_para_operar` y patio 3D para Jefe de operaciones.
- SQLCipher real en Linux/producción y pruebas del despliegue final; la demo sigue en SQLite de desarrollo.
- Fluidez con 8 000 contenedores medida en una laptop real (la semilla tiene 300).
- Impresión directa ESC/POS a impresora física, solo si se requiere uso real.
- No hay importación BAPLIE/EDIFACT: el reporte 1 presenta posiciones con formato bahía-fila-nivel, no un archivo EDI.

## 14. Actualización 11/11/2026: integridad de M01 y protección del plan durante operaciones

El usuario autorizó comenzar por los dos problemas prioritarios de M01 señalados en la revisión de la nueva entrega. Se trabajó sobre esta copia extraída; el ZIP recibido y los datos operativos existentes se conservaron.

- La aprobación exige una celda para cada carga nueva y cada tránsito del manifiesto. Los errores identifican el contenedor que falta. El peso y el equilibrio se calculan sobre el plan completo.
- M04 impide agregar contenedores al manifiesto o retirar una descarga si eso cambiaría la carga de salida de un plan aprobado. En Borrador se puede retirar la descarga, pero su contenedor pasa a ser un tránsito que debe estibarse antes de aprobar.
- El cierre manual solo se permite antes de operar (Programada o Atracada). Durante Operando, la pantalla explica la protección y no ofrece el formulario de cierre; el servicio también rechaza solicitudes anteriores o directas.
- Se conserva el cierre automático al zarpar o cancelar, con reversión de estado y auditoría si el zarpe falla. Los planes antiguos incompletos bloquean el inicio de operaciones y requieren revisión manual; no se completan automáticamente.

Verificación: la base recibida pasó 434 pruebas / 1136 aserciones. Siete pruebas nuevas reprodujeron seis fallos antes de la corrección y cubren también la sustitución válida antes de operar. La prueba integral ahora comprueba cierre manual rechazado, zarpe fallido con reversión y cierre automático al completar las maniobras. Resultado final: **441 pruebas y 1173 aserciones**, sin fallos. Sintaxis PHP correcta; web M01 revisada en escritorio y móvil (390 × 844, sin desbordamiento horizontal), sin errores de consola observados.

Próximo bloque recomendado: M17 (productividad con visitas sin intervalo, límites de filas sin advertencia y consumo Reefer parcial). Sigue pendiente distinguir la estabilidad aprobada de los recálculos con configuración actual, además de las decisiones de permisos/alcance, SQLCipher, despliegue y rendimiento del patio completo descritos arriba.

## 15. Actualización 11/11/2026: cifras y alcance de M17, cobertura Reefer y CSS móvil

Se completó el bloque M17 autorizado por el usuario en «sigue con las correcciones». El ZIP recibido se conserva intacto; los cambios están en esta copia de trabajo.

- Productividad STS: los totales suman movimientos y horas de las mismas visitas calculables. Las visitas con una maniobra o intervalo cero se cuentan aparte; las cabeceras no encontradas se distinguen por su ID. Se conserva precisión en segundos antes de dividir, evitando perder intervalos cortos por redondeo.
- Los diez informes contienen metadatos de alcance. Las fuentes limitadas cuentan sus registros disponibles en la misma consulta con `COUNT(*) OVER()`. Una selección parcial declara cuántos registros incluye y omite y que sus indicadores no son totales globales. Estiba cuenta sus planes disponibles por separado.
- Todas las tablas se acotan por separado, con aviso de filas omitidas. Se eliminó el recorte silencioso de posiciones y temperaturas y se acotaron también las partidas de liquidación. Los resúmenes conservan todos los detalles de la selección de origen. Patio y productividad calculan sobre su fuente completa y limitan solamente las tablas.
- Reefer comparte `Reglas::medicion` entre M06 y M17: completa, parcial, en curso o sin medición. Una medición completa exige las lecturas de ambos extremos con marcas y fechas correspondientes. Se distingue el cero real de la falta de medición. Las desconexiones nuevas no guardan una diferencia parcial como `consumo_kwh` completo; no se modificaron conexiones históricas.
- El PDF presenta los indicadores en grupos de cuatro y añade cobertura al consumo. La ficha conserva alcance y notas al emitir el documento. Las fichas de PDF antiguos sin esa información muestran un aviso para regenerar; sus archivos y firmas permanecen intactos.
- CSS: se permitió partir las firmas largas en la ficha del PDF, que causaban desbordamiento en móvil. Se mantuvo la identidad visual.

Verificación: antes de editar pasaron **441 pruebas / 1173 aserciones**. Siete regresiones reprodujeron siete fallos; luego se añadieron ocho casos de cobertura del medidor y uno de posiciones de estiba, y se ampliaron comprobaciones de patio, liquidación, informe vacío y recorrido integral. Suite final: **457 pruebas / 1233 aserciones**, sin fallos. Las pruebas siguen verificando permisos, PDF auténtico y rechazo de archivos alterados.

Revisión visual: PDF de productividad, Reefer con las cuatro coberturas y Gate parcial, creados con base en memoria fuera del proyecto; renderizados con Poppler e inspeccionados. Web M17 revisada en escritorio y en 390 × 844; el desbordamiento bajó de 531 px a 375 px con ventana de 390 px. Sin errores de consola observados. Se generaron dos PDF de comprobación en la demo local (sin cambiar operaciones ni reinicializar datos). Captura local: `../../../outputs/M17-corregido.png` desde la raíz del proyecto.

Próximo bloque: distinguir y conservar la estabilidad aprobada frente a cambios posteriores de configuración en M01, sus vistas 3D y el reporte 1. Siguen pendientes las decisiones de `docs/DECISIONES.md`, SQLCipher y despliegue real, rendimiento con 8 000 contenedores y, si se exige, impresión física ESC/POS e intercambio BAPLIE/EDI. Los límites de M17 son explícitos; esta corrección no añade filtros por fecha ni exportación de todo el histórico.

## 16. Actualización 11/11/2026: conservación de estabilidad aprobada y comparación actual

El usuario retomó la corrección de estabilidad M01 y pidió conservar lo ya hecho, sin copias adicionales del proyecto ni publicación. El despliegue quedó pospuesto. Se modificó la misma copia de trabajo; no se cambiaron datos, claves ni configuración de su instalación.

- Las nuevas aprobaciones guardan `configuracion_aprobada` (modelo versión 1, límites usados, versiones de parámetros y eslora) junto al resultado `estabilidad_aprobada`, dentro de la transacción y auditoría existentes. Un fallo de auditoría revierte ambos.
- `Repositorio::evaluacion` centraliza la referencia para pantalla, API 3D y reporte 1. Con histórico completo conserva resultado, geometría y eslora aunque cambien después la configuración o el catálogo de buques. Cambiar solo `exigir_plan_para_operar` no se trata como un cambio de estabilidad.
- Las vistas muestran la referencia y permiten desplegar el recálculo con límites actuales. La API conserva sus campos anteriores y añade `referencia` y `comparacion_actual`; el 3D existente usa el resultado y las dimensiones de la referencia seleccionada sin reconstruirlo ni reemplazar su lógica de interacción.
- Los planes antiguos con resultado guardado lo conservan. Si falta la configuración histórica, se advierte que la geometría usa dimensiones actuales; solo los dos umbrales presentes en el resultado antiguo se usan como límites históricos conocidos. No se rellenan versiones ni geometría retrospectivamente.
- Si un plan aprobado antiguo tampoco guarda resultado, se identifica como «Recálculo actual sin histórico». Los borradores, incluidos los cerrados sin aprobar, usan configuración actual. Ninguna consulta escribe esos registros.
- El reporte 1 conserva las tablas y posiciones existentes, agrega la columna Referencia y una comparación actual separada cuando corresponde. Se aplican los límites de filas y avisos de M17. Los PDF ya emitidos permanecen intactos.
- M04 sigue validando con las reglas actuales antes de iniciar operaciones: conservar una aprobación histórica no permite omitir una infracción vigente ni cambia los bloqueos ya implementados.

Verificación: base de partida **457 pruebas / 1233 aserciones**. Nueve pruebas nuevas: ocho reprodujeron fallos antes de la corrección y una comprobó la reversión ya existente por fallo de auditoría. Suite final **466 pruebas / 1276 aserciones**, sin fallos; sintaxis PHP correcta. Se revisó el plan local existente desde la web sin generar operaciones, aprobar borradores ni crear nuevos reportes. Comparación desplegable y 3D correctos, sin errores de consola; móvil 390 × 844 sin desbordamiento (documento 375 px). Dos PDF de prueba se generaron con datos en memoria, se renderizaron con Poppler y se inspeccionaron; sus archivos temporales se eliminaron. La captura de interfaz está en `../../../outputs/M01-estabilidad-conservada.png` desde la raíz del proyecto.

Pendientes: decisiones de roles/alcance del documento de decisiones; filtros de fecha/visita e histórico completo de M17; rendimiento real del patio lleno. SQLCipher y publicación siguen pospuestos. Impresión física y BAPLIE/EDI solo si se exige ese alcance.

## 17. Actualización 11/11/2026: cuatro opciones completadas

El usuario pidió continuar con 1, luego 2, 3 y 4: filtros/histórico M17, reglas pendientes, rendimiento del patio lleno y revisión visual por roles. Se trabajó en esta misma carpeta, sin copias adicionales, empaquetado ni publicación.

### 1. Filtros y CSV completo M17

- `Filtro.php` valida fechas, días completos de Lima y visita. Los filtros se aplican antes de limitar/contar. El historial de patio se reconstruye antes de seleccionar estadías; las maniobras se filtran antes de agrupar; Reefer filtra las lecturas mismas. Semántica por fuente en `DECISIONES.md`.
- Web M17 permite PDF acotado o CSV de toda la selección. Visita aplica a tipos 1, 5, 6 y 8; una selección incompatible devuelve 422. Ambos caminos mantienen permisos de fuente, CSRF y auditoría. Gerencia exporta solo liquidaciones, sin generar PDF.
- CSV de columnas fijas, UTF-8/BOM, fórmulas neutralizadas y temporal cerrado al terminar. No crea otro reporte persistente. PDF conserva filtros y firma; documentos anteriores intactos. Se corrigió el desbordamiento de su formulario en escritorio estrecho y móvil.

### 2. Reglas confirmadas e integradas

- Toda visita exige estiba aprobada para iniciar operaciones. Nuevas instalaciones: bandera inicial 1. Instalaciones anteriores conservan su valor; en esta se activó mediante M01 con auditoría (versión 2), conforme a la respuesta del usuario. Una visita solo de descarga puede aprobar un plan de salida vacío cuando no tiene carga ni tránsito elegible.
- Jefe de operaciones consulta M02 y su 3D, sin crear/editar/eliminar. Semilla y migración 022 incluyen lectura; rutas y servicios siguen rechazando escrituras.
- M09 tiene una factura por visita con servicios del buque y cargos seleccionados expresamente de almacenamiento y energía Reefer de la misma naviera. Al emitir verifica medición completa, estancia cerrada, cargos no duplicados, recalcula y guarda importes y procedencia en una transacción. M10 prepara el cobro. M09 puede incorporar los cobros antiguos marcados como Facturado que carecen de vínculo a una factura, una vez cerrada la estadía. La anulación libera cargos de su factura, sin modificar el documento histórico.
- Tarifa solicitada: **oficial del terminal ficticio Bahía Serena, USD 0,12/kWh**; referencia comercial HZ Containers, no tarifa gubernamental peruana. Administración puede modificarla con versión y auditoría. La factura emitida conserva el precio utilizado.
- Migración `022_reglas_acordadas.sql` repetible, solo INSERT OR IGNORE, mantiene 70 tablas. Ya aplicada en la instalación activa. No ejecutar semilla/escenario sobre los registros del usuario.

### 3. Rendimiento medido

Se extrajo el pintado de instancias a `patio-cajas.js` y se reutiliza en producción y en `/m02/3d/rendimiento`. La página de medición requiere Administración y entorno desarrollo; sus 8000 contenedores viven en el navegador y no escriben posiciones. `php herramientas/medir_patio.php` usa exclusivamente SQLite en memoria y elimina sus claves temporales.

Resultado local: consulta más JSON de 8000 posiciones entre 23,78 y 30,98 ms; CSV con 8000 filas en 85,66 ms; pico de memoria del proceso de medición 26 MB. Navegador: patio completo aproximadamente 60 FPS, actualización de instancias 7,6–10,4 ms; detalles y segunda pasada en la evidencia. Son pruebas sintéticas de este equipo, no una garantía de otro hardware; la consulta en memoria excluye disco, SQLCipher y red HTTP.

### 4. Revisión de interfaz y permisos

Se recorrieron Administración, Planificador de buques, Planificador de patio, Jefe de operaciones, Gate, Facturación y Gerencia. Se comprobaron menús, consulta 3D del Jefe, ausencia de edición en roles de consulta, tarifa restringida y exportación CSV real de Gerencia. No se crearon nuevas operaciones, facturas ni PDF en la instalación. La emisión completa se verificó con fixtures aislados.

M17 y M09 revisados en escritorio y móvil de 390 × 844, sin desbordamiento observado; consola sin errores. Dos PDF temporales con datos en memoria (factura unificada y Gate con fechas) se renderizaron con Poppler y se inspeccionaron; luego se eliminaron. Captura de M09: `../../../outputs/M09-tarifa-oficial.png` desde la raíz del proyecto.

**Verificación final: 485 pruebas / 1446 aserciones, sin fallos**, PHP 8.3.36, PHPUnit 11.5.57 (40,629 s). Referencia inicial: 466 / 1276. Se añadieron casos de fechas, límites/CSV/permisos, facturación sin duplicados y rollback, tarifa/configuración, naviera, plan obligatorio y consulta del Jefe. Los antiguos casos aislados de M04 configuran explícitamente la política opcional; el nuevo comportamiento obligatorio se prueba con plan real y con visita solo de descarga.

**Sigue pendiente:** SQLCipher real y despliegue (pospuestos por el usuario); validar correspondencia histórica de títulos/fuentes M17 y, si lo requiere el alcance, impresión física ESC/POS e importación/exportación BAPLIE/EDI. No volver a plantear como pendientes los filtros, acceso del Jefe o alcance de la factura ya resueltos. Evidencia técnica en `docs/evidencia/verificacion-2026-11-11.md`.


## 18. Correcciones de prioridad media

- M01 exige un plan aprobado y válido antes de que M04 cambie una visita a Operando. El parámetro histórico ya no se lee como política ni se puede editar. Los planes y configuraciones antiguas conservan sus valores guardados.
- Inicio muestra accesos operativos según permisos y cifras de los registros de la terminal. El material de presentación y los resultados de pruebas permanecen en la documentación del proyecto.
- Las fuentes reales de los diez reportes M17 se cotejaron con las consultas y el esquema. Los tipos 2 y 5 comprueban la tabla de movimientos. Ver DECISIONES.md para la correspondencia y la consulta pendiente con el docente.

- Se formatearon 74 archivos PHP de aplicación, herramientas y pruebas. La revisión conservó la estructura y comentarios del código. Las líneas de más de 200 caracteres en el PHP revisado bajaron de 513 a 172. La suite completa pasó 489 pruebas y 1462 aserciones. En Chrome se verificaron la portada en móvil y escritorio y el inicio de operaciones con un plan aprobado.


## 19. Limpieza de prioridad baja

- M03 reutiliza los mismos límites para el alta de equipos y la carga del escenario 3D.
- M17 deja de calcular la lista de tipos generables al abrir la vista de reportes. M20 reutiliza el JSON de salida Gate ya decodificado.
- Se retiraron imports sin uso, la plantilla antigua de acceso, dos clases CSS sin referencias y la prueba vacía.
- El README reúne el arranque, las pruebas y la preparación de la entrega. La revisión estática original y el README anterior se conservan en la documentación histórica.
- Verificación final de PHP 8.3.36: 488 pruebas y 1461 aserciones. El acceso por HTTP funcionó en una instalación temporal.


## 20. Revisión del 14/11/2026

- M01 usa 1,25 m como desvío transversal inicial en instalaciones nuevas. Una unidad junto al eje puede aprobarse si cumple las demás reglas. Las instalaciones existentes conservan su configuración y permiten ajustar el valor desde M01 con auditoría.
- Se reformatearon las vistas. Las líneas de más de 400 caracteres bajaron de 105 a 32. Se normalizó el nombre del documento de diseño y se limpió el texto suelto del contexto.
- La suite pasó 489 pruebas y 1464 aserciones. Chrome pasó el recorrido en una instalación limpia con Gate, patio, EIR, precinto, cobro, PDF auténtico y WebGL. El ensayo manual con el equipo queda pendiente.
- El equipo puede usar el borrador de consulta al docente sobre M17, las nueve tablas del núcleo y requisitos de demostración. La prueba SQLCipher queda preparada para Linux. Este equipo Windows solo permitió comprobar el rechazo del entorno sin SQLCipher.
- Cada asistente presenta un plan breve antes de editar. El usuario eligió conservar el historial y los cambios en Git local.

## 21. Rediseño visual y modelado 3D · 15/11/2026

El usuario encargó renovar todo el diseño, incluido el acceso y las vistas 3D. Se trabajó en la misma copia local SISTEMA2-equipo.

- `identidad.css` reúne la nueva capa visual: azul marino, verde agua y acentos ámbar, tipografía más legible, jerarquía de encabezados, formularios, tablas, cifras y fichas. `marco.php` agrupa la navegación según los permisos ya disponibles; `interfaz.js` controla el menú móvil, el foco, Escape, las tablas desplazables con teclado y la visibilidad de la contraseña. Inicio muestra cifras reales del catálogo y accesos 3D sujetos a permisos. La pantalla de acceso conserva su formulario y autenticación.
- `modelos3d.js` contiene la geometría procedimental compartida: casco con secciones, proa, popa, puente, barandillas, contenedores con materiales acanalados, grúas STS con pluma y cables, RTG y AGV con ruedas. Agrupa las piezas estáticas por material para reducir llamadas de dibujo. Las dependencias Three.js existentes permanecen locales.
- El puerto incluye pavimento, marcas de posiciones, vías, muelle, agua, defensas, luminarias y edificios de contexto. El decorado no representa registros operativos adicionales. Patio conserva exactamente sus coordenadas y su fuente de posiciones; los colores y la selección identifican el tipo y la unidad real.
- El visor comparte iluminación, sombras, ajuste de cámara al tamaño del lienzo, vista superior, zoom, restablecimiento, ampliación y cierre con Escape. El buque usa un ángulo inicial apropiado para pantallas estrechas. M03 permite enfocar un equipo del inventario y pausar la simulación; las maniobras siguen siendo representaciones de eventos confirmados. El izado mueve cables y spreader, manteniendo el carro sobre la pluma.
- El filtro de patio enfoca el bloque, actualiza su cantidad visible al instante y limpia una selección que dejó de estar visible. Una respuesta de historial anterior no reemplaza la ficha del contenedor elegido después.
- Administración encierra las tablas de permisos y auditoría en zonas desplazables; se corrigió el desbordamiento detectado en móvil.

Verificación: referencia inicial y final **489 pruebas / 1464 aserciones, sin fallos**, PHP 8.3.36 y PHPUnit 11.5.57; última ejecución 30,511 s. Sintaxis de las siete vistas PHP modificadas y de los nueve archivos JavaScript revisados correcta. Se recorrieron Inicio, los veinte módulos y Administración en 1440 × 900 y 390 × 844; después de la corrección de Administración no se observó desbordamiento del documento. Se revisó además el formulario de programación de visitas, el acceso, el menú móvil y los tres visores. Selección comprobada con la grúa STS-02, un contenedor de patio con historial y una celda del buque con peso y origen. Los controles de cámara, ampliación y pausa respondieron; no se observaron errores de consola en los visores revisados.

Medición final con 8000 contenedores sintéticos, sin escribir posiciones: actualización de instancias **5,7 ms**, aproximadamente **60,1 FPS**, percentil 95 de cuadro **17,0 ms** y **35 llamadas de dibujo** a resolución de dibujo 1042 × 520. Bloque A, 1000 contenedores: actualización 1,0 ms y 60,1 FPS. Selección central: 2,3 ms. Es evidencia de este navegador/equipo, no una garantía de otros dispositivos. El visor de prueba conserva sus controles después de medir.

Los registros operativos, reglas de negocio, permisos, CSRF, claves, configuración, migraciones y dependencias no se cambiaron. El trabajo permanece local; GitHub y el despliegue no se modificaron.

## 22. Segunda dirección visual y mar con reflejos · 15/11/2026

El usuario consideró demasiado conservador el primer cambio y pidió una web más profesional y agua menos básica. Durante la revisión indicó que también debía desaparecer el espacio vacío exterior del escenario.

- El acceso pasa a una composición de página completa con fotografía portuaria generada, panel de credenciales y adaptación móvil con cabecera fotográfica. La imagen ilustrativa se guarda en `public/assets/img/terminal-blue-hour.png`; se precarga en Inicio y acceso. Se utilizó la herramienta integrada image_gen. Prompt y copia del recurso en los outputs de esta sesión.
- `profesional.css` reemplaza la capa anterior: navegación clara sobre blanco, cabecera azul marino, superficies más nítidas, tablas y formularios con nuevos contrastes. La hoja previa `identidad.css` se retiró de las referencias y del proyecto.
- Inicio se convierte en Centro de operaciones: cifras del catálogo, cinco visitas recientes, estado, muelle y ETA en Lima, accesos por rol, enlaces 3D y ocupación real del patio. Reutiliza `M04::listar` y `M02::resumen`, después de comprobar los permisos de cada fuente. No incorpora indicadores inventados ni calcula totales de visitas a partir de una página parcial.
- `agua-marina.js` implementa oleaje geométrico, normales animadas, Fresnel, brillo solar, espuma costera y reflexión planar de los objetos reales de la escena. Las reflexiones se actualizan a 20 Hz sobre una textura de 512 × 512; el oleaje sigue el bucle del visor y respeta la pausa y el movimiento reducido. La cámara de reflexión recorta la geometría sumergida. Los recursos se liberan al salir.
- El terreno se prolonga fuera de los límites del terminal con costa continua, vías, edificios de contexto y vegetación. Se cerró el hueco entre tierra y agua y se ajustó el encuadre general de maquinaria desde el lado del mar. Ese entorno es decorativo: las posiciones de contenedores y los equipos siguen procediendo de la base.
- Se añadieron dos pruebas de Inicio: límite de cinco visitas y escape de nombres, y ausencia de información de M04/M02 para un rol sin permisos. Suite final: **491 pruebas / 1474 aserciones**, sin fallos, 26,550 s. Sintaxis de PHP y JavaScript revisada.
- Se recorrieron Inicio, los veinte módulos y Administración en 1440 × 900 y 390 × 844; no se observó desbordamiento horizontal del documento. Se verificó el nuevo acceso en ambas dimensiones. Sin errores de consola observados en la revisión del mar.
- Medición con 8000 contenedores sintéticos y el mar nuevo: **60,0 FPS**, actualización de instancias 4,1 ms y p95 de cuadro 19,2 ms a resolución de dibujo 1076 × 520. Bloque A: 60,1 FPS y actualización 1,9 ms; selección central 3,1 ms. Evidencia de este navegador/equipo, sin escritura de posiciones y sin garantía de rendimiento en otro hardware.

Los cambios permanecen en la misma copia local. Se conservan autenticación, permisos, CSRF, reglas de negocio, claves, configuración, migraciones y registros operativos.

## 23. Materiales físicos y buque naval · 15/11/2026

El usuario pidió quitar el aspecto de dibujo del 3D y después centró la mejora en el barco. Se mantuvo la misma copia local.

- Se incorporaron nueve mapas fotográficos PBR 1K de Poly Haven (asfalto, hormigón y grava) y un cielo HDR 1K CC0. Todos se sirven localmente; autores, fuentes, licencia y hashes están en `public/assets/texturas/` y `public/assets/entorno/`. RGBELoader corresponde exactamente a Three r170 y usa el import local.
- `materiales-industriales.js` comparte materiales y fuentes de textura, conserva las repeticiones por superficie y añade micrograno a la pintura. Se corrigió la transición del neutro de 1 px al JPG: WebGL2 usa almacenamiento inmutable y exige liberar el handle antes de cambiar dimensiones. Los Source de cada archivo se comparten para evitar duplicar las imágenes GPU por repetición.
- La iluminación combina entorno HDR filtrado, sol, sombras y una exposición más neutra. El cielo prolonga el horizonte con la misma bruma del agua. Mar y terreno se extienden más allá del encuadre, sin el borde rectangular cercano anterior. El oleaje fino pierde el patrón sinusoidal uniforme y los reflejos siguen siendo planares.
- El recinto usa hormigón/asfalto con escala métrica, naves de chapa con puertas, techos, bajantes y equipos; incorpora cercado, drenajes, juntas y defensas. Se retiraron los árboles esféricos y los carteles flotantes del escenario. La rotulación del patio pasa a pintura sobre el suelo.
- STS y RTG incorporan perfiles, bogies/llantas, pasarelas, escaleras protegidas, cabinas, poleas y spreader abierto. AGV añade suspensión, llantas y sensores. Las placas conservan códigos reales y se reconstruyen si se edita el código. Se mantienen los nombres de las piezas animadas y sus coordenadas.
- El casco del buque tiene secciones suaves, costados paralelos en toda la región de estiba, proa elevada, popa redondeada, roda y bulbo sumergidos. El puente tiene cubiertas retranqueadas, ventanas panorámicas inclinadas, alas, mástil, radar y antenas; se añaden chimenea/escapes, botes con pescantes, cabrestantes, bitas y anclas. No se añadieron contenedores decorativos.
- `cubierta-buque.js` representa pontones de escotilla, juntas, cierres, pasarelas y puentes de trincaje. Las tapas no superan y=.23 y el primer nivel real empieza en y=.265; las estructuras más altas quedan fuera de las huellas de carga. El botón Plano activa conjuntamente rejilla, bahías, eje, margen y CG; inicialmente se muestra el modelo físico. La selección de contenedores y las cifras del plan siguen disponibles.

Verificación: suite completa antes de editar y durante la iteración, **491 pruebas / 1474 aserciones, sin fallos**; última ejecución 85,986 s. Sintaxis de los 14 archivos JS del proyecto y de la vista PHP modificada correcta; `git diff --check` sin errores. Construcción geométrica en Node de tres tamaños de buque y cubierta (50, 169 y 300 m): atributos finitos y ninguna intrusión sobre las huellas operativas del primer nivel. Se revisaron el buque en 1440×900 y 390×844, el control Plano, la selección de STS-02, RTG-01 y AGV-02 y los filtros A/B del patio. No se observaron errores nuevos de consola en las vistas revisadas. Capturas de la sesión: `barco-realista-v3.jpg`, `barco-realista-movil-v3.jpg` y `grua-realista-v3.jpg` en outputs.

En esta revisión, el navegador entregó aproximadamente un cuadro por segundo durante la prueba sintética (ventana minimizada/panel no activo durante parte de la revisión). No se presenta ese dato como rendimiento GPU ni se reutiliza el resultado previo de 60 FPS para esta versión. El diagnóstico ahora marca como insuficientes esas muestras y deja FPS/p95 en null; la actualización de instancias y la selección sí conservan sus tiempos medidos. Hace falta una medición con la pestaña y la ventana efectivamente al frente para comparar la fluidez entre versiones.

No se modificaron registros, permisos, CSRF, configuración, claves, migraciones ni reglas de negocio. No se hizo commit, push ni despliegue.

La última medición registró actualización de 8000 instancias en 5,1 ms, filtro de 1000 en 1,1 ms y selección en 4,0 ms, a 1145×522. Los intervalos mezclaron cuadros iniciales con pausas de aproximadamente 1 s; el diagnóstico descarta también esa fase mixta por muestras insuficientes. No hay una nueva cifra fiable de FPS de esta revisión.

## 24. Registro de empleados y perfil automático · 15/11/2026

El usuario pidió Crear cuenta con tipo de empleado y acceso para cada empleado. Eligió expresamente que Administración revise y active las cuentas. Después aclaró que el tipo se selecciona sólo al registrar la cuenta: el inicio de sesión no debe volver a pedirlo.

- Acceso mantiene únicamente correo y contraseña, con enlace Crear cuenta. El tipo procede siempre del usuario guardado en la base de datos; cualquier rol_id adicional enviado al login se ignora. Inicio muestra el nombre y Tipo de empleado en una ficha visible también en móvil. El menú y los módulos siguen dependiendo del rol real de esa cuenta.
- Registro solicita nombre completo, correo, tipo de empleado, contraseña y confirmación. Ofrece los diez tipos reales de personal; Administrador no puede solicitarse públicamente. Valida campos y tipos, nombre de hasta 120 caracteres, correo y contraseña de 12 a 1024 bytes. Normaliza el correo y evita duplicados sin distinguir mayúsculas. No reenvía contraseñas al HTML ni a la auditoría.
- RegistroEmpleados guarda siempre activo=0 y el evento solicitar_cuenta en una transacción. La confirmación informa de la revisión pendiente y no inicia sesión. No requiere tablas ni migraciones nuevas.
- Administración muestra Solicitudes de empleados, permite revisar el perfil y activar la cuenta, y registra activar_cuenta. La activación cambia sólo activo y rol_id. El listado de pendientes considera el último evento de acceso: una cuenta desactivada después de su aprobación no vuelve a presentarse como solicitud nueva.
- Las rutas POST conservan CSRF; consulta y activación requieren permisos de Administración. El JWT continúa identificando al usuario por sub y recupera su rol actual desde la base. Se mantiene el bloqueo por intentos fallidos. La búsqueda de correo conserva la coincidencia exacta de cuentas heredadas y sólo admite otra capitalización si identifica una única cuenta.
- El formulario de registro adapta el diseño fotográfico existente a escritorio y móvil; los dos botones de mostrar contraseña funcionan por separado. Se actualizaron las versiones de CSS/JS en el marco.

Verificación inicial: 491 pruebas / 1474 aserciones. Verificación final: **560 pruebas / 1717 aserciones, sin fallos**, 50,042 s. RegistroEmpleadosTest añade 46 casos / 115 aserciones; AccesoEmpleadoTest añade 23 casos / 128 aserciones (incluido intento de enviar otro rol al login sin alterar el perfil de sesión). Sintaxis PHP de los archivos revisados, JavaScript y git diff --check correctos.

Navegador: formularios en 1440 × 900 y 390 × 844; sin desbordamiento horizontal observado. Se comprobó la ausencia del selector de empleado en login y los diez tipos de registro. En una base SQLite temporal independiente se revisó/activó una solicitud, se inició sesión sólo con correo y contraseña y se observó Tipo de empleado: Planificador de patio, con menú de patio/vacíos y denegación 403 en Administración. El servidor, las cuentas y las claves del fixture se retiraron después. No se crearon cuentas ni se asignaron permisos de prueba en la instalación del usuario. Durante la revisión de su pantalla de acceso, una entrada con las credenciales autocompletadas fue rechazada; no se cambiaron ni restablecieron sus contraseñas o contadores.

Capturas finales en outputs: acceso-empleado-automatico-v5.jpg, acceso-empleado-automatico-movil-v5.jpg, perfil-empleado-v5.jpg y perfil-empleado-movil-v5.jpg. Las capturas v4 del login corresponden al selector retirado y no representan el comportamiento final. El trabajo sigue local, sin commit, push ni despliegue.

## 25. Rediseño profesional de toda la web · 15/11/2026

El usuario pidió renovar el estilo de toda la web. Se trabajó en la misma copia local, conservando la identidad Bahía Serena y las mejoras previas del modelado 3D.

- `profesional.css` se reescribió como base visual coherente: navegación azul marino, cabecera clara, acciones verde agua, tipografía Manrope, formularios, tablas, tarjetas y estados. Manrope variable se sirve localmente; su fuente y licencia OFL se incluyen en `public/assets/fuentes/`. No se incorporaron dependencias ni solicitudes a CDN en ejecución.
- `acceso.css` y las vistas de acceso y registro incorporan fotografía portuaria a pantalla completa, composición editorial y tarjeta de formulario adaptable. Login conserva únicamente correo y contraseña. El tipo se elige al registrar y se recupera de la cuenta al entrar; Administración sigue revisando y activando las solicitudes.
- Inicio usa `panel.css`: perfil visible también en móvil, cifras reales del catálogo, últimas visitas, ocupación real, accesos por permiso y entrada a los visores. No se añadieron tendencias ni actividad ficticias al panel.
- `modulos.css` reúne los estilos de los veinte módulos y sus subrutas: cabeceras, filtros, métricas, formularios, fichas, tablas, indicadores y controles 3D. Conserva los colores que representan estados operativos y la selección del patio. Administración comparte el nuevo sistema visual.
- `marco.php` carga las hojas según la página y añade un buscador de módulos. Los resultados proceden del menú permitido para la cuenta. Admite Ctrl/Meta K, búsqueda sin distinguir tildes, flechas, Enter y Escape. Se ajustaron el foco, los objetivos táctiles del menú y el diálogo en ventanas de poca altura. El visor ignora sus atajos mientras hay un diálogo abierto para evitar cerrar también el 3D al cerrar la búsqueda.

Verificación inicial: **560 pruebas / 1717 aserciones**, sin fallos, 54,967 s. Verificación final: **560 pruebas / 1717 aserciones**, sin fallos, 37,630 s. Sintaxis de las cuatro vistas PHP y los dos scripts revisados correcta; `git diff --check` sin errores. Revisión estática independiente sin defectos nuevos accionables.

Navegador: recorrido de los veinte módulos en 1440 × 900 y 390 × 844, sin desbordamiento horizontal del documento observado. Se revisaron además Administración y el formulario de visitas en móvil, registro y acceso en ambos tamaños, menú móvil, búsqueda con tildes/sin resultados, diálogo de búsqueda a 1440 × 500 y selección/ampliación/cierre de STS-02. Panel revisado en escritorio y móvil; sin errores de consola observados en la captura final.

La revisión autenticada utilizó una copia SQLite temporal obtenida mediante lectura de la instalación, con una cuenta sintética sólo en esa copia. No se crearon cuentas ni operaciones de prueba en la instalación del usuario. El servidor temporal quedó detenido y su pestaña se cerró; la aplicación original continúa en el puerto 18765. La política automática rechazó la limpieza de los archivos del fixture, sin indicar un motivo específico adicional. Permanecen en `C:/Users/HP/Documents/Codex/2026-11-15/sa/work/estilo-profesional-preview`, fuera del proyecto y de outputs. No incluirlos en una entrega.

Capturas de esta versión en outputs: `panel-profesional-v6.jpg`, `panel-profesional-resumen-v6.jpg`, `panel-profesional-movil-v6.jpg`, `acceso-profesional-v6.jpg`, `acceso-profesional-movil-v6.jpg`, `registro-profesional-v6.jpg`, `registro-profesional-movil-v6.jpg`, `operaciones-profesional-v6.jpg` y `visor-profesional-v6.jpg`.

Esta fase no cambió reglas de negocio, controladores, permisos, CSRF, migraciones, configuración, claves ni registros operativos. No se hizo commit, push, empaquetado ni despliegue.

## 26. Refinamiento de CSS y preparación de GitHub · 15/11/2026

El usuario pidió mejorar de nuevo el estilo y precisó que sólo se modificara CSS. Esa fase cambió exclusivamente `profesional.css`, `acceso.css`, `panel.css` y `modulos.css`: tipografía y contraste más legibles, navegación más definida, cabecera navy en Inicio, tablas y formularios consistentes y acceso dividido entre fotografía naval y superficie clara. Se conservan el HTML, PHP, JavaScript, los datos y el modelado 3D de la fase anterior.

Se recorrieron los veinte módulos en 1440 × 900 y 390 × 844. Se corrigió desde CSS el desbordamiento de la tabla de configuración de M01, permitiendo partir las claves largas sin ocultarlas. También se revisaron Administración, el formulario de visitas, el registro y acceso, el panel en 1024 × 768, menú móvil, buscador en ventana de 1440 × 500 y ampliación/cierre del visor de maquinaria. Se restauraron los títulos de grupos del menú móvil, se mejoró el contraste de los placeholders y se agregó una excepción de impresión para el visor ampliado. Sin desbordamiento horizontal del documento observado al terminar ni errores de consola en la captura final. Capturas de esta fase: archivos `*-css-profesional-*-v7.jpg` y `*-css-profesional-v7.jpg` en outputs de la sesión.

Después, el usuario autorizó expresamente actualizar `yonelarevalo07-sys/sistema2-terminal-portuaria`. Se comprobó que `origin/main` coincidía con la base local `dd90456` y se preparó una actualización normal, sin reescribir el historial ni desplegar la web.

- La actualización reúne el rediseño, registro de empleados con revisión de Administración, perfil automático y mejoras 3D descritas en las secciones 21–26, con sus pruebas y recursos locales.
- La versión anterior ya seguía siete archivos de instalación: cuatro claves, `config/config.php`, `storage/accesos-demo.md` y `storage/app_data.sqlite`. Se retiraron del índice con `git rm --cached`, conservando los siete archivos en disco. Las reglas existentes de `.gitignore` los excluyen de futuras actualizaciones. Permanecen en el historial anterior; no se borró ni modificó la base local, no se cambiaron contraseñas ni se rotaron claves. Las instalaciones nuevas generan sus propios archivos al ejecutar el arranque documentado en README.
- Se conservó `vendor/` tal como estaba versionado, sin cambios. Los mapas PBR y HDR coinciden con sus manifiestos e incluyen procedencia y licencia CC0. Manrope incluye OFL y RGBELoader conserva la licencia MIT de Three.js. No se incorporan temporales, fixtures ni capturas externas al proyecto.

Verificación previa a publicar: **560 pruebas / 1717 aserciones, sin fallos**, PHP 8.3.36 y PHPUnit 11.5.57, 52,639 s. Revisión de candidatos y licencias por un segundo asistente sin archivos sensibles nuevos ni firmas de tokens o claves privadas en el código/documentación candidatos.

## 27 Asignación múltiple y escenario lleno del 18 de noviembre de 2026

Se agregó POST /m02/asignar-varios, con permisos m02.crear y CSRF. Modelo::asignarVarios procesa entre 1 y 200 identificadores únicos dentro de una sola transacción, elige posiciones libres del bloque de abajo hacia arriba y reutiliza Modelo::asignar. Conserva la auditoría, movimientos, presencia y validaciones HAZMAT. El formulario aparece en la grilla de Patio y permite selección múltiple.

database/escenario_patio_lleno.php agrega un escenario ficticio de desarrollo con respaldo previo y ejecución repetible. La demo activa quedó con 8.000 posiciones ocupadas y un nuevo buque de 480 celdas con manifiesto confirmado y plan aprobado. Se preservaron los registros anteriores y las posiciones ya ocupadas. El plan corresponde a una visita Programada con contenedores en tránsito.

Verificación final de esta fase con 570 pruebas y 1.745 aserciones. Se incluyeron diez pruebas de lote y una comprobación por el formulario en Chrome, con diseño móvil. Se verificó por API y WebGL un patio con 8.000 contenedores, el filtro de 1.000 del bloque H y un buque con 480 celdas. Integridad SQLite y claves foráneas comprobadas.
## 28 Lotes de estiba y bloque H libre del 18 de noviembre de 2026

Se agregó POST /m01/{id}/asignar-varios, protegido con m01.editar y CSRF. El selector admite hasta 200 contenedores elegibles de la visita y aplica un peso común indicado por el usuario. La distribución automática utiliza celdas libres con soporte, prioriza niveles inferiores y equilibrio transversal, y reutiliza la asignación individual para conservar elegibilidad, revisiones y auditoría. El resultado completo debe cumplir peso y estabilidad. Cualquier fallo revierte el lote. Los planes se editan en Borrador.

La demo queda con 7.000 posiciones ocupadas en A-G y las 1.000 posiciones del bloque H libres para mostrar la asignación en clase. Se liberaron de arriba hacia abajo mediante las operaciones del módulo, conservando sus contenedores e ingresos activos. Hay un respaldo previo en storage/respaldos/antes-liberar-bloque-h.sqlite. El buque de demostración conserva su plan aprobado de 480 celdas.

Verificación con 582 pruebas y 1.782 aserciones, incluidos doce casos nuevos de estiba. El recorrido de Chrome comprobó la selección múltiple del buque, la estabilidad del resultado, el modelo 3D y las vistas móvil y de escritorio. Se comprobó integridad SQLite y referencias. Cada módulo conserva Modelo.php, Vista.php y Controlador.php.
## 29 Selección múltiple del manifiesto del 18 de noviembre de 2026

El campo Contenedores del manifiesto de M04 admite selección múltiple y utiliza Añadir seleccionados a la declaración. Manifiesto::agregarVarios valida entre 1 y 200 identificadores únicos y reutiliza agregar dentro de una transacción. Conserva el límite total de 500, permisos, contexto, compatibilidad con estiba y revisiones. Ante cualquier error se revierte el lote. El controlador conserva las entradas individuales anteriores y las acciones de retirar y confirmar.

Verificación con 591 pruebas y 1.806 aserciones, incluidos nueve casos nuevos de manifiesto. El recorrido web incluye seleccionar dos unidades desde el formulario, verificar las dos filas resultantes y revisar escritorio y móvil.
## Registros propios y entrega con base · 25/11/2026

- El punto de entrada carga `config/config.registros.php`. Para iniciar en Windows, usa `INICIAR-REGISTROS.cmd`.
- La entrega local usa `storage/registros/app_data.sqlite`. La base precargada contiene datos ficticios. En el primer inicio se activa el administrador, se generan las credenciales de los once roles y se firman los precintos de práctica con la clave local.
- La semilla completa 7.000 posiciones en A–G, conserva H libre y añade un plan aprobado de 480 celdas al escenario de Estiba. Incluye ejemplos en M09, M13, M14, M15 y M20.
- M01, M04, M06 y M13 pasan a la vista los datos que prepara el controlador. La suite incorpora las siete pruebas de detalle del 23/11.
- GitHub contiene la aplicación y las semillas. El ZIP de entrega contiene además la base de demostración.
