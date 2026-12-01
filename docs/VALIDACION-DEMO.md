# Validación de la demostración

## SQLCipher en Linux

Con PHP 8.3 y PDO SQLite enlazado a SQLCipher, desde la raíz ejecuta:

```sh
php herramientas/probar_sqlcipher.php
```

También puedes usar Docker en Linux. Se limita el contexto de construcción a las herramientas y se monta el proyecto en modo lectura.

```sh
docker build -f herramientas/sqlcipher.Dockerfile -t sistema2-sqlcipher herramientas
docker run --rm -v "$PWD:/proyecto:ro" sistema2-sqlcipher
```

Guarda la salida de la prueba, incluida la versión de SQLCipher. La prueba aplica las migraciones con las clases del proyecto a una base temporal. Comprueba las 70 tablas, la cabecera cifrada, la reapertura con la clave correcta y el rechazo con clave incorrecta o ausente. La imagen usa [PHP oficial sobre Debian Trixie](https://github.com/docker-library/official-images/blob/master/library/php), con PDO SQLite enlazado al [SQLCipher de Debian](https://packages.debian.org/trixie/libsqlcipher-dev).

## Recorrido web y verificación junto al equipo

La prueba de navegador se ejecuta en una instalación temporal. Necesita Node.js 22+, Chrome o Chromium con WebGL y el PHP que usa el proyecto. En PowerShell, desde la raíz:

```powershell
$env:CHROME_BIN = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
node tests/Navegador/recorrido.mjs
```

Si PHP no está en el PATH, define también `PHP_BIN` con la ruta del ejecutable PHP 8.3+. En Bash se pueden pasar las mismas variables antes de `node`. La prueba verifica el acceso móvil, el ingreso y salida en Gate, el patio, EIR, precinto, un cargo M10 en una factura M09, la generación y autenticidad del PDF y el dibujo WebGL. Para poder probar una estadía cobrable en minutos, fecha el ingreso siete días antes únicamente en la instalación desechable.

En un ensayo presencial, con la demo limpia, entra como Administración. Registra un contenedor en Gate, asígnalo al patio y comprueba su posición en el visor 3D. Para el cobro necesitas completar la salida con EIR, precinto y patio liberado. Calcula la demora en M10, selecciónala en una liquidación M09 de la misma naviera y emite. En M17 genera el PDF de liquidación y verifica el archivo descargado. Registra cualquier paso que requiera ayuda o tenga un mensaje ambiguo.

Si se necesita imprimir en una impresora física, el equipo debe confirmar antes el modelo y cómo se conecta. Para BAPLIE/EDI, debe confirmar versión, dirección del intercambio, mensaje de muestra y regla de validación. Las funciones actuales son tickets a archivo y consulta de posiciones de estiba.
