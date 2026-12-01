# Estado vigente: entradas Gate y patio 2D

Consulte AVANCE-GATE-PATIO.md: 228 pruebas y 605 aserciones. Entradas y operaciones del patio disponibles; salidas pendientes de EIR y precintos. Se conservan los historiales anteriores debajo.

---

# Estado vigente: módulo 13 PBIP disponible

Consulte AVANCE-M13.md: 187 pruebas y 535 aserciones. Núcleo completo en desarrollo, seguridad PBIP operativa y visitas ficticias vinculadas. M04 solo tiene el esquema, sin pantallas ni atraque. Siguen Batimetría y operaciones. Lo siguiente conserva el historial previo.

---

# Estado vigente tras el paso 0.5

Consulte AVANCE-0.5.md y NUCLEO.md: núcleo compartido y módulo de ejemplo disponibles; 160 pruebas y 482 aserciones. Semilla demo preparada. Siguen pendientes integración compartida, SQLCipher Linux y módulos portuarios. El resto del documento conserva el historial anterior.

---

# Actualización de esta continuación - 10/11/2026

El estado histórico de abajo se conserva como referencia. Consulte AVANCE-2026-11-10.md para el estado vigente: 0.3 verificado, 0.4 implementado, 0.5 parcial y semilla demo preparada. Resultado: 112 pruebas y 415 aserciones. La fase 0 y los módulos operativos siguen abiertos.

---

# Sistema 2 — Estado del avance y todo lo que falta

Fecha: 10 de noviembre de 2026. Proyecto: `SISTEMA2` (PHP 8.3 + SQLite, web).

## 1. Estado actual

### Hecho y unido a `main`

| Paso | Qué tiene | Pruebas |
| --- | --- | --- |
| 0.1 Esqueleto | Enrutador (rutas por módulo, `{param}`, prioridad de rutas fijas, duplicados), `public/index.php`, cabeceras de seguridad, páginas 403/404/419/500, `e()`, avisos de PHP ocultos | Sí |
| 0.2 Base de datos | `Db` (PRAGMA del docente, transacciones `BEGIN IMMEDIATE`, SQLCipher, bloqueo en producción), `Migrador` + `database/migrar.php`, migración `001_nucleo.sql` con las 9 tablas, aviso rojo «BASE SIN CIFRAR» | Sí |

### Hecho en la rama `f0-3-login` (todavía no está en `main`)

| Commit | Qué tiene |
| --- | --- |
| `71eda80` | `Claves` + `herramientas/crear_claves.php` (RSA 2048, HMAC y SQLCipher), librería `firebase/php-jwt` 7.2 |
| `494de42` | `ErrorHttp` (cortar con 403/419) y `Csrf` (cookie `tpbs_csrf` + campo `_csrf`) |
| `b478909` | `Auth`: Argon2id, bloqueo de 15 min tras 5 fallos, JWT RS256 de 8 h en la cookie `tpbs_sesion` |

Total: **98 pruebas que pasan** (`vendor/bin/phpunit`).

### Escrito sin commit y sin probar en vivo (rama `f0-3-login`)

- `app/Modulos/M00Acceso/` (rutas `GET /login`, `POST /login` y `POST /salir`).
- `app/vistas/login.php`.
- `app/vistas/inicio.php`, que muestra el usuario conectado y el botón Salir.
- `public/assets/css/app.css`, con los estilos del login.

## 2. Cómo dejar el proyecto funcionando (cada integrante)

```bash
composer install
cp config/config.ejemplo.php config/config.php     # en PowerShell: copy
php herramientas/crear_claves.php                   # crea claves/ (nunca va a Git)
php database/migrar.php
vendor/bin/phpunit
php -S localhost:8000 -t public
```

- En Windows hay que instalar PHP 8.3 con `winget install PHP.PHP.NTS.8.3` y activar `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `sodium`, `gd`, `zip` e `intl` en `php.ini`.
- El `config/config.php` de cada persona debe tener la sección `claves`, copiada de `config.ejemplo.php`.

## 3. Lo que falta — Persona 1 (Base y dinero)

El detalle completo está en `docs/Prompt Claude Code - Persona 1 (Base y dinero).md`. Las firmas del contrato (sección 5) **no se cambian**.

### 0.3 Terminar el login (casi listo)

- [ ] Agregar `claves` a `config/config.php` y correr `php herramientas/crear_claves.php`.
- [ ] Prueba en vivo con un usuario temporal:
  - Un POST `/login` sin CSRF da 419.
  - Con una clave mala aparece «Correo o contraseña incorrectos».
  - Con la clave buena: 303 y `Set-Cookie: tpbs_sesion` con HttpOnly y SameSite=Strict.
  - La portada muestra el nombre, y `POST /salir` borra la cookie.
- [ ] Commit `0.3: pantalla de login y cierre de sesión`, actualizar el README (cómo crear las claves) y unir `f0-3-login` a `main`.

### 0.4 Roles, permisos y menú

- [ ] Semilla de los 11 roles: Administrador, Planificador de buques, Planificador de patio, Jefe de operaciones, Agente de puerta, Técnico Reefer y HAZMAT, Operador de CFS, Facturación, Mantenimiento e inspección, Oficial de seguridad y marina, Gerencia.
- [ ] Matriz de permisos según la tabla «Quiénes lo usan» de `docs/Contexto del Sistema 2.md`. El Administrador tiene todo.
- [ ] `Permisos::exigir(string $modulo, string $accion): void` (403) y `Permisos::puede(...): bool`.
- [ ] `index.php` aplica el permiso de cada ruta:
  - `publico` no exige nada.
  - Sin sesión, redirige a `/login`.
  - Sin permiso, responde 403.
  - Una ruta sin permiso válido falla al cargar.
- [ ] El menú muestra solo los módulos que el rol puede ver (`config/modulos.php`).
- [ ] Pantalla de usuarios y permisos, solo para el Administrador. Cada cambio queda en la auditoría.
- [ ] Pruebas: cada rol ve solo lo suyo, y entrar por la URL directa da 403.

### 0.5 Auditoría, vistas, validador y manual

- [ ] `Auditoria::registrar(string $accion, string $tabla, int $id, ?array $antes, ?array $despues): void`, con usuario e IP.
- [ ] `Movimientos::registrar(int $contenedorId, string $evento, array $datos = []): void`.
- [ ] `Vista::mostrar(string $plantilla, array $datos = [])`: el marco con la barra de arriba, el menú por rol y el aviso de cifrado en **todas** las pantallas. Más `Vista::json(array $datos, int $codigo = 200)`.
- [ ] `Validador::validar(array $datos, array $reglas): array`, con las reglas `requerido`, `entero`, `decimal`, `fecha`, `email`, `min`, `max`, `en:a,b,c` y `json`.
- [ ] Módulo de ejemplo `app/Modulos/M00Ejemplo/` (lista, formulario y detalle, con pruebas). Es el modelo que copian las Personas 2 y 3.
- [ ] Escribir `docs/NUCLEO.md` con cada firma y un ejemplo. Debe decir también:
  - **Reglas de migraciones:** solo `CREATE ... IF NOT EXISTS` e `INSERT OR IGNORE`; nunca `ALTER`, `UPDATE` ni `DELETE`.
  - Las transacciones anidadas se unen a la de afuera. Nunca usar `PDO::beginTransaction`.
  - `created_at` está en UTC.
  - Las rutas fijas ganan a las rutas con `{param}`.
- [ ] Cabeceras de seguridad completas y una prueba que falle si aparece una clave dentro del repositorio.

### 0.6 Datos de demostración

- [ ] Un usuario por rol. Las contraseñas van en `database/semillas/LEEME.md`, nunca en el código.
- [ ] 5 navieras, 8 buques y 300 contenedores de Bahía Serena.
- [ ] `php database/sembrar.php` deja todo listo para la demo.
- [ ] **Al terminar la Fase 0:** unir a `main`, subir a GitHub y avisar a las Personas 2 y 3.

### Fase 3 — Cobros

- [ ] **Módulo 9, Tasas y muellaje:** liquidación por eslora × horas atracado × tarifa, más los movimientos de contenedores. El dinero va en centavos enteros. Una liquidación emitida no se edita, solo se anula.
- [ ] **Módulo 10, Demurrage:** 5 días libres, y después tramos de 25 USD (días 6 a 10) y 40 USD (día 11 en adelante). Pruebas con 0, 5, 6, 10, 11 y 30 días.

### Fase 5 — Documentos

- [ ] **Módulo 17:** los 10 reportes PDF con Dompdf (sin JavaScript ni recursos remotos), con SHA-256 y firma HMAC en `tbl_2_m17_pdf_log` y la verificación «Auténtico / Alterado». Se respeta la asignación de tablas del docente, y la inconsistencia se anota en `docs/DECISIONES.md`.
- [ ] **Módulo 18:** tickets ESC/POS (`mike42/escpos-php`). En modo «archivo» funcionan sin impresora para la demo.
- [ ] **Módulo 19:** precintos con QR firmado con HMAC-SHA256 (`endroid/qr-code`), verificación con `hash_equals` y `Reglas::precintoValido(int $contenedorId): bool` para el Gate.

### Detalles anotados por las revisiones (arreglar cuando toque ese código)

- [ ] Un fallo antes del `try` de `index.php` (en el autoload o las cabeceras) deja la página en blanco sin registro propio.
- [ ] El mensaje de error de la base no trae el código de SQLite. Se puede agregar sin incluir la clave.
- [ ] Los archivos `-wal` y `-shm` no quedan con permisos 0600 en Linux.
- [ ] La regla de migraciones rechaza `UPDATE` incluso dentro de un futuro `ON UPDATE CASCADE`, con un mensaje confuso.
- [ ] Probar SQLCipher de verdad en el servidor Linux. En Windows no se puede.

## 4. Lo que falta — Persona 2 (Operaciones, con Codex)

El detalle está en `docs/Prompt Codex - Persona 2 (Operaciones).md`. Empieza cuando la Fase 0 esté en `main`. Mientras tanto, solo hace migraciones, `Reglas.php` y sus pruebas.

| Orden | Módulo | Rama |
| --- | --- | --- |
| 1 | 4 Operaciones de buque (usa `buqueAutorizado` y `puedeAtracar` de la Persona 3) | `m04-operaciones-buque` |
| 2 | 5 Gate (usa `bloqueaSalida` del 12 y `precintoValido` del 19) | `m05-gate` |
| 3 | 2 Patio en 2D, más la API `GET /api/3d/patio` para la Persona 3 | `m02-patio` |
| 4 | 16 Contenedores vacíos | `m16-vacios` |
| 5 | 6 Reefer | `m06-reefer` |
| 6 | 7 HAZMAT | `m07-hazmat` |
| 7 | 8 CFS | `m08-cfs` |
| 8 | 12 Inspección y daños (EIR) | `m12-eir` |

## 5. Lo que falta — Persona 3 (Marina y 3D, con Codex)

El detalle está en `docs/Prompt Codex - Persona 3 (Marina y 3D).md`.

| Orden | Módulo | Rama |
| --- | --- | --- |
| 1 | 13 PBIP / ISPS (expone `buqueAutorizado`) | `m13-pbip` |
| 2 | 3 Registro de máquinas (sin 3D) | `m03-maquinas` |
| 3 | 11 Mantenimiento | `m11-mantenimiento` |
| 4 | 14 Batimetría (expone `puedeAtracar`) | `m14-batimetria` |
| 5 | 15 Practicaje y remolques | `m15-practicaje` |
| 6 | 1 Estiba y estabilidad en 3D | `m01-estiba` |
| 7 | 2 Patio en 3D (solo la vista) | `m02-patio-3d` |
| 8 | 3 Grúas y AGVs en 3D | `m03-maquinas-3d` |
| 9 | 20 Turnaround Time | `m20-turnaround` |

## 6. Lo que falta — Todo el equipo

- [ ] Crear el repositorio privado en GitHub y subir `main` y la rama `f0-3-login`.
- [ ] Decidir quién es la Persona 1, la 2 y la 3, y fijar la fecha de entrega.
- [ ] Consultar con el docente:
  - Las 9 tablas nuevas (que el total quede en 70).
  - La inconsistencia de los 10 reportes.
  - Si va a revisar SQLCipher funcionando.
- [ ] Corregir el texto suelto al final de `docs/Contexto del Sistema 2.md` («…reccion , la persona hara con claude»).
- [ ] Cada módulo: rama propia. Antes de unirlo a `main`, pasan todas las pruebas y se hace una revisión con hallazgos clasificados como Crítico, Alto, Medio o Bajo.
- [ ] Al final, la demo completa: un contenedor recorre la puerta, el patio, el cobro, el PDF y el 3D.


