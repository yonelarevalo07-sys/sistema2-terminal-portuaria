<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm12/detalle': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">EIR / INFORME DE INSPECCIÓN</p><h1><?= e($fila['numero']) ?></h1><p class="muted"><?= e($fila['codigo']) ?></p></div>
<span class="neutral-badge"><?= e($fila['estado']) ?></span></div>
<p><a href="/m12">Volver a inspecciones</a><?php if($fila['estado']==='Abierto' && Permisos::puede('m12','editar')): ?>
 · <a href="/m12/<?= (int)$fila['id'] ?>/editar">Editar o cerrar informe</a><?php endif ?>
</p>
<section>
<h2>Resultado de la inspección</h2>
<dl class="record-detail">
<dt>Momento</dt>
<dd><?= e(ucfirst($fila['datos']['momento'])) ?></dd>
<dt>Inspector</dt>
<dd>Usuario #<?= (int)$fila['datos']['inspector_id'] ?></dd>
<dt>Estadía</dt>
<dd><?= e(\App\Nucleo\Presencia::etiqueta($fila['datos'])) ?></dd>
<dt>Fecha UTC</dt>
<dd><?= e($fila['created_at']) ?></dd>
<dt>Observaciones</dt>
<dd class="preserve-lines"><?= e($fila['descripcion']) ?></dd>
</dl>
<?php if(!$fila['datos']['danos']): ?>
<p class="inspection-result success">Sin daños reportados en esta inspección.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>TIPO</th>
<th>UBICACIÓN</th>
<th>GRAVEDAD</th>
</tr>
</thead>
<tbody><?php foreach($fila['datos']['danos'] as $d): ?>
<tr><td><?= e(ucfirst($d['tipo'])) ?></td>
<td><?= e($d['ubicacion']) ?></td>
<td><span class="<?= $d['gravedad']==='grave'?'risk-badge':'neutral-badge' ?>"><?= e(ucfirst($d['gravedad'])) ?></span></td>
</tr><?php endforeach ?>
</tbody>
</table>
</div><?php endif ?>
<p class="notice"><?= $fila['estado']==='Cerrado'?'Informe cerrado: su contenido no se puede modificar.':'Los daños graves de informes abiertos impiden la salida por Gate.' ?></p></section>
<?php require dirname(__DIR__, 2).'/vistas/fragmentos/auditoria.php'; ?>
<?php break;

    case 'm12/formulario': ?>
<?php $v=fn($clave,$defecto='')=>is_scalar($datos[$clave]??null)?(string)$datos[$clave]:$defecto; $danos=is_array($datos['danos']??null)?array_slice($datos['danos'],0,20):[]; ?>
<p class="eyebrow">EIR / INSPECCIÓN FÍSICA</p><h1><?= e($titulo) ?></h1><p><a href="/m12">Volver a inspecciones</a></p>
<section class="form-card eir-form"><h2>Condición del contenedor</h2><p class="muted">El inspector y la estadía se registran automáticamente. Los informes cerrados quedan protegidos.</p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= $id?'/m12/'.(int)$id.'/guardar':'/m12/guardar' ?>"><?= Csrf::campo() ?>
<label for="contenedor">Contenedor</label><select id="contenedor" name="contenedor_id" required>
<option value="">Selecciona un contenedor con ingreso activo</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>" <?= $v('contenedor_id')===(string)$c['id']?'selected':'' ?>><?= e($c['numero']) ?></option>
<?php endforeach ?>
</select>
<div class="grid-form"><label>Momento<select name="momento">
<option value="entrada" <?= $v('momento')==='entrada'?'selected':'' ?>>Entrada</option>
<option value="salida" <?= $v('momento','salida')==='salida'?'selected':'' ?>>Salida</option>
</select></label><label>Estado<select name="estado">
<option value="Abierto" <?= $v('estado')==='Abierto'?'selected':'' ?>>Abierto</option>
<option value="Cerrado" <?= $v('estado')==='Cerrado'?'selected':'' ?>>Cerrado · no permite cambios</option>
</select></label></div>
<label for="descripcion">Observaciones de la inspección</label><textarea id="descripcion" name="descripcion" minlength="5" maxlength="2000" required rows="3"><?= e($v('descripcion')) ?></textarea>
<div class="inspection-choice"><label><input type="checkbox" name="sin_danos" value="1" <?= $v('sin_danos')==='1'?'checked':'' ?>> Confirmo que no se encontraron daños</label>
<p class="muted">Si hay daños, deja esta casilla desmarcada y añade cada hallazgo.</p>
</div>
<div id="danos" class="damage-list"><?php foreach($danos as $i=>$d): $d=is_array($d)?$d:[];$dv=fn($k)=>is_scalar($d[$k]??null)?(string)$d[$k]:''; ?>
<fieldset class="damage-row"><legend>Daño registrado</legend><label>Tipo<select name="danos[<?= (int)$i ?>][tipo]"><?php foreach($tipos as $tipo): ?>
<option value="<?= e($tipo) ?>" <?= $dv('tipo')===$tipo?'selected':'' ?>><?= e(ucfirst($tipo)) ?></option><?php endforeach ?>
</select></label><label>Ubicación<input name="danos[<?= (int)$i ?>][ubicacion]" value="<?= e($dv('ubicacion')) ?>" maxlength="160" required></label><label>Gravedad<select name="danos[<?= (int)$i ?>][gravedad]">
<option value="leve">Leve</option>
<option value="grave" <?= $dv('gravedad')==='grave'?'selected':'' ?>>Grave · bloquea Gate</option>
</select></label><button class="button-outline" type="button" data-quitar>Quitar</button></fieldset>
<?php endforeach ?>
</div>
<template id="dano-template"><fieldset class="damage-row"><legend>Nuevo daño</legend><label>Tipo<select data-campo="tipo"><?php foreach($tipos as $tipo): ?>
<option value="<?= e($tipo) ?>"><?= e(ucfirst($tipo)) ?></option><?php endforeach ?>
</select></label><label>Ubicación<input data-campo="ubicacion" maxlength="160" required placeholder="Ej. puerta derecha"></label><label>Gravedad<select data-campo="gravedad">
<option value="leve">Leve</option>
<option value="grave">Grave · bloquea Gate</option>
</select></label><button class="button-outline" type="button" data-quitar>Quitar</button></fieldset></template>
<div class="form-actions"><button type="button" id="agregar-dano" class="button-outline">Añadir daño</button><button>Guardar inspección</button></div>
<p id="limite-danos" class="muted" aria-live="polite">Máximo 20 daños por informe.</p>
</form>
</section>
<script src="/assets/js/eir.js" defer></script>
<?php break;

    case 'm12/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">CONTROL DE LA CARGA / M12</p>
<h1>Inspección y daños EIR</h1>
<p class="muted">Registra el estado físico de cada contenedor y conserva la responsabilidad de la inspección.</p>
</div>
<?php if(Permisos::puede('m12','crear')): ?>
<a class="button-link" href="/m12/nuevo">Nueva inspección</a><?php endif ?>
</div>
<div class="workflow-banner"><b>Una salida segura empieza aquí</b>
<p>El Gate exige una inspección de la estadía actual. Un daño grave abierto bloquea la salida; cerrar el informe conserva su historial.</p>
</div>
<section>
<div class="section-heading">
<h2>Informes de inspección</h2>
<span class="neutral-badge">EIR</span></div>
<form class="search-form" method="get"><label for="q">Buscar contenedor o código</label><input id="q" name="q" value="<?= e($q) ?>" maxlength="100"><button>Buscar</button></form>
<div class="scroll"><table><thead><tr><th>INFORME</th>
<th>CONTENEDOR</th>
<th>MOMENTO</th>
<th>DAÑOS</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m12/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['numero']) ?></td>
<td><?= e(ucfirst($f['datos']['momento'])) ?></td>
<td><?= count($f['datos']['danos']) ?> registrados</td>
<td><span class="neutral-badge"><?= e($f['estado']) ?></span></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5" class="empty-state">Todavía no hay inspecciones. Registra primero su ingreso terrestre o marítimo.</td>
</tr><?php endif ?>
</tbody>
</table>
</div>
<nav class="pagination" aria-label="Páginas"><?php if($pagina>1): ?>
<a href="?<?= e(http_build_query(['q'=>$q,'pagina'=>$pagina-1])) ?>">Anterior</a><?php endif ?>
<span>Página <?= $pagina ?></span><?php if($siguiente): ?>
<a href="?<?= e(http_build_query(['q'=>$q,'pagina'=>$pagina+1])) ?>">Siguiente</a><?php endif ?>
</nav>
</section>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
