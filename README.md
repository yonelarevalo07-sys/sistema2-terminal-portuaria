# Sistema 2 · Terminal Portuaria Bahía Serena

Sistema de gestión portuaria con PHP 8.3+, SQLite, 20 módulos operativos y visualización 3D.

## Trabajar con registros propios

1. Abre `INICIAR-REGISTROS.cmd` en Windows. Si PHP no está en el PATH, instala PHP 8.3 o posterior.
2. La primera vez, escribe el nombre y correo de la cuenta administradora. Si el ZIP incluye la base, conserva el escenario y activa el administrador. Guarda las credenciales de los once roles que se muestran una sola vez en la terminal. Deja esa ventana abierta mientras usas el sistema.
3. Abre [Registros propios](http://127.0.0.1:18766/). En **Administración → Catálogo**, puedes registrar navieras, buques y contenedores y eliminar los que aún no estén ligados a otras operaciones. Los buques quedan disponibles en Operaciones de buque y los contenedores en Gate.

El sistema guarda las operaciones en `storage/registros/app_data.sqlite` y conserva los documentos generados en `storage/registros/`. Al actualizar una instalación, conserva esa carpeta.

La cuenta inicial de Administración da acceso a los 20 módulos. Registra una entrada en Gate antes de ubicar un contenedor en Patio y confirma el manifiesto de la visita para planificar su descarga. Los visores muestran las ubicaciones, el plan de estiba y los equipos registrados.

En los visores, pulsa **Mover** y arrastra para desplazar la cámara con el mouse o con un dedo. Pulsa **Girar** para orbitar y haz doble clic sobre un punto para cambiar el centro de giro. **Restablecer** recupera el encuadre inicial del visor o del filtro seleccionado.

El escenario incluye 7.000 posiciones ocupadas en los bloques A a G, el bloque H libre, cuatro buques con estiba —uno con 480 celdas— y registros de práctica en Tasas, PBIP, Batimetría, Practicaje y Tiempos. M17 y M18 se pueden llenar generando un reporte y un ticket.

En Linux o macOS, desde la raíz y con las dependencias de Composer instaladas:

```sh
php herramientas/verificar_entorno.php &&
php database/inicializar_registros.php &&
php -S 127.0.0.1:18766 -t public
```

## Ejecutar las pruebas

```sh
php vendor/phpunit/phpunit/phpunit --colors=never
```

Si el sandbox de Windows devuelve falsos negativos de `is_readable`, usa `php -d disable_functions=is_readable herramientas/phpunit-sandbox.php --colors=never`.

## Continuar el desarrollo

- [Relevo para el equipo y pendientes vigentes](docs/RELEVO.md).
- [Entrada para Claude Code](CLAUDE.md).
- [Estado técnico y verificación más reciente](docs/CONTINUAR-CON-CODEX.md).
- [Decisiones de integración y fuentes de los reportes](docs/DECISIONES.md).
- [Reglas de trabajo para asistentes de programación](AGENTS.md).
- [Avances históricos](docs/AVANCES-HISTORICOS.md).


## Recuperar el historial Git del ZIP

Si el ZIP de relevo contiene `historial/SISTEMA2.bundle`, desde la carpeta extraída ejecuta:

```sh
git clone -b main historial/SISTEMA2.bundle ../SISTEMA2-git
```

Abre la carpeta `SISTEMA2-git` para trabajar con el historial local. Si quieres usar las dependencias incluidas sin descargarlas, copia `vendor/` de la carpeta extraída al clon. El historial comienza con la primera entrega limpia disponible. El repositorio de GitHub se configura por separado cuando el equipo acuerde el destino.

## Preparar una entrega

Para generar un ZIP de código y dependencias locales, ejecuta desde la raíz:

```powershell
powershell -NoProfile -File herramientas/crear_entrega.ps1 -Destino ..\SISTEMA2_para_compartir.zip
```

La entrega de presentación incluye una base ficticia en `storage/registros/app_data.sqlite`. El primer arranque genera claves y credenciales locales. El código y las semillas se versionan en GitHub. Mantén los datos operativos, las claves y las credenciales en su instalación de origen.

## Asignar varios contenedores al patio

En Apilamiento en patio, utiliza Asignar varios contenedores. Selecciona el bloque y hasta 200 contenedores con ingreso activo, usando Ctrl o Mayús para la selección múltiple, y pulsa Asignar seleccionados. El sistema busca posiciones libres compatibles desde los niveles inferiores y conserva las validaciones de presencia, apilamiento y HAZMAT. Cada lote se confirma completo o se revierte ante un error.

## Asignar varios contenedores al buque

En Estiba y estabilidad, abre un plan en Borrador de una visita Programada o Atracada y busca Asignar varios contenedores al buque. Selecciona hasta 200 unidades con Ctrl o Mayús, indica el peso de cada contenedor en toneladas y pulsa Asignar seleccionados al buque. El peso indicado se aplica a todos los seleccionados; para pesos distintos, utiliza lotes separados o la asignación individual.

El selector muestra las cargas de la secuencia M04 y los tránsitos del manifiesto de esa visita que todavía necesitan una celda. La distribución automática utiliza celdas libres con soporte y busca equilibrio transversal. Al terminar comprueba el peso y la estabilidad del plan completo. Si falla una condición, se revierte todo el lote, incluidas sus revisiones y auditoría. La aprobación continúa como paso posterior.
## Seleccionar varios contenedores en el manifiesto

En Operaciones de buque, abre una visita Programada o Atracada con manifiesto en Borrador. En Contenedores del manifiesto, selecciona varias unidades con Ctrl o un rango con Mayús y pulsa Añadir seleccionados a la declaración. Se admiten hasta 200 por envío y 500 en el manifiesto completo. Cada lote se guarda entero o se revierte ante un error. Después revisa la lista y utiliza Confirmar manifiesto de llegada cuando corresponda.
