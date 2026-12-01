# Relevo de SISTEMA2 · 11 de noviembre de 2026

## Punto de partida

Abre la carpeta extraída `SISTEMA2` como proyecto. El [README](../README.md) explica cómo arrancar la demo y ejecutar PHPUnit. Lee las [reglas del repositorio](../AGENTS.md) y las [decisiones de integración](DECISIONES.md). Los avances, prompts y listas de tareas anteriores son referencias históricas.

La entrega usa PHP 8.3+, SQLite/JSON1 en desarrollo, 20 módulos, 70 tablas, visualización 3D y diez reportes M17 con PDF firmado y CSV. El ZIP incluye `vendor/`, las migraciones, las pruebas y un escenario ficticio opcional. Cada integrante genera su propia instalación local al arrancar.

## Cambios incorporados

| Prioridad | Trabajo aplicado |
| --- | --- |
| Alta | M10 prepara los cargos y M09 los factura al emitir. Los cargos antiguos marcados como facturados sin vínculo pueden seleccionarse al cerrar la estadía. Se verifica que el cargo no esté en otra factura vigente. Se creó un historial local desde la primera versión limpia disponible. |
| Media | M01 exige un plan aprobado y válido antes de que M04 permita operar. Inicio muestra accesos según el rol. Se reformateó PHP y se cotejaron las fuentes de los diez reportes M17. El catálogo usa la tabla de movimientos para permanencia en patio y productividad STS. |
| Baja | M03 comparte sus límites de equipos. M17 y M20 evitan trabajo redundante. Se retiraron imports, CSS y una plantilla sin uso, además de la prueba vacía. El README reúne las guías vigentes. |

La referencia es **489 pruebas y 1464 aserciones** con PHP 8.3.36 y PHPUnit 11.5.57. Consulta el [registro técnico](CONTINUAR-CON-CODEX.md) para ver el historial de cambios y verificaciones.

## Pendientes para el equipo

- **GitHub.** Por decisión del usuario, el historial y los cambios quedan en Git local. El equipo podrá acordar un remoto privado y las ramas cuando decida publicarlo.
- **Consulta al docente.** Confirmar la aprobación de las nueve tablas de núcleo propuestas, qué correspondencia debe evaluarse para los diez reportes M17 y si pedirá una demostración de SQLCipher. Las tablas operativas se cotejaron con el código en [Decisiones](DECISIONES.md). Está disponible el [borrador de consulta](CONSULTA-DOCENTE.md).
- **SQLCipher en Linux.** La [prueba reproducible de cifrado](VALIDACION-DEMO.md) queda lista para ejecutarla en Linux. Falta obtener evidencia de esa ejecución.
- **Despliegue.** Sigue pospuesto. Retomarlo cuando el equipo confirme el entorno y la validación de SQLCipher.
- **Documento de contexto.** Se retiró el fragmento suelto y se normalizó el nombre de `docs/Diseno de la web.md`.
- **Validación de entrega.** El [recorrido automatizado](VALIDACION-DEMO.md) pasó en una instalación limpia con Chrome. Queda el ensayo manual con el equipo. Confirmar si la evaluación exige impresora ESC/POS física o intercambio BAPLIE/EDI. El proyecto tiene tickets a archivo y visualización de posiciones, y esas integraciones físicas y de intercambio están pendientes.

En instalaciones nuevas, M01 usa un desvío máximo inicial de 1,25 m. Las instalaciones que conservan 1,0 m pueden actualizar el parámetro `desvio_max_centro_m` desde M01 según la decisión del equipo. La regla exige una ubicación próxima al eje para una sola unidad.

## Revisar con Codex o Claude

Usa `AGENTS.md` para Codex y `CLAUDE.md` para Claude Code. Ambos llevan a las mismas reglas del proyecto. Si abres el ZIP en un chat sin acceso al repositorio, indica explícitamente que debe leer el README, esta guía y AGENTS.md.

Mensaje para iniciar una revisión:

> Revisa SISTEMA2 desde la carpeta extraída. Lee README.md, docs/RELEVO.md, AGENTS.md y docs/DECISIONES.md. Contrasta los pendientes vigentes con el código y ejecuta la suite. Devuelve hallazgos priorizados con archivo, evidencia e impacto. Mantén los prompts históricos como referencia y espera una tarea concreta antes de editar o publicar.
