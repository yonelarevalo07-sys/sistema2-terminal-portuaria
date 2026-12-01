<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm19/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">PRECINTO / IDENTIDAD FIRMADA</p>
<h1><?= e($fila['datos']['numero_precinto']) ?></h1>
<p class="muted"><?= e($fila['numero']) ?> · <?= e($fila['codigo']) ?></p>
</div>
<span class="neutral-badge"><?= e($fila['estado']) ?></span></div>
<p><a href="/m19">Volver a precintos</a> · <a href="/m19/verificar">Verificar contenido QR</a></p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section class="seal-layout">
<div class="qr-card"><img src="/m19/<?= (int)$fila['id'] ?>/qr" alt="Código QR del precinto <?= e($fila['datos']['numero_precinto']) ?>" width="352" height="352"><b><?= e($fila['datos']['numero_precinto']) ?>
</b><span><?= e($fila['numero']) ?></span></div>
<div><h2>Identificación verificable</h2><dl class="record-detail"><dt>Estadía</dt><dd><?= e(\App\Nucleo\Presencia::etiqueta($fila['datos'])) ?>
</dd><dt>Firma</dt><dd>HMAC-SHA256 · versión <?= (int)$fila['datos']['clave_version'] ?></dd><dt>Emisión UTC</dt><dd><?= e($fila['created_at']) ?>
</dd><dt>Estado</dt><dd><?= e($fila['estado']) ?></dd></dl><p class="muted">Escanea con un lector QR y pega su contenido en «Verificar contenido QR». También puedes copiarlo desde aquí.</p><label for="texto-qr">Contenido del QR</label><textarea id="texto-qr" rows="5" readonly class="qr-content"><?= e($texto) ?>
</textarea><?php if(isset($fila['datos']['motivo_retiro'])): ?>
<p class="notice"><?= e($fila['datos']['motivo_retiro']) ?></p><?php endif ?>
</div>
</section>
<?php if($fila['estado']==='Activo' && Permisos::puede('m19','editar')): ?>
<section class="form-card"><h2>Retirar o rechazar precinto</h2><p class="muted">Este cambio es definitivo. El número y su historial se conservan.</p><form method="post" action="/m19/<?= (int)$fila['id'] ?>/estado"><?= Csrf::campo() ?>
<label>Nuevo estado<select name="estado"><option value="Retirado">Retirado</option><option value="Rechazado">Rechazado</option></select></label><label>Motivo<textarea name="motivo" minlength="5" maxlength="500" required></textarea></label><button class="button-outline">Confirmar cambio de estado</button></form></section><?php endif ?>
<?php require dirname(__DIR__, 2).'/vistas/fragmentos/auditoria.php'; ?>
<?php break;

    case 'm19/formulario': ?>
<?php $v=fn($k)=>is_string($_POST[$k]??null)?$_POST[$k]:''; ?>
<p class="eyebrow">PRECINTOS / EMISIÓN</p>
<h1>Emitir precinto QR</h1>
<p><a href="/m19">Volver a precintos</a></p>
<section class="form-card">
<h2>Identifica el precinto físico</h2>
<p class="muted">El número debe ser único. Solo se permite un precinto activo por contenedor, asociado a su estadía actual.</p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="/m19/guardar"><?= Csrf::campo() ?><label for="contenedor">Contenedor</label><select id="contenedor" name="contenedor_id" required>
<option value="">Selecciona un contenedor con ingreso activo</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>" <?= $v('contenedor_id')===(string)$c['id']?'selected':'' ?>><?= e($c['numero']) ?></option><?php endforeach ?>
</select><label for="numero_precinto">Número del precinto</label><input id="numero_precinto" name="numero_precinto" value="<?= e($v('numero_precinto')) ?>" required minlength="3" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9-]{2,49}" placeholder="TPBS-000001">
<p class="muted">Letras, números y guiones. La firma y el código QR se generan en el servidor.</p>
<button>Generar QR firmado</button></form>
</section>
<?php break;

    case 'm19/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">TRAZABILIDAD DE LA CARGA / M19</p>
<h1>Precintos QR</h1>
<p class="muted">Identificación firmada y control de vigencia para cada estadía del contenedor.</p>
</div>
<div class="form-actions"><a class="button-outline" href="/m19/verificar">Verificar QR</a><?php if(Permisos::puede('m19','crear')): ?>
<a class="button-link" href="/m19/nuevo">Emitir precinto</a><?php endif ?>
</div>
</div>
<div class="workflow-banner"><b>Un precinto, una estadía</b>
<p>La firma HMAC permite detectar alteraciones. Al confirmar una salida Gate o una carga al buque, el precinto se retira automáticamente y su número no se reutiliza.</p>
</div>
<section><div class="section-heading"><h2>Registro de precintos</h2><span class="neutral-badge">QR firmado</span></div>
<form class="search-form" method="get"><label for="q">Buscar contenedor o precinto</label><input id="q" name="q" maxlength="100" value="<?= e($q) ?>"><button>Buscar</button></form>
<div class="scroll">
<table>
<thead>
<tr>
<th>PRECINTO</th>
<th>CONTENEDOR</th>
<th>ESTADÍA</th>
<th>ESTADO</th>
<th>FECHA UTC</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m19/<?= (int)$f['id'] ?>"><?= e($f['datos']['numero_precinto']) ?></a></td>
<td><?= e($f['numero']) ?></td>
<td><?= e(\App\Nucleo\Presencia::etiqueta($f['datos'])) ?></td>
<td><span class="neutral-badge"><?= e($f['estado']) ?></span></td>
<td><?= e($f['created_at']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5" class="empty-state">No hay precintos emitidos. Selecciona un contenedor que ya ingresó por Gate o por descarga.</td>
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

    case 'm19/verificar': ?>
<?php $mensajes=['autentico'=>['Precinto auténtico y vigente','La firma es correcta y el precinto está activo para la estadía actual del contenedor.'],'no_vigente'=>['Precinto auténtico, sin vigencia','La firma es correcta, pero el precinto está retirado, rechazado o corresponde a otra estadía. No autoriza una salida.'],'falso'=>['QR no válido','El contenido no coincide con un precinto firmado por este sistema. Revisa el texto completo.']]; ?>
<p class="eyebrow">PRECINTOS / VERIFICACIÓN</p>
<h1>Verificar precinto QR</h1>
<p><a href="/m19">Volver a precintos</a></p>
<section class="form-card">
<h2>Comprueba firma y vigencia</h2>
<p class="muted">Pega el texto obtenido por tu lector QR. La verificación consulta la firma, el registro y la estadía actual.</p>
<?php if($resultado): ?>
<div class="inspection-result <?= $resultado==='autentico'?'success':($resultado==='falso'?'danger':'warning') ?>" role="status"><b><?= e($mensajes[$resultado][0]) ?></b>
<p><?= e($mensajes[$resultado][1]) ?></p>
</div>
<?php endif ?>
<form method="post" action="/m19/verificar"><?= Csrf::campo() ?><label for="texto">Contenido completo del código QR</label><textarea id="texto" name="texto" rows="7" maxlength="4096" required class="qr-content"><?= e($texto) ?>
</textarea><button>Verificar firma y vigencia</button></form></section>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
