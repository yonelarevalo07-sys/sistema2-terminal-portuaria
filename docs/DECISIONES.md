# Decisiones de integración

Actualizado el 11/11/2026. El usuario confirmó las reglas de operación, el acceso del Jefe y una factura única.

## M17: fuentes verificadas en el sistema

Los diez títulos se conservan. La tabla histórica de `Prompt Claude Code - Persona 1 (Base y dinero).md` vincula cada título con el módulo del mismo número e incluye el registro de firmas en cada fila. La correspondencia de abajo se cotejó con las consultas de `app/Modulos/M17Reportes/Fuentes.php` y con las migraciones. El catálogo comprueba la tabla primaria (primera de cada fila) al generar PDF o CSV. El permiso es el módulo de lectura que controla el acceso al reporte.

| Reporte | Permiso de lectura | Tablas operativas | Datos |
| --- | --- | --- | --- |
| 1. Plan de estiba / BAPLIE y manifiesto | M01 | `tbl_2_m1_base`, `tbl_2_m1_config`, `tbl_2_m4_base` | Posiciones bahía-fila-nivel, estabilidad y manifiesto de la visita |
| 2. Permanencia en patio | M02 | `tbl_2_movimientos` | Estadías entre asignación y liberación, con cambios de posición dentro de la misma estadía |
| 3. Demoras | M10 | `tbl_2_m10_base` | Días y cargos de almacenamiento |
| 4. Histórico Reefer | M06 | `tbl_2_m6_base`, `tbl_2_m6_config` | Lecturas de temperatura, objetivo, desviación y margen de alarma |
| 5. Hora-grúa STS | M03 | `tbl_2_movimientos`, `tbl_2_m3_base`, `tbl_2_m4_base`, `tbl_2_m4_config` | Maniobras confirmadas de M04, códigos de grúa y visita, intervalo y meta de rendimiento |
| 6. PBIP | M13 | `tbl_2_m13_base`, `tbl_2_m13_config`, `tbl_2_m4_base` | Incidentes, controles, nivel de protección, resultados y visita vinculada |
| 7. Gate log | M05 | `tbl_2_m5_base` | Pasos con contenedor, placa y hora |
| 8. Liquidación naviera | M09 | `tbl_2_m9_base`, `tbl_2_m4_base` | Servicios y cargos M10/M06 ya conservados en la factura, con el código de visita |
| 9. Vacíos | M16 | `tbl_2_m16_base` | Stock por naviera y rotación media |
| 10. Consumo Reefer | M06 | `tbl_2_m6_base` | Diferencia entre lecturas del medidor de la toma, clasificada por cobertura |

Las consultas complementan esos datos con los catálogos compartidos de estatus, contenedores, buques y navieras cuando corresponde. `tbl_2_m17_pdf_log` guarda la firma y el hash del PDF emitido.

Queda pendiente confirmar con el docente qué correspondencia exigirá en la evaluación: la de su tabla histórica o la de los datos operativos descritos aquí.

## M17: permisos

Cada reporte exige `m17.ver` y además el permiso de lectura del módulo de origen para **generar, listar, consultar y descargar**. La lista solo muestra reportes cuya fuente el rol puede ver. Gerencia (m09, m17, m20) solo ve reportes de liquidación; ampliar su lectura a otros módulos es una decisión de permisos, no de M17. La verificación de autenticidad de un archivo que el usuario ya posee solo responde Auténtico/Alterado y no revela datos.

## M09 y M17: factura única (confirmado por el usuario)

Una factura M09 reúne muellaje, movimientos, practicaje (tarifa inicial USD 450 por servicio), remolque (USD 600 por remolcador-hora prorrateado por segundo) y los cargos de almacenamiento M10 y energía Reefer elegidos expresamente en el borrador. Solo admite cargos de la misma naviera. No se deduce la visita por fechas o por contenedor: Facturación selecciona las estadías y conexiones correspondientes.

El almacenamiento debe estar cerrado y la conexión Reefer desconectada con medición completa de ambos extremos. La emisión recalcula, conserva los conceptos y su procedencia y marca el almacenamiento Facturado dentro de la misma transacción. Un cargo no puede estar en dos facturas emitidas vigentes. Anular una factura libera sus cargos para otra; los documentos anteriores conservan sus conceptos. M10 calcula el almacenamiento y M09 lo factura. Los cobros antiguos marcados como Facturado sin vínculo a M09 vuelven a estar disponibles para seleccionar cuando Gate confirma la salida. Se recalculan con los datos vigentes y quedan vinculados al emitir la factura.

**Tarifa oficial del terminal ficticio Bahía Serena: USD 0,12/kWh (12 centavos)**, solicitada por el usuario. Es configurable por Administración, con versión y auditoría; Facturación solo la consulta. La referencia comercial es [HZ Containers, 22/07/2026](https://hz-containers.com/es/noticia/cuanto-cuesta-un-contenedor-refrigerado/), que cita un promedio comercial de electricidad de EE. UU. de USD 0,12/kWh. No es una tarifa gubernamental peruana ni una cotización portuaria local. La emisión guarda el precio y la fuente utilizados; cambios posteriores no alteran facturas emitidas.

## M17: hash del PDF

El SHA-256 de un PDF terminado no se puede incrustar en ese mismo PDF sin cambiar sus bytes. M17 muestra el identificador en el pie y guarda el hash exacto y su HMAC en `tbl_2_m17_pdf_log`. La verificación compara el archivo presentado contra ese registro.

## M01: qué representa el plan

Un plan de estiba es el plan de **salida** de una visita: al aprobar debe incluir todas las cargas de la secuencia M04 y todos los contenedores del manifiesto que no se descargan en esta escala (tránsito). Una descarga no puede tener celda. Reglas: una celda por contenedor y un contenedor por celda entre todos los planes activos; apoyo en el nivel inferior; peso máximo por bahía (400 t) al asignar y al aprobar; CG transversal ponderado con filas de 2,5 m y desvío máximo configurable para aprobar; un plan aprobado es inmutable. Bahías = eslora / 13 m (máx. 40), 10 filas, 8 niveles.

Integración con M04, dentro de la misma transacción: con un plan aprobado se bloquean añadir cargas o contenedores al manifiesto, retirar cargas estibadas, descargar un tránsito estibado, retirarlo del manifiesto o quitar una descarga que lo convertiría en tránsito sin celda. Confirmar el mismo manifiesto y reordenar maniobras siguen permitidos. Un borrador impide pasar a Operando; también se revisa la integridad de los planes aprobados antiguos antes de operar, sin modificar sus datos automáticamente.

El cierre manual con motivo solo se permite con la visita Programada o Atracada; entonces puede crearse un reemplazo. Durante Operando, el plan se conserva hasta el zarpe. El cierre automático por zarpe o cancelación sigue formando parte de la transacción M04: si el zarpe se rechaza por maniobras pendientes, se revierte también el cierre y su auditoría.

Toda visita necesita un plan aprobado en M01 antes de pasar a Operando. M04 aplica la regla aunque la instalación conserve un valor histórico de `exigir_plan_para_operar`. M01 oculta ese parámetro y rechaza cualquier intento de editarlo. Un plan de salida vacío se puede aprobar si no hay carga ni tránsito que deba salir en el buque (visita de solo descarga).

El límite transversal inicial para instalaciones nuevas es 1,25 m. Una unidad situada en una de las dos filas más cercanas al eje puede aprobarse si cumple las demás reglas. Las instalaciones existentes conservan su valor; quien administra M01 puede cambiarlo a 1,25 m mediante el formulario de configuración, con auditoría. Este umbral pertenece al modelo del proyecto académico.

## Gemelo 3D

Three.js 0.170 está en `public/assets/three/` (licencia MIT incluida), sin CDN; `OrbitControls.js` importa el módulo local para respetar la CSP `default-src 'self'` sin import maps. Los visores leen las APIs y nunca escriben. Patio y maquinaria comparten coordenadas (`public/assets/js/puerto3d.js`). Las animaciones de AGV son simulación visual derivada de las maniobras confirmadas (con su grúa) y del patio asignado después; no se guardan ni cambian ubicaciones. Las máquinas en mantenimiento se muestran en rojo y no se animan. El botón «Cargar escenario» crea solo las máquinas que faltan con posiciones fijas y nunca modifica las existentes; requiere Administración.

El usuario confirmó acceso del Jefe de operaciones a M02 y su 3D **solo para consulta**. Semilla y migración 022 conceden lectura sin crear, editar ni eliminar. Los servicios rechazan escrituras incluso mediante una petición directa. La prueba de rendimiento solo está disponible para Administración en entorno desarrollo.

## Grúa por maniobra

Al confirmar una maniobra en Operando se elige una STS operativa de M03 (obligatorio en el formulario cuando hay STS registradas; opcional en el servicio por compatibilidad). Las maniobras históricas sin grúa se informan aparte en el reporte 5 y no se atribuyen a ninguna STS.

## Medidor eléctrico Reefer

M06 registra lecturas acumuladas del medidor de la toma (al conectar, durante la conexión y al desconectar). Una lectura no puede ser menor que la anterior. Con menos de dos lecturas el consumo figura como «Sin medición»; no se estima con potencia nominal.

## Alcance y correcciones M17 (11/11/2026)

El límite `max_filas` acota por separado los registros de origen seleccionados y las filas de cada tabla. Los reportes 1, 3, 4, 6, 7, 8, 9 y 10 seleccionan los registros más recientes; si dejan registros fuera, el PDF y su ficha muestran el total disponible, incluido y omitido, y aclaran que sus indicadores corresponden únicamente a esa selección. El stock de vacíos y los importes de una selección parcial no representan el total de la operación. Los reportes 2 y 5 calculan sus indicadores sobre todas las estadías/visitas-grúa y limitan solo los detalles. Toda tabla recortada informa su cantidad omitida, incluidas las posiciones de estiba, temperaturas y partidas de liquidación.

La productividad total de cada grúa suma movimientos y horas únicamente de visitas con intervalo positivo y al menos dos maniobras; los movimientos de visitas insuficientes se cuentan aparte. Los cálculos conservan los segundos antes de formatear las horas. Visitas sin cabecera se distinguen por su ID, sin fusionarlas.

La medición Reefer se clasifica desde sus lecturas originales: completa si la conexión está cerrada y hay lecturas marcadas al conectar y desconectar, cuyas fechas coinciden con esos extremos; parcial si está cerrada con dos lecturas pero sin cubrir ambos extremos; en curso si permanece abierta con dos lecturas; sin medición con menos de dos. Los consumos completos, parciales y en curso se suman por separado, incluido el consumo cero válido. Las desconexiones nuevas guardan `consumo_kwh` solo para medición completa, `consumo_parcial_kwh` para parcial y `medicion_estado`; no se reescriben conexiones históricas.

Los PDF ya emitidos conservan sus bytes y su firma. Las fichas antiguas sin metadatos de alcance muestran un aviso; deben regenerarse para obtener estos controles. No se recalcula ni se atribuye un alcance retrospectivo a un documento firmado.

## M01: estabilidad aprobada e información histórica (11/11/2026)

Cada nueva aprobación conserva el resultado, límites, versiones de parámetros, eslora y versión del modelo. Web, API 3D y reporte 1 usan esa referencia aunque después cambien los límites o el buque. Un recálculo con configuración actual se identifica y presenta por separado; no actualiza el estado ni los datos aprobados. Al comparar una aprobación antigua, se excluye `exigir_plan_para_operar` porque la política de inicio no forma parte del cálculo de estabilidad.

En planes anteriores se conserva lo que realmente esté guardado: un resultado sin configuración histórica se muestra como tal, con aviso de que la geometría 3D usa dimensiones actuales. Sus umbrales transversal y de peso por bahía sí están en el resultado antiguo y se mantienen. Sin resultado histórico, se etiqueta explícitamente el recálculo actual. No se crean snapshots retrospectivos ni se modifica la base para completar datos faltantes. Los borradores cerrados no se presentan como aprobados.

La validación M04 para empezar a operar sigue usando reglas vigentes. Por tanto, un resultado histórico favorable no suprime una infracción actual. Los PDF existentes permanecen firmados e intactos; los nuevos identifican la referencia y la comparación actual.

## M17: filtros y exportación del histórico (11/11/2026)

Desde/Hasta representan días completos en America/Lima, con inicio incluido y fin del día siguiente excluido. Se validan antes de consultar y se aplican antes del límite y de contar la fuente. El campo temporal depende del proceso:

| Reporte | Fecha utilizada |
| --- | --- |
| 1 | Aprobación o creación del plan |
| 2 | Inicio de estadía en patio; se reconstruye el historial antes de filtrar |
| 3 | Facturación o creación del cobro |
| 4 | Cada lectura de temperatura; conexión cuando no hay lecturas |
| 5 | Cada maniobra confirmada, antes de agrupar por visita/grúa |
| 6 | Creación del control o incidente PBIP |
| 7 | Paso Gate |
| 8 | Emisión o creación de liquidación |
| 9 | Ingreso del vacío |
| 10 | Inicio de conexión Reefer |

Visita solo se aplica a los tipos 1, 5, 6 y 8, que guardan esa relación explícita; los demás requieren «Todas». Las opciones de visita y reporte respetan los permisos de origen. El PDF conserva los filtros al emitirse y mantiene su límite de filas con avisos; los PDF anteriores no se alteran.

CSV incluye toda la selección sin el límite del PDF, con resumen, detalles y notas. Requiere `m17.ver` más lectura de su fuente; Gerencia puede exportar liquidaciones sin permiso para crear PDF. El archivo usa UTF-8 con BOM, columnas de ancho fijo y neutralización de fórmulas de hoja de cálculo. El temporal se descarga y se cierra; no se guarda como otro PDF. La consulta se audita sin crear un reporte persistente. Las fuentes se calculan en memoria: se verificaron 8000 filas, no se garantiza tamaño arbitrario ni consumo constante de memoria.
