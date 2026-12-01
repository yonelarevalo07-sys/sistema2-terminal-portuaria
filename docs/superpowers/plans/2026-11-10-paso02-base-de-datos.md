# Paso 0.2 (base de datos) — Plan de implementación

> **Para agentes:** SUB-SKILL REQUERIDA: usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans para implementar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`) para el seguimiento.

**Objetivo:** que el sistema abra la base SQLite con la configuración del docente, haga transacciones seguras, cree con una migración las 9 tablas nuevas y avise (o se niegue a arrancar) cuando la base no está cifrada.

**Arquitectura:** `App\Nucleo\Db` es la única puerta a SQLite: abre una conexión por petición, aplica la clave SQLCipher si hay soporte y aplica los PRAGMA del docente. `App\Nucleo\Migrador` ejecuta en orden los `.sql` de `database/migraciones/`. El aviso de base sin cifrar lo arma `Http` y lo muestra la portada. En el paso 0.5 pasará al marco de todas las pantallas.

**Tecnologías:** PHP 8.3 con PDO_SQLITE (SQLite 3.53) y PHPUnit 11.

**Especificación:** `docs/Prompt Claude Code - Persona 1 (Base y dinero).md`, sección 5 (fila Db) y sección 6 → 0.2. También `docs/Diseno de la web.md`, sección «Base de datos».

## Restricciones globales

- PRAGMA en cada conexión, en este orden después de la clave: `foreign_keys = ON`, `journal_mode = WAL`, `synchronous = NORMAL`, `temp_store = MEMORY`, `busy_timeout = 5000`.
- Firmas exactas del contrato:
  - `Db::conexion(): PDO`
  - `Db::transaccion(callable $fn): mixed`, que hace `BEGIN IMMEDIATE` y luego `COMMIT`. Ante una excepción hace `ROLLBACK` y la vuelve a lanzar.
- Ruta de la base: `Config::get('db.ruta')`. En producción, `/var/db/app_data.sqlite` con permisos `0600`. En desarrollo, `storage/app_data.sqlite`.
- Clave SQLCipher en `claves/sqlcipher.key`, o en la ruta de `Config::get('db.clave')`.
- Con `entorno = produccion` y sin SQLCipher, el sistema **no arranca**.
- En desarrollo y sin SQLCipher, el sistema funciona y muestra el aviso exacto: `BASE SIN CIFRAR — solo desarrollo`.
- PDO con `ERRMODE_EXCEPTION`, `FETCH_ASSOC` por defecto y Prepared Statements siempre.
- Las 9 tablas y sus campos, tal como figuran en la sección 6 → 0.2 de la especificación.
- Las migraciones se pueden correr dos veces sin error.
- **No se agregan tablas fuera de las 9**, porque el total debe quedar en 70.
- Textos en español.

## Lo que más hay que revisar

1. **Correr la migración otra vez** sobre una base con datos no debe borrar ni duplicar nada.
2. **Un error a mitad de una migración** deja la base como estaba: cada archivo va en una transacción.
3. **Una transacción dentro de otra:** si `Db::transaccion` se llama dentro de otra, no abre un segundo `BEGIN` (SQLite lo rechaza). Se une a la de afuera, y el `ROLLBACK` lo hace la de afuera.
4. **La carpeta de la base no existe** (por ejemplo, `storage/` recién clonado): se crea al abrir. Si no se puede crear, el error dice qué ruta falló, sin mostrar la clave.
5. **La clave SQLCipher nunca aparece** en mensajes de error ni en el log.

---

### Task 1: Conexión y transacciones (`Db`)

**Archivos:**
- Crear: `app/Nucleo/Db.php` y `tests/Nucleo/DbTest.php`.
- Modificar: `config/config.ejemplo.php`, para agregar `'db' => ['ruta' => ..., 'clave' => __DIR__ . '/../claves/sqlcipher.key']`.

**Interfaces:**
- Consume: `Config::get(string $clave, mixed $defecto = null)` y `Config::establecer(array $datos)`.
- Produce:
  - `Db::conexion(): PDO`, que reutiliza la misma instancia en la petición.
  - `Db::transaccion(callable $fn): mixed`, que devuelve lo que devuelve `$fn`.
  - `Db::cifrada(): bool`, verdadero si la conexión usa SQLCipher con clave.
  - `Db::reiniciar(): void`, que cierra y olvida la conexión (para pruebas).
  - Si `entorno` es `produccion` y no hay SQLCipher, lanza `RuntimeException('La base de datos no está cifrada: SQLCipher es obligatorio en producción')`.

**Cómo detectar SQLCipher:** después de `PRAGMA key`, la consulta `PRAGMA cipher_version` devuelve una fila solo si SQLite es SQLCipher. Si no la devuelve, se trata como sin cifrar y no se ejecuta `PRAGMA key`. Si falta el archivo de la clave, también cuenta como sin cifrar.

- [ ] **Paso 1: Escribir las pruebas que fallan.** Usar una base en un archivo temporal, porque WAL no aplica en `:memory:`, y llamar a `reiniciar()` en `setUp` y `tearDown`.
  - `test_conexion_es_la_misma_en_la_peticion`.
  - `test_aplica_los_pragma`: `foreign_keys` = 1, `journal_mode` = `wal`, `synchronous` = 1, `temp_store` = 2, `busy_timeout` = 5000.
  - `test_crea_la_carpeta_si_no_existe`: una ruta en una subcarpeta que no existe.
  - `test_transaccion_confirma`: inserta y la fila existe después.
  - `test_transaccion_revierte_y_relanza`: `$fn` inserta y lanza `DomainException`. Se espera `DomainException` y la fila no existe.
  - `test_transaccion_devuelve_el_valor_de_fn`.
  - `test_transaccion_anidada_no_abre_otro_begin`: la de adentro no lanza, y una excepción en la de adentro revierte todo.
  - `test_sin_sqlcipher_en_desarrollo_funciona_sin_cifrar`: `cifrada()` es falso.
  - `test_sin_sqlcipher_en_produccion_no_arranca`: con `entorno = produccion` se espera `RuntimeException` con el mensaje exacto.
  - `test_error_de_ruta_no_muestra_la_clave`: con una clave de prueba conocida y una ruta imposible, el mensaje de la excepción no contiene la clave.
- [ ] **Paso 2:** `vendor/bin/phpunit --filter DbTest`. Resultado esperado: FALLA.
- [ ] **Paso 3:** Implementar `Db` y actualizar `config.ejemplo.php`.
  - En sistemas que no son Windows y con `entorno = produccion`, hacer `chmod(ruta, 0600)` después de crear el archivo.
  - La transacción anidada se resuelve con un contador de profundidad.
- [ ] **Paso 4:** `vendor/bin/phpunit`. Resultado esperado: OK, todas.
- [ ] **Paso 5:** Commit: `0.2: Db con PRAGMA del docente, transacciones y detección de SQLCipher`.

### Task 2: Migrador y las 9 tablas

**Archivos:**
- Crear: `app/Nucleo/Migrador.php`, `database/migrar.php`, `database/migraciones/001_nucleo.sql` y `tests/Nucleo/MigradorTest.php`.
- Crear para las pruebas: `tests/fixtures/migraciones_rotas/001_ok.sql` y `002_rota.sql`.

**Interfaces:**
- Consume: `Db::conexion()`, `Db::transaccion()` y `Db::reiniciar()` (Tarea 1).
- Produce:
  - `Migrador::ejecutar(string $carpeta): array`, que devuelve los nombres de los archivos aplicados en orden alfabético. Cada archivo corre dentro de `Db::transaccion`. Si falla, lanza `RuntimeException` con el nombre del archivo.
  - `database/migrar.php`, que carga la configuración, llama a `ejecutar(__DIR__ . '/migraciones')` e imprime `Aplicada: 001_nucleo.sql` por cada archivo.

**Decisión:** no se crea una tabla de control de migraciones, para no pasar de 70 tablas. Cada migración debe poder correrse de nuevo (`CREATE TABLE IF NOT EXISTS`, `CREATE INDEX IF NOT EXISTS`, `INSERT OR IGNORE`), y el migrador las aplica todas cada vez.

**`001_nucleo.sql` con las 9 tablas:**
- Claves foráneas:
  - `tbl_2_usuarios.rol_id` y `tbl_2_permisos.rol_id` → `tbl_2_roles(id)`.
  - `tbl_2_buques.naviera_id` y `tbl_2_contenedores.naviera_id` → `tbl_2_navieras(id)`.
  - `tbl_2_movimientos.contenedor_id` → `tbl_2_contenedores(id)`.
  - `tbl_2_movimientos.usuario_id` y `tbl_2_auditoria.usuario_id` → `tbl_2_usuarios(id)`. En `tbl_2_auditoria`, `usuario_id` puede ser NULL para las acciones del sistema.
- Únicos: `usuarios.email`, `roles.nombre`, `(permisos.rol_id, permisos.modulo)`, `(estatus.modulo, estatus.nombre)`, `navieras.codigo`, `buques.imo` y `contenedores.numero`.
- `CHECK`:
  - `json_valid` en `detalle_json`, `antes_json` y `despues_json`, permitiendo NULL donde corresponda.
  - `contenedores.numero GLOB '[A-Z][A-Z][A-Z][UJZ][0-9][0-9][0-9][0-9][0-9][0-9][0-9]'`, que es el formato ISO 6346.
  - `contenedores.tamano IN (20, 40)`.
  - Los campos booleanos solo valen 0 o 1.
- Índices: `movimientos(contenedor_id)`, `movimientos(created_at)`, `movimientos(modulo)`, `auditoria(created_at)` y `auditoria(tabla, registro_id)`.
- `created_at`: `TEXT NOT NULL DEFAULT (datetime('now'))`.

- [ ] **Paso 1: Escribir las pruebas que fallan.** Usar una base temporal en archivo.
  - `test_crea_las_9_tablas`: compara el conjunto exacto de nombres en `sqlite_master` con las 9.
  - `test_correr_dos_veces_no_falla_ni_borra`: inserta una naviera, vuelve a ejecutar y la naviera sigue ahí.
  - `test_clave_foranea_rechaza_huerfano`: un buque con `naviera_id` 999 lanza `PDOException`.
  - `test_json_invalido_rechazado`: un movimiento con `detalle_json` = `'{malo'` lanza `PDOException`.
  - `test_numero_contenedor_iso`: `MSCU1234567` entra y `MSC-123` lanza `PDOException`.
  - `test_auditoria_acepta_usuario_null`.
  - `test_migracion_rota_revierte_ese_archivo`: con la carpeta de fixtures, `001_ok` queda aplicada, `002_rota` no deja cambios, y la excepción nombra `002_rota.sql`.
  - `test_devuelve_archivos_en_orden`.
- [ ] **Paso 2:** `vendor/bin/phpunit --filter MigradorTest`. Resultado esperado: FALLA.
- [ ] **Paso 3:** Implementar. Separar las sentencias con `PDO::exec` del archivo completo, que en SQLite acepta varias sentencias.
- [ ] **Paso 4:** `vendor/bin/phpunit` (OK, todas). Luego `php database/migrar.php` dos veces sobre `storage/app_data.sqlite`: las dos veces imprime `Aplicada: 001_nucleo.sql` y no da error.
- [ ] **Paso 5:** Commit: `0.2: migrador y migración 001 con las 9 tablas del núcleo`.

### Task 3: Aviso de base sin cifrar y arranque en producción

**Archivos:**
- Modificar: `app/Nucleo/Http.php`, `app/vistas/inicio.php`, `public/index.php` y `README.md`.
- Probar: `tests/Nucleo/HttpTest.php`.

**Interfaces:**
- Consume: `Db::conexion()` y `Db::cifrada()` (Tarea 1).
- Produce: `Http::avisoCifrado(bool $cifrada, string $entorno): string`. Devuelve `''` si la base está cifrada o si no es desarrollo. Si no, devuelve un `<div class="aviso-cifrado" role="alert">` con fondo rojo, en estilo en línea, y el texto `BASE SIN CIFRAR — solo desarrollo`.

- [ ] **Paso 1: Escribir las pruebas que fallan:**
  - `test_aviso_vacio_si_cifrada`.
  - `test_aviso_vacio_en_produccion`.
  - `test_aviso_en_desarrollo_sin_cifrar`: contiene `BASE SIN CIFRAR — solo desarrollo` y `role="alert"`.
- [ ] **Paso 2:** `vendor/bin/phpunit --filter HttpTest`. Resultado esperado: FALLA.
- [ ] **Paso 3:** Implementar los cambios:
  - **`index.php`:** después de cargar la configuración, llama a `Db::conexion()` dentro del `try`. Así, en producción sin cifrar, responde 500 genérico y deja el motivo en el log.
  - **`inicio.php`:** imprime `Http::avisoCifrado(Db::cifrada(), Config::get('entorno'))` arriba del contenido.
  - **README:** agrega «Migraciones: `php database/migrar.php`» y explica el aviso de SQLCipher en Windows.
- [ ] **Paso 4:** `vendor/bin/phpunit` (OK, todas). Luego prueba en vivo:
  - Con `entorno = desarrollo`, `curl localhost:8000/` responde 200 y contiene `BASE SIN CIFRAR`.
  - Con `entorno = produccion` en un `config.php` temporal, responde 500 con la página genérica, y el log contiene `SQLCipher es obligatorio`.
  - Al terminar, se restaura `config.php` a desarrollo.
- [ ] **Paso 5:** Commit: `0.2: aviso de base sin cifrar y bloqueo en producción`.
