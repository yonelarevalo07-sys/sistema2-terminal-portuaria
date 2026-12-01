<?php

use App\Nucleo\Csrf;
use App\Nucleo\Dinero;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm09/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">COBROS / M09</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['naviera']) ?> · visita #<?= (int)$fila['datos']['visita_id'] ?> · <?= e($fila['estado']) ?></p>
</div>
<a class="button-outline" href="/m09">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<p class="workflow-banner">Factura única: servicios de la visita y cargos de almacenamiento y energía vinculados expresamente. Los importes emitidos quedan conservados y cada cargo se incluye en una sola factura vigente.</p>
<?php if($fila['estado']==='Borrador' && Permisos::puede('m09','editar')): $seleccionados=[];foreach($fila['datos']['cargos_carga']??[] as $c)$seleccionados[$c['tipo'].':'.$c['id']]=true; ?>
<section class="form-card">
<h2>Incluir almacenamiento y energía</h2>
<p class="muted">Seleccione únicamente las estadías que correspondan a esta factura. Se muestran cargos de la misma naviera; los ya facturados y las mediciones incompletas no pueden cobrarse otra vez.</p>
<p>Tarifa oficial del terminal Bahía Serena: <b><?= e(Dinero::usd($tarifa['centavos'])) ?>/kWh</b>.</p>
<form method="post" action="/m09/<?= (int)$fila['id'] ?>/cargos"><?= Csrf::campo() ?>
<?php foreach($cargos as $c): ?>
<label class="cargo-choice"><input type="checkbox" name="<?= e($c['tipo']) ?>[]" value="<?= (int)$c['id'] ?>" <?= isset($seleccionados[$c['tipo'].':'.$c['id']])?'checked':'' ?> <?= $c['error']?'disabled':'' ?>><span><?= e(($c['tipo']==='reefer'?'Energía Reefer':'Almacenamiento').' · '.$c['codigo'].' · '.$c['numero']) ?>
<?php if($c['error']): ?>
<small class="muted"><?= e($c['error']) ?></small><?php endif ?>
</span></label><?php endforeach ?>
<?php if(!$cargos): ?><p>No hay cargos de carga disponibles para esta naviera.</p><?php endif ?><button class="button-outline">Guardar cargos y recalcular borrador</button></form></section>
<?php endif ?>
<section><h2>Conceptos</h2><div class="scroll"><table><thead><tr><th>CONCEPTO</th>
<th>CANTIDAD</th>
<th>UNIDAD</th>
<th>TARIFA</th>
<th>SUBTOTAL</th>
</tr>
</thead>
<tbody><?php foreach($fila['datos']['conceptos'] as $c): ?>
<tr><td><?= e($c['concepto']) ?></td>
<td><?= e($c['cantidad']) ?></td>
<td><?= e($c['unidad']) ?></td>
<td><?= e(Dinero::usd((int)$c['tarifa_centavos'])) ?></td>
<td><?= e(Dinero::usd((int)$c['subtotal_centavos'])) ?></td>
</tr><?php endforeach ?>
</tbody>
</table>
</div>
<p><strong>Total: <?= e(Dinero::usd((int)$fila['datos']['total_centavos'])) ?></strong></p>
<p class="muted">ATA <?= e($fila['datos']['ata']) ?> · ATD <?= e($fila['datos']['atd']) ?>. El muellaje se prorratea por segundos de atraque y se redondea al centavo.</p>
</section>
<?php if($fila['estado']==='Borrador' && Permisos::puede('m09','editar')): ?>
<section class="form-card">
<form method="post" action="/m09/<?= (int)$fila['id'] ?>/emitir"><?= Csrf::campo() ?><button>Recalcular y emitir</button></form>
</section>
<?php endif ?>
<?php if($fila['estado']!=='Anulada' && Permisos::puede('m09','borrar')): ?><section class="form-card"><h2>Anular liquidación</h2><form method="post" action="/m09/<?= (int)$fila['id'] ?>/anular"><?= Csrf::campo() ?>
<label>Motivo<textarea name="motivo" minlength="5" maxlength="500" required></textarea></label><button>Anular</button></form></section><?php endif ?>
<?php break;

    case 'm09/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">COBROS / M09</p>
<h1>Tasas y muellaje</h1>
<p class="muted">Factura única por servicios del buque, almacenamiento y energía Reefer vinculados.</p>
</div>
</div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section class="workflow-banner">
<h2>Tarifa oficial de energía del terminal Bahía Serena</h2>
<p><b><?= e(Dinero::usd($tarifa['centavos'])) ?> por kWh</b> · versión <?= (int)$tarifa['version'] ?>.</p>
<p class="muted"><?= e($tarifa['referencia']) ?></p>
<?php if(Permisos::puede('admin','editar')): ?>
<form method="post" action="/m09/tarifa-energia" class="inline-form"><?= Csrf::campo() ?><label>Centavos USD por kWh<input type="number" name="centavos_kwh" value="<?= (int)$tarifa['centavos'] ?>" min="0" max="100000" required></label><button class="button-outline">Actualizar tarifa oficial</button></form>
<?php endif ?>
</section>
<div class="workflow-banner"><b>Importes calculados por el sistema</b>
<p>El muellaje usa eslora y tiempo real entre ATA y ATD. Los movimientos se cuentan al completarse la secuencia de buque.</p>
</div>
<?php if(Permisos::puede('m09','crear')): ?>
<section class="form-card">
<h2>Nueva liquidación</h2>
<form method="post" action="/m09"><?= Csrf::campo() ?><label>Visita zarpada<select name="visita_id" required>
<option value="">Seleccione</option>
<?php foreach($visitas as $v): ?>
<option value="<?= (int)$v['id'] ?>"><?= e($v['codigo']) ?></option><?php endforeach ?>
</select></label><button>Calcular borrador</button></form>
</section><?php endif ?>
<section><h2>Liquidaciones</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>NAVIERA</th>
<th>VISITA</th>
<th>TOTAL</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m09/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['naviera']) ?></td>
<td>#<?= (int)$f['datos']['visita_id'] ?></td>
<td><?= e(Dinero::usd((int)$f['datos']['total_centavos'])) ?></td>
<td><?= e($f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay liquidaciones.</td>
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
