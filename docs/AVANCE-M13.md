# Módulo 13 - Seguridad PBIP / ISPS

10 de noviembre de 2026. Estado vigente de la continuación.

## Entrega

Listado con búsqueda literal, filtros y páginas de 20. Creación, edición mientras el registro esté abierto, cierre y detalle con historial. Configuración del nivel de protección entre 1 y 3, con incremento de versión y auditoría. El Administrador y el Oficial de seguridad y marina tienen acceso según la matriz existente; los demás roles no reciben permisos adicionales.

Un registro cerrado no se modifica ni se elimina. No existe una acción de borrado o anulación destructiva: una nueva revisión se registra como otro control y conserva la decisión anterior.

Reglas::buqueAutorizado(int $visitaId): bool queda disponible para m04. La consulta entrega solo la decisión PBIP; no habilita a leer el expediente de seguridad con otro rol. El detalle y el listado siguen protegidos por m13.ver.

## Decisiones explícitas

- Se usa el último control registrado para la visita, no cualquier aprobación histórica. Debe estar Cerrado y tener resultado aprobado. Un nuevo control abierto o rechazado deja de autorizar; un incidente no concede aprobación. Una visita cancelada o inexistente no se autoriza.
- Aunque la especificación solo prohíbe editar incidentes cerrados, se bloquean también los controles cerrados para preservar la decisión auditada.
- Esta aprobación es solo de seguridad PBIP. No sustituye Batimetría ni autoriza el atraque completo.
- Para evitar un ID de visita sin entidad real se preparó el esquema m04 y tres visitas ficticias de demostración. No se implementaron todavía sus pantallas, la programación, los conflictos de muelle ni las transiciones operativas.

## Base de datos

Migraciones 004_m04_visitas.sql y 013_m13_pbip.sql, repetibles sin alterar tablas existentes. Cada módulo conserva las tres tablas y todos los campos del docente. Solo se añadieron buque_id y datos_json a la base m04 y datos_json a la base m13, según las especificaciones del equipo.

Ahora hay 15 tablas: 9 del núcleo, 3 de m04 y 3 de m13. El objetivo de 70 tablas no se considera completo. La semilla agrega DEMO-VIS-1 a DEMO-VIS-3 sin duplicar ni borrar datos. No genera aprobaciones automáticamente.

Las altas y cambios se confirman en una sola transacción con auditoría. La creación registra al responsable en rel_2_m13_entidad. Configurar nivel sube version y registra antes/después. Se conservan usuarios, claves, contraseñas y datos previos.

## Evidencia

187 pruebas y 535 aserciones, sin fallos ni avisos. Se incluyen las 160 pruebas anteriores y 27 nuevas del módulo. Se comprobaron niveles inválidos, resultado obligatorio, rechazo posterior, visita cancelada, bloqueo al cerrar, rol sin permiso, CSRF, XSS, búsqueda con intento SQL, paginación y reversión si falla la auditoría.

En el navegador se registró un control ficticio cerrado y aprobado para DEMO-VIS-1. El detalle mostró la auditoría y al volver al listado la visita apareció Aprobada. Las otras dos siguieron No autorizadas. Evidencia: evidencia/navegador-m13.txt y Web_PBIP.png, entregada junto al ZIP.

La suite utiliza el adaptador de lectura del sandbox Windows; no se modificó PHPUnit. No se publicó repositorio ni se contactó a terceros.

## Siguiente paso

Implementar Batimetría y su contrato puedeAtracar para completar las condiciones de atraque; después continuar las operaciones de buque. Siguen pendientes la integración compartida, SQLCipher Linux, los demás módulos operativos, cobros, documentos y 3D.
