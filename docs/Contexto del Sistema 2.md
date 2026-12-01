# Contexto del Sistema 2: Terminal Portuaria

Nov 10, 2026 · @yonel

Todo lo de este documento es inventado por nosotros, porque el docente lo dejó abierto. Usa los 20 módulos, las tablas y los 10 reportes que él dio.

## La empresa

La **Terminal Portuaria Bahía Serena (TPBS)** es una terminal de contenedores ficticia. Atiende buques portacontenedores de varias navieras y mueve carga de importación y exportación.

| Recurso | Cantidad |
| --- | --- |
| Muelles de atraque | 2 |
| Grúas de muelle (STS) | 4 |
| Grúas de patio (RTG) | 10 |
| Vehículos automáticos (AGV) | 12 |
| Carriles de puerta (Gate) | 6 |
| Tomas eléctricas para contenedores Reefer | 300 |
| Capacidad del patio | 8 000 contenedores |
| Remolcadores | 3 |

**El problema.** Hoy la terminal trabaja con hojas de Excel, radio y papel:

- Nadie sabe al instante dónde está cada contenedor en el patio.
- Los buques esperan porque la descarga se planifica a mano.
- Las demoras y tarifas se calculan tarde y con errores, y se pierde dinero.
- Los contenedores refrigerados y peligrosos se controlan con rondas a pie.
- Los documentos en papel (manifiestos, tickets, precintos) se pueden falsificar.

## Qué resuelve el sistema web

TPBS contrata una aplicación web que reúna toda la operación del puerto en un solo lugar. Cada trabajador entra desde el navegador con su usuario y ve solo los módulos de su rol.

| Problema de hoy | Cómo lo resuelve el sistema |
| --- | --- |
| No se sabe dónde está cada contenedor | Gemelo digital 3D del patio, al día (módulos 1 al 3) |
| La descarga se planifica a mano | Plan de estiba y operaciones de buque en el sistema (módulos 1 y 4) |
| Demoras y tarifas mal calculadas | Liquidación automática de tasas y demoras (módulos 9 y 10) |
| Reefer y HAZMAT con rondas a pie | Monitoreo de temperatura y control de peligrosos (módulos 6 y 7) |
| Documentos falsificables | PDF y códigos QR firmados con HMAC-SHA256 (módulos 17 al 19) |
| Sin cifras para la gerencia | Reportes PDF y analítica de tiempos (módulos 17 y 20) |

**Qué no hace el sistema:** no maneja la contabilidad general de la empresa ni la planilla de los trabajadores.

## Quiénes lo usan

El sistema tiene 11 roles. Cada usuario se asigna a sus módulos en la tabla `rel_2_mX_entidad` del módulo, con su `fecha_asignacion` y su `estado`.

| Rol | Qué hace en el puerto | Módulos |
| --- | --- | --- |
| Administrador | Crea usuarios, asigna roles y cambia la configuración | Todos |
| Planificador de buques | Arma el plan de estiba y la secuencia de carga y descarga | 1, 4 |
| Planificador de patio | Decide dónde se apila cada contenedor | 2, 16 |
| Jefe de operaciones | Sigue grúas y AGVs en tiempo real | 3, 4 |
| Agente de puerta (Gate) | Registra la entrada y salida de camiones e imprime tickets | 5, 18, 19 |
| Técnico Reefer y HAZMAT | Vigila temperaturas y la carga peligrosa | 6, 7 |
| Operador de CFS | Llena y vacía contenedores en el almacén | 8 |
| Facturación | Cobra tasas, muellaje y demoras a las navieras | 9, 10 |
| Mantenimiento e inspección | Repara máquinas y registra daños de contenedores (EIR) | 11, 12 |
| Oficial de seguridad y marina | Control PBIP, batimetría, practicaje y remolques | 13, 14, 15 |
| Gerencia | Revisa reportes y tiempos de atención | 17, 20 |

## El recorrido de un contenedor

Así pasa un contenedor de importación por TPBS, desde que llega el buque hasta que sale en camión. Entre paréntesis, el módulo que interviene.

1. **Llega el buque.** El oficial revisa la seguridad del buque (13) y la profundidad del muelle (14). Asigna práctico y remolcadores para atracar (15).
2. **Se planifica la descarga.** El planificador arma el plan de estiba y revisa la estabilidad del buque en 3D (1). Después define la secuencia de descarga (4).
3. **Las grúas descargan.** Las grúas STS bajan el contenedor y un AGV lo lleva al patio. Todo se ve en 3D en tiempo real (3).
4. **Se inspecciona.** El inspector revisa el contenedor y registra los daños que encuentre (12).
5. **Se apila en el patio.** El sistema le asigna un lugar en la grilla del patio (2). Si es refrigerado, se conecta a una toma (6). Si es peligroso, va a una zona separada (7). Si va vacío, pasa al control de vacíos (16).
6. **Si es carga suelta,** se abre y se reparte en el almacén de consolidación (8).
7. **Se cobra.** Se liquidan las tasas y el muellaje de la naviera (9). Si el contenedor se queda más días de los libres, se cobran demoras (10).
8. **Sale por la puerta.** El agente registra el camión (5), revisa el precinto con su código QR (19) e imprime el ticket de salida (18).
9. **Se informa.** Se generan los reportes PDF firmados (17) y se mide cuánto tardó todo (20).

Un contenedor de exportación hace el mismo recorrido al revés: entra por la puerta, espera en el patio y se carga al buque.

Las máquinas que hacen este trabajo tienen su propio mantenimiento (11).

## Qué hace cada módulo en TPBS

Esta tabla dice qué representa un registro de la tabla base de cada módulo en este puerto. También da un ejemplo de parámetro para su tabla de configuración.

| N° | Módulo | Un registro en `tbl_2_mX_base` es… | Ejemplo en `tbl_2_mX_config` |
| --- | --- | --- | --- |
| 1 | Estiba y estabilidad de buques (3D) | Un plan de estiba de un buque | Peso máximo por bahía |
| 2 | Apilamiento en patio (3D) | Una posición del patio (bloque, fila, altura) | Altura máxima de apilado: 5 |
| 3 | Grúas STS/RTG y AGVs (3D) | Una máquina: grúa o AGV | Velocidad máxima de AGV |
| 4 | Operaciones de buque | Una visita de buque al puerto | Movimientos por hora esperados |
| 5 | Gate | Un paso de camión por la puerta | Horario de atención de la puerta |
| 6 | Reefer | Un contenedor refrigerado conectado | Margen de alarma de temperatura |
| 7 | HAZMAT | Un contenedor con carga peligrosa | Distancia mínima entre clases |
| 8 | CFS | Una orden de llenado o vaciado | Capacidad del almacén |
| 9 | Tasas y muellaje | Una liquidación a una naviera | Tarifa de muellaje por metro |
| 10 | Demurrage & Storage | Un cobro por días de más | Días libres: 5 |
| 11 | Mantenimiento | Una orden de trabajo de una máquina | Horas entre mantenimientos |
| 12 | Inspección y daños (EIR) | Un informe de daños de un contenedor | Tipos de daño permitidos |
| 13 | PBIP / ISPS | Un incidente o control de seguridad | Nivel de protección vigente |
| 14 | Batimetría | Una medición de profundidad del muelle | Calado mínimo permitido |
| 15 | Practicaje y remolques | Un servicio de práctico o remolcador | Remolcadores por eslora |
| 16 | Contenedores vacíos | Un contenedor vacío en stock | Stock mínimo por naviera |
| 17 | Reportes PDF | Un reporte generado | Logo y pie del PDF |
| 18 | Tickets Gate y VGM | Un ticket impreso | Modelo de la impresora ESC/POS |
| 19 | Precintos QR | Un precinto con su código QR | Clave de firma HMAC (versión) |
| 20 | Turnaround Time | Una medición de tiempo de atención | Meta de minutos por camión |

En todos los módulos, `estatus_id` marca en qué etapa está el registro. Por ejemplo, un plan de estiba puede estar en borrador, aprobado o cerrado.

## Las tablas del sistema

El sistema usa las 61 tablas que dio el docente, sin quitar ni renombrar ninguna, más 9 tablas nuevas propuestas: 70 en total.

| Tabla | Cantidad | Para qué se usa en TPBS |
| --- | --- | --- |
| `tbl_2_mX_base` | 20 | Los registros del día a día de cada módulo: planes, visitas, pasos por la puerta, cobros… |
| `tbl_2_mX_config` | 20 | Las reglas de cada módulo, que el administrador cambia sin tocar el código. Cada cambio sube la `version`. |
| `rel_2_mX_entidad` | 20 | Qué trabajador está asignado a qué registro del módulo, desde cuándo y si sigue activo |
| `tbl_2_m17_pdf_log` | 1 | El historial de cada reporte PDF generado, con su `hash_sha256` para comprobar que nadie lo alteró |
| **Total** | **61** | |

Las 9 tablas nuevas, pendientes de aprobación, son `tbl_2_usuarios`, `tbl_2_roles`, `tbl_2_permisos`, `tbl_2_estatus`, `tbl_2_navieras`, `tbl_2_buques`, `tbl_2_contenedores`, `tbl_2_movimientos` y `tbl_2_auditoria`. Sus campos y su motivo están en el Plan de desarrollo del Sistema 2 por módulos. Con ellas, el recorrido del contenedor queda conectado en la base de datos y no solo en la historia.
