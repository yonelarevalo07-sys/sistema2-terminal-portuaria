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
