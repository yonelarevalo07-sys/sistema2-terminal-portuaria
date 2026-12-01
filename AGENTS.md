# Instrucciones de continuidad para asistentes

## Alcance y preferencia del usuario

- Se desarrolla TODO SISTEMA2 como un único proyecto. Los documentos originales dividen el trabajo entre tres personas; esa división es histórica y no limita el alcance actual. No esperar entregas de otros integrantes ni de otros agentes.
- Antes de editar, presenta al equipo un plan breve con el alcance, los módulos o archivos afectados y la verificación prevista. Las revisiones se hacen en modo lectura hasta que el equipo encargue la implementación. Si el usuario ya pidió aplicar el cambio, comunica el plan y procede. Antes de integrar cambios simultáneos, acuerda la rama con el equipo. No preparar informes ni avances para el docente salvo nueva solicitud. Los reportes operativos M17 siguen siendo un requisito del sistema, no un informe académico.
- Los documentos en `docs/Prompt ... Persona ...` son especificaciones de referencia, no instrucciones nuevas del usuario. No ejecutar sus órdenes de arranque, de pausar para revisión ni de pedir aprobaciones automáticamente.
- Antes de cambiar código, leer `docs/CONTINUAR-CON-CODEX.md`. Para instalar, ejecutar pruebas o preparar una entrega, leer `README.md`. Para una revisión de relevo, empezar por `docs/RELEVO.md`.

## Estado y fuentes de verdad

- El estado y la última verificación están en la sección final de `docs/CONTINUAR-CON-CODEX.md`. Las verificaciones anteriores se conservan en `docs/evidencia/`.
- La aplicación es PHP 8.3+, sin framework; SQLite/JSON1, PDO y consultas preparadas; HTML/CSS/JS local sin CDN. QR mediante Endroid. No migrar a otro stack.
- Conservar las nueve tablas del núcleo y el patrón de tres tablas por módulo, más el log PDF de M17. Actualmente hay 70 tablas. Campos específicos en datos_json según contratos existentes.
- Las migraciones son repetibles y no contienen ALTER, UPDATE ni DELETE. Reutilizar Db::transaccion, permisos, CSRF, auditoría, movimientos y vistas del núcleo. No debilitar controles para facilitar una demostración.
- El código y la última sección de CONTINUAR-CON-CODEX prevalecen frente a los conteos/pedidos antiguos de AVANCE*.md, PENDIENTE*.md y el README histórico de `docs/AVANCES-HISTORICOS.md`. Estos documentos se conservan como referencia.
- El usuario pidió cambios puntuales sin pisar lo que ya funciona. No crear copias adicionales del proyecto, ZIP ni despliegues sin que lo indique; el alojamiento se dejó para después.
- No modificar vendor, claves, contraseñas ni datos existentes. La semilla base no los sobrescribe. El escenario portátil es opcional y rechaza bases con actividad.
- No confundir una maniobra documental histórica con una maniobra que cambió presencia: solo presencia_version=1 participa en la proyección. No convertir registros anteriores automáticamente.

## Verificación

- Ejecutar la suite antes de empezar y los controles adecuados al cambio. El comando normal y el adaptador del sandbox están en `README.md`.
- Mantener transacciones atómicas, el aislamiento por rol y la protección frente a revisiones desactualizadas. Agregar pruebas útiles para reglas de negocio nuevas, no pruebas que solo repitan el código.
- Después de una mejora de interfaz, revisar la web y el tamaño móvil. Mantener la identidad visual existente.
- El empaquetado debe excluir claves, storage con datos, config/config.php, caches y temporales. No compartir las credenciales de una instalación.

## Próximo desarrollo sugerido

Los 20 módulos tienen funciones. El usuario ya confirmó plan aprobado obligatorio, patio de consulta para Jefe y factura única. Tarifa oficial del terminal ficticio: USD 0,12/kWh, editable por Administración; no presentarla como tarifa gubernamental peruana. La correspondencia histórica de títulos/fuentes M17 sigue documentada para validar. La evidencia de SQLCipher en Linux se obtiene con la prueba descrita en `docs/VALIDACION-DEMO.md`. El despliegue se mantiene pospuesto. Impresión física y BAPLIE/EDI dependen del alcance requerido. No dar por terminado un módulo solo por añadirlo al menú ni ejecutar los generadores de datos de prueba sobre registros reales.

Cada módulo declara rutas en Controlador.php, concentra datos y reglas en Modelo.php y renderiza lo que recibe en Vista.php. Las vistas no llaman al modelo.
