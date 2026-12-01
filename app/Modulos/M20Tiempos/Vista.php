<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm20/tablero': ?>
<?php $meta=$tablero['metas']; $maximo=max(1,...array_values($tablero['serie'])); ?>
<div class="page-heading">
<div>
<p class="eyebrow">REPORTES / M20</p>
<h1>Turnaround Time</h1>
<p class="muted">Tiempo transcurrido entre entrada y salida Gate, y entre llegada y zarpe de buques.</p>
</div>
<?php if(Permisos::puede('m20','crear')): ?>
<form method="post" action="/m20/sincronizar"><?= Csrf::campo() ?><button>Actualizar mediciones</button></form>
<?php endif ?>
</div>
<div class="workflow-banner"><b>Metas operativas</b>
<p>Camión: <?= (int)$meta['camion'] ?> minutos · Buque: <?= e((string)($meta['buque']/60)) ?> horas. Los intervalos sin cierre no se miden.</p>
</div>
<section><h2>Resumen</h2><div class="tat-summary"><?php foreach(['camion'=>'Camiones','buque'=>'Buques'] as $tipo=>$nombre): ?>
<?php foreach(['hoy'=>'Hoy','semana'=>'Últimos 7 días'] as $periodo=>$etiqueta): $r=$tablero['resumen'][$tipo][$periodo]; ?>
<div class="form-card">
<h3><?= e($nombre) ?> · <?= e($etiqueta) ?></h3>
<p><strong><?= (int)$r['cantidad'] ?></strong> mediciones</p>
<p>Promedio: <strong><?= $r['promedio_minutos']===null?'—':e((string)$r['promedio_minutos']).' min' ?></strong></p>
<p>Dentro de meta: <strong><?= $r['porcentaje_meta']===null?'—':e((string)$r['porcentaje_meta']).' %' ?></strong></p>
</div>
<?php endforeach ?>
<?php endforeach ?>
</div>
</section>
<section>
<h2>Mediciones cerradas por día</h2>
<div class="tat-chart"><svg viewBox="0 0 700 190" role="img" aria-label="Mediciones cerradas en los últimos siete días"><line x1="25" y1="145" x2="685" y2="145" stroke="currentColor"/><?php $i=0; foreach($tablero['serie'] as $dia=>$n): $x=48+$i*94; $alto=(int)round(110*$n/$maximo); ?>
<rect x="<?= $x ?>" y="<?= 145-$alto ?>" width="46" height="<?= $alto ?>" fill="#1877a5"/><text x="<?= $x+23 ?>" y="<?= max(18,138-$alto) ?>" text-anchor="middle"><?= (int)$n ?>
</text><text x="<?= $x+23 ?>" y="166" text-anchor="middle"><?= e(substr($dia,5)) ?></text><?php $i++; endforeach ?>
</svg></div>
</section>
<section><h2>Mediciones recientes</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>TIPO</th>
<th>REFERENCIA</th>
<th>INICIO</th>
<th>FIN</th>
<th>DURACIÓN</th>
<th>META</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): $d=$f['datos']; $excede=($d['vigente']??true)&&$d['minutos']>$meta[$d['tipo']]; ?>
<tr><td><?= e($f['codigo']) ?></td>
<td><?= e($d['tipo']==='camion'?'Camión':'Buque') ?></td>
<td>#<?= (int)$d['referencia_id'] ?></td>
<td><?= e($d['inicio']) ?></td>
<td><?= e($d['fin']) ?></td>
<td><?= (int)$d['minutos'] ?> min</td>
<td class="<?= $excede?'tat-over':'' ?>"><?= !($d['vigente']??true)?'Sin vigencia':($excede?'Excede':'Cumple') ?></td>
<td><?= e($f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="8">Aún no hay intervalos cerrados medidos.</td>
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
