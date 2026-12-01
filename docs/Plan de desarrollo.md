# Plan de desarrollo del Sistema 2 por módulos

Nov 10, 2026 · @yonel

## Supuestos del plan

El sistema se construye en 8 fases, de la base al 3D. Las 61 tablas del docente se mantienen y se agregan 9 propuestas, para llegar a 70.

| Tema | Supuesto | Por qué importa |
| --- | --- | --- |
| Tipo de sistema | Aplicación web en el navegador | Lo exige el stack del docente |
| Fuentes | Lo que dio el docente: `Sistema 2 - Documentacion completa (web).docx`. Lo que inventamos: el contexto de la terminal Bahía Serena | Así no se mezcla lo original con lo inventado |
| Desarrollo | Windows, con PHP 8.3 y SQLite local | Es la máquina del equipo |
| Producción | Servidor Linux, con la base en `/var/db/app_data.sqlite` | La ruta del docente es de Linux |
| Quién programa | Codex escribe el código y Claude planifica y revisa | Lo dice el prompt maestro |
| 3D | Simulación demostrativa con datos del sistema, sin sensores reales | Un puerto real no está disponible |

Falta confirmar:

- [ ] Fecha de entrega al docente y cuántas personas son en el equipo.
- [ ] Si el docente va a revisar SQLCipher funcionando. En Windows necesita una extensión especial de PHP.

## Tablas

Se conservan las 61 tablas del docente con todos sus campos. Se agregan 9 tablas nuevas, así que el total es 70. Todo lo nuevo está **propuesto, pendiente de aprobación**.

### Las 9 tablas nuevas

| Tabla | Campos | Por qué hace falta |
| --- | --- | --- |
| `tbl_2_usuarios` | id, nombre, email, password_hash, rol_id, activo, created_at | `usuario_id` aparece en las 20 tablas `rel_` y no apunta a nada |
| `tbl_2_roles` | id, nombre, descripcion | Los 11 roles del contexto |
| `tbl_2_permisos` | id, rol_id, modulo, puede_ver, puede_crear, puede_editar, puede_borrar | Qué puede hacer cada rol en cada módulo |
| `tbl_2_estatus` | id, modulo, nombre, orden | `estatus_id` aparece en las 20 tablas base y no apunta a nada |
| `tbl_2_navieras` | id, codigo, nombre, ruc, contacto | A quién se le cobra (módulos 9 y 10) |
| `tbl_2_buques` | id, imo, nombre, naviera_id, eslora, calado | El buque que se estiba, atraca y remolca (módulos 1, 4, 14 y 15) |
| `tbl_2_contenedores` | id, numero, tipo, tamaño, naviera_id, es_reefer, es_hazmat, vacio | El objeto que recorre casi todos los módulos |
| `tbl_2_movimientos` | id, contenedor_id, modulo, tipo_evento, detalle_json, usuario_id, created_at | El historial del contenedor de punta a punta. Une los módulos |
| `tbl_2_auditoria` | id, usuario_id, accion, tabla, registro_id, antes_json, despues_json, ip, created_at | Quién cambió qué y cuándo |

### Campos nuevos en tablas existentes

A las tablas base se les **agregan** campos para conectar módulos. No se quita ni se renombra ninguno.

| Campo nuevo | Va en las tablas base de los módulos | Conecta con |
| --- | --- | --- |
| `contenedor_id` | 2, 5, 6, 7, 8, 10, 12, 16, 18, 19 | `tbl_2_contenedores` |
| `buque_id` | 1, 4, 14, 15 | `tbl_2_buques` |
| `naviera_id` | 9, 10 | `tbl_2_navieras` |
| `datos_json` | Los 20 | Los datos propios de cada módulo, como la temperatura en Reefer. Usa JSON1 de SQLite |

La inconsistencia de los 10 reportes **no se corrige**. Cada reporte usa las tablas que dijo el docente, y la diferencia queda anotada para consultarla con él.

## Fases de desarrollo

Se construye de la base hacia arriba. El 3D va casi al final porque necesita los datos de los demás módulos para mostrar algo real. Ninguna fase se aprueba con fallos críticos pendientes.

| Fase | Qué se construye | Módulos | Lista cuando… |
| --- | --- | --- | --- |
| 0. Base | Estructura del proyecto, seguridad, base de datos, login, roles, permisos y auditoría. Las 9 tablas nuevas | Ninguno todavía | Un usuario entra, ve solo lo de su rol y cada cambio queda en la auditoría |
| 1. Núcleo operativo | La visita del buque, la puerta, el patio en 2D y los contenedores vacíos | 4, 5, 2 (sin 3D), 16 | Un contenedor entra por la puerta, se ubica en el patio y su historial queda en `tbl_2_movimientos` |
| 2. Carga especial | Refrigerados, peligrosos, almacén CFS e inspección de daños | 6, 7, 8, 12 | Un Reefer avisa cuando sale de rango y un HAZMAT no se puede apilar junto a una clase incompatible |
| 3. Cobros | Tasas, muellaje y demoras | 9, 10 | Una liquidación calcula bien los días libres y el monto, con pruebas de casos límite |
| 4. Marina y mantenimiento | Seguridad PBIP, batimetría, practicaje, remolques y mantenimiento | 13, 3 (registro de máquinas, sin 3D), 11, 14, 15 | No se puede asignar atraque si el calado del buque supera la profundidad medida |
| 5. Documentos | Los 10 reportes PDF, los tickets ESC/POS y los precintos QR | 17, 18, 19 | Cada PDF y cada QR llevan una firma HMAC que se puede comprobar, y un PDF alterado se detecta |
| 6. Gemelo digital 3D | Patio, buques, grúas y AGVs en WebGL | 1, 2 (3D), 3 | El 3D muestra los mismos contenedores y posiciones que la base de datos |
| 7. Analítica y cierre | Tiempos de atención, pruebas finales y revisión de seguridad | 20 | Pasan todas las pruebas y no queda ningún hallazgo crítico o alto |

## Plan por módulo

Cada módulo usa sus 3 tablas del docente, más las tablas nuevas que necesite. Está ordenado por fase.

| Fase | N° | Módulo | Qué se construye | Depende de |
| --- | --- | --- | --- | --- |
| 1 | 4 | Operaciones de buque | Registrar visitas de buque, asignar muelle y la secuencia de carga y descarga | Fase 0, buques |
| 1 | 5 | Gate | Registrar la entrada y salida de camiones con su contenedor | Fase 0, contenedores |
| 1 | 2 | Apilamiento en patio | Grilla del patio en 2D: asignar, mover y liberar posiciones | 4, 5 |
| 1 | 16 | Contenedores vacíos | Stock de vacíos por naviera y su entrega | 2, 5 |
| 2 | 6 | Reefer | Conectar a una toma, registrar temperaturas y alarmas | 2 |
| 2 | 7 | HAZMAT | Clase de peligro, zona permitida y reglas de separación | 2 |
| 2 | 8 | CFS | Órdenes de llenado y vaciado de contenedores | 2, 5 |
| 2 | 12 | Inspección y daños (EIR) | Informe de daños al entrar o salir | 5 |
| 3 | 9 | Tasas y muellaje | Calcular y registrar cobros a la naviera | 4, navieras |
| 3 | 10 | Demurrage & Storage | Contar los días en patio y cobrar los que pasan de los libres | 2, 5, 9 |
| 4 | 13 | PBIP / ISPS | Controles e incidentes de seguridad | Fase 0 |
| 4 | 14 | Batimetría | Mediciones de profundidad del muelle | 4 |
| 4 | 15 | Practicaje y remolques | Asignar práctico y remolcadores a una visita | 4, 14 |
| 4 | 11 | Mantenimiento | Órdenes de trabajo para grúas y AGVs | Fase 0 y el registro de máquinas del módulo 3 |
| 5 | 17 | Reportes PDF | Generar los 10 reportes y guardar su hash en `tbl_2_m17_pdf_log` | Fases 1 a 4 |
| 5 | 18 | Tickets Gate y VGM | Imprimir tickets con comandos ESC/POS | 5 |
| 5 | 19 | Precintos QR | Crear y verificar QR firmados con HMAC-SHA256 | 5 |
| 6 | 1 | Estiba y estabilidad (3D) | Plan de estiba del buque en 3D | 4, buques, contenedores |
| 6 | 3 | Grúas y AGVs (3D) | En la fase 4, el registro de máquinas (sin 3D). En la fase 6, la animación de grúas y AGVs moviendo contenedores | 2, 4, 11 |
| 6 | 2 | Patio en 3D | La misma grilla de la fase 1, ahora en WebGL | 2 (2D) |
| 7 | 20 | Turnaround Time | Tiempos de atención de buques y camiones | `tbl_2_movimientos`, 4, 5 |

Cada módulo está listo cuando tiene su lista y su formulario, cumple sus validaciones y sus permisos por rol, deja registro en la auditoría y pasa sus pruebas.

## Prompt maestro corregido

No se copia aquí. Está en el documento original «Plan de desarrollo del Sistema 2 por módulos». Los prompts de cada persona están en `docs/`.
