# Paso 0.5 - Núcleo compartido y módulo de ejemplo

10 de noviembre de 2026. Continuación del avance de acceso y roles.

## Cambios

- Validador con requerido, entero, decimal, fecha, email, min, max, en y json. Rechaza arrays manipulados y fechas inexistentes.
- Movimientos con módulo fijado por la ruta del servidor y usuario tomado de la sesión. Se integra en las transacciones existentes.
- Vista HTML y JSON, con marco compartido también en las páginas de error. Alternativa si fallan la base o la sesión.
- Módulo de ejemplo con listado, búsqueda literal, formulario, detalle, validación 422, redirección 303 y auditoría transaccional.
- Protección de IDs por módulo: las consultas del ejemplo filtran modulo=ejemplo.
- Detección de patrones de secretos fuera de las rutas privadas autorizadas y pruebas del detector.
- docs/NUCLEO.md con las firmas, ejemplos y reglas para los otros módulos.
- Arranque del autoload dentro del manejador de errores: una dependencia faltante ya tiene registro y respuesta genérica.

## Resultado verificado

160 pruebas y 482 aserciones, sin fallos ni avisos. Salida real en evidencia/phpunit.txt. Verificación funcional del formulario en evidencia/navegador-0.5.txt. La suite mantiene el adaptador de lectura para este sandbox Windows; no se modificó PHPUnit. Las 112 pruebas del avance anterior siguen incluidas.

## Decisiones

El ejemplo está disponible solo en desarrollo y para el Administrador. Usa un catálogo pedagógico en tbl_2_estatus con modulo=ejemplo para no agregar una tabla número 71. No crea operaciones ni movimientos portuarios inventados. Las consultas y los detalles no acceden a estados de otros módulos.

No se cambiaron firmas del contrato existente ni se agregaron librerías. Se conservaron la configuración, las claves, los usuarios y sus contraseñas de esta instalación. El ZIP distribuible excluye todos esos datos privados.

## Pendiente

El núcleo funcional de 0.5 y la semilla de 0.6 están disponibles en desarrollo. Faltan la integración en un repositorio compartido, la validación de SQLCipher en Linux, las 61 tablas de módulos y su implementación. Los módulos de operaciones y marina preceden al recorrido completo Gate-patio-cobro-documentos-3D. Consultar con el docente las nueve tablas adicionales y las inconsistencias de los reportes.

No se publicó nada ni se contactó al equipo. El avance no constituye el sistema portuario terminado.
