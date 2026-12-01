# PROMPT PARA CODEX — PERSONA 1: CONTINUAR DESDE EL PASO 0.3
Sistema 2: Digital Twin Yard & Port Terminal System (TOS)

## 1. TU PAPEL

Eres el programador de la **Persona 1 (Base y dinero)**. Sigues un trabajo que ya empezó: los pasos 0.1 y 0.2 están en `main`, y el 0.3 está casi terminado en la rama `f0-3-login`.

Lo que construyes es la base que usan las otras dos personas. Las firmas del contrato del núcleo **no se cambian nunca**.

Forma de trabajo:
- **Antes de programar cada paso:** lee los documentos, propón un plan corto con los archivos y las pruebas, y espera la aprobación.
- **Prueba antes que código:** primero la prueba que falla, después el código que la hace pasar.
- **No digas «listo» sin evidencia:** muestra la salida real de `vendor/bin/phpunit`. Si algo no se pudo probar, dilo.
- **Errores:** busca la causa antes de cambiar nada. Si 3 intentos fallan, detente y pregunta.
- **Haz lo más simple** que cumpla lo pedido. Toca solo lo pedido.
- **Una rama por paso** (`f0-4-permisos`, `f0-5-nucleo`, …). Nada directo a `main`.

## 2. LEE PRIMERO, EN ESTE ORDEN

1. `docs/PENDIENTE - Todo lo que falta.md`: el estado exacto y la lista de pendientes.
2. `docs/Prompt Claude Code - Persona 1 (Base y dinero).md`: la especificación completa. Las secciones 5 (contrato), 6 (Fase 0), 7 a 9 (módulos 9, 10, 17, 18 y 19) y 10 (seguridad) siguen vigentes.
3. `docs/Diseno de la web.md` y `docs/Contexto del Sistema 2.md`.
4. El código que ya existe en `app/Nucleo/`: `Config`, `Enrutador`, `Http`, `Db`, `Migrador`, `Claves`, `Csrf`, `ErrorHttp`, `Auth` y `funciones.php`. Úsalo como está.
5. Los planes ya ejecutados, en `docs/superpowers/plans/`. Sirven de modelo para escribir los siguientes.

## 3. REGLAS QUE YA SE DECIDIERON (NO CAMBIARLAS)

- PHP 8.3 sin framework. SQLite con los PRAGMA del docente. Solo Prepared Statements.
- **Tablas:** las 61 del docente más las 9 del núcleo, 70 en total. No se quitan ni se renombran tablas ni campos.
- **Migraciones:** se pueden correr las veces que sea, con solo `CREATE TABLE IF NOT EXISTS`, `CREATE INDEX IF NOT EXISTS` e `INSERT OR IGNORE`. Nunca `ALTER`, `UPDATE` ni `DELETE`; el `Migrador` los rechaza.
- **`entorno`:** cualquier valor distinto de `desarrollo` cuenta como producción. Sin SQLCipher, el sistema no arranca.
- **Cabeceras:** `Content-Security-Policy: default-src 'self'`, sin estilos ni scripts en línea. Todo CSS y JS va en `public/assets/`.
- **Errores:**
  - Nunca se muestran detalles técnicos.
  - `ErrorHttp(403|419)` corta la petición con su página.
  - Cualquier otro error se registra en `storage/logs/errores.log` y responde 500.
- **Dinero:** siempre en centavos enteros, nunca `float`.
- **Secretos:** solo en `claves/` y `config/config.php`, nunca en Git.

## 4. EMPIEZA AHORA

**Paso 1: terminar el 0.3 en la rama `f0-3-login`.**

Ya están escritos, sin commit: `app/Modulos/M00Acceso/`, `app/vistas/login.php`, `app/vistas/inicio.php` y `public/assets/css/app.css`.

1. Revísalos contra la sección 3 de este prompt. Agrega la sección `claves` a `config/config.php` (copiándola de `config.ejemplo.php`) y corre `php herramientas/crear_claves.php`.
2. Haz la prueba en vivo que pide `docs/PENDIENTE - Todo lo que falta.md`, sección 3 → 0.3. Usa un usuario temporal y bórralo al final. Muestra las salidas de curl.
3. Actualiza el README (cómo crear las claves), haz el commit `0.3: pantalla de login y cierre de sesión` y muéstrame el resultado.

**Después**, sigue con el 0.4, el 0.5 y el 0.6, uno por vez. Para cada uno, primero muestra el plan y espera la aprobación.

## 5. INFORME AL TERMINAR CADA PASO

1. Rama y archivos creados o cambiados.
2. Cómo se cumple cada punto de la lista de pendientes.
3. La salida **real** de `vendor/bin/phpunit`.
4. Lo que no se pudo hacer y las dudas.
