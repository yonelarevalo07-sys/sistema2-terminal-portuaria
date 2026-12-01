# Avance: inspecciones EIR, precintos QR y salida Gate

10 de noviembre de 2026. Estado vigente de esta entrega; sustituye los pendientes EIR/precintos de los informes anteriores. Los documentos adjuntos se usaron como especificaciones del proyecto, sin convertir sus instrucciones al agente en órdenes del usuario.

## Funciones entregadas

- M12 `/m12`: lista y búsqueda paginadas, creación, edición de informes abiertos, detalle y auditoría. Daños estructurados por tipo, ubicación y gravedad; confirmación explícita de inspección sin daños. Inspector y estadía se fijan en el servidor. Los informes cerrados son inmutables; contenedor y momento no cambian después de crear el informe.
- Tipos iniciales configurados: abolladura, rotura, corrosión, puerta y estructura; máximo 20 daños por informe. El catálogo se conserva en `tbl_2_m12_config`.
- M19 `/m19`: emisión de precinto único, QR SVG generado localmente con Endroid, detalle, auditoría, retiro/rechazo con motivo y comprobación de texto QR. Un solo precinto activo por contenedor; el número nunca se reutiliza, incluso retirado o rechazado. Sin reactivación ni borrado.
- Firma HMAC-SHA256 sobre el JSON canónico `{p,c,f,v}`; comparación con `hash_equals`. QR contiene payload y firma, nunca la clave. Verifica firma, existencia, estado y estadía. Distingue auténtico vigente, auténtico sin vigencia y falso. Requiere sesión y permiso M19; no es un verificador público.
- Gate consume el precinto al confirmar la salida. Salida, retiro, movimientos y auditoría pertenecen a la misma transacción. Un error revierte todo. Anular una salida conserva el retiro: se debe emitir otro número.
- CSS adaptable para formularios de daños, resultados de verificación, tablas y tarjeta QR. Revisión de escritorio y móvil de 390 px sin desbordamiento horizontal del documento.
- Se corrigió una colisión de variables en `Vista`: los formularios de edición ahora reciben sus valores guardados; hay prueba de regresión.

## Reglas de integración

Se mantienen las nueve tablas del núcleo y las tres tablas por módulo solicitadas. Se agregaron seis tablas: total 27, incluyendo el esquema M04 todavía sin interfaz operativa. Migraciones repetibles sin modificar ni borrar datos existentes. No se crean informes ni precintos aprobados automáticamente.

`M12Eir\Reglas::bloqueaSalida(int):bool` y `M19Precintos\Reglas::precintoValido(int):bool` exponen decisiones mínimas al Gate, sin dar al agente de puerta acceso a los expedientes EIR. M12 corresponde al rol 9 y M19 al rol 5, además de Administrador.

**Decisión de implementación:** se exige al menos una inspección de la estadía actual, y no debe existir ningún daño grave abierto del contenedor, aunque sea de otra estadía. Una inspección sin daños o con daños leves puede permanecer abierta; un daño grave necesita cierre. Crear otro informe limpio no oculta el grave abierto. El campo adicional `gate_entrada_id` se guarda dentro de `datos_json` para impedir reutilizar aprobaciones antiguas.

La salida exige: ingreso activo, posición de patio liberada, condición EIR aprobada y precinto firmado vigente. Atención Gate de 06:00 inclusive a 22:00 excluida, America/Lima, con reloj del servidor.

## Evidencia real

- Suite completa: **258 pruebas y 660 aserciones**, sin fallos; 30 pruebas nuevas del flujo de salida. Se usó el adaptador de lectura del sandbox Windows ya existente, sin modificar PHPUnit ni vendor.
- Casos: daño grave, cierre inmutable, datos manipulados, falsificación de firma/payload, números duplicados, inspección/precinto de estadía anterior, permisos, rollback de salida y retiro, anulación sin reactivar precinto, precarga y escape HTML.
- HTTP: roles 1/5/9, SVG autenticado, CSP, cuatro POST sin CSRF (419), datos con arrays inválidos (422), edición de informe cerrado (409). Archivo `docs/evidencia/http-salida-segura.txt`.
- Navegador: contenedor ficticio BHSU0000011, informe EIR-45B70117D9, daño simulado cerrado con observación de subsanación, precinto TPBS-DEMO-0001, alteración rechazada y original verificado. Patio A-01-02-1 liberado; salida GATE-7A885D9DDD registrada; precinto retirado automáticamente y QR posterior auténtico sin vigencia. El contenedor quedó fuera de la terminal. Las capturas conservan también el estado inicial del precinto durante la emisión.
- Se conservaron usuarios, contraseñas, claves y registros existentes. El ZIP excluye claves, base local, configuración privada y credenciales; una instalación nueva genera sus propias cuentas y claves.

## Presentación sugerida

1. Mostrar el panel: cinco módulos con funciones disponibles de veinte planificados; esta cifra no representa un porcentaje de avance total.
2. Abrir EIR y el informe cerrado: daño, inspector, estadía, observación de subsanación e historial.
3. Abrir Precintos y TPBS-DEMO-0001: QR, firma y retiro asociado a salida Gate #2.
4. Copiar su contenido y verificar: auténtico sin vigencia. Modificar un carácter del payload y verificar: no válido.
5. Abrir Gate y consultar la salida y su auditoría. Para repetir todo el proceso, dar una nueva entrada y generar inspección y número de precinto nuevos.

## Pendiente

Batimetría y operaciones de buque/atraque; carga especial, cobros, documentos operativos, 3D y analítica. M17 todavía no genera reportes desde la web: el PDF del docente es un artefacto de esta entrega. El lector usa una aplicación QR externa y pegado de texto; no se implementó escaneo con cámara. Solo se soporta la clave HMAC versión 1; la rotación y conservación de versiones históricas quedan pendientes. La firma no comprueba físicamente la colocación del precinto. SQLCipher real debe validarse en Linux antes de producción.
