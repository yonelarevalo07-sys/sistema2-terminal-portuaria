<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm15/detalle': ?>
<?php $d=$fila['datos']; ?>
<div class="page-heading"><div><p class="eyebrow">MARINA / SERVICIO</p><h1><?= e($fila['buque']) ?></h1><p class="muted"><?= e($fila['codigo']) ?> · <?= e($fila['visita']) ?></p></div>
<span class="neutral-badge"><?= e($fila['estado']) ?></span></div>
<p><a href="/m15">Volver a servicios</a><?php if(Permisos::puede('m04','ver')): ?>
 · <a href="/m04/<?= (int)$d['visita_id'] ?>">Ver visita del buque</a><?php endif ?>
</p><?php if($error): ?>
<p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="marine-checks">
<article><span>Práctico asignado</span><b><?= e($d['practico']) ?></b></article>
<article><span>Remolcadores</span><b><?= e(implode(' · ',array_map(fn($n)=>'R-'.$n,$d['remolcadores']))) ?></b></article>
<article><span>Muelle programado</span><b>Muelle <?= (int)$d['muelle'] ?></b></article>
</div>
<section>
<h2>Horario y resultado</h2>
<dl class="record-detail">
<dt>Inicio (Lima)</dt>
<dd><?= e($d['inicio']) ?></dd>
<dt>Fin (Lima)</dt>
<dd><?= e($d['fin']) ?></dd>
<dt>Resultado / motivo</dt>
<dd class="preserve-lines"><?= e($d['resultado']??'Sin cierre registrado') ?></dd>
<?php if(isset($d['fecha_cierre'])): ?>
<dt>Cierre (UTC)</dt>
<dd><?= e($d['fecha_cierre']) ?></dd>
<?php endif ?>
</dl>
</section>
<?php if($fila['estado']==='Programado'&&Permisos::puede('m15','editar')): ?>
<section class="form-card"><h2>Finalizar servicio</h2><p class="muted">La confirmación de realización exige que haya terminado el horario previsto y que la visita y la profundidad sigan siendo válidas. El cierre conserva el historial.</p><form method="post" action="/m15/<?= (int)$fila['id'] ?>/estado"><?= Csrf::campo() ?>
<label>Estado final<select name="estado"><option value="Realizado">Realizado</option><option value="Cancelado">Cancelado</option></select></label><label>Resultado o motivo<textarea name="motivo" minlength="5" maxlength="500" required></textarea></label><button>Confirmar cierre</button></form></section><?php endif ?>
<?php require dirname(__DIR__, 2).'/vistas/fragmentos/auditoria.php'; ?>
<?php break;

    case 'm15/formulario': ?>
<?php $v=fn($k)=>is_scalar($_POST[$k]??null)?(string)$_POST[$k]:'';$seleccion=is_array($_POST['remolcadores']??null)?$_POST['remolcadores']:[]; ?>
<p class="eyebrow">MARINA / PROGRAMACIÓN</p>
<h1>Programar servicio marítimo</h1>
<p><a href="/m15">Volver a servicios</a></p>
<section class="form-card">
<h2>Visita y recursos</h2>
<p class="muted">La visita debe tener muelle y horario completos. Se comprueba la profundidad vigente antes de reservar.</p>
<?php if($error): ?>
<p class="error-acceso" role="alert"><?= e($error) ?></p>
<?php endif ?>
<form method="post" action="/m15/guardar"><?= Csrf::campo() ?><label for="visita">Visita del buque</label><select id="visita" name="visita_id" required>
<option value="">Seleccionar visita</option>
<?php foreach($visitas as $visita): ?>
<option value="<?= (int)$visita['id'] ?>" <?= $v('visita_id')===(string)$visita['id']?'selected':'' ?>><?= e($visita['codigo']) ?> · <?= e($visita['nombre']) ?> · eslora <?= e((string)$visita['eslora']) ?> m</option>
<?php endforeach ?>
</select>
<label for="practico">Nombre del práctico</label><input id="practico" name="practico" minlength="3" maxlength="120" value="<?= e($v('practico')) ?>" required>
<fieldset class="tug-picker">
<legend>Remolcadores asignados</legend>
<?php foreach([1,2,3] as $n): ?>
<label><input type="checkbox" name="remolcadores[]" value="<?= $n ?>" <?= in_array((string)$n,$seleccion,true)?'checked':'' ?>><span>R-<?= $n ?>
<small>Remolcador <?= $n ?></small></span></label><?php endforeach ?>
</fieldset>
<p class="muted">Configuración inicial: hasta 150 m, 1 remolcador; hasta 250 m, 2; más de 250 m y hasta 9.999 m, 3.</p>
<div class="grid-form"><label>Inicio del servicio<input type="datetime-local" name="inicio" value="<?= e($v('inicio')) ?>" required></label><label>Fin del servicio<input type="datetime-local" name="fin" value="<?= e($v('fin')) ?>" required></label></div>
<p class="muted">Hora local de Lima. Para corregir un servicio guardado, cancélalo y programa uno nuevo.</p>
<button>Reservar servicio</button></form>
</section>
<?php break;

    case 'm15/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">SERVICIOS MARÍTIMOS / M15</p>
<h1>Practicaje y remolques</h1>
<p class="muted">Coordina el práctico, los remolcadores y el horario de cada servicio.</p>
</div>
<?php if(Permisos::puede('m15','crear')): ?>
<a class="button-link" href="/m15/nuevo">Programar servicio</a><?php endif ?>
</div>
<div class="workflow-banner"><b>Recursos disponibles y profundidad suficiente</b>
<p>La eslora determina cuántos remolcadores necesita el buque. El sistema comprueba la profundidad y evita que un remolcador o práctico tenga servicios superpuestos.</p>
</div>
<section><h2>Servicios marítimos</h2><div class="scroll"><table><thead><tr><th>SERVICIO / BUQUE</th>
<th>PRÁCTICO</th>
<th>REMOLCADORES</th>
<th>HORARIO LIMA</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m15/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a><small class="cell-secondary"><?= e($f['buque']) ?> · <?= e($f['visita']) ?></small></td>
<td><?= e($f['datos']['practico']) ?></td>
<td><?= e(implode(', ',array_map(fn($n)=>'R-'.$n,$f['datos']['remolcadores']))) ?></td>
<td><?= e($f['datos']['inicio']) ?><small class="cell-secondary">Hasta <?= e($f['datos']['fin']) ?></small></td>
<td><span class="<?= $f['estado']==='Realizado'?'tag':'neutral-badge' ?>"><?= e($f['estado']) ?></span></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5" class="empty-state">Todavía no hay servicios programados.</td>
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
