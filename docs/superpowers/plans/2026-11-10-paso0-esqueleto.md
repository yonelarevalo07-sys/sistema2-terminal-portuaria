# Paso 0 y 0.1 (esqueleto) — Plan de implementación

> **Para agentes:** SUB-SKILL REQUERIDA: usar superpowers:subagent-driven-development (recomendado) o superpowers:executing-plans para implementar este plan tarea por tarea. Los pasos usan casillas (`- [ ]`) para el seguimiento.

**Objetivo:** dejar el repositorio del Sistema 2 creado, con sus documentos, Composer, PHPUnit, la configuración, el enrutador y una entrada web que responde, más las páginas de error 403, 404 y 419.

**Arquitectura:** PHP 8.3 sin framework. Todas las peticiones entran por `public/index.php`, que carga la configuración, aplica las cabeceras de seguridad y pide al `Enrutador` la acción. El `Enrutador` reúne las rutas de cada `app/Modulos/*/Rutas.php` y resuelve parámetros como `{id}`. El permiso de cada ruta se guarda ya en 0.1, pero se aplica recién en el paso 0.4.

**Tecnologías:** PHP 8.3.36 (NTS), Composer 2.11, PHPUnit 11 y Git.

**Especificación:** `docs/Prompt Claude Code - Persona 1 (Base y dinero).md` (secciones 3, 4, 5 y 6 → 0.1) y `docs/Diseno de la web.md`.

## Restricciones globales

- PHP 8.3 sin framework. Autoload PSR-4: `App\` → `app/`.
- Librerías permitidas en todo el proyecto: `firebase/php-jwt`, `dompdf/dompdf`, `mike42/escpos-php`, `endroid/qr-code` y `phpunit/phpunit`. En este plan solo se instala `phpunit/phpunit`.
- Solo `public/` es visible desde el navegador.
- El `.gitignore` excluye `config/config.php`, `storage/`, `claves/` y `vendor/`.
- Formato de una ruta: `[METODO, '/ruta/{param}', [Clase::class, 'accion'], 'mXX.accion']`.
- Cabeceras de seguridad en cada respuesta: `Content-Security-Policy: default-src 'self'`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` y `Referrer-Policy: same-origin`.
- Los errores no muestran rastros técnicos al usuario. Se registran en `storage/logs/`.
- Textos de la interfaz en español.

## Lo que más hay que revisar

1. **Barra final:** `/m05/` debe resolver igual que `/m05`.
2. **Parámetros en la URL:** `/m05?pagina=2` debe resolver a `/m05`, sin tomar `?pagina=2` como parte de la ruta.
3. **Método en minúsculas, o HEAD:** `get` se trata como `GET`, y `HEAD` como `GET` sin cuerpo.
4. **Ruta duplicada entre módulos:** si dos `Rutas.php` declaran el mismo método y la misma ruta, se lanza un error claro al cargar, no se pisa en silencio.
5. **Un `{id}` con texto raro** (`/m05/ver/1%27OR`): el enrutador solo lo entrega como cadena. Nunca se usa en SQL sin Prepared Statements, y la página de error no repite el texto sin escaparlo.

---

### Task 1: Repositorio, estructura, documentos y PHPUnit

**Archivos:**
- Crear: `.gitignore`, `README.md`, `composer.json`, `phpunit.xml`, `config/config.ejemplo.php`, `config/modulos.php` (los 20 módulos: código, nombre, grupo y ruta), y `.gitkeep` en `public/assets/`, `app/Nucleo/`, `app/Compartido/`, `app/Modulos/`, `database/migraciones/`, `database/semillas/`, `storage/logs/`, `claves/` y `tests/`.
- Copiar en `docs/`:
  - `Sistema 2 - Documentacion completa (web).docx`
  - `Prompt Claude Code - Persona 1 (Base y dinero).md`
  - `Prompt Codex - Persona 2 (Operaciones).md`
  - `Prompt Codex - Persona 3 (Marina y 3D).md`
  - El contexto, el plan de desarrollo y el diseño, exportados a Markdown: `Contexto del Sistema 2.md`, `Plan de desarrollo.md` y `Diseno de la web.md`.
- Crear: `tests/HumoTest.php` y `app/Nucleo/Config.php`.

**Interfaces:**
- Produce: `App\Nucleo\Config::cargar(string $archivo): void`, `Config::get(string $clave, mixed $defecto = null): mixed` (claves con punto: `'db.ruta'`).
- Produce: `config/config.ejemplo.php` devuelve `['entorno' => 'desarrollo', 'db' => ['ruta' => __DIR__.'/../storage/app_data.sqlite'], 'url_base' => 'http://localhost:8000']`.

- [ ] **Paso 1:** `git init -b main` en `C:\Users\HP\Downloads\SISTEMA2`. Crear las carpetas, el `.gitignore`, `composer.json` (PSR-4 `App\` → `app/`, `require-dev: phpunit/phpunit ^11`) y `phpunit.xml` (carpeta `tests`). Copiar los documentos.
- [ ] **Paso 2: Escribir las pruebas que fallan** en `tests/Nucleo/ConfigTest.php`:
  - `test_get_lee_clave_con_punto`: con `['db' => ['ruta' => 'x.sqlite']]`, `Config::get('db.ruta')` devuelve `'x.sqlite'`.
  - `test_get_devuelve_defecto_si_no_existe`: `Config::get('no.existe', 'd')` devuelve `'d'`.
  - `test_cargar_archivo_inexistente_lanza_error`: lanza `RuntimeException` con el mensaje `Falta config/config.php: copie config.ejemplo.php`.
- [ ] **Paso 3:** `composer install` y luego `vendor/bin/phpunit`. Resultado esperado: FALLA, porque `Config` no existe.
- [ ] **Paso 4:** Implementar `Config` en `app/Nucleo/Config.php`.
- [ ] **Paso 5:** `vendor/bin/phpunit`. Resultado esperado: OK (3 pruebas).
- [ ] **Paso 6:** Escribir `README.md` con los comandos: `composer install`, copiar la configuración, `vendor/bin/phpunit` y `php -S localhost:8000 -t public`.
- [ ] **Paso 7:** Revisar que `git status` no muestre `vendor/`, `storage/`, `claves/` ni `config/config.php`. Luego hacer el commit: `Paso 0: repositorio, documentos, Composer, PHPUnit y Config`.

### Task 2: Enrutador

**Archivos:**
- Crear: `app/Nucleo/Enrutador.php`, `app/Nucleo/RutaNoEncontrada.php` (excepción) y `tests/Nucleo/EnrutadorTest.php`.
- Crear para las pruebas: `tests/fixtures/Modulos/MPrueba/Rutas.php` y `tests/fixtures/ModulosDuplicados/` (dos módulos con la misma ruta).

**Interfaces:**
- Consume: nada.
- Produce:
  - `Enrutador::registrar(array $rutas): void`
  - `Enrutador::cargarModulos(string $carpeta): void` (lee `$carpeta/*/Rutas.php`)
  - `Enrutador::resolver(string $metodo, string $uri): array`, que devuelve `['accion' => [Clase, 'metodo'], 'params' => ['id' => '7'], 'permiso' => 'm05.ver']` o lanza `RutaNoEncontrada`

- [ ] **Paso 1: Escribir las pruebas que fallan:**
  - `test_resuelve_ruta_simple`: `GET /m05` devuelve el permiso `'m05.ver'`.
  - `test_resuelve_parametro`: `GET /m05/ver/7` devuelve `params['id'] === '7'`.
  - `test_ignora_barra_final`: `GET /m05/` resuelve igual que `/m05`.
  - `test_ignora_query_string`: `GET /m05?pagina=2` resuelve a `/m05`.
  - `test_metodo_en_minusculas`: `get` funciona como `GET`.
  - `test_head_resuelve_como_get`.
  - `test_metodo_distinto_no_resuelve`: `POST /m05` lanza `RutaNoEncontrada` si solo existe `GET`.
  - `test_ruta_inexistente_lanza_excepcion`.
  - `test_carga_rutas_de_modulos`: con `cargarModulos('tests/fixtures/Modulos')` resuelve la ruta de `MPrueba`.
  - `test_ruta_duplicada_lanza_error`: `cargarModulos('tests/fixtures/ModulosDuplicados')` lanza `LogicException` con un mensaje que nombra la ruta repetida.
- [ ] **Paso 2:** `vendor/bin/phpunit --filter EnrutadorTest`. Resultado esperado: FALLA.
- [ ] **Paso 3:** Implementar. Cada ruta se convierte a una expresión regular, y `{nombre}` captura `[^/]+`.
- [ ] **Paso 4:** `vendor/bin/phpunit`. Resultado esperado: OK, todas las pruebas.
- [ ] **Paso 5:** Commit: `0.1: enrutador con parámetros y rutas por módulo`.

### Task 3: Entrada web, cabeceras y páginas de error

**Archivos:**
- Crear:
  - `public/index.php`
  - `app/Nucleo/Http.php`
  - `app/Nucleo/funciones.php` (función `e()`, cargada con `autoload.files` de Composer)
  - `app/vistas/errores/403.php`, `404.php`, `419.php` y `500.php`
  - `app/vistas/inicio.php`
  - `app/Modulos/M00Inicio/Rutas.php` y `app/Modulos/M00Inicio/Controlador.php`
- Probar: `tests/Nucleo/HttpTest.php` y `tests/Nucleo/FuncionesTest.php`.

**Interfaces:**
- Consume: `Config` (Tarea 1) y `Enrutador` (Tarea 2).
- Produce:
  - `Http::cabecerasSeguridad(): array`, con las 4 cabeceras de las restricciones globales, en formato `nombre => valor`.
  - `Http::paginaError(int $codigo): string`, que devuelve el HTML de `app/vistas/errores/{codigo}.php`.
  - `e(?string $texto): string`.

- [ ] **Paso 1: Escribir las pruebas que fallan:**
  - `test_cabeceras_incluyen_las_cuatro`: las 4 claves con sus valores exactos.
  - `test_pagina_404_en_espanol`: el HTML contiene `Página no encontrada`.
  - `test_pagina_403`: contiene `No tiene permiso`.
  - `test_pagina_419`: contiene `La sesión del formulario venció`.
  - `test_e_escapa_comillas_y_etiquetas`: `e('<b>"x"</b>')` devuelve `&lt;b&gt;&quot;x&quot;&lt;/b&gt;`.
  - `test_e_acepta_null`: `e(null)` devuelve `''`.
- [ ] **Paso 2:** `vendor/bin/phpunit`. Resultado esperado: FALLA.
- [ ] **Paso 3:** Implementar `Http`, `e()`, las vistas y `public/index.php`. `index.php` hace lo siguiente:
  1. Carga `vendor/autoload.php` y la configuración.
  2. Envía las cabeceras.
  3. Llama a `cargarModulos(app/Modulos)` y a `resolver`.
  4. Ejecuta la acción.
  5. Si ocurre `RutaNoEncontrada`, responde 404 con su página. Cualquier otra excepción responde 500 y se registra en `storage/logs/errores.log`, sin mostrar el detalle.

  `M00Inicio` declara `['GET', '/', [Controlador::class, 'inicio'], 'publico']`. El permiso especial `publico` no exige sesión.
- [ ] **Paso 4:** `vendor/bin/phpunit`. Resultado esperado: OK, todas las pruebas.
- [ ] **Paso 5: Prueba en vivo.** Levantar `php -S localhost:8000 -t public` y comprobar con curl:
  - `curl -i localhost:8000/` responde `200` con las 4 cabeceras.
  - `curl -i localhost:8000/no-existe` responde `404` con «Página no encontrada».
  - `curl -i "localhost:8000/x%3Cscript%3E"` responde `404` y el cuerpo no contiene `<script>`.
  - `curl -i localhost:8000/../config/config.php` no devuelve el contenido del archivo.
- [ ] **Paso 6:** Commit: `0.1: entrada web, cabeceras de seguridad y páginas de error`.

---

**Fuera de este plan** (planes siguientes): 0.2 base de datos, 0.3 login, 0.4 permisos y menú, 0.5 auditoría, vistas, validador y módulo de ejemplo, 0.6 semillas.

**GitHub:** no está instalado `gh`. Crear el repositorio privado en GitHub y hacer el primer `push` queda para cuando el usuario lo autorice.
