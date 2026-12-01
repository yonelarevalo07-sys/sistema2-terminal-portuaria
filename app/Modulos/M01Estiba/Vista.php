<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm01/detalle': ?>
<?php $d=$plan['datos']; $rev=(int)($d['revision']??0); $puedeRehacer=in_array($visita['estado'],['Programada','Atracada'],true); $editable=$plan['estado']==='Borrador'&&$puedeRehacer&&Permisos::puede('m01','editar'); ?>
<div class="page-heading">
<div>
<p class="eyebrow">GEMELO 3D / PLAN DE ESTIBA</p>
<h1><?= e($plan['buque']) ?></h1>
<p class="muted"><?= e($plan['codigo']) ?> · Visita <?= e($visita['codigo']) ?> (<?= e($visita['estado']) ?>) · <?= e($plan['descripcion']) ?></p>
</div>
<span class="neutral-badge"><?= e($plan['estado']) ?></span></div>
<p><a href="/m01">Volver a planes</a></p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if($asignados): ?><p class="notice" role="status"><?= (int)$asignados ?> contenedores asignados al buque correctamente.</p><?php endif ?>
<section class="workflow-banner" aria-labelledby="referencia-estabilidad">
<h2 id="referencia-estabilidad"><?= e($evaluacion['referencia']['etiqueta']) ?></h2>
<p><?= e($evaluacion['aviso']) ?></p>
</section>
<div class="operations-stats stowage-stats">
<article><span>Peso total</span><strong><?= e($n($estabilidad['peso_total_t'])) ?> t</strong><small><?= count($celdas) ?> contenedores · <?= (int)$limites['bahias'] ?> bahías × <?= (int)$limites['filas'] ?> filas × <?= (int)$limites['niveles'] ?> niveles</small></article>
<article class="<?= $estabilidad['dentro_limite']?'':'is-alert' ?>"><span>Centro de gravedad transversal</span><strong><?= e($n(abs($estabilidad['cg_transversal_m']))) ?> m <?= e($estabilidad['lado']==='eje'?'en el eje':'a '.$estabilidad['lado']) ?>
</strong><small>Máximo permitido: <?= e($n($limites['desvio_max_centro_m'])) ?> m · <?= $estabilidad['dentro_limite']?'Dentro del límite':'Fuera del límite' ?>
</small></article>
<article class="<?= $estabilidad['bahias_excedidas']?'is-alert':'' ?>"><span>Bahías sobre el máximo</span><strong><?= $estabilidad['bahias_excedidas']?e(implode(', ',$estabilidad['bahias_excedidas'])):'Ninguna' ?>
</strong><small>Máximo por bahía: <?= e($n($limites['peso_max_bahia_t'])) ?> t</small></article>
</div>
<?php if($evaluacion['comparar']): $actual=$evaluacion['actual']['estabilidad']; $limActual=$evaluacion['actual']['limites']; ?>
<details class="stability-comparison"><summary>Recálculo con configuración actual</summary>
<p class="muted">Evaluación de referencia para los límites vigentes. Este recálculo no cambia el estado del plan ni su aprobación guardada.</p>
<dl class="record-detail">
<dt>Centro de gravedad transversal actual</dt>
<dd><?= e($n($actual['cg_transversal_m'])) ?> m · límite <?= e($n($limActual['desvio_max_centro_m'])) ?> m · <?= $actual['dentro_limite']?'Dentro del límite':'Fuera del límite' ?></dd>
<dt>Bahías sobre el máximo actual</dt><dd><?= $actual['bahias_excedidas']?e(implode(', ',$actual['bahias_excedidas'])):'Ninguna' ?> · máximo <?= e($n($limActual['peso_max_bahia_t'])) ?> t</dd>
<dt>Geometría actual</dt>
<dd><?= (int)$limActual['bahias'] ?> bahías × <?= (int)$limActual['filas'] ?> filas × <?= (int)$limActual['niveles'] ?> niveles · eslora <?= e($n($evaluacion['actual']['eslora_m'])) ?> m</dd>
</dl>
<?php if($evaluacion['actual']['motivos']): ?>
<p><b>Pendientes frente a la configuración actual:</b></p>
<ul class="check-list"><?php foreach($evaluacion['actual']['motivos'] as $motivo): ?>
<li><?= e($motivo) ?></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Las celdas cumplen las reglas de estabilidad actuales.</p>
<?php endif ?>
</details>
<?php endif ?>
<section class="viewer-section">
<div class="section-heading">
<div>
<p class="eyebrow">VISTA 3D DEL BUQUE</p>
<h2>Modelo del buque</h2>
</div>
<span class="muted viewer-note">Usa Mover y arrastra para desplazarte. Doble clic para cambiar el punto de giro.</span></div>
<div class="viewer-layout">
<div class="viewer-3d" id="buque-3d" data-api="/api/3d/buque/<?= (int)$plan['id'] ?>" role="region" aria-label="Modelo 3D del plan de estiba <?= e($plan['codigo']) ?>">
<p class="viewer-fallback">Cargando modelo 3D…</p>
</div>
<aside class="viewer-panel" aria-live="polite"><h3>Celda seleccionada</h3><dl class="record-detail" id="buque-ficha"><dt>Estado</dt><dd>Seleccione una celda en el modelo.</dd></dl>
<h3>Indicador de estabilidad</h3>
<div class="cg-gauge" id="cg-gauge" data-cg="<?= e((string)$estabilidad['cg_transversal_m']) ?>" data-max="<?= e((string)$limites['desvio_max_centro_m']) ?>" data-semiancho="<?= e((string)($limites['filas']*$limites['ancho_fila_m']/2)) ?>"><span class="cg-scale"><i class="cg-limit"></i><b class="cg-marker"></b></span><small><span>Babor</span><span>Eje</span><span>Estribor</span></small></div>
<div class="weight-legend"><span><i class="w1"></i>&lt; 10 t</span><span><i class="w2"></i>10–20 t</span><span><i class="w3"></i>20–28 t</span><span><i class="w4"></i>&gt; 28 t</span></div>
</aside>
</div>
<p class="registry-footnote">Selecciona un contenedor para consultar su peso, origen y posición. Activa «Plano» para mostrar las bahías y el centro de gravedad de este plan.</p>
</section>
<section><h2>Peso por bahía</h2><div class="bay-bars"><?php for($b=1;$b<=$limites['bahias'];$b++): $t=$estabilidad['pesos_bahia'][$b]??0; $pct=min(100,$t/$limites['peso_max_bahia_t']*100); ?>
<div class="bay-bar <?= $t>$limites['peso_max_bahia_t']?'is-alert':'' ?>"><span>B<?= sprintf('%02d',$b) ?></span><i data-p="<?= e((string)round($pct)) ?>"></i><b><?= e($n($t)) ?> t</b></div>
<?php endfor ?>
</div>
</section>
<?php if($plan['estado']==='Borrador'): ?>
<section class="form-card"><h2>Aprobación</h2><?php if($motivos): ?>
<p class="muted">Pendiente para aprobar:</p><ul class="check-list"><?php foreach($motivos as $m): ?>
<li><?= e($m) ?></li><?php endforeach ?>
</ul><?php else: ?>
<p>El plan cumple el peso por bahía, la estabilidad transversal y cubre toda la carga de salida: cargas nuevas y contenedores en tránsito.</p><?php endif ?>
<?php if($editable): ?>
<form method="post" action="/m01/<?= (int)$plan['id'] ?>/aprobar"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $rev ?>"><button <?= $motivos?'disabled':'' ?>>Aprobar plan</button></form>
<?php endif ?>
</section>
<?php endif ?>
<?php if($plan['estado']==='Aprobado'): ?>
<section class="form-card"><h2>Plan aprobado</h2><p>Aprobado el <?= e($d['aprobado_en']??'') ?>. Es inmutable. <?php if($puedeRehacer): ?>
Antes de comenzar las operaciones, puede cerrarlo con un motivo y crear otro plan.<?php elseif($visita['estado']==='Operando'): ?>
La visita está Operando: el plan se conserva hasta el zarpe y no se puede cerrar manualmente.<?php endif ?>
 Mientras esté aprobado, M04 no permite cambios que dejen incompleta su carga de salida.</p></section><?php endif ?>
<?php if($plan['estado']==='Cerrado'): ?><section class="form-card"><h2>Plan cerrado</h2><p><?= e($d['motivo_cierre']??'') ?> (<?= e($d['cerrado_en']??'') ?>)</p></section><?php endif ?>
<?php if($editable): ?>
<section class="form-card" id="asignacion-multiple">
<h2>Asignar varios contenedores al buque</h2>
<p class="muted">Selecciona hasta 200 contenedores de esta visita y escribe el peso de cada uno. Se distribuyen automáticamente en celdas libres con soporte, buscando equilibrio entre babor y estribor. El lote se guarda completo si cumple peso y estabilidad.</p>
<?php if($pendientes): ?>
<form method="post" action="/m01/<?= (int)$plan['id'] ?>/asignar-varios">
<?= Csrf::campo() ?>
<input type="hidden" name="revision" value="<?= $rev ?>">
<label>Contenedores<select name="contenedores[]" multiple size="8" required aria-describedby="ayuda-lote-estiba">
<?php foreach($pendientes as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero'].' · '.$c['tamano'].'′ · '.($c['origen']==='carga'?'Carga':'Tránsito')) ?></option>
<?php endforeach ?>
</select></label>
<p class="muted" id="ayuda-lote-estiba">Usa Ctrl para elegir varias unidades o Mayús para un rango. El peso indicado se aplica a todos los seleccionados. Para pesos distintos, realiza lotes separados o usa la asignación individual.</p>
<label>Peso de cada contenedor (t)<input name="peso_t" inputmode="decimal" pattern="\d{1,3}([.,]\d{1,3})?" required></label>
<button>Asignar seleccionados al buque</button>
</form>
<?php else: ?>
<p class="muted">No quedan contenedores elegibles pendientes. Agrega las cargas o tránsitos de la visita en Operaciones de buque.</p>
<?php endif ?>
</section>
<section class="form-card"><h2>Asignar contenedor a celda</h2><?php if(!$pendientes): ?>
<p class="muted">No quedan contenedores de la visita sin celda. Agregue cargas en la secuencia M04 o tránsitos en el manifiesto.</p><?php else: ?>
<form method="post" action="/m01/<?= (int)$plan['id'] ?>/asignar"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $rev ?>">
<div class="grid-form"><label>Contenedor<select name="contenedor_id" required><?php foreach($pendientes as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero'].' · '.$c['tamano'].'′ · '.($c['origen']==='carga'?'Carga':'Tránsito')) ?></option><?php endforeach ?>
</select></label><label>Bahía<input name="bahia" type="number" min="1" max="<?= (int)$limites['bahias'] ?>" required></label><label>Fila<input name="fila" type="number" min="1" max="<?= (int)$limites['filas'] ?>" required></label><label>Nivel<input name="nivel" type="number" min="1" max="<?= (int)$limites['niveles'] ?>" value="1" required></label><label>Peso (t)<input name="peso_t" inputmode="decimal" pattern="\d{1,3}([.,]\d{1,3})?" required></label></div>
<button>Asignar</button></form>
<?php endif ?>
</section><?php endif ?>
<section><h2>Celdas asignadas</h2><div class="scroll"><table><thead><tr><th>BAHÍA</th>
<th>FILA</th>
<th>NIVEL</th>
<th>CONTENEDOR</th>
<th>ORIGEN</th>
<th>PESO</th><?php if($editable): ?>
<th>ACCIÓN</th><?php endif ?>
</tr>
</thead>
<tbody><?php foreach($celdas as $c): ?>
<tr><td><?= (int)$c['bahia'] ?></td>
<td><?= (int)$c['fila'] ?></td>
<td><?= (int)$c['nivel'] ?></td>
<td><?= e($c['numero']) ?></td>
<td><?= e(['carga'=>'Carga','transito'=>'Tránsito'][$c['origen']]??'Fuera de la visita') ?></td>
<td><?= e($n($c['peso_t'])) ?> t</td><?php if($editable): ?>
<td>
<form method="post" action="/m01/<?= (int)$plan['id'] ?>/retirar"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $rev ?>"><input type="hidden" name="bahia" value="<?= (int)$c['bahia'] ?>"><input type="hidden" name="fila" value="<?= (int)$c['fila'] ?>"><input type="hidden" name="nivel" value="<?= (int)$c['nivel'] ?>"><button class="button-outline">Retirar</button></form>
</td>
<?php endif ?>
</tr><?php endforeach ?>
<?php if(!$celdas): ?>
<tr><td colspan="<?= $editable?7:6 ?>">Sin celdas asignadas.</td></tr><?php endif ?>
</tbody>
</table>
</div>
</section>
<?php if($plan['estado']!=='Cerrado'&&$puedeRehacer&&Permisos::puede('m01','editar')): ?>
<section class="form-card">
<h2>Cerrar plan</h2>
<p class="muted">Puede descartarlo o rehacerlo antes de operar. Al zarpar o cancelar la visita, el plan activo se cierra automáticamente.</p>
<form method="post" action="/m01/<?= (int)$plan['id'] ?>/cerrar"><?= Csrf::campo() ?><label>Motivo<input name="motivo" minlength="5" maxlength="500" required></label><button class="button-outline">Cerrar plan</button></form>
</section><?php endif ?>
<?php require dirname(__DIR__, 2).'/vistas/fragmentos/auditoria.php'; ?>
<script type="module" src="/assets/js/buque3d.js?v=20261123-camara"></script>
<?php break;

    case 'm01/lista': ?>
<?php ?>
<div class="page-intro module-intro">
<div>
<p class="eyebrow">GEMELO 3D / PLANIFICACIÓN DE BUQUES</p>
<h1>Estiba y estabilidad</h1>
<p class="lead">Planes de estiba por visita, con peso por bahía y centro de gravedad transversal.</p>
</div>
<span class="module-code">MÓDULO 01</span></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Plan aprobado obligatorio antes de operar</b>
<p>El plan representa la carga que queda a bordo al zarpar: las cargas de la secuencia M04 y los contenedores en tránsito del manifiesto que no se descargan en esta escala. Peso máximo por bahía: <?= e($n($limites['peso_max_bahia_t'])) ?> t. Desvío transversal máximo: <?= e($n($limites['desvio_max_centro_m'])) ?> m.</p>
</div>
<div class="grid-form">
<?php if(Permisos::puede('m01','crear')): ?>
<section class="form-card">
<h2>Nuevo plan de estiba</h2>
<form method="post" action="/m01"><?= Csrf::campo() ?><label>Visita<select name="visita_id" required>
<option value="">Seleccione</option>
<?php foreach($visitas as $v): ?>
<option value="<?= (int)$v['id'] ?>"><?= e($v['codigo'].' · '.$v['buque'].' · '.$v['estado']) ?></option><?php endforeach ?>
</select></label><label>Descripción<input name="descripcion" minlength="3" maxlength="500" required placeholder="Plan de salida"></label><button>Crear plan</button></form><?php if(!$visitas): ?>
<p class="muted">No hay visitas Programadas o Atracadas.</p><?php endif ?>
</section><?php endif ?>
<section class="form-card">
<h2>Configuración</h2>
<table>
<thead>
<tr>
<th>PARÁMETRO</th>
<th>VALOR</th>
<th>VERSIÓN</th>
</tr>
</thead>
<tbody><?php foreach($config as $c): ?>
<tr>
<td><?= e($c['parametro']) ?></td>
<td><?= e($c['valor']) ?></td>
<td><?= (int)$c['version'] ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
<?php if(Permisos::puede('m01','editar')): ?>
<form method="post" action="/m01/configuracion" class="inline-form"><?= Csrf::campo() ?><label>Parámetro<select name="parametro"><option>peso_max_bahia_t</option>
<option>desvio_max_centro_m</option>
<option>peso_max_contenedor_t</option>
</select></label><label>Valor<input name="valor" required maxlength="10"></label><button class="button-outline">Guardar</button></form><?php endif ?>
</section>
</div>
<section><div class="section-heading"><div><p class="eyebrow">REGISTROS</p><h2>Planes de estiba</h2></div>
<form method="get" action="/m01" class="yard-filters"><label>Estado<select name="estado"><option value="">Todos</option><?php foreach(['Borrador','Aprobado','Cerrado'] as $op): ?>
<option <?= $estado===$op?'selected':'' ?>><?= $op ?></option><?php endforeach ?>
</select></label><button class="button-outline">Filtrar</button></form>
</div>
<div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>BUQUE</th>
<th>DESCRIPCIÓN</th>
<th>CELDAS</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m01/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['buque']) ?></td>
<td><?= e($f['descripcion']) ?></td>
<td><?= count($f['datos']['celdas']) ?></td>
<td><span class="neutral-badge"><?= e($f['estado']) ?></span></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">Todavía no hay planes de estiba.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
<nav class="pagination"><?php if($pagina>1): ?>
<a href="?pagina=<?= $pagina-1 ?>&amp;estado=<?= e($estado) ?>">Anterior</a><?php endif ?>
<span>Página <?= $pagina ?></span><?php if($siguiente): ?>
<a href="?pagina=<?= $pagina+1 ?>&amp;estado=<?= e($estado) ?>">Siguiente</a><?php endif ?>
</nav>
</section>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
