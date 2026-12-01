<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm06/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">CARGA ESPECIAL / M06</p>
<h1><?= e($fila['numero']) ?></h1>
<p class="muted">Toma <?= (int)$fila['datos']['toma'] ?> · objetivo <?= e($fila['datos']['temp_objetivo']) ?> °C</p>
</div>
<a class="button-outline" href="/m06">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Estado: <?= e($fila['estado']) ?></h2>
<p><?= $fila['datos']['alarma']?'Alarma de temperatura activa':'Sin alarma de temperatura' ?></p>
<?php if($fila['estado']==='Conectado' && Permisos::puede('m06','editar')): ?>
<form method="post" action="/m06/<?= (int)$fila['id'] ?>/lectura"><?= Csrf::campo() ?><label>Temperatura medida °C<input name="temp" type="number" min="-40" max="40" step="0.01" required></label><button>Guardar lectura</button></form>
<form method="post" action="/m06/<?= (int)$fila['id'] ?>/medidor"><?= Csrf::campo() ?><label>Lectura del medidor (kWh acumulados)<input name="kwh" type="number" min="0" max="99999999" step="0.001" required></label><button>Guardar lectura de medidor</button></form>
<form method="post" action="/m06/<?= (int)$fila['id'] ?>/desconectar"><?= Csrf::campo() ?><label>Medidor al desconectar (kWh, opcional)<input name="medidor_kwh" type="number" min="0" max="99999999" step="0.001"></label><button>Desconectar</button></form>
<?php endif ?>
</section>
<?php $med=$fila['datos']['medidor']??[]; $consumo=$medicion['kwh']; $cobertura=['completa'=>'Completa: lecturas al conectar y desconectar.','parcial'=>'Parcial: las lecturas no cubren toda la conexión cerrada.','en_curso'=>'En curso: la conexión sigue abierta.','sin_medicion'=>'Sin medición: se necesitan al menos dos lecturas.'][$medicion['estado']]; ?>
<section>
<h2>Consumo eléctrico</h2>
<p><strong><?= e($cobertura) ?></strong></p>
<p><?= $consumo===null?'Se necesitan al menos dos lecturas del medidor para calcular el consumo.':'Consumo entre lecturas disponibles: '.e(number_format($consumo,3,',',' ')).' kWh' ?></p>
<div class="scroll">
<table>
<thead>
<tr>
<th>FECHA Y HORA</th>
<th>MEDIDOR</th>
<th>MOMENTO</th>
</tr>
</thead>
<tbody><?php foreach(array_reverse($med) as $l): ?>
<tr><td><?= e($l['fecha_hora']) ?></td>
<td><?= e($l['kwh']) ?> kWh</td>
<td><?= e(['conexion'=>'Conexión','lectura'=>'Lectura','desconexion'=>'Desconexión'][$l['momento']]??$l['momento']) ?></td>
</tr><?php endforeach ?>
<?php if(!$med): ?>
<tr><td colspan="3">Sin lecturas de medidor.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
</section>
<section><h2>Historial de lecturas</h2><div class="scroll"><table><thead><tr><th>FECHA Y HORA</th>
<th>TEMPERATURA</th>
</tr>
</thead>
<tbody><?php foreach(array_reverse($fila['datos']['lecturas']) as $l): ?>
<tr><td><?= e($l['fecha_hora']) ?></td>
<td><?= e($l['temp']) ?> °C</td>
</tr><?php endforeach ?>
<?php if(!$fila['datos']['lecturas']): ?>
<tr><td colspan="2">Aún no hay lecturas.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
</section>
<?php break;

    case 'm06/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">CARGA ESPECIAL / M06</p><h1>Reefer</h1><p class="muted">Conexiones, lecturas y alarmas de temperatura.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Control continuo</b>
<p>Una toma admite un solo contenedor conectado. Una lectura fuera del margen de 2 °C activa la alarma; el historial se conserva al desconectar.</p>
</div>
<?php if(Permisos::puede('m06','crear')): ?>
<section class="form-card">
<h2>Conectar Reefer</h2>
<form method="post" action="/m06"><?= Csrf::campo() ?>
<div class="grid-form"><label>Contenedor<select name="contenedor_id" required>
<option value="">Seleccione</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Toma (1 a 300)<input name="toma" type="number" min="1" max="300" required></label><label>Medidor de la toma (kWh, opcional)<input name="medidor_kwh" type="number" min="0" max="99999999" step="0.001"></label><label>Temperatura objetivo °C<input name="temp_objetivo" type="number" min="-40" max="40" step="0.01" required></label></div>
<button>Conectar</button></form>
</section><?php endif ?>
<section><h2>Conexiones</h2><div class="scroll"><table><thead><tr><th>CONTENEDOR</th>
<th>TOMA</th>
<th>OBJETIVO</th>
<th>ÚLTIMA LECTURA</th>
<th>ESTADO</th>
<th>ALARMA</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): $lecturas=$f['datos']['lecturas'];$ultima=$lecturas?end($lecturas):null; ?>
<tr><td><a href="/m06/<?= (int)$f['id'] ?>"><?= e($f['numero']) ?></a></td>
<td><?= (int)$f['datos']['toma'] ?></td>
<td><?= e($f['datos']['temp_objetivo']) ?> °C</td>
<td><?= $ultima?e($ultima['temp']).' °C':'—' ?></td>
<td><?= e($f['estado']) ?></td>
<td><?= $f['datos']['alarma']?'Alarma':'Normal' ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="6">No hay conexiones Reefer.</td>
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
