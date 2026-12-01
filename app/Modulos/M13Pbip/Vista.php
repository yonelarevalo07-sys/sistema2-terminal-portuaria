<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm13/detalle': ?>
<?php ?>
<p class="eyebrow">SEGURIDAD / DETALLE</p><h1><?= e($fila['codigo']) ?></h1><p><a href="/m13">Volver a seguridad</a></p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<div class="section-actions">
<h2><?= e(ucfirst($fila['datos']['tipo'])) ?> de seguridad</h2>
<?php if($editable && Permisos::puede('m13','editar')): ?>
<a class="button-link" href="/m13/<?= e((string)$fila['id']) ?>/editar">Editar registro</a><?php endif ?>
</div>
<dl class="record-detail">
<dt>Estado</dt>
<dd><?= e($fila['estado']) ?></dd>
<dt>Protección</dt>
<dd>Nivel <?= e((string)$fila['datos']['nivel_proteccion']) ?></dd>
<dt>Visita vinculada</dt>
<dd><?= $fila['datos']['visita_id']===null?'Seguridad general':'#'.e((string)$fila['datos']['visita_id']) ?></dd>
<dt>Resultado</dt>
<dd><?= e($fila['datos']['resultado']??'Sin decisión') ?></dd>
<dt>Creado (UTC)</dt>
<dd><?= e($fila['created_at']) ?></dd>
</dl>
<h3>Descripción</h3><p class="preserve-lines"><?= e($fila['descripcion']) ?></p>
<?php if($fila['estado']==='Cerrado'): ?><p class="notice">Registro cerrado: no se puede modificar. Para otra revisión, registra un nuevo control.</p><?php endif ?></section>
<section>
<h2>Historial de cambios</h2>
<div class="scroll">
<table>
<thead>
<tr>
<th>Fecha UTC</th>
<th>Responsable</th>
<th>Acción</th>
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
<?php break;

    case 'm13/formulario': ?>
<?php ?>
<p class="eyebrow">SEGURIDAD / <?= $id===null?'NUEVO REGISTRO':'EDICIÓN' ?></p>
<h1><?= $id===null?'Registrar control o incidente':'Editar registro PBIP' ?></h1>
<p><a href="/m13">Volver a seguridad</a></p>
<section class="form-card"><h2>Datos de seguridad</h2>
<?php if($errores): ?>
<div class="error-acceso" role="alert"><b>Revisa los datos:</b>
<ul><?php foreach($errores as $mensajes): foreach($mensajes as $mensaje): ?>
<li><?= e($mensaje) ?></li>
<?php endforeach; endforeach ?>
</ul>
</div>
<?php endif ?>
<form method="post" action="<?= $id===null?'/m13/guardar':'/m13/'.e((string)$id).'/guardar' ?>"><?= Csrf::campo() ?>
<label for="tipo">Tipo de registro</label><select id="tipo" name="tipo"><?php foreach(['control'=>'Control de seguridad','incidente'=>'Incidente'] as $valor=>$nombre): ?>
<option value="<?= e($valor) ?>" <?= ($datos['tipo']??'')===$valor?'selected':'' ?>><?= e($nombre) ?></option>
<?php endforeach ?>
</select>
<label for="visita">Visita de buque</label><select id="visita" name="visita_id">
<option value="">Sin visita / seguridad general</option>
<?php foreach($visitas as $visita): ?>
<option value="<?= e((string)$visita['id']) ?>" <?= ($datos['visita_id']??'')===(string)$visita['id']?'selected':'' ?>><?= e($visita['codigo'].' · '.$visita['buque']) ?></option>
<?php endforeach ?>
</select>
<p class="muted">Las visitas con código DEMO son datos ficticios para presentar el avance.</p>
<label for="nivel-registro">Nivel de protección</label><select id="nivel-registro" name="nivel_proteccion"><?php foreach([1,2,3] as $nivel): ?>
<option value="<?= $nivel ?>" <?= ($datos['nivel_proteccion']??'')===(string)$nivel?'selected':'' ?>>Nivel <?= $nivel ?></option>
<?php endforeach ?>
</select>
<label for="descripcion">Descripción del control o incidente</label><textarea id="descripcion" name="descripcion" rows="5" maxlength="2000" required><?= e($datos['descripcion']??'') ?></textarea>
<label for="resultado">Resultado del control</label><select id="resultado" name="resultado"><?php foreach([''=>'Sin decisión / no corresponde','aprobado'=>'Aprobado','rechazado'=>'Rechazado'] as $valor=>$nombre): ?>
<option value="<?= e($valor) ?>" <?= ($datos['resultado']??'')===$valor?'selected':'' ?>><?= e($nombre) ?></option>
<?php endforeach ?>
</select>
<p class="muted">Los incidentes no llevan resultado de aprobación. Para cerrar un control, selecciona Aprobado o Rechazado.</p>
<label for="estado">Estado</label><select id="estado" name="estado"><?php foreach(['Abierto','Cerrado'] as $estado): ?>
<option value="<?= e($estado) ?>" <?= ($datos['estado']??'')===$estado?'selected':'' ?>><?= e($estado) ?></option>
<?php endforeach ?>
</select>
<p class="muted">Al cerrar, el registro queda bloqueado para conservar la decisión. Para una revisión posterior se crea un nuevo control.</p><button>Guardar registro PBIP</button></form></section>
<?php break;

    case 'm13/lista': ?>
<?php

$aprobadas=count(array_filter($visitas,fn($v)=>$v['autorizado']));
?>
<div class="page-intro module-intro">
<div>
<p class="eyebrow">MARINA Y SEGURIDAD PORTUARIA</p>
<h1>PBIP / ISPS</h1>
<p class="lead">Cada revisión, una decisión de seguridad trazable.</p>
</div>
<div class="pbip-summary"><span class="module-code">MÓDULO 13</span><?php if(Permisos::puede('m13','crear')): ?>
<a class="button-link" href="/m13/nuevo">+ Nuevo registro PBIP</a><?php endif ?>
</div>
</div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section class="security-level">
<div class="protection-label"><span class="protection-symbol"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg></span>
<div>
<p class="eyebrow">NIVEL DE PROTECCIÓN VIGENTE</p>
<h2>Nivel <?= e((string)$config['nivel']) ?> <span>Protección portuaria</span></h2>
<p>Configuración versión <?= e((string)$config['version']) ?></p>
</div>
</div>
<?php if(Permisos::puede('m13','editar')): ?>
<details class="level-settings"><summary>Ajustar nivel <span aria-hidden="true">⌄</span></summary>
<form method="post" action="/m13/configuracion"><?= Csrf::campo() ?><label for="nivel">Cambiar nivel</label><select id="nivel" name="nivel"><?php foreach([1,2,3] as $nivel): ?>
<option value="<?= $nivel ?>" <?= $nivel===$config['nivel']?'selected':'' ?>>Nivel <?= $nivel ?></option><?php endforeach ?>
</select><button>Actualizar nivel</button></form>
</details><?php endif ?>
</section>
<div class="pbip-layout">
<section class="registry-panel">
<div class="section-heading">
<div>
<p class="eyebrow">EXPEDIENTE DE SEGURIDAD</p>
<h2>Controles e incidentes</h2>
</div>
<span class="neutral-badge"><?= count($filas) ?> en esta página</span></div>
<form class="pbip-filter" method="get" action="/m13"><label>Buscar por código o descripción<input name="q" maxlength="100" value="<?= e($q) ?>" placeholder="Buscar un registro…"></label><label>Estado<select name="estado">
<option value="">Todos los estados</option>
<?php foreach(['Abierto','Cerrado'] as $opcion): ?>
<option value="<?= e($opcion) ?>" <?= $estado===$opcion?'selected':'' ?>><?= e($opcion) ?></option><?php endforeach ?>
</select></label><button class="button-outline">Buscar</button></form>
<?php if(!$filas): ?>
<div class="empty-state"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg>
<h3>El próximo control empieza aquí</h3>
<p>No hay registros para estos filtros. Crea uno nuevo o cambia la búsqueda.</p>
</div>
<?php else: ?>
<div class="scroll"><table><thead><tr><th>REGISTRO</th>
<th>TIPO / DESCRIPCIÓN</th>
<th>NIVEL</th>
<th>ESTADO</th>
<th>RESULTADO</th>
<th></th>
</tr>
</thead>
<tbody>
<?php foreach($filas as $fila): ?>
<tr><td><span class="record-code"><?= e($fila['codigo']) ?></span><small class="cell-secondary"><?= e($fila['created_at']) ?> UTC</small></td>
<td><span class="record-type"><?= e(ucfirst($fila['datos']['tipo'])) ?></span><small class="cell-secondary"><?= e(mb_strimwidth($fila['descripcion'],0,100,'…')) ?></small></td>
<td><span class="level-pill"><?= e((string)$fila['datos']['nivel_proteccion']) ?></span></td>
<td><span class="<?= $fila['estado']==='Cerrado'?'neutral-badge':'tag-warning' ?>"><?= e($fila['estado']) ?></span></td>
<td><span class="result-<?= ($fila['datos']['resultado']??'')==='aprobado'?'approved':'pending' ?>"><?= e(ucfirst($fila['datos']['resultado']??'Sin decisión')) ?></span></td>
<td><a class="detail-link" href="/m13/<?= e((string)$fila['id']) ?>" aria-label="Ver detalle de <?= e($fila['codigo']) ?>">Ver detalle <span aria-hidden="true">↗</span></a></td>
</tr>
<?php endforeach ?>
</tbody></table></div><?php endif ?>
<nav class="pagination" aria-label="Paginación PBIP"><?php if($pagina>1): ?>
<a href="/m13?<?= e(http_build_query(['q'=>$q,'estado'=>$estado,'pagina'=>$pagina-1])) ?>">Anterior</a><?php endif ?>
<span>Página <?= e((string)$pagina) ?></span><?php if($siguiente): ?>
<a href="/m13?<?= e(http_build_query(['q'=>$q,'estado'=>$estado,'pagina'=>$pagina+1])) ?>">Siguiente</a><?php endif ?>
</nav>
<div class="registry-footnote"><span class="status-dot"></span> Cada alta y modificación conserva su historial de auditoría.</div></section>
<section class="visit-decision">
<div class="visit-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#ship"></use></svg></div>
<p class="eyebrow">REVISIÓN POR VISITA</p>
<h2>Decisión de seguridad</h2>
<div class="visit-count"><strong><?= $aprobadas ?><span> / <?= count($visitas) ?></span></strong><small>visitas con aprobación PBIP</small></div>
<div class="visit-cards">
<?php foreach($visitas as $visita): $demo=json_decode($visita['datos_json'],true)['demo']??false; ?>
<article class="visit-card">
<div class="visit-card-top"><b><?= e($visita['codigo']) ?></b><span class="<?= $visita['autorizado']?'tag':'tag-warning' ?>"><?= $visita['autorizado']?'Aprobada':'No autorizada' ?></span></div>
<p class="visit-vessel"><?= e($visita['buque']) ?></p><?php if($demo): ?>
<small>Visita ficticia de demostración</small><?php endif ?>
</article><?php endforeach ?>
<?php if(!$visitas): ?>
<p class="muted">Todavía no hay visitas registradas.</p>
<?php endif ?>
</div>
<div class="decision-note">Solo el último control cerrado y aprobado permite superar PBIP. Esta revisión no reemplaza la comprobación de profundidad del muelle.</div>
</section>
</div>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
