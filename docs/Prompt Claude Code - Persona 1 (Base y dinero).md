# PROMPT PARA CLAUDE CODE — PERSONA 1: BASE Y DINERO
Sistema 2: Digital Twin Yard & Port Terminal System (TOS)

## 1. TU PAPEL

Eres el programador de la **Persona 1 (Base y dinero)** de un equipo de 3 personas. Construyes la **base que usan los otros dos** (Fase 0), los cobros (módulos 9 y 10) y los documentos (módulos 17, 18 y 19).

Tu trabajo es el cimiento de todo:
- La Persona 2 y la Persona 3 (las dos con Codex) **solo** pueden usar las piezas del núcleo que se describen en la sección 5.
- Si cambias un nombre o una firma, se rompe el trabajo de ellos. Esas piezas son un contrato y se respetan exactamente.

Forma de trabajo:
- **Antes de programar cada paso:** propón un plan corto con los archivos y las pruebas. Espera la aprobación.
- **Prueba antes que código:** primero escribe la prueba y comprueba que falla. Después escribe el código que la hace pasar.
- **No digas «listo» sin evidencia:** corre `vendor/bin/phpunit` y muestra la salida real. Si algo no se pudo probar, dilo.
- **Errores:** busca la causa antes de cambiar nada. Si 3 intentos fallan, detente y pregunta.
- **Haz lo más simple** que cumpla lo pedido. Nada extra «por si acaso».

## 2. EL PROYECTO

- Aplicación **web** para la terminal ficticia **Terminal Portuaria Bahía Serena (TPBS)**: 2 muelles, 4 grúas STS, 10 RTG, 12 AGVs, 6 carriles de puerta, 300 tomas Reefer, 3 remolcadores, patio para 8 000 contenedores.
- Fuentes, sin mezclarlas:
  - Lo que dio el docente: `docs/Sistema 2 - Documentacion completa (web).docx`.
  - Lo que inventó el equipo: `docs/Contexto del Sistema 2.md`, `docs/Plan de desarrollo.md` y `docs/Diseno de la web.md`.
- Si los documentos se contradicen, manda lo del docente. Avisa la contradicción.

## 3. STACK (NO CAMBIAR)

- PHP 8.3 **sin framework**, con Composer y autoload PSR-4 (`App\` → `app/`).
- SQLite 3 (WAL y JSON1), vía PDO_SQLITE, **siempre con Prepared Statements**. Cifrado con SQLCipher.
- Pantallas: HTML generado por PHP, Bootstrap 5 en `public/assets/` y JavaScript sin framework.
- Librerías permitidas:
  - `firebase/php-jwt` (JWT RS256)
  - `dompdf/dompdf` (PDF)
  - `mike42/escpos-php` (tickets)
  - `endroid/qr-code` (QR)
  - `phpunit/phpunit` (pruebas)
- Prohibido: Laravel, Symfony, Vue, React, jQuery, ORMs y otras librerías. Si necesitas una, pídela.

## 4. TU PASO 0: PREPARAR EL REPOSITORIO

1. Crea el repositorio privado en GitHub con esta estructura:

```
sistema2/
├── public/                 ← lo único visible desde el navegador
│   ├── index.php           ← entrada única
│   └── assets/             ← bootstrap/, three/, css/, js/
├── app/
│   ├── Nucleo/             ← TUYO: Db, Auth, Csrf, Permisos, Auditoria, Movimientos, Vista, Validador, Enrutador
│   ├── Compartido/         ← TUYO: repositorios de usuarios, roles, navieras, buques, contenedores
│   └── Modulos/            ← un directorio por módulo (M04OperacionesBuque, M05Gate, …)
├── config/
│   ├── config.ejemplo.php  ← en Git
│   ├── config.php          ← fuera de Git
│   └── modulos.php         ← lista de los 20 módulos para el menú
├── database/migraciones/  database/semillas/
├── storage/                ← base en desarrollo, PDFs, tickets y logs (fuera de Git)
├── claves/                 ← RSA, HMAC y SQLCipher (fuera de Git, permisos restringidos)
├── tests/
├── docs/
└── composer.json  phpunit.xml  .gitignore  README.md
```

2. Copia en `docs/` el Word del docente y el contexto, el plan y el diseño, exportados a Markdown.
3. El `.gitignore` excluye `config/config.php`, `storage/`, `claves/` y `vendor/`.
4. Escribe un `README.md` corto: cómo instalar, cómo crear las claves, cómo correr las migraciones, las semillas y las pruebas, y cómo levantar el servidor con `php -S localhost:8000 -t public`.

## 5. EL CONTRATO DEL NÚCLEO (FIRMAS EXACTAS)

Los prompts de las Personas 2 y 3 ya usan estos nombres. **No los cambies.**

| Pieza | Firma | Qué hace |
| --- | --- | --- |
| Base de datos | `Db::conexion(): PDO` | Abre una sola conexión por petición y aplica los PRAGMA de la sección 6 |
| Transacción | `Db::transaccion(callable $fn): mixed` | `BEGIN IMMEDIATE` y luego `COMMIT`. Si hay una excepción, hace `ROLLBACK` y la vuelve a lanzar |
| Usuario | `Auth::usuario(): ?array` | `['id', 'nombre', 'email', 'rol_id', 'rol']`, o `null` si no hay sesión |
| Permiso | `Permisos::exigir(string $modulo, string $accion): void` | Por ejemplo `('m05', 'crear')`. Si el rol no tiene permiso, corta con 403. Acciones: `ver`, `crear`, `editar`, `borrar` |
| Consultar permiso | `Permisos::puede(string $modulo, string $accion): bool` | Para mostrar u ocultar botones |
| CSRF | `Csrf::campo(): string` y `Csrf::verificar(): void` | Campo oculto en el formulario. La verificación corta con 419 si el token falta o no coincide |
| Auditoría | `Auditoria::registrar(string $accion, string $tabla, int $id, ?array $antes, ?array $despues): void` | Guarda en `tbl_2_auditoria` con el usuario y la IP |
| Movimientos | `Movimientos::registrar(int $contenedorId, string $evento, array $datos = []): void` | Guarda en `tbl_2_movimientos`, con `modulo` y `usuario_id` automáticos |
| Vista | `Vista::mostrar(string $plantilla, array $datos = []): void` | Muestra la plantilla dentro del marco con el menú por rol |
| Escape | `e(?string $texto): string` | `htmlspecialchars` con `ENT_QUOTES` y UTF-8 |
| JSON | `Vista::json(array $datos, int $codigo = 200): void` | Respuesta JSON con su `Content-Type` |
| Validador | `Validador::validar(array $datos, array $reglas): array` | Devuelve los errores por campo. Reglas mínimas: `requerido`, `entero`, `decimal`, `fecha`, `email`, `min`, `max`, `en:a,b,c`, `json` |

**Rutas de cada módulo.** Cada `app/Modulos/*/Rutas.php` devuelve un arreglo de rutas:

```php
return [
  ['GET',  '/m05',            [Controlador::class, 'lista'],   'm05.ver'],
  ['POST', '/m05/guardar',    [Controlador::class, 'guardar'], 'm05.crear'],
  ['GET',  '/api/3d/patio',   [Controlador::class, 'api3d'],   'm02.ver'],
];
```

El `Enrutador` carga solo todos los `Rutas.php` y aplica el permiso antes de llamar a la acción. Las rutas aceptan parámetros como `/m05/ver/{id}`.

Escribe `docs/NUCLEO.md` con estas firmas y un ejemplo de uso de cada una. Es el manual de los otros dos.

**Módulo de ejemplo.** Crea `app/Modulos/M00Ejemplo/` con lista, formulario y detalle completos sobre una tabla de prueba, con sus pruebas. Es el modelo que copian las Personas 2 y 3. No va en el menú de producción.

## 6. FASE 0 — LA BASE (EN ESTE ORDEN)

Una rama por paso: `f0-1-esqueleto`, `f0-2-db`, etc.

### 0.1 Esqueleto
- Composer, autoload, `phpunit.xml`, `public/index.php`, el `Enrutador` y las páginas de error 403, 404 y 419.
- **Lista cuando:** `phpunit` corre y `/` responde.

### 0.2 Base de datos
- `Db` aplica siempre `PRAGMA foreign_keys = ON; journal_mode = WAL; synchronous = NORMAL; temp_store = MEMORY; busy_timeout = 5000`.
- Ruta de la base: en producción `/var/db/app_data.sqlite` (con `chmod 600`). En desarrollo `storage/app_data.sqlite`. La ruta sale de `config.php`.
- **SQLCipher:** si está disponible, aplica la clave de `claves/sqlcipher.key`. En producción, si no está, el sistema **no arranca**. En desarrollo, sin SQLCipher, funciona pero muestra un aviso rojo en todas las pantallas: «BASE SIN CIFRAR — solo desarrollo».
- Un script `php database/migrar.php` corre las migraciones en orden y anota cuáles ya corrieron.
- **Migración `001_nucleo.sql` con las 9 tablas propuestas:**

| Tabla | Campos |
| --- | --- |
| `tbl_2_usuarios` | id, nombre, email (único), password_hash, rol_id, activo, intentos_fallidos, bloqueado_hasta, created_at |
| `tbl_2_roles` | id, nombre (único), descripcion |
| `tbl_2_permisos` | id, rol_id, modulo, puede_ver, puede_crear, puede_editar, puede_borrar (único por rol y módulo) |
| `tbl_2_estatus` | id, modulo, nombre, orden (único por módulo y nombre) |
| `tbl_2_navieras` | id, codigo (único), nombre, ruc, contacto |
| `tbl_2_buques` | id, imo (único), nombre, naviera_id, eslora (m), calado (m) |
| `tbl_2_contenedores` | id, numero (único, formato ISO 6346), tipo, tamano (20/40), naviera_id, es_reefer, es_hazmat, vacio |
| `tbl_2_movimientos` | id, contenedor_id, modulo, tipo_evento, detalle_json, usuario_id, created_at |
| `tbl_2_auditoria` | id, usuario_id, accion, tabla, registro_id, antes_json, despues_json, ip, created_at |

  Con claves foráneas, índices en `contenedor_id`, `created_at` y `modulo`, y `CHECK (json_valid(...))` en las columnas JSON.
- **Lista cuando:** la migración corre dos veces sin error, las claves foráneas rechazan datos huérfanos y el aviso de SQLCipher aparece cuando corresponde.

### 0.3 Login y sesión
- Contraseñas con `password_hash(..., PASSWORD_ARGON2ID)`.
- Tras 5 intentos fallidos, el usuario se bloquea 15 minutos.
- JWT RS256, firmado con `claves/jwt_privada.pem`, en la cookie `tpbs_sesion` con HttpOnly, Secure (en producción), SameSite=Strict y vencimiento a las 8 horas.
- Al cerrar sesión se borra la cookie.
- Un script `php herramientas/crear_claves.php` genera las claves RSA, la HMAC y la de SQLCipher en `claves/`.
- **Lista cuando:** hay pruebas de login correcto e incorrecto, bloqueo, token vencido, token alterado y usuario inactivo.

### 0.4 Roles, permisos y menú
- **Semilla con los 11 roles del contexto:** Administrador, Planificador de buques, Planificador de patio, Jefe de operaciones, Agente de puerta, Técnico Reefer y HAZMAT, Operador de CFS, Facturación, Mantenimiento e inspección, Oficial de seguridad y marina, y Gerencia.
- La matriz de permisos sale de la tabla «Quiénes lo usan» del contexto. El Administrador tiene todo.
- `config/modulos.php` lista los 20 módulos (código, nombre, grupo y ruta). El menú muestra solo los que el rol puede ver.
- Pantalla de administración de usuarios y permisos, solo para el Administrador. Cada cambio queda en la auditoría.
- **Lista cuando:** se prueba que cada rol ve solo sus módulos y que un rol sin permiso recibe 403, también llamando a la URL directamente.

### 0.5 Auditoría, movimientos, vistas y validador
- Todas las piezas de la sección 5, el marco de pantalla (barra arriba y menú a la izquierda) y el módulo de ejemplo.
- **Lista cuando:** el módulo de ejemplo pasa sus pruebas usando solo el contrato.

### 0.6 Semillas de demostración
- Usuarios de prueba, uno por rol, con contraseñas en `database/semillas/LEEME.md`, nunca en el código.
- 5 navieras, 8 buques y 300 contenedores de prueba de Bahía Serena.
- **Lista cuando:** `php database/sembrar.php` deja el sistema listo para la demostración.

**Al terminar la Fase 0:** une todo a `main`, actualiza `docs/NUCLEO.md` y avisa a las Personas 2 y 3.

## 7. REGLAS DE BASE DE DATOS PARA TUS MÓDULOS

Cada módulo tiene sus 3 tablas del docente, con los nombres y campos **exactos**:

```
tbl_2_mX_base    (id, codigo, descripcion, estatus_id, created_at)
tbl_2_mX_config  (id, parametro, valor, version)
rel_2_mX_entidad (id, mX_id, usuario_id, fecha_asignacion, estado)
```

- **Nunca** borres ni renombres una tabla o un campo del docente. Solo puedes **agregar** campos.
- Los datos propios van en `datos_json`.
- **Dinero:** siempre en **centavos enteros** (INTEGER). Nunca `float`. Se muestra con 2 decimales y moneda USD.
- Cada cambio en `tbl_2_mX_config` sube `version` en 1.

## 8. FASE 3 — COBROS

### 8.1 Módulo 9 — Tasas y muellaje · rama `m09-tasas`
- **Un registro** es una liquidación a una naviera.
- **Campos nuevos:** `naviera_id`, `datos_json`.
- **`datos_json`:** `{visita_id, conceptos: [{concepto, cantidad, unidad, tarifa_centavos, subtotal_centavos}], total_centavos, moneda: "USD"}`.
- **Estados:** Borrador, Emitida, Anulada.
- **Config:**
  - `tarifa_muellaje_centavos_metro_hora` = 120.
  - `tarifa_movimiento_contenedor_centavos` = 8500.
- **Reglas:**
  - El muellaje es eslora × horas atracado (de `ata` a `atd` del módulo 4) × tarifa.
  - Los movimientos de contenedores se cuentan desde la secuencia de la visita.
  - Los subtotales y el total se recalculan en el servidor. Nunca se confía en lo que manda el formulario.
  - Una liquidación emitida no se edita, solo se anula con un motivo.
- **Roles:** Facturación (todo), Gerencia (ver).

### 8.2 Módulo 10 — Demurrage & Storage · rama `m10-demoras`
- **Un registro** es un cobro por días de más en el patio.
- **Campos nuevos:** `contenedor_id`, `naviera_id`, `datos_json`.
- **`datos_json`:** `{fecha_ingreso, fecha_salida|null, dias_totales, dias_libres, dias_cobrables, tramos: [{desde, hasta, dias, tarifa_centavos, subtotal_centavos}], total_centavos}`.
- **Estados:** Calculado, Facturado, Anulado.
- **Config:**
  - `dias_libres` = 5.
  - `tramos` = `[{"desde":6,"hasta":10,"tarifa_centavos":2500},{"desde":11,"hasta":null,"tarifa_centavos":4000}]`.
- **Reglas:**
  - La fecha de ingreso sale del movimiento `gate_entrada`. La de salida sale de `gate_salida`, o se usa hoy si todavía no salió.
  - Se cuentan días calendario.
  - Si los días no pasan de los libres, el total es 0.
  - Se calcula por tramos.
  - Un cobro facturado no se recalcula.
- **Pruebas obligatorias:** 0, 5, 6, 10, 11 y 30 días. Salida el mismo día de la entrada. Contenedor sin salida.
- **Roles:** Facturación.

## 9. FASE 5 — DOCUMENTOS

### 9.1 Módulo 17 — Reportes PDF · rama `m17-reportes`
- **Un registro** es un reporte generado.
- **`tbl_2_m17_pdf_log`:** el docente solo nombra el campo `hash_sha256`. Se agregan `id`, `reporte_id` (→ `tbl_2_m17_base`), `nombre_archivo`, `firma_hmac`, `usuario_id` y `created_at`. Todos los campos agregados están **propuestos, pendientes de aprobación**.
- **Los 10 reportes, tal como los dio el docente** (no los corrijas):

| N° | Reporte | Tablas de origen |
| --- | --- | --- |
| 1 | Plan de Estiba (BAPLIE) y Manifiesto de Carga | `tbl_2_m1_base`, `tbl_2_m17_pdf_log`, `rel_2_m1_entidad` |
| 2 | Tiempo de Permanencia (Dwell Time) en Patio | `tbl_2_m2_base`, `tbl_2_m17_pdf_log`, `rel_2_m2_entidad` |
| 3 | Liquidación de Demoras (Demurrage) | `tbl_2_m3_base`, `tbl_2_m17_pdf_log`, `rel_2_m3_entidad` |
| 4 | Estado Técnico e Histórico de Temperatura Reefer | `tbl_2_m4_base`, `tbl_2_m17_pdf_log`, `rel_2_m4_entidad` |
| 5 | Rendimiento por Hora-Grúa (STS Productivity) | `tbl_2_m5_base`, `tbl_2_m17_pdf_log`, `rel_2_m5_entidad` |
| 6 | Incidencias de Seguridad PBIP / ISPS | `tbl_2_m6_base`, `tbl_2_m17_pdf_log`, `rel_2_m6_entidad` |
| 7 | Movimientos Diario en Puerta de Ingreso (Gate Log) | `tbl_2_m7_base`, `tbl_2_m17_pdf_log`, `rel_2_m7_entidad` |
| 8 | Factura de Liquidación de Tarifa Naviera y Servicios | `tbl_2_m8_base`, `tbl_2_m17_pdf_log`, `rel_2_m8_entidad` |
| 9 | Rotación e Inventario de Contenedores Vacíos | `tbl_2_m9_base`, `tbl_2_m17_pdf_log`, `rel_2_m9_entidad` |
| 10 | Consumo Eléctrico de Tomas Reefer | `tbl_2_m10_base`, `tbl_2_m17_pdf_log`, `rel_2_m10_entidad` |

  Cada reporte extrae: `base.codigo`, `base.descripcion`, `base.estatus_id`, `log.hash_sha256` y `rel.fecha_asignacion`.

  **Inconsistencia conocida:** varios temas no calzan con el módulo de origen. Por ejemplo, el reporte 4 (Reefer) usa el módulo 4 (Operaciones de Buque). Respeta lo del docente y deja la diferencia anotada en `docs/DECISIONES.md` para consultarla con él. Si el equipo decide otra cosa, que sea un cambio aprobado y visible.
- **Generación:**
  1. Dompdf arma el PDF desde una plantilla HTML con `isRemoteEnabled = false` y `isJavascriptEnabled = false` (PDF Hardening).
  2. Se calcula el SHA-256 del archivo y la firma HMAC-SHA256 del hash con `claves/hmac.key`.
  3. Se guarda todo en `tbl_2_m17_pdf_log`, y el hash sale al pie del PDF.
- **Verificación:** `POST /m17/verificar` recibe un PDF, recalcula el hash y compara con `hash_equals`. Muestra «Auténtico» o «Alterado».
- **Lista cuando:** se prueba que un PDF modificado en un solo byte da «Alterado».
- **Roles:** Gerencia y Administrador. Cada reporte respeta el permiso del módulo de origen.

### 9.2 Módulo 18 — Tickets Gate y VGM · rama `m18-tickets`
- **Un registro** es un ticket impreso.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{tipo: "gate"|"vgm", paso_gate_id|null, peso_vgm_kg|null, contenido_texto}`.
- **Estados:** Emitido, Reimpreso, Anulado.
- **Config:**
  - `impresora` = `"archivo"` o la ruta de la impresora.
  - `ancho_caracteres` = 48.
- **Reglas:**
  - Un ticket VGM exige un peso mayor que 0.
  - Cada reimpresión queda en la auditoría.
  - Con `impresora = "archivo"`, los comandos ESC/POS se guardan en `storage/tickets/` y la pantalla muestra una vista previa. Así funciona en la demo sin impresora.
- **Roles:** Agente de puerta.

### 9.3 Módulo 19 — Precintos QR · rama `m19-precintos`
- **Un registro** es un precinto con su código QR.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{numero_precinto, payload, firma_hmac, clave_version}`.
- **Estados:** Activo, Retirado, Rechazado.
- **Config:** `clave_hmac_version` = 1.
- **Reglas:**
  - El `payload` es un JSON canónico: `{p: precinto, c: numero_contenedor, f: fecha_iso, v: clave_version}`.
  - La firma es HMAC-SHA256 del payload. El QR contiene el payload más la firma.
  - La verificación (`/m19/verificar`) usa `hash_equals`. Un QR con un solo carácter cambiado da «Falso».
  - Un número de precinto no se repite.
- **Para el módulo 5:** expón `Reglas::precintoValido(int $contenedorId): bool`.
- **Roles:** Agente de puerta.

## 10. SEGURIDAD (EL NÚCLEO LA GARANTIZA PARA TODOS)

- Cero SQL armado concatenando texto, en todo el proyecto.
- `e()` en todas las plantillas.
- CSRF en todo POST.
- Permiso en toda ruta, también en las de `/api/`.
- Evitar IDOR: comprobar que el registro existe y pertenece al módulo antes de mostrarlo o editarlo.
- Cabeceras de seguridad en cada respuesta: `Content-Security-Policy` (sin scripts externos), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` y `Referrer-Policy: same-origin`.
- Secretos solo en `claves/` y `config.php`, nunca en Git. Agrega una prueba que falle si aparece una clave dentro del repositorio.
- Los errores no muestran rastros técnicos al usuario. Se registran en `storage/logs/`.

## 11. PRUEBAS MÍNIMAS

- Cada pieza del contrato tiene sus pruebas.
- Cada regla de los módulos 9, 10, 17, 18 y 19 se prueba con el caso que pasa y el que falla.
- Las pruebas de seguridad: inyección SQL en los buscadores, XSS en los campos de texto, POST sin CSRF, rol sin permiso e IDOR cambiando el `id` de la URL.
- `vendor/bin/phpunit` pasa completo, incluidas las pruebas de las Personas 2 y 3.

## 12. LO QUE NO DEBES HACER

- Cambiar las firmas del contrato después de publicarlas. Si hace falta, se agrega una función nueva y se avisa.
- Hacer los módulos de las Personas 2 y 3.
- Subir cambios directo a `main` sin revisión.

## 13. INFORME AL TERMINAR CADA PASO

1. Rama y archivos creados o cambiados.
2. Tablas, campos y migraciones.
3. Cómo se cumple cada regla.
4. La salida **real** de `vendor/bin/phpunit`.
5. Lo que no se pudo hacer, las dudas y los avisos para las Personas 2 y 3.

## EMPIEZA AHORA

Empieza **solo por el Paso 0 y el 0.1 (esqueleto)**. Antes de escribir código:
1. Lee `docs/`.
2. Dame tu plan de archivos y pruebas, y tus dudas.

Espera la aprobación antes de programar.
