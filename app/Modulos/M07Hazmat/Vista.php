<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm07/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">CARGA ESPECIAL / M07</p>
<h1><?= e($fila['numero']) ?></h1>
<p class="muted">Clase IMO <?= (int)$fila['datos']['clase_imo'] ?> · ONU <?= e($fila['datos']['numero_onu']) ?></p>
</div>
<a class="button-outline" href="/m07">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Declaración</h2>
<dl>
<dt>Zona</dt>
<dd><?= e($fila['datos']['zona']) ?></dd>
<dt>Estado</dt>
<dd><?= e($fila['estado']) ?></dd>
<dt>Estadía</dt>
<dd><?= e($fila['datos']['estadia_id']) ?></dd>
</dl>
<?php if(Permisos::puede('m07','editar')): ?>
<?php if($fila['estado']==='Declarado'): ?>
<form method="post" action="/m07/<?= (int)$fila['id'] ?>/ubicar"><?= Csrf::campo() ?><button>Confirmar ubicación en patio</button></form><?php endif ?>
<?php if($fila['estado']!=='Retirado'): ?>
<form method="post" action="/m07/<?= (int)$fila['id'] ?>/retirar"><?= Csrf::campo() ?><button>Retirar declaración</button></form><?php endif ?>
<?php endif ?>
</section>
<?php break;

    case 'm07/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">CARGA ESPECIAL / M07</p><h1>HAZMAT</h1><p class="muted">Declaraciones de carga peligrosa y separación en patio.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Separación por clases IMO</b>
<p>La zona declarada corresponde al bloque de patio. Las clases incompatibles no se colocan en columnas contiguas de la misma fila.</p>
</div>
<?php if(Permisos::puede('m07','crear')): ?>
<section class="form-card">
<h2>Declarar HAZMAT</h2>
<form method="post" action="/m07"><?= Csrf::campo() ?>
<div class="grid-form"><label>Contenedor<select name="contenedor_id" required>
<option value="">Seleccione</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Clase IMO<input name="clase_imo" type="number" min="1" max="9" required></label><label>Número ONU<input name="numero_onu" pattern="[0-9]{4}" maxlength="4" required></label><label>Zona / bloque<select name="zona"><?php foreach(range('A','H') as $z): ?>
<option value="<?= $z ?>"><?= $z ?></option><?php endforeach ?>
</select></label></div>
<button>Declarar</button></form>
</section><?php endif ?>
<section><h2>Declaraciones</h2><div class="scroll"><table><thead><tr><th>CONTENEDOR</th>
<th>CLASE IMO</th>
<th>ONU</th>
<th>ZONA</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m07/<?= (int)$f['id'] ?>"><?= e($f['numero']) ?></a></td>
<td><?= (int)$f['datos']['clase_imo'] ?></td>
<td><?= e($f['datos']['numero_onu']) ?></td>
<td><?= e($f['datos']['zona']) ?></td>
<td><?= e($f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay declaraciones HAZMAT.</td>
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
