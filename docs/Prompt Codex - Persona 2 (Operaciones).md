# PROMPT PARA CODEX — PERSONA 2: OPERACIONES
Sistema 2: Digital Twin Yard & Port Terminal System (TOS)

## 1. TU PAPEL

Eres el programador de la **Persona 2 (Operaciones)** de un equipo de 3 personas. Construyes 8 módulos de una aplicación web académica. Claude revisa todo tu código antes de unirlo a `main`, así que:

- Escribe código claro y con pruebas.
- No digas que algo funciona si no corriste las pruebas. Muestra el resultado de las pruebas en tu informe.
- Si algo no está claro, detente y pregunta. No adivines.

## 2. EL PROYECTO

- Aplicación **web** para la terminal ficticia **Terminal Portuaria Bahía Serena (TPBS)**: 2 muelles, 4 grúas STS, 10 RTG, 12 AGVs, 6 carriles de puerta, 300 tomas Reefer, patio para 8 000 contenedores.
- Fuentes, sin mezclarlas:
  - Lo que dio el docente: `docs/Sistema 2 - Documentacion completa (web).docx`.
  - Lo que inventó el equipo: `docs/Contexto del Sistema 2.md`, `docs/Plan de desarrollo.md` y `docs/Diseno de la web.md`.
- Si los documentos se contradicen, manda lo del docente. Avisa la contradicción en tu informe.

## 3. STACK (NO CAMBIAR)

- PHP 8.3 **sin framework**. Las librerías se instalan con Composer.
- SQLite 3 (WAL y JSON1), vía PDO_SQLITE, **siempre con Prepared Statements**.
- Pantallas: HTML generado por PHP, Bootstrap 5 guardado en `public/assets/` y JavaScript sin framework.
- Pruebas: PHPUnit.
- Prohibido: Laravel, Symfony, Vue, React, jQuery, ORMs y cualquier librería que no esté en el diseño. Si necesitas una, pídela en tu informe.

## 4. LO QUE YA EXISTE (FASE 0, DE LA PERSONA 1)

El núcleo está en `app/Nucleo/` y `app/Compartido/`. **No lo modifiques.** Si necesitas un cambio, escríbelo en tu informe como pedido para la Persona 1.

Usa solo estas piezas:

| Pieza | Para qué |
| --- | --- |
| `Db::conexion()` / `Db::transaccion(callable $fn)` | Abrir la base. Toda escritura que toque más de una tabla va dentro de `Db::transaccion` |
| `Auth::usuario()` | Usuario conectado (id, nombre, rol_id) |
| `Permisos::exigir('m05', 'crear')` | Corta con 403 si el rol no tiene permiso. Acciones: `ver`, `crear`, `editar`, `borrar` |
| `Csrf::campo()` / `Csrf::verificar()` | Campo oculto en cada formulario y verificación en cada POST |
| `Auditoria::registrar($accion, $tabla, $id, $antes, $despues)` | Registrar cada alta, cambio y baja |
| `Movimientos::registrar($contenedorId, $evento, $datos)` | Sumar un paso al historial del contenedor en `tbl_2_movimientos` |
| `Vista::mostrar($plantilla, $datos)` y `e($texto)` | Mostrar pantallas. **Todo** texto variable pasa por `e()` |
| `Validador` | Validar los datos de los formularios |

Tablas compartidas que puedes **leer**, pero no crear ni cambiar: `tbl_2_usuarios`, `tbl_2_roles`, `tbl_2_permisos`, `tbl_2_estatus`, `tbl_2_navieras`, `tbl_2_buques`, `tbl_2_contenedores` y `tbl_2_movimientos`.

**Si la Fase 0 todavía no está en `main`:** haz solo las migraciones SQL, `Reglas.php` (lógica pura, sin base de datos) y sus pruebas unitarias. No inventes tu propio núcleo.

## 5. REGLAS DE BASE DE DATOS (OBLIGATORIAS)

Cada módulo tiene sus 3 tablas del docente. Usa los nombres y campos **exactos**:

```
tbl_2_mX_base    (id, codigo, descripcion, estatus_id, created_at)
tbl_2_mX_config  (id, parametro, valor, version)
rel_2_mX_entidad (id, mX_id, usuario_id, fecha_asignacion, estado)
```

- **Nunca** borres ni renombres una tabla o un campo del docente.
- **Solo puedes AGREGAR** campos a `tbl_2_mX_base`, y únicamente los de la sección 7. Si necesitas otro, pídelo en tu informe.
- Los datos propios de cada módulo van en `datos_json` (TEXT con JSON válido, revisado con `json_valid`).
- Una migración por módulo: `database/migraciones/0XX_mYY_nombre.sql`. Debe poder correrse dos veces sin error (`IF NOT EXISTS`).
- Claves foráneas declaradas (`REFERENCES`) hacia las tablas compartidas.
- `estatus_id` apunta a `tbl_2_estatus`. Carga los estados de tu módulo en la semilla.
- `tbl_2_mX_config`: cada cambio de un parámetro sube `version` en 1.
- Escrituras: transacciones cortas. Nada de SQL fuera de `Repositorio.php`.

## 6. FORMA DE CADA MÓDULO (IGUAL EN LOS 8)

```
app/Modulos/M05Gate/
├── Rutas.php          ← direcciones y el permiso de cada una
├── Controlador.php    ← recibe, valida, llama a Reglas y Repositorio, responde
├── Repositorio.php    ← único lugar con SQL del módulo
├── Reglas.php         ← reglas de negocio, sin base de datos (fácil de probar)
└── vistas/
    ├── lista.php       ← búsqueda + páginas de 20
    ├── formulario.php  ← crear y editar, con Csrf::campo()
    └── detalle.php     ← ficha + historial de auditoría
tests/M05Gate/
├── ReglasTest.php
└── RepositorioTest.php ← con SQLite en memoria
database/migraciones/0XX_m05_gate.sql
database/semillas/m05_gate.sql   ← datos de prueba de Bahía Serena
```

Cada acción del controlador sigue este orden:
1. `Permisos::exigir`.
2. `Csrf::verificar`, si es POST.
3. Validar los datos.
4. Aplicar las reglas.
5. Abrir la transacción y escribir.
6. `Auditoria::registrar`, y `Movimientos::registrar` si toca un contenedor.
7. Redirigir o mostrar la vista.

Nombres:
- Permisos: `m05.ver`, `m05.crear`, etc.
- Rutas: `/m05/...`.
- Clases: `App\Modulos\M05Gate\Controlador`.

## 7. TUS 8 MÓDULOS, EN ESTE ORDEN

Una rama de Git por módulo. Haz un módulo a la vez y entrégalo antes de empezar el siguiente.

### 7.1 Módulo 4 — Operaciones de buque · rama `m04-operaciones-buque`
- **Un registro** es una visita de un buque al puerto.
- **Campos nuevos:** `buque_id` (→ `tbl_2_buques`), `datos_json`.
- **`datos_json`:** `{muelle: 1|2, eta, etd, ata, atd, secuencia: [{contenedor_id, operacion: "carga"|"descarga", orden}]}`.
- **Estados:** Programada → Atracada → Operando → Zarpó, más Cancelada.
- **Config:** `movimientos_por_hora_esperados` = 25.
- **Reglas:**
  - Dos visitas no pueden ocupar el mismo muelle en horarios que se cruzan.
  - La ETD va después de la ETA.
  - Solo se pasa a Operando desde Atracada.
  - No se edita una visita que ya zarpó.
  - Para pasar a Atracada se usan dos funciones de la Persona 3:
    - `App\Modulos\M13Pbip\Reglas::buqueAutorizado($visitaId)`: la visita tiene un control PBIP aprobado.
    - `App\Modulos\M14Batimetria\Reglas::puedeAtracar($caladoBuque, $muelle)`: el muelle tiene profundidad suficiente.

    Si todavía no están en `main`, deja la validación detrás de una interfaz pequeña que hoy siempre devuelve verdadero. Escribe la prueba marcada como pendiente y avísalo en tu informe. No copies esas reglas.
- **Roles:** Planificador de buques (todo), Jefe de operaciones (ver y editar el estado).

### 7.2 Módulo 5 — Gate · rama `m05-gate`
- **Un registro** es un paso de camión por la puerta.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{tipo: "entrada"|"salida", placa, carril: 1..6, chofer, fecha_hora}`.
- **Estados:** Registrado, Anulado.
- **Config:** `hora_apertura` = 06:00, `hora_cierre` = 22:00.
- **Reglas:**
  - No hay salida sin una entrada previa del mismo contenedor.
  - No entra un contenedor que ya está dentro.
  - Fuera del horario no se registra nada.
  - Cada paso llama a `Movimientos::registrar` (`gate_entrada` o `gate_salida`).
  - Para una salida se usan dos verificaciones:
    - `App\Modulos\M12Eir\Reglas::bloqueaSalida($contenedorId)`, tu módulo 12: no sale si tiene un daño grave abierto.
    - `App\Modulos\M19Precintos\Reglas::precintoValido($contenedorId)`, de la Persona 1: no sale sin un precinto válido.

    Mientras no existan, usa una interfaz que hoy devuelve el valor permitido, marca la prueba como pendiente y avísalo en tu informe.
- **Roles:** Agente de puerta.

### 7.3 Módulo 2 — Apilamiento en patio (solo 2D) · rama `m02-patio`
- **Un registro** es una posición del patio.
- **Campos nuevos:** `contenedor_id` (puede ser NULL si la posición está libre), `datos_json`.
- **`datos_json`:** `{bloque: "A".."H", fila: 1..20, columna: 1..10, altura: 1..5}`.
- **Estados:** Libre, Ocupada, Bloqueada.
- **Config:** `altura_maxima` = 5.
- **Reglas:**
  - Un contenedor por posición.
  - Un contenedor está en una sola posición a la vez.
  - No se apila en la altura N si la N-1 está libre.
  - No se pasa de `altura_maxima`.
  - Solo se saca un contenedor si no tiene otro encima.
  - Asignar, mover y liberar registran un movimiento.
- **Pantalla:** grilla 2D por bloque, hecha con tabla HTML.
- **Para la Persona 3 (3D):** `Repositorio::posicionesOcupadas(): array` y la ruta `GET /api/3d/patio`, que devuelve JSON con `[{contenedor_id, numero, tipo, bloque, fila, columna, altura}]`. El 3D lo hace la Persona 3, no tú.
- **Roles:** Planificador de patio.

### 7.4 Módulo 16 — Contenedores vacíos · rama `m16-vacios`
- **Un registro** es un contenedor vacío en stock.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{naviera_id, fecha_ingreso, fecha_entrega, condicion: "apto"|"no_apto"}`.
- **Estados:** En stock, Entregado.
- **Config:** `stock_minimo_por_naviera` = 10.
- **Reglas:**
  - Solo entran contenedores marcados como vacíos.
  - Un contenedor "no_apto" no se entrega.
  - Hay un aviso en la lista cuando una naviera baja del stock mínimo.
- **Roles:** Planificador de patio.

### 7.5 Módulo 6 — Reefer · rama `m06-reefer`
- **Un registro** es la conexión de un Reefer a una toma.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{toma: 1..300, temp_objetivo, lecturas: [{fecha_hora, temp}], alarma: bool}`.
- **Estados:** Conectado, Desconectado.
- **Config:** `margen_alarma_c` = 2.
- **Reglas:**
  - Solo contenedores con `es_reefer`.
  - Una toma, un contenedor.
  - La alarma salta cuando |temp − temp_objetivo| > margen.
  - Las lecturas no se borran.
- **Roles:** Técnico Reefer y HAZMAT.

### 7.6 Módulo 7 — HAZMAT · rama `m07-hazmat`
- **Un registro** es un contenedor con carga peligrosa.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{clase_imo: 1..9, numero_onu, zona}`.
- **Estados:** Declarado, Ubicado, Retirado.
- **Config:** `clases_incompatibles` = JSON, por ejemplo `[[1,3],[1,5],[3,5],[4,5]]`.
- **Reglas:**
  - Solo contenedores con `es_hazmat`.
  - No se ubica en el patio al lado (misma fila, columna ±1) de un contenedor de clase incompatible. Consulta el módulo 2 a través de su Repositorio, sin copiar su SQL.
- **Roles:** Técnico Reefer y HAZMAT.

### 7.7 Módulo 8 — CFS · rama `m08-cfs`
- **Un registro** es una orden de llenado o vaciado.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{tipo: "llenado"|"vaciado", bultos: [{descripcion, cantidad, peso_kg}]}`.
- **Estados:** Pendiente, En proceso, Terminada.
- **Config:** `capacidad_almacen_bultos` = 5000.
- **Reglas:**
  - Solo se cambia de estado en orden.
  - No se supera la capacidad del almacén.
  - Al terminar se registra un movimiento.
- **Roles:** Operador de CFS.

### 7.8 Módulo 12 — Inspección y daños (EIR) · rama `m12-eir`
- **Un registro** es un informe de daños de un contenedor.
- **Campos nuevos:** `contenedor_id`, `datos_json`.
- **`datos_json`:** `{momento: "entrada"|"salida", danos: [{tipo, ubicacion, gravedad: "leve"|"grave"}], inspector_id}`.
- **Estados:** Abierto, Cerrado.
- **Config:** `tipos_dano` = JSON de la lista permitida.
- **Reglas:**
  - El tipo de daño debe estar en `tipos_dano`.
  - Un informe cerrado no se edita.
  - Con un daño grave, el contenedor no puede salir por el Gate hasta que se cierre el informe. Expón `Reglas::bloqueaSalida($contenedorId)` para que lo use el módulo 5.
- **Roles:** Mantenimiento e inspección.

## 8. SEGURIDAD (CLAUDE LO REVISA PRIMERO)

- Cero SQL armado concatenando texto.
- Todo lo que se muestra pasa por `e()`.
- Cada POST, PUT y DELETE verifica CSRF.
- Cada ruta exige su permiso. Prueba que un rol sin permiso recibe 403.
- Al editar o ver por `id`, comprueba que el registro existe y que pertenece al módulo (evita IDOR).
- No guardes secretos en el código.
- Las respuestas JSON llevan `Content-Type: application/json` y no exponen datos de otros módulos.

## 9. PRUEBAS MÍNIMAS POR MÓDULO

- Una prueba por cada regla de la sección 7, con el caso que pasa y el que falla.
- Crear, editar, ver y anular con un rol que tiene permiso.
- 403 con un rol que no tiene permiso.
- Un POST sin token CSRF es rechazado.
- La migración corre dos veces sin error.
- `vendor/bin/phpunit` pasa completo, incluidas las pruebas de los otros módulos.

## 10. LO QUE NO DEBES HACER

- Tocar `app/Nucleo/`, `app/Compartido/` o las carpetas de módulos que no son tuyos.
- Hacer el 3D (es de la Persona 3).
- Hacer los cobros 9 y 10, ni los reportes (son de la Persona 1).
- Subir cambios directo a `main`.
- Agregar tablas nuevas.

## 11. INFORME AL TERMINAR CADA MÓDULO

Entrega en este orden:
1. Rama y lista de archivos creados o cambiados.
2. Campos que agregaste y la migración.
3. Cómo cumpliste cada regla de la sección 7.
4. La salida **real** de `vendor/bin/phpunit`.
5. Lo que no pudiste hacer, las dudas y los pedidos para la Persona 1.

## EMPIEZA AHORA

Empieza **solo por el Módulo 4**. Antes de escribir código, responde en un mensaje corto:
1. Si la Fase 0 ya está en `main`.
2. Tu plan de archivos para el Módulo 4.
3. Tus dudas.

Espera la aprobación antes de programar.
