<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm02/detalle': ?>
<?php $d=$fila['datos']; ?>
<p class="eyebrow">PATIO / POSICIÓN</p>
<div class="page-intro">
<div>
<h1><?= e($fila['codigo']) ?></h1>
<p class="lead">Bloque <?= e($d['bloque']) ?> · Fila <?= $d['fila'] ?> · Columna <?= $d['columna'] ?> · Altura <?= $d['altura'] ?></p>
</div>
<span class="<?= $fila['estado']==='Ocupada'?'tag':'neutral-badge' ?>"><?= e($fila['estado']) ?></span></div>
<p><a href="/m02?<?= e(http_build_query(['bloque'=>$d['bloque'],'altura'=>$d['altura']])) ?>">← Volver a la grilla</a></p>
<?php if($error): ?>
<p class="error-acceso" role="alert"><?= e($error) ?></p>
<?php endif ?>
<?php if($fila['estado']==='Libre' && Permisos::puede('m02','crear')): ?>
<section class="form-card">
<h2>Asignar un contenedor</h2>
<p class="muted">Solo aparecen contenedores con ingreso terrestre o marítimo activo y sin otra posición asignada.</p>
<?php if($disponibles): ?>
<form method="post" action="/m02/posicion/<?= $fila['id'] ?>/asignar"><?= Csrf::campo() ?><label for="contenedor">Contenedor disponible</label><select id="contenedor" name="contenedor_id" required><?php foreach($disponibles as $c): ?>
<option value="<?= e((string)$c['id']) ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select><button>Asignar a esta posición</button></form><?php else: ?>
<p class="empty-state">No hay contenedores disponibles. Registra una entrada en Gate o una descarga marítima, o libera otro contenedor del patio.</p><?php endif ?>
</section><?php endif ?>
<?php if($fila['estado']==='Ocupada'): ?><section><h2>Contenedor <?= e($fila['numero']) ?></h2><p class="muted">El sistema mantiene una sola ubicación por contenedor.</p></section>
<?php if(Permisos::puede('m02','editar')): ?>
<section class="form-card">
<h2>Mover a otra posición</h2>
<form method="post" action="/m02/posicion/<?= $fila['id'] ?>/mover"><?= Csrf::campo() ?>
<div class="coordinate-form"><label>Bloque<select name="bloque"><?php foreach(range('A','H') as $b): ?>
<option value="<?= $b ?>" <?= $d['bloque']===$b?'selected':'' ?>><?= $b ?></option><?php endforeach ?>
</select></label><label>Fila<input name="fila" type="number" min="1" max="20" required value="<?= $d['fila'] ?>"></label><label>Columna<input name="columna" type="number" min="1" max="10" required value="<?= $d['columna'] ?>"></label><label>Altura<input name="altura" type="number" min="1" max="5" required value="<?= $d['altura'] ?>"></label></div>
<button>Mover contenedor</button></form>
</section>
<section class="form-card">
<h2>Liberar la posición</h2>
<p class="muted">Retira el contenedor de esta posición. No registra una salida de la terminal y exige que no haya otro contenedor encima.</p>
<form method="post" action="/m02/posicion/<?= $fila['id'] ?>/liberar"><?= Csrf::campo() ?><button class="button-outline">Liberar posición</button></form>
</section>
<?php endif ?>
<section><h2>Últimos movimientos del contenedor</h2><div class="scroll"><table><thead><tr><th>FECHA UTC</th>
<th>EVENTO</th>
<th>RESPONSABLE</th>
</tr>
</thead>
<tbody><?php foreach($historial as $evento): ?>
<tr><td><?= e($evento['created_at']) ?></td>
<td><?= e($evento['tipo_evento']) ?></td>
<td><?= e($evento['usuario']??'Sistema') ?></td>
</tr><?php endforeach ?>
</tbody>
</table>
</div>
</section><?php endif ?>
<?php if($fila['contenedor_id']===null && Permisos::puede('m02','editar')): ?>
<section class="form-card">
<h2><?= $fila['estado']==='Bloqueada'?'Habilitar posición':'Bloquear posición' ?></h2>
<p class="muted">Una posición bloqueada no recibe contenedores.</p>
<form method="post" action="/m02/posicion/<?= $fila['id'] ?>/bloquear"><?= Csrf::campo() ?><input type="hidden" name="accion" value="<?= $fila['estado']==='Bloqueada'?'desbloquear':'bloquear' ?>"><button class="button-outline"><?= $fila['estado']==='Bloqueada'?'Habilitar posición':'Bloquear posición' ?>
</button></form>
</section><?php endif ?>
<?php break;

    case 'm02/grilla': ?>
<?php ?>
<div class="page-intro module-intro">
<div>
<p class="eyebrow">OPERACIONES / UBICACIÓN DE CONTENEDORES</p>
<h1>Patio 2D</h1>
<p class="lead">Cada contenedor, en una posición identificada.</p>
</div>
<span class="module-code">MÓDULO 02</span></div>
<p><a class="button-outline" href="/m02/3d">Ver patio en 3D</a></p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="operations-stats"><article><span>Posiciones ocupadas</span><strong><?= e((string)$resumen['Ocupada']) ?></strong><small>Un contenedor por posición</small></article>
<article><span>Posiciones libres</span><strong><?= e(number_format($resumen['Libre'],0,',',' ')) ?></strong><small>8 bloques · 20 filas · 10 columnas</small></article>
<article><span>Bloqueadas</span><strong><?= e((string)$resumen['Bloqueada']) ?></strong><small>Altura máxima: <?= $maxima ?> niveles</small></article>
</div>
<?php if($asignados): ?>
<p class="notice" role="status"><?= (int)$asignados ?> contenedores asignados correctamente.</p>
<?php endif ?>
<?php if(Permisos::puede('m02','crear')): ?>
<section class="form-card">
<h2>Asignar varios contenedores</h2>
<p class="muted">Selecciona hasta 200 contenedores con ingreso activo y el bloque de destino. Se usan posiciones libres compatibles, desde el nivel inferior. El lote se guarda completo o se revierte si algún contenedor no puede ubicarse.</p>
<?php if($disponibles): ?>
<form method="post" action="/m02/asignar-varios">
<?= Csrf::campo() ?>
<label>Bloque de destino<select name="bloque_destino" required>
<?php foreach(range('A','H') as $b): ?>
<option value="<?= $b ?>" <?= $bloque===$b?'selected':'' ?>>Bloque <?= $b ?></option>
<?php endforeach ?>
</select></label>
<label>Contenedores<select name="contenedores[]" multiple size="8" required aria-describedby="ayuda-asignar-varios">
<?php foreach($disponibles as $contenedor): ?>
<option value="<?= (int)$contenedor['id'] ?>"><?= e($contenedor['numero']) ?></option>
<?php endforeach ?>
</select></label>
<p id="ayuda-asignar-varios" class="muted">Mantén Ctrl para seleccionar varios o Mayús para seleccionar un rango. En móvil, utiliza el selector de tu navegador.</p>
<button>Asignar seleccionados</button>
</form>
<?php else: ?>
<p>No hay contenedores con ingreso activo pendientes de ubicación. Registra un ingreso en Gate para disponer de más unidades.</p>
<?php endif ?>
</section>
<?php endif ?>
<section><div class="section-heading"><div><p class="eyebrow">MAPA DE UBICACIONES</p><h2>Bloque <?= e($bloque) ?> · Altura <?= $altura ?></h2></div>
<form method="get" action="/m02" class="yard-filters"><label>Bloque<select name="bloque"><?php foreach(range('A','H') as $b): ?>
<option value="<?= $b ?>" <?= $bloque===$b?'selected':'' ?>>Bloque <?= $b ?></option><?php endforeach ?>
</select></label><label>Altura<select name="altura"><?php foreach(range(1,5) as $a): ?>
<option value="<?= $a ?>" <?= $altura===$a?'selected':'' ?>>Nivel <?= $a ?></option><?php endforeach ?>
</select></label><button class="button-outline">Ver grilla</button></form>
</div>
<div class="yard-legend"><span><i class="free"></i>Libre</span><span><i class="normal"></i>Ocupada</span><span><i class="reefer"></i>Reefer</span><span><i class="hazmat"></i>HAZMAT</span><span><i class="vacio"></i>Vacío</span><span><i class="blocked"></i>Bloqueada</span></div>
<?php if(!$celdas): ?>
<p class="empty-state">La grilla todavía no está preparada. Inicia el sistema con INICIAR-REGISTROS.cmd para crear las posiciones.</p><?php else: ?>
<div class="yard-scroll" tabindex="0" aria-label="Grilla de patio, desplazamiento horizontal"><table class="yard-grid"><thead><tr><th>FILA / COL.</th><?php for($col=1;$col<=10;$col++): ?>
<th><?= sprintf('%02d',$col) ?></th><?php endfor ?>
</tr>
</thead>
<tbody><?php for($fila=1;$fila<=20;$fila++): ?>
<tr><th scope="row"><?= sprintf('%02d',$fila) ?></th><?php for($col=1;$col<=10;$col++): $p=$celdas[$fila][$col]??null; ?>
<td><?php if($p): $tipo=$p['estado']==='Bloqueada'?'blocked':($p['estado']==='Libre'?'free':($p['es_hazmat']?'hazmat':($p['es_reefer']?'reefer':($p['vacio']?'vacio':'normal')))); ?>
<a class="yard-cell <?= e($tipo) ?>" href="/m02/posicion/<?= e((string)$p['id']) ?>" aria-label="<?= e($p['codigo'].' · '.$p['estado'].($p['numero']?' · '.$p['numero']:'')) ?>"><span><?= e($p['numero']??($p['estado']==='Bloqueada'?'Bloqueada':'Libre')) ?>
</span><small><?= e($p['codigo']) ?></small></a><?php else: ?>
<span>—</span><?php endif ?>
</td><?php endfor ?>
</tr><?php endfor ?>
</tbody>
</table>
</div><?php endif ?>
<div class="registry-footnote">Selecciona una posición para asignar, mover, liberar o bloquear. El apilamiento requiere soporte y no permite retirar contenedores con carga encima.</div></section>
<div class="scope-note"><b>Alcance actual</b>
<p>Solo pueden ubicarse contenedores con ingreso terrestre o marítimo activo. Los colores identifican el tipo; los controles especializados de Reefer y HAZMAT se gestionan en M06 y M07. La vista 3D muestra estas mismas posiciones.</p>
</div>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
