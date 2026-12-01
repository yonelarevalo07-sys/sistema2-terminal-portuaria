<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm03/detalle': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">MAQUINARIA / M03</p>
<h1><?= e($fila['codigo']) ?></h1>
<p class="muted"><?= e($fila['datos']['tipo']) ?> · máquina <?= (int)$fila['datos']['numero'] ?></p>
</div>
<a class="button-outline" href="/m03">Volver</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section>
<h2>Estado: <?= e($fila['estado']) ?></h2>
<dl>
<dt>Horas acumuladas</dt>
<dd><?= e($fila['datos']['horas_uso']) ?></dd>
<dt>Posición X, Z</dt>
<dd><?= e($fila['datos']['posicion']['x']) ?>, <?= e($fila['datos']['posicion']['z']) ?></dd>
</dl>
<?php if(Permisos::puede('m03','editar') && $fila['estado']!=='En mantenimiento'): ?>
<form method="post" action="/m03/<?= (int)$fila['id'] ?>/actualizar"><?= Csrf::campo() ?>
<div class="grid-form"><label>Horas de uso<input name="horas_uso" type="number" min="<?= e($fila['datos']['horas_uso']) ?>" max="1000000" step="0.01" value="<?= e($fila['datos']['horas_uso']) ?>" required></label><label>Posición X<input name="x" type="number" min="-1000" max="1000" step="0.01" value="<?= e($fila['datos']['posicion']['x']) ?>" required></label><label>Posición Z<input name="z" type="number" min="-1000" max="1000" step="0.01" value="<?= e($fila['datos']['posicion']['z']) ?>" required></label></div>
<button>Actualizar</button></form>
<form method="post" action="/m03/<?= (int)$fila['id'] ?>/disponibilidad"><?= Csrf::campo() ?><input type="hidden" name="estado" value="<?= $fila['estado']==='Operativa'?'Fuera de servicio':'Operativa' ?>"><button><?= $fila['estado']==='Operativa'?'Marcar fuera de servicio':'Restablecer operativa' ?>
</button></form>
<?php endif ?>
</section>
<?php break;

    case 'm03/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">MAQUINARIA / M03</p>
<h1>Máquinas portuarias</h1>
<p class="muted">Inventario de grúas STS, RTG y vehículos AGV.</p>
</div>
<a class="button-outline" href="/m03/3d">Ver en 3D</a></div>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="workflow-banner"><b>Capacidad del parque</b><p>Máximo 4 STS, 10 RTG y 12 AGV. Las horas de uso acumuladas sirven para programar el mantenimiento preventivo.</p></div>
<?php if(Permisos::puede('m03','crear')): ?>
<section class="form-card"><h2>Registrar máquina</h2><form method="post" action="/m03"><?= Csrf::campo() ?><div class="grid-form"><label>Tipo<select name="tipo"><option>STS</option>
<option>RTG</option>
<option>AGV</option>
</select></label><label>Número<input name="numero" type="number" min="1" max="999" required></label><label>Posición X<input name="x" type="number" min="-1000" max="1000" step="0.01" value="0" required></label><label>Posición Z<input name="z" type="number" min="-1000" max="1000" step="0.01" value="0" required></label></div>
<button>Registrar</button></form>
</section><?php endif ?>
<section><h2>Inventario</h2><div class="scroll"><table><thead><tr><th>CÓDIGO</th>
<th>TIPO</th>
<th>HORAS</th>
<th>POSICIÓN</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m03/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a></td>
<td><?= e($f['datos']['tipo']) ?></td>
<td><?= e($f['datos']['horas_uso']) ?></td>
<td><?= e($f['datos']['posicion']['x']) ?>, <?= e($f['datos']['posicion']['z']) ?></td>
<td><?= e($f['estado']) ?></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay máquinas registradas.</td>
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

    case 'm03/maquinas3d': ?>
<?php ?>
<div class="page-intro module-intro"><div><p class="eyebrow">GEMELO 3D / MAQUINARIA</p><h1>Grúas y AGVs en 3D</h1><p class="lead">Explora los equipos de la terminal y sus últimas maniobras.</p></div><a class="button-link button-outline" href="/m03">Ver inventario <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a></div>
<section class="viewer-section">
<div class="viewer-toolbar"><label for="maq-enfoque">Equipo<select id="maq-enfoque"><option value="">Todos los equipos</option></select></label><span class="viewer-status" id="maq-estado" role="status">Cargando equipos…</span></div>
<div class="viewer-layout">
<div class="viewer-3d" id="maquinas-3d" data-api="/api/3d/maquinas" <?= $patio?'data-patio="/api/3d/patio"':'' ?> role="region" aria-label="Modelo 3D de grúas y AGVs"><p class="viewer-fallback">Cargando modelo 3D…</p></div>
<aside class="viewer-panel" aria-live="polite"><h3>Máquina seleccionada</h3><dl class="record-detail" id="maq-ficha"><dt>Explora el escenario</dt><dd>Selecciona un equipo para consultar su estado y posición.</dd></dl><h3>Últimas maniobras</h3><ol id="maq-eventos"></ol><div class="type-legend"><span><i class="sts"></i>STS</span><span><i class="rtg"></i>RTG</span><span><i class="agv"></i>AGV</span><span><i class="mant"></i>Mantenimiento</span></div></aside>
</div>
<p class="viewer-instructions">Usa Mover y arrastra para desplazarte. Doble clic para cambiar el punto de giro.</p>
<p class="registry-footnote">Posiciones y estados registrados en la terminal. Las maniobras confirmadas se representan con recorridos aproximados; la animación no modifica operaciones. Los equipos en mantenimiento se muestran en rojo y no se animan.</p>
</section>
<script type="module" src="/assets/js/maquinas3d.js?v=20261123-camara"></script>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
