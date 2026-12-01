# Diseño de la web del Sistema 2

Nov 10, 2026 · @yonel

## Qué se construye y quién hace cada parte

Se construye la aplicación web del Sistema 2 para la terminal ficticia Bahía Serena. Es un trabajo académico de un equipo de 3 personas: tiene que cumplir lo que pidió el docente y poder demostrarse funcionando.

El equipo eligió la **opción A**: PHP arma las páginas y JavaScript se usa solo para el 3D y los datos en tiempo real.

| Persona | Parte | Fases | Módulos | Con qué se programa |
| --- | --- | --- | --- | --- |
| 1 | Base y dinero | 0, 3 y 5 | Login, roles, permisos y auditoría. 9, 10, 17, 18 y 19 | Claude Code |
| 2 | Operaciones | 1 y 2 | 4, 5, 2 (2D), 16, 6, 7, 8 y 12 | Codex |
| 3 | Marina y 3D | 4, 6 y 7 | 13, 14, 15, 11, 1, 2 (3D), 3 y 20 | Codex |

Claude revisa todo el código antes de unirlo, también el que escribe Codex.

## Objetivos

**Objetivos**

- Los 20 módulos funcionan con sus 3 tablas del docente, más las 9 tablas propuestas.
- Se cumple toda la seguridad del docente.
- Los 10 reportes PDF salen firmados y se puede comprobar que nadie los alteró.
- El gemelo 3D muestra los mismos datos que hay en la base.
- Un contenedor se puede seguir de punta a punta en una demostración.

**Lo que no se hace**

- No hay conexión con sensores ni con grúas reales: el 3D es una simulación.
- No hay app de celular.
- No hay contabilidad general ni planilla de trabajadores.
- No se usan frameworks grandes como Laravel, Vue o React.

**Sería un fracaso aunque funcione si…**

- Se quita o se renombra una tabla o un campo del docente.
- Un usuario puede ver o cambiar datos de un módulo que no le corresponde.
- Cada persona programa a su manera y los módulos no encajan al unirlos.

## Enfoques

| Enfoque | Cómo es | Ventaja | Desventaja | Decisión |
| --- | --- | --- | --- | --- |
| **A. PHP arma las páginas** | PHP genera cada pantalla. JavaScript solo para el 3D y el tiempo real | Un solo lenguaje principal, fácil de repartir y encaja con la seguridad del docente | Se ve más clásico y cada clic recarga la página | **Elegido por el equipo** |
| B. PHP entrega datos y Vue o React arma las pantallas | Dos proyectos separados | Se ve más moderno | Dos lenguajes, más difícil de coordinar, y no está en lo que pidió el docente | Descartado |

Se eligió A porque, para 3 personas y un trabajo académico, cumple todo con menos riesgo.

## Lenguajes, librerías y herramientas

Lo marcado como «propuesta» es decisión de Claude y el equipo puede cambiarlo. Lo demás lo fijó el docente.

| Parte | Qué se usa | Origen |
| --- | --- | --- |
| Lenguaje del servidor | PHP 8.3, sin framework | Docente (lo de «sin framework» es propuesta) |
| Base de datos | SQLite 3 con WAL y JSON1, cifrada con SQLCipher | Docente |
| Acceso a datos | PDO_SQLITE con Prepared Statements | Docente |
| Pantallas | HTML generado por PHP, CSS y JavaScript sin framework | Opción A |
| Estilos | Bootstrap 5, guardado en el proyecto | Propuesta |
| 3D | WebGL con la librería Three.js, guardada en el proyecto | Docente pide WebGL. Three.js es propuesta |
| PDF | Dompdf | Docente da a elegir entre TCPDF y Dompdf. Dompdf es propuesta, porque arma el PDF desde HTML |
| Tickets | ESC/POS con la librería `mike42/escpos-php` | Docente pide ESC/POS. La librería es propuesta |
| Códigos QR | Librería `endroid/qr-code`, con firma HMAC-SHA256 | Docente pide la firma. La librería es propuesta |
| Sesiones | JWT RS256 con la librería `firebase/php-jwt`, en cookie HttpOnly/SameSite | Docente pide JWT RS256. La librería es propuesta |
| Contraseñas | Argon2id, que ya viene en PHP con `password_hash` | Docente |
| Librerías de PHP | Se instalan con Composer | Propuesta |
| Pruebas | PHPUnit | Propuesta |
| Código compartido | Git y un repositorio privado en GitHub | Propuesta |

Las librerías se guardan dentro del proyecto. Así la demostración funciona aunque no haya internet.

## Cómo funciona por dentro

Todas las peticiones entran por un solo archivo, `public/index.php`, y siguen siempre el mismo camino:

1. **El enrutador** lee la dirección, por ejemplo `/m05/pasos/nuevo`, y elige el módulo y la acción.
2. **La seguridad** revisa la cookie JWT, el token CSRF en los formularios y el permiso del rol para ese módulo y esa acción. Si algo falla, corta ahí.
3. **El controlador del módulo** valida los datos que llegan.
4. **El repositorio del módulo** lee o escribe en SQLite, siempre con Prepared Statements. Si toca varias tablas, lo hace dentro de una transacción.
5. **La auditoría** registra el cambio en `tbl_2_auditoria`, y el movimiento del contenedor en `tbl_2_movimientos`.
6. **La vista** arma el HTML, con todo el texto escapado, o devuelve JSON si la petición viene de `/api/`.

### Estructura de carpetas

Solo `public/` es visible desde internet. La base de datos y las claves quedan fuera.

```text
sistema2/
├── public/                 ← lo único visible desde el navegador
│   ├── index.php           ← entrada única
│   └── assets/             ← css, js, bootstrap, three.js, imágenes
├── app/
│   ├── Nucleo/             ← Persona 1: enrutador, Db, Auth, Csrf,
│   │                          Permisos, Auditoria, Vista, Validador
│   ├── Compartido/         ← Persona 1: usuarios, roles, navieras,
│   │                          buques, contenedores, movimientos
│   └── Modulos/
│       ├── M01Estiba/
│       ├── M02Patio/
│       ├── ...
│       └── M20Turnaround/
├── database/
│   ├── migraciones/        ← 001_nucleo.sql, 002_m01.sql … una por módulo
│   └── semillas/           ← datos de prueba de Bahía Serena
├── config/                 ← config.php (sin secretos en Git)
├── storage/                ← PDFs, logs y la base en desarrollo
├── tests/                  ← PHPUnit, una carpeta por módulo
├── docs/                   ← diseño, plan y prompts para Codex
└── composer.json
```

### Todos los módulos tienen la misma forma

El docente pidió ver en cada módulo solo Modelo, Vista y Controlador. Cada módulo tiene exactamente tres archivos:

```text
app/Modulos/M05Gate/
├── Controlador.php      ← rutas(), recibe, valida, llama al modelo y elige la pantalla
├── Modelo.php           ← único lugar con SQL del módulo y sus reglas de negocio
└── Vista.php            ← todas las pantallas del módulo (lista, formulario, detalle)
```

Ejemplo explicado paso a paso: [MVC-M02-PATIO.md](MVC-M02-PATIO.md).

## Base de datos y seguridad

### Base de datos

- **70 tablas:** las 61 del docente sin cambios, más las 9 propuestas del Plan de desarrollo. A las tablas base solo se les **agregan** campos (`contenedor_id`, `buque_id`, `naviera_id`, `datos_json`).
- **Migraciones:** cada módulo tiene su archivo SQL numerado en `database/migraciones/`. Ninguna migración puede borrar ni renombrar una tabla o un campo del docente.
- **Una sola clase abre la conexión** (`Nucleo/Db.php`). Al abrirla aplica siempre los PRAGMA del docente: `foreign_keys = ON`, `journal_mode = WAL`, `synchronous = NORMAL` y `temp_store = MEMORY`.
- **SQLite permite un solo escritor a la vez.** Las escrituras se hacen en transacciones cortas, con `BEGIN IMMEDIATE` y un tiempo de espera de 5 segundos (`busy_timeout`).
- **Ubicación del archivo:** en producción, `/var/db/app_data.sqlite` con `chmod 600`. En desarrollo, `storage/app_data.sqlite`. La ruta sale de `config.php`.
- **SQLCipher:** en producción es obligatorio. En Windows se intenta usar. Si la extensión no está, se trabaja sin cifrar **solo en desarrollo** y el sistema muestra un aviso visible.

### Seguridad

| Riesgo | Cómo se evita |
| --- | --- |
| SQL Injection | Solo Prepared Statements. Ningún SQL fuera de los archivos `Modelo.php` |
| XSS | Todo lo que se muestra pasa por una función de escape, `e()` |
| CSRF | Token en cada formulario y en cada petición que cambia datos |
| Usuario que entra a lo que no es suyo (IDOR) | Cada acción revisa el permiso del rol y que el registro sea visible para ese usuario |
| Escalar privilegios | Los roles y permisos solo los cambia el Administrador, y queda en la auditoría |
| Contraseñas | Argon2id con `password_hash`, y bloqueo tras 5 intentos fallidos |
| Sesiones | JWT RS256 en cookie HttpOnly, Secure y SameSite=Strict, que vence a las 8 horas |
| Secretos | Las claves RSA, la clave HMAC y la de SQLCipher van fuera de Git y fuera de `public/` |
| QR y PDF | QR firmados con HMAC-SHA256. PDF sin JavaScript y con su hash en `tbl_2_m17_pdf_log` |
| Auditoría | Cada alta, cambio y baja queda en `tbl_2_auditoria`, con el antes y el después |

## Pantallas y 3D

### Pantallas

Todas las pantallas comparten el mismo marco: una barra arriba con el usuario y un menú a la izquierda que muestra solo los módulos del rol.

```text
┌──────────────────────────────────────────────────┐
│ TPBS · Terminal Bahía Serena     Usuario ▾  Salir │
├──────────────┬───────────────────────────────────┤
│ Operaciones  │  Gate › Pasos de camión           │
│  · Buques    │  [+ Nuevo]   Buscar: [______]      │
│  · Gate      │  Código  Camión   Estado    Acción │
│  · Patio     │  G-001   ABC-123  Entrada   ✎      │
│ Carga esp.   │  G-002   XYZ-789  Salida    ✎      │
│ Cobros       │                                    │
│ Marina       │  ‹ 1 2 3 ›                         │
│ Reportes     │                                    │
│ Gemelo 3D    │                                    │
└──────────────┴───────────────────────────────────┘
```

Cada módulo tiene como mínimo tres pantallas: una **lista** con búsqueda y páginas, un **formulario** para crear y editar, y un **detalle** que incluye el historial de la auditoría. La pantalla de inicio muestra un resumen distinto según el rol.

### Gemelo digital 3D

- Las páginas 3D (módulos 1, 2 y 3) cargan Three.js y piden los datos a `/api/3d/...` en formato JSON.
- **Patio:** bloques de contenedores ubicados según las posiciones del módulo 2. El color depende del tipo: normal, Reefer, HAZMAT o vacío.
- **Buque:** el plan de estiba del módulo 1, por bahías.
- **Grúas y AGVs:** se animan según los movimientos de `tbl_2_movimientos`.
- **Seleccionar un objeto:** al hacer clic en un contenedor se ve su ficha y su historial.
- **Tiempo real:** la página vuelve a pedir los datos cada 5 segundos. Si hace falta, más adelante se pasa a WebSockets.
- **Escenarios de demostración:** un botón carga datos de prueba fijos, para que la demo salga igual siempre.
- **Qué es cada cosa:** la animación es simulación visual, los cálculos de estabilidad y de espacio son cálculo operativo, y las posiciones que salen de la base son el gemelo conectado a datos.

## Reglas para que los 3 trabajen igual

### Orden de arranque

1. **La Persona 1 termina primero la Fase 0** (núcleo, login, permisos, auditoría y las 9 tablas nuevas) y la une a la rama `main`.
2. Mientras tanto, **las Personas 2 y 3** preparan con Codex las migraciones SQL y las pruebas de sus módulos, sin tocar el núcleo.
3. Cuando la Fase 0 está en `main`, las Personas 2 y 3 construyen sus módulos encima.

**Dependencias entre personas.** Algunos módulos necesitan los de otra persona, así que cada una empieza por los que no dependen de nadie:

| Persona | Empieza por | Espera a |
| --- | --- | --- |
| 1 | Fase 0 | Los módulos 4, 5 y 2 de la Persona 2, para los cobros 9 y 10 |
| 2 | 4 y 5, y después 2 | La Fase 0. Para el módulo 4, las funciones buqueAutorizado (módulo 13) y puedeAtracar (módulo 14) de la Persona 3, cuando estén listas |
| 3 | 13, el registro de máquinas del módulo 3 (sin 3D) y 11 | El módulo 4 de la Persona 2, para los módulos 14 y 15. El módulo 2, para el 3D |

### Lo que la Fase 0 ofrece a todos

Las Personas 2 y 3 solo usan estas piezas del núcleo. No las reescriben.

| Pieza | Para qué sirve |
| --- | --- |
| `Db::conexion()` y `Db::transaccion(fn)` | Abrir la base y hacer cambios seguros |
| `Auth::usuario()` | Saber quién está conectado |
| `Permisos::exigir('m05', 'crear')` | Cortar si el rol no tiene permiso |
| `Csrf::campo()` y `Csrf::verificar()` | Proteger los formularios |
| `Auditoria::registrar(...)` | Guardar quién cambió qué |
| `Movimientos::registrar(contenedor, evento, datos)` | Sumar un paso al historial del contenedor |
| `Vista::mostrar('lista', datos)` y `e()` | Mostrar pantallas con el texto escapado |
| `Validador` | Revisar los datos de los formularios |

### Trabajo con Git

- Una rama por módulo, por ejemplo `m05-gate`. Nadie sube cambios directo a `main`.
- Antes de unir una rama a `main`: pasan todas las pruebas y Claude revisa el código.
- **Nadie toca la carpeta de otro.** Si el núcleo necesita un cambio, se le pide a la Persona 1.

### Cómo se usan Claude y Codex

1. Claude escribe el prompt del módulo: qué construir, qué tablas usar, sus reglas, sus permisos y sus pruebas.
2. Se escribe el código en la rama del módulo: con Codex en las Personas 2 y 3, y con Claude Code en la Persona 1.
3. Claude revisa el resultado y clasifica cada problema como Crítico, Alto, Medio o Bajo.
4. Si hay algo Crítico o Alto, Claude escribe un prompt correctivo y se arregla con la misma herramienta que lo escribió.
5. Cuando no queda nada Crítico ni Alto, se une a `main`.

### Nombres

- Tablas y campos en español y en minúsculas, con el patrón del docente: `tbl_2_mX_...`.
- Carpetas de módulos con dos dígitos: `M05Gate`.
- Permisos con el formato `m05.crear`.

## Pendientes

- [ ] Fecha de entrega al docente.
- [ ] Si el docente va a revisar SQLCipher funcionando en la demostración.
- [ ] Aprobar las 9 tablas y los campos nuevos.
- [ ] Consultar con el docente la inconsistencia de los 10 reportes.
- [ ] Quién del equipo es la Persona 1, la 2 y la 3.

**Queda a criterio de quien programa:**

- Los colores y el logo.
- Los textos de las pantallas.
- Cuántas filas muestra cada lista.
- Los modelos 3D exactos de grúas y buques. Pueden ser figuras simples.
- Los datos de prueba, siempre que sigan el contexto de Bahía Serena.
