<?php

switch ($seccionVista) {
    case 'm02/patio3d': ?>
<div class="page-intro module-intro">
<div>
<p class="eyebrow">GEMELO 3D / PATIO</p>
<h1>Patio en 3D</h1>
<p class="lead">Las mismas posiciones ocupadas de la grilla 2D, actualizadas cada 5 segundos.</p>
</div>
<span class="module-code">MÓDULO 02</span></div>
<p><a href="/m02">Volver a la grilla 2D</a></p>
<div class="operations-stats"><article><span>Posiciones ocupadas</span><strong id="patio-ocupadas"><?= e((string)$resumen['Ocupada']) ?></strong><small>Ubicaciones registradas</small></article>
<article><span>Posiciones libres</span><strong><?= e(number_format($resumen['Libre'],0,',',' ')) ?></strong><small>8 bloques · 20 filas · 10 columnas</small></article>
<article><span>Altura máxima</span><strong><?= (int)$maxima ?></strong><small>Niveles de apilado</small></article>
</div>
<section class="viewer-section">
<div class="viewer-toolbar"><label>Bloque<select id="patio-bloque">
<option value="">Todos</option>
<?php foreach(range('A','H') as $b): ?>
<option value="<?= $b ?>">Bloque <?= $b ?></option>
<?php endforeach ?>
</select></label><span class="viewer-status" id="patio-estado" role="status">Cargando…</span></div>
<div class="viewer-layout">
<div class="viewer-3d" id="patio-3d" data-api="/api/3d/patio" data-ficha="/api/3d/patio/contenedor/" role="region" aria-label="Modelo 3D del patio de contenedores">
<p class="viewer-fallback">Cargando modelo 3D…</p>
</div>
<aside class="viewer-panel" aria-live="polite">
<h3>Contenedor seleccionado</h3>
<dl class="record-detail" id="patio-ficha">
<dt>Estado</dt>
<dd>Seleccione un contenedor.</dd>
</dl>
<h3>Historial</h3>
<ol id="patio-historial"></ol>
<div class="type-legend"><span><i class="normal"></i>Normal</span><span><i class="reefer"></i>Reefer</span><span><i class="hazmat"></i>HAZMAT</span><span><i class="vacio"></i>Vacío</span></div>
</aside>
</div>
<p class="viewer-instructions">Usa Mover y arrastra para desplazarte. Doble clic para cambiar el punto de giro.</p>
<p class="registry-footnote">Cada contenedor representa una ubicación ocupada. Selecciona una unidad para consultar su ficha e historial; para asignar, mover o liberar posiciones, abre la grilla 2D.</p>
</section>
<script type="module" src="/assets/js/patio3d.js?v=20261123-camara"></script>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
