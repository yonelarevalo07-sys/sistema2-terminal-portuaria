<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm14/lista': ?>
<?php $v=fn($k,$d='')=>is_scalar($_POST[$k]??null)?(string)$_POST[$k]:$d; ?>
<div class="page-heading">
<div>
<p class="eyebrow">SEGURIDAD MARÍTIMA / M14</p>
<h1>Batimetría de muelles</h1>
<p class="muted">Profundidades medidas para decidir el atraque de cada buque.</p>
</div>
<span class="neutral-badge">Margen inicial: 0,5 m</span></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="operations-stats marine-depths"><?php foreach($capacidades as $muelle=>$cap): ?>
<article><span>Muelle <?= $muelle ?> · calado máximo calculado</span><strong><?= $cap===null?'Sin mediciones':e(number_format($cap,2,',','')).' m' ?>
</strong><small>Menor profundidad vigente menos margen de seguridad</small></article>
<?php endforeach ?>
</div>
<div class="workflow-banner"><b>La medición más restrictiva protege el atraque</b>
<p>Una nueva lectura del mismo muelle y punto reemplaza la anterior y conserva su historial. Sin profundidad vigente suficiente, el atraque se bloquea.</p>
</div>
<?php if(Permisos::puede('m14','crear')): ?>
<section class="form-card">
<h2>Registrar medición</h2>
<form method="post" action="/m14/guardar"><?= Csrf::campo() ?>
<div class="grid-form"><label>Muelle<select name="muelle">
<option value="1">Muelle 1</option>
<option value="2" <?= $v('muelle')==='2'?'selected':'' ?>>Muelle 2</option>
</select></label><label>Punto de medición<input name="punto" required maxlength="60" placeholder="Ej. P-01" value="<?= e($v('punto')) ?>"></label><label>Profundidad en metros<input name="profundidad_m" type="number" step="0.001" min="0.001" max="100" required value="<?= e($v('profundidad_m')) ?>"></label><label>Fecha de medición<input name="fecha" type="date" required value="<?= e($v('fecha',(new DateTimeImmutable('now',new DateTimeZone('America/Lima')))->format('Y-m-d'))) ?>"></label></div>
<button>Guardar medición</button></form>
</section>
<?php endif ?>
<section><h2>Historial de mediciones</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>MUELLE / PUNTO</th>
<th>PROFUNDIDAD</th>
<th>FECHA</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><?= e($f['codigo']) ?></td>
<td>Muelle <?= (int)$f['datos']['muelle'] ?> · <?= e($f['datos']['punto']) ?></td>
<td><?= e(number_format($f['datos']['profundidad_m'],3,',','')) ?> m</td>
<td><?= e($f['datos']['fecha']) ?></td>
<td><span class="<?= $f['estado']==='Vigente'?'tag':'neutral-badge' ?>"><?= e($f['estado']) ?></span></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay mediciones registradas.</td>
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
