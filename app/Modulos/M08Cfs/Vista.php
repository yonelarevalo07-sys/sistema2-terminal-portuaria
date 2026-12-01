<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm08/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">CARGA ESPECIAL / M08</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['numero']) ?> · <?= e(ucfirst($fila['datos']['tipo'])) ?></p>
</div>
<a class="button-outline" href="/m08">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Estado: <?= e($fila['estado']) ?></h2>
<?php if($fila['estado']!=='Terminada' && Permisos::puede('m08','editar')): ?>
<form method="post" action="/m08/<?= (int)$fila['id'] ?>/avanzar"><?= Csrf::campo() ?><button><?= $fila['estado']==='Pendiente'?'Iniciar orden':'Terminar orden' ?></button></form>
<?php endif ?>
</section>
<section>
<h2>Bultos</h2>
<div class="scroll">
<table>
<thead>
<tr>
<th>DESCRIPCIÓN</th>
<th>CANTIDAD</th>
<th>PESO POR BULTO</th>
</tr>
</thead>
<tbody><?php foreach($fila['datos']['bultos'] as $b): ?>
<tr>
<td><?= e($b['descripcion']) ?></td>
<td><?= (int)$b['cantidad'] ?></td>
<td><?= e($b['peso_kg']) ?> kg</td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
</section>
<?php break;

    case 'm08/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">CARGA ESPECIAL / M08</p><h1>CFS</h1><p class="muted">Órdenes de llenado y vaciado con control de capacidad del almacén.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="operations-stats">
<article><span>Bultos en almacén</span><strong><?= (int)$capacidad['actual'] ?></strong><small>Capacidad máxima: <?= (int)$capacidad['maximo'] ?></small></article>
</div>
<div class="workflow-banner"><b>Orden secuencial</b><p>Una orden pasa de Pendiente a En proceso y luego a Terminada. El vaciado aumenta el stock de bultos; el llenado lo reduce.</p></div>
<?php if(Permisos::puede('m08','crear')): ?>
<section class="form-card">
<h2>Nueva orden CFS</h2>
<form method="post" action="/m08"><?= Csrf::campo() ?>
<div class="grid-form"><label>Contenedor<select name="contenedor_id" required>
<option value="">Seleccione</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Tipo<select name="tipo"><option value="vaciado">Vaciado</option><option value="llenado">Llenado</option></select></label></div><h3>Bultos</h3><div id="cfs-bultos"><div class="grid-form cfs-bulto"><label>Descripción<input name="bultos[0][descripcion]" maxlength="160" required></label><label>Cantidad<input name="bultos[0][cantidad]" type="number" min="1" max="5000" required></label><label>Peso por bulto (kg)<input name="bultos[0][peso_kg]" type="number" min="0.001" max="100000" step="0.001" required></label></div></div><div class="form-actions"><button type="button" id="cfs-agregar">Agregar tipo de bulto</button><button>Crear orden</button></div></form></section><script src="/assets/js/cfs.js" defer></script><?php endif ?>
<section><h2>Órdenes</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>CONTENEDOR</th>
<th>TIPO</th>
<th>BULTOS</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m08/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['numero']) ?></td>
<td><?= e(ucfirst($f['datos']['tipo'])) ?></td>
<td><?= array_sum(array_column($f['datos']['bultos'],'cantidad')) ?></td>
<td><?= e($f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay órdenes CFS.</td>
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
