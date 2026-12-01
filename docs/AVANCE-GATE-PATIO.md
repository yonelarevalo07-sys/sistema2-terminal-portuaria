> Estado actualizado: [EIR, precintos y salida Gate](AVANCE-EIR-PRECINTOS.md). Se implementaron M12/M19: 27 tablas, 258 pruebas y 660 aserciones. Las referencias a controles pendientes y conteos anteriores de este documento describen la entrega histórica.

# Avance - Gate y patio 2D

10 de noviembre de 2026. Se priorizó el punto 1 solicitado por el usuario: puerta y patio.

## Implementado

Gate (/m05): entradas, validación de presencia, placa, carril y conductor; fecha tomada por el servidor en America/Lima; atención desde las 06:00 inclusive hasta las 22:00 excluida. No permite entradas duplicadas ni salida sin entrada activa. Historial paginado, búsqueda, detalle, asignación al responsable y anulación compensada del último paso activo con motivo. Una entrada no se anula mientras el contenedor esté en el patio. No se borran eventos ni se editan pasos históricos.

La lógica de salida está implementada, pero su autorización real queda bloqueada hasta integrar inspección EIR (m12) y precintos (m19). Se comprueban también la presencia y la liberación del patio. No se configuraron validaciones que devuelvan permitido sin comprobar. Las salidas con controles aprobados se probaron mediante un verificador de prueba aislado en SQLite en memoria; no existe ese modo en la web.

Patio (/m02): grilla 2D por bloque y altura, con ocho bloques, veinte filas, diez columnas y cinco niveles: 8.000 posiciones. Asignar, mover, liberar, bloquear y habilitar posiciones. Una posición por contenedor; un contenedor por posición. No permite apilar sin soporte ni por encima de la altura máxima. No retira una base con carga encima ni usa el propio origen como soporte al mover. Los fallos revierten la operación completa.

Se exige entrada activa en Gate para ubicar carga. Los movimientos de patio no equivalen a salida de terminal. Los colores identifican tipo de carga; no implementan los controles de refrigeración ni segregación HAZMAT que corresponden a sus módulos.

API: GET /api/3d/patio exige m02.ver y entrega posiciones ocupadas con contenedor_id, numero, tipo, bloque, fila, columna y altura. No se implementó el 3D ni se ampliaron permisos de otros roles.

## Esquema y datos

Nuevas migraciones 002_m02_patio.sql y 005_m05_gate.sql; tres tablas por módulo, con campos del docente conservados. Total actual: 21 tablas de las 70 previstas. Índices únicos impiden duplicar coordenadas y ubicar un contenedor en dos posiciones.

La semilla m02_patio.php utiliza INSERT OR IGNORE para conservar ocupaciones y bloqueos. No crea entradas Gate automáticas. Se mantienen cuentas, contraseñas, claves y registros anteriores.

## Verificación

228 pruebas y 605 aserciones aprobadas, incluidas las 187 pruebas anteriores. Salida real en evidencia/phpunit.txt. Se probaron horarios, CSRF, roles, XSS, entradas duplicadas, salidas bloqueadas, anulaciones, apilamiento, movimientos atómicos, API y semilla repetible.

Prueba en navegador: entrada del contenedor ficticio BHSU0000011, vehículo DEMO-01 y conductor de demostración. Asignado en A-01-01-1, movido a A-01-02-1, liberado y asignado nuevamente. El historial conserva gate_entrada, patio_asignado, patio_movido y patio_liberado con el responsable. La demo queda en A-01-02-1. Capturas Web_Gate.png y Web_Patio.png entregadas junto al ZIP.

Revisión móvil a 390 px: no se desborda la página; la grilla tiene desplazamiento propio. Se restauró el tamaño de escritorio y se dejó abierto el patio.

La suite sigue usando el adaptador is_readable del sandbox Windows; PHPUnit no se modificó. No se publicó repositorio ni se enviaron mensajes a terceros.

## Decisiones

Los pasos Gate son un registro inmutable: corregir requiere anular el último paso activo y crear otro. Los eventos gate_anulado compensan el historial; los consumidores de datos para cobros o analítica deben ignorar los pasos Anulados en el repositorio Gate.

Las coordenadas numéricas JSON se comparan con CAST a INTEGER en SQLite para evitar diferencias de afinidad entre parámetros y json_extract. Toda escritura de negocio, auditoría y movimientos comparte BEGIN IMMEDIATE del núcleo.

## Pendientes

Integrar EIR y precintos para habilitar salidas reales. Completar operaciones de buque y Batimetría, luego los demás módulos portuarios, cobros, documentos, 3D y analítica. SQLCipher en Linux e integración compartida siguen pendientes. El punto 1 tiene entradas y patio demostrables; la salida completa aún depende de esos controles.
