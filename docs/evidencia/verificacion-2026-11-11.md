# Verificación técnica local — 11/11/2026

## Pruebas automatizadas

`php vendor/phpunit/phpunit/phpunit --colors=never`: **485 tests, 1446 assertions**, sin fallos, 40,629 s, memoria 48 MB. PHP 8.3.36 / PHPUnit 11.5.57. Incluye permisos, transacciones y reversión, estiba obligatoria, filtros antes de límites, CSV de los diez tipos, cargos vinculados, tarifa e integridad de facturas y PDF.

Dos PDF de QA (factura con almacenamiento y 12,5 kWh × USD 0,12 = USD 1,50; Gate del 01 al 07 de enero) se generaron con una base en memoria y se inspeccionaron renderizados. Total del ejemplo de factura: USD 2596,50. No son documentos de la operación instalada y se eliminaron al concluir.

## Consulta y exportación con 8000 contenedores

Comando reproducible: `php herramientas/medir_patio.php`. No carga la configuración instalada; crea SQLite en memoria y claves desechables, que elimina al terminar. `Tests\Soporte\PatioLleno` rechaza una base distinta de `:memory:`.

| Medición | Resultado |
| --- | --- |
| Preparación | 196,23 ms |
| Cinco consultas de posiciones + JSON | 30,98 / 24,60 / 23,78 / 25,08 / 24,69 ms |
| JSON | 858094 bytes |
| CSV completo Gate | 8000 filas de datos; 767625 bytes; 85,66 ms |
| Memoria pico del proceso | 26 MB |

Estas cifras excluyen disco, cifrado y transporte HTTP. CSV todavía materializa fuentes en arrays: prueba satisfactoria a este volumen, sin promesa de memoria constante ni histórico arbitrariamente grande.

## Navegador y renderizado

Página `/m02/3d/rendimiento`, Administración, desarrollo. Comparte `crearCajasPatio` con el patio real y usa 8000 contenedores sintéticos (8 bloques × 20 filas × 10 columnas × 5 alturas), sin escribir en la base. Cada fase se observa durante cuatro segundos después del calentamiento. Chrome 157 / Windows 10, WebGL «WebKit WebGL», lienzo 475 × 447. No se identificó el modelo físico de GPU.

| Medición | Primera pasada | Comprobación final |
| --- | --- | --- |
| Patio completo | 8000 instancias; 60 FPS | 8000 instancias; 60,1 FPS |
| Actualización completa | 7,6 ms | 10,4 ms |
| Percentil 95 de intervalo entre cuadros | 19,7 ms | 18,5 ms |
| Filtro bloque A | 1000 instancias; 60 FPS | 1000 instancias; 54,8 FPS |
| Actualización bloque A | 2,6 ms | 2,8 ms |
| Percentil 95 bloque A | 19,5 ms | 20,5 ms |
| Llamadas de dibujo por cuadro | 12 | 12 |
| Selección mediante rayo central | 4,4 ms | 4,1 ms |

La segunda pasada verificó además el último render del patio completo al finalizar la medición. Hay variación de carga del equipo. Son resultados de este navegador/equipo y esta resolución, no una garantía en otra laptop o pantalla.

## Revisión manual por roles

| Rol | Comprobación |
| --- | --- |
| Administración | Menú completo, PDF/CSV M17, edición de tarifa en M09, prueba de rendimiento |
| Planificador de buques | M01/M04; formularios de plan y parámetros disponibles, sin crear registros |
| Planificador de patio | M02/M16; posición ocupada con acciones de mover/liberar, sin ejecutarlas |
| Jefe de operaciones | M02/M03/M04; patio y 3D con datos reales en consulta; sin acciones de escritura |
| Agente Gate | M05/M18/M19; búsqueda Gate disponible |
| Facturación | M09/M10; tarifa visible y sin botón de edición administrativa |
| Gerencia | M09/M17/M20; solo reporte 8 y exportación CSV; sin generación PDF |

Gerencia descargó el CSV real de liquidaciones con fechas 01–11/11/2026. La consulta queda auditada; no crea un PDF. Los rechazos de escritura del Jefe y acceso a la prueba reservada también se verifican automáticamente con respuestas 403.

M17: documento 699 px en ventana de 714 px tras ajustar el formulario. Móvil 390 × 844: documento 375 px en M17 y M09. Sin errores de consola observados. La tarifa aparece como «Tarifa oficial de energía del terminal Bahía Serena», USD 0,12/kWh, versión 1, con su alcance ficticio y referencia comercial explícitos.

La única política operativa cambiada en la base instalada fue `exigir_plan_para_operar=1`, autorizada por el usuario y guardada desde M01 con auditoría. La migración 022 añadió los parámetros de energía y lectura M02 del Jefe. No se reinicializaron datos ni se fabricaron operaciones para esta revisión. La sesión se dejó nuevamente en Administración.
