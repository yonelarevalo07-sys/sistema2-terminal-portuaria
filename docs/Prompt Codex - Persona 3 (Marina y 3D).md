# PROMPT PARA CODEX — PERSONA 3: MARINA, MANTENIMIENTO Y 3D
Sistema 2: Digital Twin Yard & Port Terminal System (TOS)

## 1. TU PAPEL

Eres el programador de la **Persona 3 (Marina y 3D)** de un equipo de 3 personas. Construyes 8 módulos de una aplicación web académica. Claude revisa el código de todo el equipo antes de unirlo a `main`. Escribe código claro, con pruebas y con un informe honesto.

Forma de trabajo:
- **Antes de programar cada módulo:** lee los archivos de `docs/` y el núcleo, y propón un plan corto con los archivos y las pruebas. Espera la aprobación.
- **Prueba antes que código:** primero escribe la prueba de cada regla y comprueba que falla. Después escribe el código que la hace pasar.
- **No digas «listo» sin evidencia:** corre `vendor/bin/phpunit` y muestra la salida real. Si algo no se pudo probar, dilo.
- **Errores:** busca la causa antes de cambiar nada. Si 3 intentos fallan, detente y pregunta.
- **Toca solo lo pedido.** Si ves un problema fuera de tus módulos, avísalo, pero no lo arregles.

## 2. EL PROYECTO

- Aplicación **web** para la terminal ficticia **Terminal Portuaria Bahía Serena (TPBS)**: 2 muelles, 4 grúas STS, 10 RTG, 12 AGVs, 3 remolcadores, patio para 8 000 contenedores.
- Fuentes, sin mezclarlas:
  - Lo que dio el docente: `docs/Sistema 2 - Documentacion completa (web).docx`.
  - Lo que inventó el equipo: `docs/Contexto del Sistema 2.md`, `docs/Plan de desarrollo.md` y `docs/Diseno de la web.md`.
- Si los documentos se contradicen, manda lo del docente. Avisa la contradicción.

## 3. STACK (NO CAMBIAR)

- PHP 8.3 **sin framework**. Las librerías se instalan con Composer.
- SQLite 3 (WAL y JSON1), vía PDO_SQLITE, **siempre con Prepared Statements**.
- Pantallas: HTML generado por PHP, Bootstrap 5 y JavaScript sin framework.
- **3D: WebGL con Three.js**, guardado en `public/assets/three/`, sin CDN. Usa módulos ES (`<script type="module">`).
- Gráficos de analítica: SVG generado a mano, sin librerías.
- Pruebas: PHPUnit.
- Prohibido: Laravel, Symfony, Vue, React, jQuery, ORMs y librerías que no estén en el diseño. Si necesitas una, pídela.

## 4. LO QUE YA EXISTE (FASE 0, DE LA PERSONA 1)

El núcleo está en `app/Nucleo/` y `app/Compartido/`. **No lo modifiques.** Si necesitas un cambio, anótalo como pedido para la Persona 1.

| Pieza | Para qué |
| --- | --- |
| `Db::conexion()` / `Db::transaccion(callable $fn)` | Abrir la base. Toda escritura que toque más de una tabla va dentro de `Db::transaccion` |
| `Auth::usuario()` | Usuario conectado (id, nombre, rol_id) |
| `Permisos::exigir('m13', 'crear')` | Corta con 403 si el rol no tiene permiso. Acciones: `ver`, `crear`, `editar`, `borrar` |
| `Csrf::campo()` / `Csrf::verificar()` | Proteger los formularios y cada POST |
| `Auditoria::registrar($accion, $tabla, $id, $antes, $despues)` | Registrar cada alta, cambio y baja |
| `Movimientos::registrar($contenedorId, $evento, $datos)` | Sumar un paso al historial del contenedor |
| `Vista::mostrar($plantilla, $datos)` y `e($texto)` | Mostrar pantallas. **Todo** texto variable pasa por `e()` |
| `Validador` | Validar formularios |

Tablas compartidas que puedes **leer**, pero no crear ni cambiar: `tbl_2_usuarios`, `tbl_2_roles`, `tbl_2_permisos`, `tbl_2_estatus`, `tbl_2_navieras`, `tbl_2_buques` (con `eslora` y `calado`), `tbl_2_contenedores` y `tbl_2_movimientos`.

**Si la Fase 0 todavía no está en `main`:** haz solo las migraciones SQL, `Reglas.php` (lógica pura) y sus pruebas. No inventes tu propio núcleo.

## 5. LO QUE NECESITAS DE LA PERSONA 2 (CODEX)

| Necesitas | De | Para |
| --- | --- | --- |
| Visitas de buque (`tbl_2_m4_base`, con `buque_id` y `datos_json.muelle`, `ata`, `atd`) | Módulo 4 | Módulos 13, 14, 15, 1 y 20 |
| `GET /api/3d/patio` y `M02Patio\Repositorio::posicionesOcupadas()` | Módulo 2 | El patio en 3D |
| Movimientos `gate_entrada` y `gate_salida` | Módulo 5 | Módulo 20 |

- Mientras esos módulos no estén en `main`, trabaja con **datos de prueba en tus semillas**, con la misma forma descrita arriba.
- No copies ni cambies el código de la Persona 2. Usa sus repositorios, sus reglas o su API.

## 6. REGLAS DE BASE DE DATOS (OBLIGATORIAS)

Cada módulo tiene sus 3 tablas del docente. Usa los nombres y campos **exactos**:

```
tbl_2_mX_base    (id, codigo, descripcion, estatus_id, created_at)
tbl_2_mX_config  (id, parametro, valor, version)
rel_2_mX_entidad (id, mX_id, usuario_id, fecha_asignacion, estado)
```

- **Nunca** borres ni renombres una tabla o un campo del docente.
- **Solo puedes AGREGAR** a `tbl_2_mX_base` los campos de la sección 8. Si necesitas otro, pídelo.
- Los datos propios van en `datos_json` (TEXT con JSON válido, revisado con `json_valid`).
- Una migración por módulo: `database/migraciones/0XX_mYY_nombre.sql`. Debe poder correrse dos veces sin error.
- Claves foráneas declaradas hacia las tablas compartidas. `estatus_id` apunta a `tbl_2_estatus`.
- Cada cambio en `tbl_2_mX_config` sube `version` en 1.
- No agregues tablas nuevas.

## 7. FORMA DE CADA MÓDULO

```
app/Modulos/M13Pbip/
├── Rutas.php          ← direcciones y permiso de cada una
├── Controlador.php    ← recibe, valida, llama a Reglas y Repositorio, responde
├── Repositorio.php    ← único lugar con SQL del módulo
├── Reglas.php         ← reglas de negocio, sin base de datos
└── vistas/  lista.php · formulario.php · detalle.php
tests/M13Pbip/  ReglasTest.php · RepositorioTest.php (SQLite en memoria)
database/migraciones/0XX_m13_pbip.sql
database/semillas/m13_pbip.sql
```

Cada acción del controlador sigue este orden:
1. `Permisos::exigir`.
2. `Csrf::verificar`, si es POST.
3. Validar los datos.
4. Aplicar las reglas.
5. Abrir la transacción y escribir.
6. `Auditoria::registrar`.
7. Redirigir o mostrar la vista.

Nombres: permisos `m13.ver`, rutas `/m13/...`, clases `App\Modulos\M13Pbip\Controlador`.

## 8. TUS MÓDULOS, EN ESTE ORDEN

Una rama de Git por módulo. Haz un módulo a la vez.

> El registro de máquinas del módulo 3 va **antes** del mantenimiento, porque las órdenes de trabajo necesitan una máquina. El 3D del módulo 3 va después.

### 8.1 Módulo 13 — PBIP / ISPS · rama `m13-pbip`
- **Un registro** es un control o un incidente de seguridad.
- **Campos nuevos:** `datos_json`.
- **`datos_json`:** `{tipo: "control"|"incidente", visita_id|null, nivel_proteccion: 1..3, descripcion, resultado: "aprobado"|"rechazado"|null}`.
- **Estados:** Abierto, Cerrado.
- **Config:** `nivel_proteccion_vigente` = 1.
- **Reglas:**
  - El nivel debe estar entre 1 y 3.
  - Un incidente cerrado no se edita.
  - Expón `Reglas::buqueAutorizado(int $visitaId): bool`, que da verdadero si la visita tiene un control aprobado. La Persona 2 la usará en el módulo 4.
- **Roles:** Oficial de seguridad y marina.

### 8.2 Módulo 3, parte 1 — Registro de máquinas (sin 3D) · rama `m03-maquinas`
- **Un registro** es una máquina.
- **Campos nuevos:** `datos_json`.
- **`datos_json`:** `{tipo: "STS"|"RTG"|"AGV", numero, horas_uso, posicion: {x, z}}`.
- **Estados:** Operativa, En mantenimiento, Fuera de servicio.
- **Config:** `velocidad_max_agv_kmh` = 20.
- **Reglas:**
  - Como máximo 4 STS, 10 RTG y 12 AGV, como en el contexto.
  - El número no se repite dentro del mismo tipo.
- **Roles:** Jefe de operaciones (todo), Mantenimiento e inspección (ver).

### 8.3 Módulo 11 — Mantenimiento · rama `m11-mantenimiento`
- **Un registro** es una orden de trabajo.
- **Campos nuevos:** `datos_json`.
- **`datos_json`:** `{maquina_id: id de tbl_2_m3_base, tipo: "preventivo"|"correctivo", descripcion, inicio, fin}`.
- **Estados:** Abierta, En curso, Cerrada.
- **Config:** `horas_entre_mantenimientos` = 250.
- **Reglas:**
  - Al abrir una orden, la máquina pasa a «En mantenimiento». Al cerrarla vuelve a «Operativa», todo en una sola transacción.
  - No hay dos órdenes abiertas para la misma máquina.
  - Hay un aviso cuando `horas_uso` pasa de `horas_entre_mantenimientos` desde el último preventivo.
- **Roles:** Mantenimiento e inspección.

### 8.4 Módulo 14 — Batimetría · rama `m14-batimetria`
- **Un registro** es una medición de profundidad.
- **Campos nuevos:** `datos_json`.
- **`datos_json`:** `{muelle: 1|2, punto, profundidad_m, fecha}`.
- **Estados:** Vigente, Reemplazada.
- **Config:** `margen_seguridad_m` = 0.5.
- **Reglas:**
  - La profundidad es mayor que 0.
  - Al registrar una nueva medición del mismo muelle y punto, la anterior queda «Reemplazada».
  - Expón `Reglas::puedeAtracar(float $caladoBuque, int $muelle): bool`, que da verdadero si la menor profundidad vigente menos el margen es mayor o igual al calado.
- **Roles:** Oficial de seguridad y marina.

### 8.5 Módulo 15 — Practicaje y remolques · rama `m15-practicaje`
- **Un registro** es un servicio de práctico y remolque para una visita.
- **Campos nuevos:** `buque_id`, `datos_json`.
- **`datos_json`:** `{visita_id, practico, remolcadores: [1..3], inicio, fin}`.
- **Estados:** Programado, Realizado, Cancelado.
- **Config:** `remolcadores_por_eslora` = `[{"hasta":150,"n":1},{"hasta":250,"n":2},{"hasta":9999,"n":3}]`.
- **Reglas:**
  - La cantidad de remolcadores corresponde a la eslora del buque.
  - Un remolcador no está en dos servicios a la misma hora.
  - No se programa si `puedeAtracar` (módulo 14) da falso.
- **Roles:** Oficial de seguridad y marina.

### 8.6 Módulo 1 — Estiba y estabilidad (3D) · rama `m01-estiba`
- **Un registro** es un plan de estiba de una visita.
- **Campos nuevos:** `buque_id`, `datos_json`.
- **`datos_json`:** `{visita_id, celdas: [{bahia, fila, nivel, contenedor_id, peso_t}]}`.
- **Estados:** Borrador, Aprobado, Cerrado.
- **Config:** `peso_max_bahia_t` = 400 y `desvio_max_centro_m` = 1.0.
- **Reglas (cálculo operativo, en `Reglas.php`):**
  - Una celda, un contenedor.
  - Ninguna bahía pasa de `peso_max_bahia_t`.
  - El centro de gravedad transversal es el promedio de las filas ponderado por el peso. Si se aleja del centro más de `desvio_max_centro_m`, el plan no se puede aprobar.
  - Un plan aprobado no se edita.
- **3D:** el buque como caja larga, con las celdas como cajas de colores según el peso. Al hacer clic en una celda se ve su contenedor y su peso. Hay un indicador del centro de gravedad.
- **API:** `GET /api/3d/buque/{planId}`.
- **Roles:** Planificador de buques.

### 8.7 Módulo 2 en 3D — Patio · rama `m02-patio-3d`
- **Solo la vista 3D.** No cambias las tablas ni las reglas del módulo 2, que son de la Persona 2.
- La vista vive en `app/Modulos/M02Patio3D/` y lee `GET /api/3d/patio`.
- Cada contenedor es una caja en su bloque, fila, columna y altura. El color depende del tipo: normal gris, Reefer azul, HAZMAT naranja y vacío blanco.
- Al hacer clic en un contenedor se ve su ficha y su historial de `tbl_2_movimientos`.
- La vista vuelve a pedir los datos cada 5 segundos.
- Tiene cámara orbital y un filtro por bloque.
- **Roles:** Planificador de patio y Jefe de operaciones.

### 8.8 Módulo 3, parte 2 — Grúas y AGVs en 3D · rama `m03-maquinas-3d`
- Grúas y AGVs como figuras simples, ubicadas según su `posicion`.
- Las animaciones salen de los últimos eventos de `tbl_2_movimientos`: un AGV va del muelle a la posición del patio.
- Las máquinas en mantenimiento se muestran en rojo y no se mueven.
- **API:** `GET /api/3d/maquinas`.
- **Escenario de demostración:** un botón «Cargar escenario» (solo para el Administrador) corre una semilla fija. Así la demo sale siempre igual.

### 8.9 Módulo 20 — Turnaround Time · rama `m20-turnaround`
- **Un registro** es una medición de tiempo.
- **Campos nuevos:** `datos_json`.
- **`datos_json`:** `{tipo: "camion"|"buque", referencia_id, inicio, fin, minutos}`.
- **Estados:** Calculada, Recalculada.
- **Config:** `meta_minutos_camion` = 45 y `meta_horas_buque` = 24.
- **Reglas:**
  - El camión se mide de `gate_entrada` a `gate_salida`, desde `tbl_2_movimientos`.
  - El buque se mide de `ata` a `atd`, desde el módulo 4.
  - Si falta el fin, no se calcula.
  - Se marca en rojo lo que pasa la meta.
- **Pantalla:** un tablero con el promedio del día y de la semana, el porcentaje dentro de la meta y gráficos SVG simples.
- **Roles:** Gerencia (ver) y Administrador.

## 9. EL 3D: QUÉ ES CADA COSA

En la pantalla y en el código, distingue siempre:

- **Simulación visual:** las animaciones de grúas y AGVs. Es aproximada y no se guarda.
- **Cálculo operativo:** las reglas de estabilidad, espacio y tiempos. Están en `Reglas.php` y tienen pruebas.
- **Gemelo conectado a datos:** las posiciones y estados que salen de la base. Deben coincidir siempre.

Pruebas del 3D:
- Las respuestas JSON de `/api/3d/...` tienen la forma correcta, se prueban con PHPUnit y exigen permiso.
- Una prueba manual documentada: con el escenario cargado, el 3D muestra los mismos contenedores que la grilla 2D.

Rendimiento: con 8 000 contenedores, usa `InstancedMesh`. Debe moverse con fluidez en una laptop común.

## 10. SEGURIDAD

- Cero SQL armado concatenando texto.
- Todo lo que se muestra pasa por `e()`, también los textos que llegan al 3D. En JavaScript usa `textContent`, nunca `innerHTML` con datos.
- Cada POST verifica CSRF. Cada ruta y cada `/api/` exige su permiso. Prueba que un rol sin permiso recibe 403.
- Al ver o editar por `id`, comprueba que el registro existe y pertenece al módulo (evita IDOR).
- JSON con `Content-Type: application/json`, sin datos de otros módulos que no hagan falta.
- No guardes secretos en el código.

## 11. PRUEBAS MÍNIMAS POR MÓDULO

- Una prueba por cada regla de la sección 8, con el caso que pasa y el que falla.
- Crear, editar, ver y anular con un rol que tiene permiso. 403 sin permiso.
- Un POST sin CSRF es rechazado.
- La migración corre dos veces sin error.
- `vendor/bin/phpunit` pasa completo, incluidas las pruebas de los demás.

## 12. LO QUE NO DEBES HACER

- Tocar `app/Nucleo/`, `app/Compartido/` o los módulos de las Personas 1 y 2.
- Cambiar las tablas o las reglas del módulo 2.
- Subir cambios directo a `main`.
- Agregar tablas nuevas.

## 13. INFORME AL TERMINAR CADA MÓDULO

1. Rama y archivos creados o cambiados.
2. Campos agregados y migración.
3. Cómo se cumple cada regla.
4. La salida **real** de `vendor/bin/phpunit`.
5. Lo que no se pudo hacer, las dudas y los pedidos a las Personas 1 y 2.

## EMPIEZA AHORA

Empieza **solo por el Módulo 13**. Antes de escribir código:
1. Revisa si la Fase 0 ya está en `main`.
2. Lee `docs/`.
3. Dame tu plan de archivos y pruebas para el Módulo 13, y tus dudas.

Espera la aprobación antes de programar.
