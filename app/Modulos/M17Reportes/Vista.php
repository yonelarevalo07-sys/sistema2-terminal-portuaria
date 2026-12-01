<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm17/detalle': ?>
<div class="page-heading">
<div>
<p class="eyebrow">REPORTES / M17</p>
<h1><?= e($fila['descripcion']) ?></h1>
<p class="muted"><?= e($fila['codigo']) ?> · <?= e($fila['estado']) ?></p>
</div>
<a href="/m17">Volver</a></div>
<?php if(isset($fila['datos']['filtros'])): $f=$fila['datos']['filtros']; ?>
<p class="workflow-banner">Selección: <?= e($f['desde']?:'Inicio del histórico') ?> a <?= e($f['hasta']?:'Sin límite de fecha') ?> · visita <?= e($f['visita_id']??'Todas') ?> · horario de Lima.</p>
<?php endif ?>
<?php if(isset($fila['datos']['alcance'])): $a=$fila['datos']['alcance']; ?>
<section class="workflow-banner" aria-labelledby="alcance-reporte">
<h2 id="alcance-reporte">Alcance del reporte</h2>
<p><?= (int)$a['incluidos'] ?> de <?= (int)$a['disponibles'] ?> registros de origen incluidos · <?= (int)$a['omitidos'] ?> omitidos.</p>
<?php foreach($fila['datos']['notas']??[] as $nota): ?><p><?= e($nota) ?></p><?php endforeach ?></section>
<?php else: ?>
<p class="workflow-banner">Documento anterior al control de alcance: no conserva el total de registros disponibles ni las omisiones. Genere un nuevo reporte para consultar esa información.</p>
<?php endif ?>
<section class="form-card report-signature">
<h2>Archivo firmado</h2>
<p>Generado: <?= e($fila['datos']['generado_en']) ?></p>
<p>Registros de origen: <?= (int)$fila['datos']['filas'] ?></p>
<?php if(!empty($fila['datos']['resumen'])): ?>
<dl class="record-detail"><?php foreach($fila['datos']['resumen'] as [$k,$v]): ?>
<dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach ?>
</dl><?php endif ?>
<p>SHA-256: <code><?= e($fila['hash_sha256']) ?></code></p><p>Firma HMAC: <code><?= e($fila['firma_hmac']) ?></code></p><a href="/m17/<?= (int)$fila['id'] ?>/archivo">Descargar PDF</a></section>
<?php break;

    case 'm17/lista': ?>
<?php ?>
<div class="page-heading"><div><p class="eyebrow">REPORTES / M17</p><h1>Reportes PDF</h1><p class="muted">Documentos operativos con huella SHA-256 y firma del servidor.</p></div></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if($resultado): ?><p class="workflow-banner" role="status"><b>Verificación: <?= e($resultado) ?></b></p><?php endif ?>
<?php $valor=fn($k)=>is_scalar($_POST[$k]??null)?(string)$_POST[$k]:''; ?>
<div class="grid-form report-tools">
<section class="form-card"><h2>Consultar y exportar</h2>
<form method="post" action="/m17/generar"><?= Csrf::campo() ?>
<label>Reporte<select name="tipo" required>
<option value="">Seleccione</option>
<?php foreach($tipos as $id=>$def): if(!in_array($def['modulo'],$visibles,true))continue; ?>
<option value="<?= (int)$id ?>" <?= $valor('tipo')===(string)$id?'selected':'' ?>><?= (int)$id ?>. <?= e($def['titulo']) ?></option>
<?php endforeach ?>
</select></label>
<div class="grid-form"><label>Desde<input type="date" name="desde" value="<?= e($valor('desde')) ?>"></label><label>Hasta<input type="date" name="hasta" value="<?= e($valor('hasta')) ?>"></label></div>
<label>Visita<select name="visita_id">
<option value="">Todas las visitas</option>
<?php foreach($visitas as $v): ?>
<option value="<?= (int)$v['id'] ?>" <?= $valor('visita_id')===(string)$v['id']?'selected':'' ?>><?= e($v['codigo']) ?></option>
<?php endforeach ?>
</select></label>
<p class="muted">La visita se aplica a estiba, productividad, PBIP y liquidaciones. Las fechas incluyen todo el día en horario de Lima; deje los campos vacíos para consultar todo el histórico.</p>
<div class="inline-form"><?php if(Permisos::puede('m17','crear')): ?>
<button>Generar reporte PDF</button><?php endif ?>
<button type="submit" formaction="/m17/exportar" class="button-outline">Exportar histórico CSV</button></div>
</form>
<p class="muted">El PDF conserva su límite de filas y avisa las omisiones. El CSV incluye todos los registros y detalles de la selección, con secciones y columnas identificadas; puede abrirlo en una hoja de cálculo.</p>
</section>
<section class="form-card">
<h2>Comprobar PDF</h2>
<form method="post" action="/m17/verificar" enctype="multipart/form-data"><?= Csrf::campo() ?><label>Archivo PDF<input type="file" name="pdf" accept="application/pdf,.pdf" required></label><button>Verificar autenticidad</button></form>
</section>
</div>
<section><h2>Reportes generados</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>REPORTE</th>
<th>REGISTROS</th>
<th>GENERADO</th>
<th>ARCHIVO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m17/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['descripcion']) ?></td>
<td><?= (int)$f['datos']['filas'] ?><?php if(!empty($f['datos']['alcance']['omitidos'])): ?>
<br><small>Selección parcial: <?= (int)$f['datos']['alcance']['omitidos'] ?> omitidos</small><?php endif ?>
</td>
<td><?= e($f['datos']['generado_en']) ?></td>
<td><a href="/m17/<?= (int)$f['id'] ?>/archivo">PDF</a></td></tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">Todavía no hay reportes generados.</td>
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
