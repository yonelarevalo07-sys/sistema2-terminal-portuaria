<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm11/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">MAQUINARIA / M11</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['maquina']) ?> · <?= e(ucfirst($fila['datos']['tipo'])) ?></p>
</div>
<a class="button-outline" href="/m11">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Estado: <?= e($fila['estado']) ?></h2>
<p><?= e($fila['datos']['descripcion']) ?></p>
<dl>
<dt>Apertura</dt>
<dd><?= e($fila['datos']['abierta_en']) ?></dd>
<dt>Inicio</dt>
<dd><?= e($fila['datos']['inicio']??'Pendiente') ?></dd>
<dt>Fin</dt>
<dd><?= e($fila['datos']['fin']??'Pendiente') ?></dd>
</dl>
<?php if($fila['estado']!=='Cerrada' && Permisos::puede('m11','editar')): ?>
<form method="post" action="/m11/<?= (int)$fila['id'] ?>/avanzar"><?= Csrf::campo() ?><button><?= $fila['estado']==='Abierta'?'Iniciar trabajo':'Cerrar orden' ?></button></form><?php endif ?>
</section>
<?php break;

    case 'm11/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">MAQUINARIA / M11</p><h1>Mantenimiento</h1><p class="muted">Órdenes de trabajo y horas desde el último servicio preventivo.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Máquinas disponibles</b><p>Al abrir una orden, la máquina pasa a En mantenimiento. Al cerrar la orden, vuelve a Operativa.</p></div>
<section><h2>Estado preventivo</h2><div class="scroll"><table><thead><tr><th>MÁQUINA</th>
<th>ESTADO</th>
<th>HORAS DESDE PREVENTIVO</th>
<th>LÍMITE</th>
<th>AVISO</th>
</tr>
</thead>
<tbody><?php foreach($maquinas as $m): $a=$avisos[$m['id']]; ?>
<tr><td><a href="/m03/<?= (int)$m['id'] ?>"><?= e($m['codigo']) ?></a></td>
<td><?= e($m['estado']) ?></td>
<td><?= e($a['horas_desde_preventivo']) ?></td>
<td><?= (int)$a['limite'] ?></td>
<td><?= $a['vencido']?'Preventivo vencido':'Al día' ?></td>
</tr><?php endforeach ?>
<?php if(!$maquinas): ?>
<tr><td colspan="5">No hay máquinas registradas.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
</section>
<?php if(Permisos::puede('m11','crear')): ?>
<section class="form-card">
<h2>Abrir orden</h2>
<form method="post" action="/m11"><?= Csrf::campo() ?>
<div class="grid-form"><label>Máquina<select name="maquina_id" required>
<option value="">Seleccione</option>
<?php foreach($maquinas as $m): if($m['estado']==='En mantenimiento')continue; ?>
<option value="<?= (int)$m['id'] ?>"><?= e($m['codigo']) ?> · <?= e($m['estado']) ?></option><?php endforeach ?>
</select></label><label>Tipo<select name="tipo"><option value="preventivo">Preventivo</option><option value="correctivo">Correctivo</option></select></label></div><label>Trabajo a realizar<textarea name="descripcion" minlength="5" maxlength="1000" required></textarea></label><button>Abrir orden</button></form></section><?php endif ?>
<section><h2>Órdenes de trabajo</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>MÁQUINA</th>
<th>TIPO</th>
<th>ESTADO</th>
<th>CREADA</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m11/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['maquina']) ?></td>
<td><?= e(ucfirst($f['datos']['tipo'])) ?></td>
<td><?= e($f['estado']) ?></td>
<td><?= e($f['created_at']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay órdenes registradas.</td>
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
