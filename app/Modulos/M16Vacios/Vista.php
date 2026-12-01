<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm16/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">OPERACIONES / M16</p>
<h1><?= e($fila['numero']) ?></h1>
<p class="muted">Registro <?= e($fila['codigo']) ?> de contenedor vacío.</p>
</div>
<a class="button-outline" href="/m16">Volver al stock</a></div>
<section>
<h2>Estado del vacío</h2>
<dl>
<dt>Naviera</dt>
<dd><?= e($fila['naviera']) ?></dd>
<dt>Estado</dt>
<dd><?= e($fila['estado']) ?></dd>
<dt>Condición</dt>
<dd><?= $fila['datos']['condicion']==='apto'?'Apto':'No apto' ?></dd>
<dt>Ingreso al stock</dt>
<dd><?= e($fila['datos']['fecha_ingreso']) ?></dd>
<dt>Entrega de stock</dt>
<dd><?= e($fila['datos']['fecha_entrega']??'Pendiente') ?></dd>
<dt>Estadía</dt>
<dd><?= e($fila['datos']['estadia_id']) ?></dd>
</dl>
</section>
<?php if($fila['estado']==='En stock' && Permisos::puede('m16','editar')): ?>
<section class="form-card">
<h2>Actualizar condición</h2>
<form method="post" action="/m16/<?= (int)$fila['id'] ?>/condicion"><?= Csrf::campo() ?><label>Condición<select name="condicion">
<option value="apto" <?= $fila['datos']['condicion']==='apto'?'selected':'' ?>>Apto</option>
<option value="no_apto" <?= $fila['datos']['condicion']==='no_apto'?'selected':'' ?>>No apto</option>
</select></label><button>Guardar</button></form>
<?php if($fila['datos']['condicion']==='apto'): ?>
<form method="post" action="/m16/<?= (int)$fila['id'] ?>/entregar"><?= Csrf::campo() ?><button>Entregar vacío</button></form><?php endif ?>
</section><?php endif ?>
<?php break;

    case 'm16/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">OPERACIONES / M16</p><h1>Contenedores vacíos</h1><p class="muted">Stock por naviera y entregas de vacíos presentes en la terminal.</p></div></div>
<div class="workflow-banner"><b>La entrega prepara la salida</b><p>Entregar retira el vacío del stock. La salida física se registra después en Gate, con sus controles habituales.</p></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section><h2>Stock por naviera</h2><div class="scroll"><table><thead><tr><th>NAVIERA</th>
<th>EN STOCK</th>
<th>MÍNIMO</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($stock as $f): ?>
<tr><td><?= e($f['nombre']) ?></td>
<td><?= (int)$f['stock'] ?></td>
<td><?= (int)$f['minimo'] ?></td>
<td><span class="<?= $f['alerta']?'neutral-badge':'tag' ?>"><?= $f['alerta']?'Bajo mínimo':'Suficiente' ?></span></td>
</tr><?php endforeach ?>
</tbody>
</table>
</div>
</section>
<?php if(Permisos::puede('m16','crear')): ?>
<section class="form-card">
<h2>Ingresar vacío al stock</h2>
<form method="post" action="/m16"><?= Csrf::campo() ?>
<div class="grid-form"><label>Contenedor<select name="contenedor_id" required>
<option value="">Seleccione</option>
<?php foreach($disponibles as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Condición<select name="condicion"><option value="apto">Apto</option>
<option value="no_apto">No apto</option>
</select></label></div>
<button>Guardar en stock</button></form>
</section><?php endif ?>
<section><h2>Registro de vacíos</h2><div class="scroll"><table><thead><tr><th>CONTENEDOR</th>
<th>NAVIERA</th>
<th>CONDICIÓN</th>
<th>ESTADO</th>
<th>INGRESO</th>
<th>ENTREGA</th>
<th>ACCIÓN</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m16/<?= (int)$f['id'] ?>"><?= e($f['numero']) ?></a></td>
<td><?= e($f['naviera']) ?></td>
<td><?= $f['datos']['condicion']==='apto'?'Apto':'No apto' ?></td>
<td><span class="neutral-badge"><?= e($f['estado']) ?></span></td>
<td><?= e($f['datos']['fecha_ingreso']) ?></td>
<td><?= e($f['datos']['fecha_entrega']??'—') ?></td>
<td><?php if($f['estado']==='En stock' && Permisos::puede('m16','editar')): ?>
<form method="post" action="/m16/<?= (int)$f['id'] ?>/condicion"><?= Csrf::campo() ?><label>Actualizar condición<select name="condicion">
<option value="apto" <?= $f['datos']['condicion']==='apto'?'selected':'' ?>>Apto</option>
<option value="no_apto" <?= $f['datos']['condicion']==='no_apto'?'selected':'' ?>>No apto</option>
</select></label><button>Guardar</button></form>
<?php if($f['datos']['condicion']==='apto'): ?>
<form method="post" action="/m16/<?= (int)$f['id'] ?>/entregar"><?= Csrf::campo() ?><button>Entregar</button></form><?php endif ?>
<?php endif ?>
</td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="7">No hay vacíos registrados.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
<nav class="pagination"><?php if($pagina>1): ?>
<a href="?pagina=<?= $pagina-1 ?>">Anterior</a><?php endif ?>
<span>Página <?= $pagina ?></span><?php if($siguiente): ?>
<a href="?pagina=<?= $pagina+1 ?>">Siguiente</a><?php endif ?>
</nav>
</section>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
