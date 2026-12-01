# Mejora visual para la exposición

10 de noviembre de 2026. Se conserva la funcionalidad del avance M13.

## Diseño y CSS

Se reescribió public/assets/css/app.css con una paleta de azul petróleo, verde y fondos claros; tipografía del sistema, tarjetas, tablas, formularios, estados, foco visible y reglas para móvil, impresión y movimiento reducido.

El marco comparte una navegación compacta por rol, indicadores de sección activa y un desplegable de módulos pendientes. La portada presenta una ilustración SVG local del puerto, datos de demostración, etapas disponibles y pendientes y una guía para exponer el trabajo. El panel PBIP separa el expediente de las decisiones por visita. El ajuste del nivel de protección queda en un desplegable. También se renovó el acceso al sistema.

La ilustración es decorativa; no representa un patio en 3D ni posiciones reales. Los números del tablero siguen siendo datos de demostración. Las 187 pruebas y 535 aserciones se muestran como última verificación del avance, no como medición en tiempo real.

## Verificación

- Suite completa: 187 pruebas y 535 aserciones; salida en evidencia/phpunit.txt.
- Revisión visual real en navegador integrado de portada, PBIP y login.
- Revisión móvil a 390 px de ancho, sin desbordamiento horizontal de la página.
- Ajuste de nivel desplegable accesible; no se cambió el nivel ni se modificaron registros.
- Se comprobó salir e iniciar sesión con la misma cuenta de demostración.
- Se restauró el navegador a su tamaño de escritorio y se dejó abierta la portada.

Capturas entregadas junto al ZIP: Web_panel.png, Web_PBIP.png y Web_login.png.

No se cambiaron la base, las cuentas, las contraseñas, las reglas portuarias ni los permisos. Los archivos SVG y CSS son locales; se conserva la política CSP sin recursos de terceros.

## Pendiente funcional

Batimetría y operaciones de buque; Gate y patio; carga especial y mantenimiento; cobros, documentos, QR, 3D y analítica. SQLCipher real en Linux e integración compartida siguen pendientes. Ver AVANCE-M13.md para el estado funcional.
