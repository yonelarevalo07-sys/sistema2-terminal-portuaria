<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm05/detalle': ?>
<?php ?>
<p class="eyebrow">GATE / DETALLE DE MOVIMIENTO</p>
<h1><?= e($fila['codigo']) ?></h1>
<p><a href="/m05">Volver a Gate</a></p>
<?php if($error): ?>
<p class="error-acceso" role="alert"><?= e($error) ?></p>
<?php endif ?>
<section><div class="section-heading"><h2><?= e(ucfirst($fila['datos']['tipo'])) ?> · <?= e($fila['numero']) ?></h2><span class="neutral-badge"><?= e($fila['estado']) ?></span></div>
<dl class="record-detail">
<dt>Contenedor</dt>
<dd><?= e($fila['numero']) ?></dd>
<dt>Fecha local</dt>
<dd><?= e($fila['datos']['fecha_hora']) ?></dd>
<dt>Placa</dt>
<dd><?= e($fila['datos']['placa']) ?></dd>
<dt>Carril</dt>
<dd><?= e((string)$fila['datos']['carril']) ?></dd>
<dt>Conductor</dt>
<dd><?= e($fila['datos']['chofer']) ?></dd>
</dl>
<?php if(isset($fila['datos']['motivo_anulacion'])): ?><p class="notice">Motivo de anulación: <?= e($fila['datos']['motivo_anulacion']) ?></p><?php endif ?></section>
<section>
<h2>Historial de auditoría</h2>
<div class="scroll">
<table>
<thead>
<tr>
<th>FECHA UTC</th>
<th>RESPONSABLE</th>
<th>ACCIÓN</th>
</tr>
</thead>
<tbody><?php foreach($historial as $evento): ?>
<tr>
<td><?= e($evento['created_at']) ?></td>
<td><?= e($evento['usuario']??'Sistema') ?></td>
<td><?= e($evento['accion']) ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</div>
</section>
<?php if($fila['estado']==='Registrado' && Permisos::puede('m05','borrar')): ?>
<section class="form-card"><h2>Corregir un registro</h2><p class="muted">Los pasos no se editan. Solo puede anularse el último paso activo si el contenedor no está ubicado en el patio; el historial se conserva. Anular una salida no reactiva su precinto: debe emitirse uno nuevo.</p><form method="post" action="/m05/<?= e((string)$fila['id']) ?>/anular"><?= Csrf::campo() ?>
<label for="motivo">Motivo de anulación</label><textarea id="motivo" name="motivo" required minlength="5" maxlength="500"></textarea><button class="button-outline">Anular paso Gate</button></form></section><?php endif ?>
<?php break;

    case 'm05/formulario': ?>
<?php ?>
<p class="eyebrow">GATE / NUEVO PASO</p><h1>Registrar paso de puerta</h1><p><a href="/m05">Volver a Gate</a></p>
<section class="form-card">
<h2>Vehículo y contenedor</h2>
<p class="muted">Atención de <?= e($horario['hora_apertura']) ?> a <?= e($horario['hora_cierre']) ?>, hora de Lima. La fecha y hora se toman del servidor.</p>
<?php if($errores): ?>
<div class="error-acceso" role="alert"><b>No se pudo registrar:</b>
<ul><?php foreach($errores as $mensajes): foreach($mensajes as $mensaje): ?>
<li><?= e($mensaje) ?></li>
<?php endforeach; endforeach ?>
</ul>
</div>
<?php endif ?>
<form method="post" action="/m05/guardar"><?= Csrf::campo() ?><label for="tipo">Operación</label><select id="tipo" name="tipo"><?php foreach(['entrada'=>'Entrada a la terminal','salida'=>'Salida de la terminal'] as $valor=>$nombre): ?>
<option value="<?= e($valor) ?>" <?= ($datos['tipo']??'')===$valor?'selected':'' ?>><?= e($nombre) ?></option>
<?php endforeach ?>
</select>
<label for="contenedor">Contenedor</label><select id="contenedor" name="contenedor_id" required>
<option value="">Selecciona un contenedor</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= e((string)$c['id']) ?>" <?= ($datos['contenedor_id']??'')===(string)$c['id']?'selected':'' ?>><?= e($c['numero']) ?></option>
<?php endforeach ?>
</select>
<?php if (!$contenedores): ?>
<p class="muted">Primero da de alta un contenedor. <?php if (Permisos::puede('admin', 'editar')): ?><a href="/admin/catalogo#contenedor">Abrir catálogo</a><?php else: ?>Solicita el alta a Administración.<?php endif ?></p>
<?php endif ?>
<div class="grid-form"><label>Placa del camión<input name="placa" value="<?= e($datos['placa']??'') ?>" maxlength="12" required placeholder="ABC-123"></label><label>Carril<select name="carril"><?php foreach(range(1,6) as $carril): ?>
<option value="<?= $carril ?>" <?= ($datos['carril']??'1')===(string)$carril?'selected':'' ?>>Carril <?= $carril ?></option>
<?php endforeach ?>
</select></label></div>
<label for="chofer">Nombre del conductor</label><input id="chofer" name="chofer" value="<?= e($datos['chofer']??'') ?>" maxlength="120" required>
<p class="muted">Las salidas exigen EIR y precinto verificados; se bloquearán si estos controles no están disponibles.</p>
<button>Guardar paso Gate</button></form>
</section>
<?php break;

    case 'm05/lista': ?>
<?php ?>
<div class="page-intro module-intro">
<div>
<p class="eyebrow">OPERACIONES / CONTROL DE PUERTA</p>
<h1>Gate</h1>
<p class="lead">Entradas, salidas y trazabilidad de cada contenedor.</p>
</div>
<?php if(Permisos::puede('m05','crear')): ?>
<a class="button-link" href="/m05/nuevo">+ Registrar paso Gate</a><?php endif ?>
</div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="operations-stats"><article><span>Dentro de la terminal</span><strong><?= e((string)$resumen['dentro']) ?></strong><small>Ingresos terrestres y marítimos vigentes</small></article>
<article><span>Pasos registrados</span><strong><?= e((string)$resumen['registrados']) ?></strong><small>Historial conservado</small></article>
<article><span>Atención de puerta</span><strong class="time-value"><?= e($horario['hora_apertura']) ?>–<?= e($horario['hora_cierre']) ?></strong><small>Hora local · America/Lima</small></article>
</div>
<section><div class="section-heading"><div><p class="eyebrow">TRAZABILIDAD DE ACCESO</p><h2>Historial de puerta</h2></div><span class="neutral-badge">20 resultados por página</span></div>
<form method="get" action="/m05" class="gate-search"><label for="gate-q">Buscar contenedor, código o placa</label>
<div><input id="gate-q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Ej. BHSU, GATE o ABC-123"><button class="button-outline">Buscar</button></div>
</form>
<?php if(!$filas): ?>
<div class="empty-state">
<h3>La trazabilidad empieza en la puerta</h3>
<p>No hay pasos para esta búsqueda. Registra la primera entrada para ubicar después el contenedor en el patio.</p>
</div>
<?php else: ?>
<div class="scroll"><table><thead><tr><th>REGISTRO</th>
<th>CONTENEDOR</th>
<th>OPERACIÓN</th>
<th>VEHÍCULO</th>
<th>ESTADO</th>
<th></th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><?= e($f['codigo']) ?><small class="cell-secondary"><?= e($f['datos']['fecha_hora']) ?></small></td>
<td><?= e($f['numero']) ?></td>
<td><span class="<?= $f['datos']['tipo']==='entrada'?'tag':'neutral-badge' ?>"><?= e(ucfirst($f['datos']['tipo'])) ?></span></td>
<td><?= e($f['datos']['placa']) ?><small class="cell-secondary">Carril <?= e((string)$f['datos']['carril']) ?></small></td>
<td><?= e($f['estado']) ?></td>
<td><a href="/m05/<?= e((string)$f['id']) ?>">Ver detalle ↗</a></td></tr><?php endforeach ?>
</tbody>
</table>
</div><?php endif ?>
<nav class="pagination" aria-label="Paginación Gate"><?php if($pagina>1): ?>
<a href="/m05?<?= e(http_build_query(['q'=>$q,'pagina'=>$pagina-1])) ?>">Anterior</a><?php endif ?>
<span>Página <?= $pagina ?></span><?php if($siguiente): ?>
<a href="/m05?<?= e(http_build_query(['q'=>$q,'pagina'=>$pagina+1])) ?>">Siguiente</a><?php endif ?>
</nav>
</section>
<div class="scope-note"><b>Condiciones de salida</b>
<p>El contenedor debe tener una entrada activa y estar liberado del patio. La inspección EIR de la estadía actual no debe tener daños graves abiertos, y el precinto firmado debe estar vigente. La salida retira automáticamente el precinto.</p>
</div>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
