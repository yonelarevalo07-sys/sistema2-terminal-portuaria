# Separación Modelo – Vista – Controlador: módulo M02 Patio

Cada módulo de `app/Modulos` tiene exactamente tres archivos: `Controlador.php`, `Modelo.php` y `Vista.php`. Este documento lo muestra con el módulo M02 Patio, que gestiona las 8.000 posiciones del patio de contenedores (bloques A-H, 20 filas, 10 columnas y 5 alturas).

| Parte | Archivo | Qué hace | Qué **no** hace |
| --- | --- | --- | --- |
| **Controlador** | `app/Modulos/M02Patio/Controlador.php` | Declara sus rutas en `rutas()`. Recibe la petición, comprueba permisos y CSRF, valida la entrada, llama al modelo y elige la pantalla. | No escribe SQL ni HTML. |
| **Modelo** | `app/Modulos/M02Patio/Modelo.php` | Clase `Modelo`: consulta y guarda en la base (SQLite con PDO y consultas preparadas). Clase `Reglas`: reglas del negocio que no dependen de la base, como el apilamiento con soporte. | No genera HTML ni lee `$_GET` o `$_POST`. |
| **Vista** | `app/Modulos/M02Patio/Vista.php` | Dibuja cada pantalla del módulo (`m02/grilla` y `m02/detalle`) con los datos que recibe del controlador. Escapa los textos con `e()`. | No consulta la base ni llama al modelo. |

## Recorrido de una petición: ver la grilla del patio

```
Navegador  GET /m02?bloque=B&altura=1
   │
   ▼
Controlador::rutas() ──► Controlador::grilla()          (CONTROLADOR)
                            │ 1. Permisos::exigir('m02','ver')
                            │ 2. Valida bloque y altura
                            │ 3. Pide los datos al modelo ──► Modelo::grilla()    (MODELO)
                            │                              ──► Modelo::resumen()
                            │                              ◄── arreglos de datos
                            │ 4. Vista::mostrar('m02/grilla', datos)
                            ▼
                         Vista.php, pantalla 'm02/grilla'  (VISTA)
                            │ dibuja la tabla 20 × 10 con colores por estado
                            ▼
                         HTML al navegador
```

### 1. Rutas: qué URL atiende cada método del controlador

`app/Modulos/M02Patio/Controlador.php`, método `rutas()`

```php
['GET','/m02',[Controlador::class,'grilla'],'m02.ver'],
['GET','/m02/posicion/{id}',[Controlador::class,'detalle'],'m02.ver'],
['POST','/m02/posicion/{id}/asignar',[Controlador::class,'asignar'],'m02.crear'],
```

El enrutador del núcleo (`app/Nucleo/Enrutador.php`) busca el `Controlador.php` de cada módulo y registra lo que devuelve `rutas()`.

### 2. Controlador: coordina y no accede a los datos directamente

`app/Modulos/M02Patio/Controlador.php`, método `grilla()`

```php
Permisos::exigir('m02', 'ver');
$d = ['bloque' => $_GET['bloque'] ?? 'A', 'altura' => $_GET['altura'] ?? '1'];
// ... valida la entrada ...
foreach (Modelo::grilla($d['bloque'], (int) $d['altura']) as $f) { ... }   // pide datos al MODELO
Vista::mostrar('m02/grilla', [                                           // entrega datos a la VISTA
    'celdas'  => $celdas,
    'resumen' => Modelo::resumen(),
    ...
]);
```

### 3. Modelo: datos y reglas

`app/Modulos/M02Patio/Modelo.php`, clase `Modelo`, método `grilla()`

```php
$s = Db::conexion()->prepare("SELECT p.*, e.nombre AS estado, c.numero, ...
        FROM tbl_2_m2_base p JOIN tbl_2_estatus e ... WHERE ... bloque = ? AND altura = ?");
$s->execute([$bloque, $altura]);
```

El mismo archivo, clase `Reglas`: reglas del negocio que no dependen de la base

```php
public static function puedeApilar(int $altura, int $maxima, bool $soporte): bool
{
    return $altura >= 1 && $altura <= $maxima && ($altura === 1 || $soporte);
}
```

Las operaciones que modifican datos (`asignar`, `mover`, `liberar` y `bloquear`) también están en `Modelo`. Se ejecutan dentro de `Db::transaccion(...)` y registran auditoría y movimientos.

### 4. Vista: solo presentación

`app/Modulos/M02Patio/Vista.php`, pantalla `case 'm02/grilla'`

```php
<h2>Bloque <?= e($bloque) ?> · Altura <?= $altura ?></h2>
...
<?php for($fila=1;$fila<=20;$fila++): ?>
  <tr> ... <a class="yard-cell <?= e($tipo) ?>" href="/m02/posicion/<?= e((string)$p['id']) ?>"> ...
<?php endfor ?>
```

La vista solo usa las variables que le envía el controlador: `$bloque`, `$altura`, `$celdas`, `$resumen`, `$maxima` y `$error`. `Vista::mostrar()` del núcleo (`app/Nucleo/Vista.php`) busca el `Vista.php` del módulo, elige la pantalla y la inserta en el marco común de la web (`app/vistas/marco.php`).

## Cómo comprobarlo

1. Abrir los tres archivos de `app/Modulos/M02Patio`.
2. Buscar SQL en `Controlador.php`: no aparece ningún `SELECT`, `INSERT`, `UPDATE` ni `Db::`.
3. Buscar en `Vista.php`: no aparece ningún `Db::`, `Modelo::` ni `Reglas::`. Lo mismo vale para la `Vista.php` de los 25 módulos.
4. Ejecutar la demo y entrar a **Patio** (`/m02`): se ve la grilla generada por este recorrido.
