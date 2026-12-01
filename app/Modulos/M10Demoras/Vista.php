<?php

use App\Nucleo\Csrf;
use App\Nucleo\Dinero;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm10/detalle': ?>
<?php


$facturaM09 = $fila['datos']['factura_m09_id'] ?? null;
$pendienteM09 = $fila['estado'] === 'Calculado' || ($fila['estado'] === 'Facturado' && $facturaM09 === null);
$estado = $fila['estado'] === 'Facturado' && $pendienteM09 ? 'Pendiente de factura M09' : $fila['estado'];
?>
<div class="page-heading">
<div>
<p class="eyebrow">COBROS / M10</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['numero']) ?> · <?= e($fila['naviera']) ?> · <?= e($estado) ?></p>
</div>
<a class="button-outline" href="/m10">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Permanencia</h2>
<dl>
<dt>Entrada Gate</dt>
<dd>#<?= (int)$fila['datos']['gate_entrada_id'] ?> · <?= e($fila['datos']['fecha_ingreso']) ?></dd>
<dt>Salida Gate</dt>
<dd><?= $fila['datos']['fecha_salida']===null?'Sin salida':e($fila['datos']['fecha_salida']) ?></dd>
<dt>Días totales</dt>
<dd><?= (int)$fila['datos']['dias_totales'] ?></dd>
<dt>Días libres</dt>
<dd><?= (int)$fila['datos']['dias_libres'] ?></dd>
<dt>Días cobrables</dt>
<dd><?= (int)$fila['datos']['dias_cobrables'] ?></dd>
</dl>
</section>
<section><h2>Tramos</h2><div class="scroll"><table><thead><tr><th>DESDE</th>
<th>HASTA</th>
<th>DÍAS</th>
<th>TARIFA POR DÍA</th>
<th>SUBTOTAL</th>
</tr>
</thead>
<tbody><?php foreach($fila['datos']['tramos'] as $t): ?>
<tr><td><?= (int)$t['desde'] ?></td>
<td><?= (int)$t['hasta'] ?></td>
<td><?= (int)$t['dias'] ?></td>
<td><?= e(Dinero::usd((int)$t['tarifa_centavos'])) ?></td>
<td><?= e(Dinero::usd((int)$t['subtotal_centavos'])) ?></td>
</tr><?php endforeach ?>
<?php if(!$fila['datos']['tramos']): ?>
<tr><td colspan="5">Sin días cobrables.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
<p><strong>Total: <?= e(Dinero::usd((int)$fila['datos']['total_centavos'])) ?></strong></p></section>
<?php if ($pendienteM09): ?>
<section class="form-card">
    <p>Cuando se registre la salida Gate, seleccione este cobro en una factura de la misma naviera en M09.</p>
    <div class="form-actions">
        <?php if ($fila['estado'] === 'Calculado' && Permisos::puede('m10', 'editar')): ?>
            <form method="post" action="/m10/<?= (int)$fila['id'] ?>/recalcular">
                <?= Csrf::campo() ?>
                <button>Recalcular</button>
            </form>
        <?php endif ?>
        <?php if (Permisos::puede('m09', 'ver')): ?>
            <a class="button-outline" href="/m09">Ir a facturación</a>
        <?php endif ?>
    </div>
</section>
<?php elseif ($fila['estado'] === 'Facturado' && Permisos::puede('m09', 'ver')): ?>
    <p><a class="button-outline" href="/m09/<?= (int)$facturaM09 ?>">Ver factura M09</a></p>
<?php endif ?>
<?php if($fila['estado']!=='Anulado' && Permisos::puede('m10','borrar')): ?><section class="form-card"><h2>Anular cobro</h2><form method="post" action="/m10/<?= (int)$fila['id'] ?>/anular"><?= Csrf::campo() ?>
<label>Motivo<textarea name="motivo" minlength="5" maxlength="500" required></textarea></label><button>Anular</button></form></section><?php endif ?>
<?php break;

    case 'm10/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">COBROS / M10</p><h1>Demoras y almacenamiento</h1><p class="muted">Días calendario de permanencia desde una entrada Gate.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Cinco días libres</b>
<p>Del día 6 al 10 se aplica la primera tarifa; desde el día 11, la segunda. Si aún no hay salida Gate, el cálculo usa la fecha actual y puede actualizarse hasta facturar.</p>
</div>
<?php if(Permisos::puede('m10','crear')): ?>
<section class="form-card">
<h2>Calcular cobro</h2>
<form method="post" action="/m10"><?= Csrf::campo() ?><label>Entrada Gate<select name="gate_entrada_id" required>
<option value="">Seleccione</option>
<?php foreach($entradas as $g): ?>
<option value="<?= (int)$g['id'] ?>">#<?= (int)$g['id'] ?> · <?= e($g['numero']) ?></option><?php endforeach ?>
</select></label><button>Calcular</button></form>
</section><?php endif ?>
<section><h2>Cobros</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>CONTENEDOR</th>
<th>NAVIERA</th>
<th>DÍAS COBRABLES</th>
<th>TOTAL</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m10/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['numero']) ?></td>
<td><?= e($f['naviera']) ?></td>
<td><?= (int)$f['datos']['dias_cobrables'] ?></td>
<td><?= e(Dinero::usd((int)$f['datos']['total_centavos'])) ?></td>
<td><?= e($f['estado'] === 'Facturado' && !isset($f['datos']['factura_m09_id']) ? 'Pendiente de factura M09' : $f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="6">No hay cobros calculados.</td>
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
