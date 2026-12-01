<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm18/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">DOCUMENTOS / M18</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['numero']) ?> · <?= e(strtoupper($fila['datos']['tipo'])) ?> · <?= e($fila['estado']) ?></p>
</div>
<a class="button-outline" href="/m18">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section><h2>Vista previa</h2><pre class="ticket-preview"><?= e($fila['datos']['contenido_texto']) ?></pre><h3>Archivos ESC/POS</h3><ul><?php foreach($fila['datos']['archivos'] as $i=>$nombre): ?>
<li><a href="/m18/<?= (int)$fila['id'] ?>/archivo/<?= $i+1 ?>">Descargar copia <?= $i+1 ?></a> · <?= e($nombre) ?>
</li><?php endforeach ?></ul></section>
<?php if($fila['estado']!=='Anulado' && Permisos::puede('m18','editar')): ?>
<section class="form-card">
<form method="post" action="/m18/<?= (int)$fila['id'] ?>/reimprimir"><?= Csrf::campo() ?><button>Reimprimir</button></form>
</section>
<?php endif ?>
<?php if($fila['estado']!=='Anulado' && Permisos::puede('m18','borrar')): ?><section class="form-card"><h2>Anular ticket</h2><form method="post" action="/m18/<?= (int)$fila['id'] ?>/anular"><?= Csrf::campo() ?>
<label>Motivo<textarea name="motivo" minlength="5" maxlength="500" required></textarea></label><button>Anular</button></form></section><?php endif ?>
<?php break;

    case 'm18/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">DOCUMENTOS / M18</p><h1>Tickets Gate y VGM</h1><p class="muted">Emisión y reimpresión en formato ESC/POS.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Impresión en archivo</b>
<p>Los tickets se guardan en storage/tickets. La vista previa permite revisar el contenido antes de usar el archivo con una impresora compatible.</p>
</div>
<?php if(Permisos::puede('m18','crear')): ?>
<div class="grid-form">
<section class="form-card">
<h2>Ticket Gate</h2>
<form method="post" action="/m18/gate"><?= Csrf::campo() ?><label>Paso registrado<select name="paso_gate_id" required>
<option value="">Seleccione</option>
<?php foreach($pasos as $g): ?>
<option value="<?= (int)$g['id'] ?>"><?= e($g['codigo']) ?> · <?= e($g['numero']) ?></option><?php endforeach ?>
</select></label><button>Emitir Gate</button></form>
</section>
<section class="form-card">
<h2>Ticket VGM</h2>
<form method="post" action="/m18/vgm"><?= Csrf::campo() ?><label>Contenedor<select name="contenedor_id" required>
<option value="">Seleccione</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Peso VGM (kg)<input name="peso_vgm_kg" type="number" min="0.001" max="100000" step="0.001" required></label><button>Emitir VGM</button></form>
</section>
</div><?php endif ?>
<section><h2>Tickets emitidos</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>TIPO</th>
<th>CONTENEDOR</th>
<th>ESTADO</th>
<th>COPIAS</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m18/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e(strtoupper($f['datos']['tipo'])) ?></td>
<td><?= e($f['numero']) ?></td>
<td><?= e($f['estado']) ?></td>
<td><?= count($f['datos']['archivos']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay tickets.</td>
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
