<?php

use App\Nucleo\Auth;
use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'm04/detalle': ?>
<?php $d=$fila['datos']; $estados=['Programada'=>['Atracada','Cancelada'],'Atracada'=>['Operando'],'Operando'=>['Zarpó']]; ?>
<div class="page-heading"><div><p class="eyebrow">OPERACIONES / VISITA DE BUQUE</p><h1><?= e($fila['buque']) ?></h1><p class="muted"><?= e($fila['codigo']) ?></p></div>
<span class="neutral-badge"><?= e($fila['estado']) ?></span></div>
<p><a href="/m04">Volver a visitas</a><?php if($fila['estado']==='Programada'&&Permisos::puede('m04','editar')&&(int)Auth::usuario()['rol_id']!==4): ?>
 · <a href="/m04/<?= (int)$fila['id'] ?>/editar">Reprogramar visita</a><?php endif ?>
</p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<div class="marine-checks">
<article><span>Control PBIP</span><b><?= $pbip?'Aprobado':'Pendiente o rechazado' ?></b></article>
<article><span>Calado del buque</span><b><?= e((string)$fila['calado']) ?> m</b></article>
<article><span>Calado permitido en muelle</span><b><?= $capacidad===null?'Sin mediciones':e(number_format($capacidad,2,',','')).' m' ?></b></article>
</div>
<section>
<h2>Detalle de la programación</h2>
<dl class="record-detail">
<dt>Muelle</dt>
<dd><?= isset($d['muelle'])?'Muelle '.(int)$d['muelle']:'Por asignar' ?></dd>
<?php foreach(['eta'=>'Llegada prevista','etd'=>'Salida prevista','ata'=>'Llegada real','atd'=>'Salida real'] as $k=>$nombre): ?>
<dt><?= e($nombre) ?></dt><dd><?= e($d[$k]??'Sin registrar') ?></dd><?php endforeach ?>
<dt>Descripción</dt><dd><?= e($fila['descripcion']) ?></dd></dl></section>
<?php if(Permisos::puede('m04','editar')&&isset($estados[$fila['estado']])): ?>
<section class="form-card">
<h2>Actualizar estado operativo</h2>
<p class="muted">El servidor comprueba los requisitos al confirmar el atraque. Una visita que zarpó o fue cancelada no se reabre.</p>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/estado"><?= Csrf::campo() ?><label>Nuevo estado<select name="estado"><?php foreach($estados[$fila['estado']] as $estado): ?>
<option><?= e($estado) ?></option><?php endforeach ?>
</select></label><button>Confirmar estado</button></form>
</section><?php endif ?>
<?php


$declaracion=$fila['datos']['manifiesto']??['estado'=>'Borrador','revision'=>0,'contenedores'=>[]];

$editableManifiesto=in_array($fila['estado'],['Programada','Atracada'],true)&&$declaracion['estado']==='Borrador'&&Permisos::puede('m04','editar')&&(int)Auth::usuario()['rol_id']!==4;
$revisionManifiesto=(int)$declaracion['revision'];
$estadoManifiesto=isset($fila['datos']['manifiesto'])||in_array($fila['estado'],['Programada','Atracada'],true)?$declaracion['estado']:'Sin registro';
?>
<section id="manifiesto-llegada" class="manifest-panel">
<div class="section-heading">
<div>
<p class="eyebrow">DECLARACIÓN DE CARGA</p>
<h2>Manifiesto de llegada</h2>
</div>
<span class="<?= $declaracion['estado']==='Confirmado'?'tag':'neutral-badge' ?>"><?= e($estadoManifiesto) ?></span></div>
<p class="muted">Declara los contenedores que trae <?= e($fila['buque']) ?> para esta visita. Confirma la lista antes de planificar descargas. Los contenedores declarados que no se descarguen pueden continuar en tránsito.</p>
<?php if(isset($declaracion['confirmado_en'])): ?>
<div class="manifest-summary"><b><?= count($filasManifiesto) ?> contenedores declarados</b><span>Confirmado por usuario #<?= (int)$declaracion['confirmado_por'] ?> · <?= e($declaracion['confirmado_en']) ?>
</span></div>
<?php endif ?>
<?php if($filasManifiesto): ?>
<div class="scroll"><table><thead><tr><th>CONTENEDOR</th>
<th>TIPO / TAMAÑO</th>
<th>RECEPCIÓN EN ESTA VISITA</th><?php if($editableManifiesto): ?>
<th>ACCIÓN</th><?php endif ?>
</tr>
</thead>
<tbody><?php foreach($filasManifiesto as $declarado): ?>
<tr><td><?= e($declarado['numero']) ?></td>
<td><?= e($declarado['tipo']) ?> · <?= (int)$declarado['tamano'] ?> pies</td>
<td><span class="<?= $declarado['recibido']?'tag':'neutral-badge' ?>"><?= $declarado['recibido']?'Descargado':'Sin descarga confirmada' ?></span></td><?php if($editableManifiesto): ?>
<td>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/manifiesto"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $revisionManifiesto ?>"><input type="hidden" name="contenedor_id" value="<?= (int)$declarado['id'] ?>"><button class="button-outline" name="accion" value="retirar">Retirar del borrador</button></form>
</td>
<?php endif ?>
</tr><?php endforeach ?>
</tbody>
</table>
</div><?php else: ?>
<div class="empty-state"><?= in_array($fila['estado'],['Operando','Zarpó','Cancelada'],true)?'Esta visita no tiene un manifiesto registrado. Se conserva su historial anterior.':'Todavía no hay contenedores declarados para esta llegada.' ?>
</div>
<?php endif ?>
<?php if($editableManifiesto): ?>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/manifiesto" class="manifest-add"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $revisionManifiesto ?>"><label>Contenedores del manifiesto<select name="contenedores[]" multiple size="8" required aria-describedby="ayuda-manifiesto-multiple">
<?php foreach($contenedores as $c): if(in_array((int)$c['id'],$declaracion['contenedores'],true))continue; ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><p id="ayuda-manifiesto-multiple" class="muted">Selecciona hasta 200 contenedores con Ctrl o usa Mayús para un rango. El manifiesto admite hasta 500 en total. El lote se añade completo o se revierte si falla una validación.</p><button name="accion" value="agregar">Añadir seleccionados a la declaración</button></form><?php if($filasManifiesto): ?>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/manifiesto" class="manifest-confirm"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $revisionManifiesto ?>">
<p class="muted">Al confirmar se fija la declaración: no se podrán añadir ni retirar contenedores.</p>
<button name="accion" value="confirmar">Confirmar manifiesto de llegada</button></form>
<?php endif ?>
<?php endif ?>
<?php if($declaracion['estado']==='Confirmado'): ?>
<p class="notice">Declaración confirmada e inmutable. La descarga comprueba este manifiesto, el orden del plan y la presencia del contenedor.</p>
<?php endif ?>
</section>
<?php

$revision=(int)($fila['datos']['revision_secuencia']??0);
$planEditable=in_array($fila['estado'],['Programada','Atracada'],true)&&Permisos::puede('m04','editar')&&(int)Auth::usuario()['rol_id']!==4;
$completadas=count(array_filter($pasos,fn($p)=>$p['estado']==='Completada'));
$siguiente=null;foreach($pasos as $p)if($p['estado']==='Pendiente'){$siguiente=(int)$p['orden'];break;}
?>
<section id="secuencia-maniobras" class="sequence-panel">
<div class="section-heading">
<div>
<p class="eyebrow">PLAN Y EJECUCIÓN</p>
<h2>Secuencia de carga y descarga</h2>
</div>
<span class="neutral-badge"><?= $completadas ?> de <?= count($pasos) ?> completadas</span></div>
<p class="muted">Las descargas deben estar declaradas en el manifiesto confirmado. Organiza las maniobras antes de iniciar las operaciones; el plan se congela al pasar a Operando y cada confirmación registra el responsable y la hora del servidor.</p>
<?php if($pasos): ?>
<div class="scroll"><table><thead><tr><th>ORDEN</th>
<th>CONTENEDOR / PRESENCIA ACTUAL</th>
<th>MANIOBRA</th>
<th>ESTADO / HORA REAL</th>
<th>ACCIONES</th>
</tr>
</thead>
<tbody><?php foreach($pasos as $paso): ?>
<tr><td><span class="sequence-order"><?= (int)$paso['orden'] ?></span></td>
<td><?= e($paso['numero']) ?><small class="cell-secondary presence-label"><?= e(match($paso['presencia']['ubicacion']){'terminal'=>'En la terminal','buque'=>'A bordo · buque #'.$paso['presencia']['buque_id'],default=>'Fuera de la terminal'}) ?>
</small></td>
<td><?= e(ucfirst($paso['operacion'])) ?></td>
<td><span class="<?= $paso['estado']==='Completada'?'tag':'neutral-badge' ?>"><?= e($paso['estado']) ?></span><?php if($paso['estado']==='Completada'&&!isset($paso['presencia_version'])): ?>
<small class="cell-secondary">Registro documental anterior</small><?php endif ?>
<?php if(isset($paso['fecha_real'])): ?>
<small class="cell-secondary"><?= e($paso['fecha_real']) ?> · Usuario #<?= (int)$paso['usuario_id'] ?><?= isset($paso['maquina_codigo'])?' · '.e($paso['maquina_codigo']):'' ?></small><?php endif ?>
</td>
<td>
<?php if($planEditable): ?>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/secuencia" class="sequence-actions"><?= Csrf::campo() ?>
<input type="hidden" name="revision" value="<?= $revision ?>"><input type="hidden" name="orden" value="<?= (int)$paso['orden'] ?>"><?php if($paso['orden']>1): ?>
<button class="button-outline" name="accion" value="subir" aria-label="Subir maniobra <?= (int)$paso['orden'] ?>">↑</button><?php endif ?>
<?php if($paso['orden']<count($pasos)): ?>
<button class="button-outline" name="accion" value="bajar" aria-label="Bajar maniobra <?= (int)$paso['orden'] ?>">↓</button><?php endif ?>
<button class="button-outline" name="accion" value="retirar">Retirar del plan</button></form>
<?php elseif($fila['estado']==='Operando'&&(int)$paso['orden']===$siguiente&&Permisos::puede('m04','editar')): ?>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/secuencia"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $revision ?>"><input type="hidden" name="orden" value="<?= (int)$paso['orden'] ?>"><?php if($gruas): ?>
<label class="compact-label">Grúa STS<select name="maquina_id" required><?php foreach($gruas as $g): ?>
<option value="<?= (int)$g['id'] ?>"><?= e($g['codigo']) ?></option><?php endforeach ?>
</select></label><?php endif ?>
<button name="accion" value="ejecutar">Confirmar <?= e($paso['operacion']) ?></button></form><?php else: ?>
—<?php endif ?>
</td></tr><?php endforeach ?></tbody></table></div><?php else: ?><div class="empty-state">Esta visita todavía no tiene maniobras planificadas.</div><?php endif ?>
<?php if($planEditable): ?>
<form method="post" action="/m04/<?= (int)$fila['id'] ?>/secuencia" class="sequence-add"><?= Csrf::campo() ?><input type="hidden" name="revision" value="<?= $revision ?>"><input type="hidden" name="accion" value="agregar">
<div class="grid-form"><label>Contenedor de la maniobra<select name="contenedor_id" required>
<option value="">Seleccionar contenedor</option>
<?php foreach($contenedores as $c): ?>
<option value="<?= (int)$c['id'] ?>"><?= e($c['numero']) ?></option><?php endforeach ?>
</select></label><label>Tipo de maniobra<select name="operacion"><option value="descarga">Descarga del buque</option>
<option value="carga">Carga al buque</option>
</select></label></div>
<button>Añadir al final de la secuencia</button></form><?php endif ?>
<p class="notice">La descarga abre una estadía marítima y habilita la asignación en patio. La carga exige patio liberado, EIR y precinto vigentes; retira el precinto y registra el contenedor a bordo. Los pasos Gate históricos se conservan. Las maniobras documentales anteriores no cambian la presencia.</p>
</section>
<?php require dirname(__DIR__, 2).'/vistas/fragmentos/auditoria.php'; ?>
<?php break;

    case 'm04/formulario': ?>
<?php $v=fn($k)=>is_scalar($datos[$k]??null)?(string)$datos[$k]:''; ?>
<p class="eyebrow">BUQUES / PROGRAMACIÓN</p>
<h1><?= e($titulo) ?></h1>
<p><a href="/m04">Volver a visitas</a></p>
<section class="form-card">
<h2>Reserva del muelle</h2>
<p class="muted">Horarios locales de Lima. El final de una reserva puede coincidir con el inicio de la siguiente.</p>
<?php if($error): ?>
<p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= $id?'/m04/'.(int)$id.'/guardar':'/m04/guardar' ?>"><?= Csrf::campo() ?><label>Buque<select name="buque_id" required>
<option value="">Seleccionar buque</option>
<?php foreach($buques as $b): ?>
<option value="<?= (int)$b['id'] ?>" <?= $v('buque_id')===(string)$b['id']?'selected':'' ?>><?= e($b['nombre']) ?> · calado <?= e((string)$b['calado']) ?> m</option><?php endforeach ?>
</select></label>
<?php if (!$buques): ?>
<p class="muted">Primero da de alta un buque. <?php if (Permisos::puede('admin', 'editar')): ?><a href="/admin/catalogo#buque">Abrir catálogo</a><?php else: ?>Solicita el alta a Administración.<?php endif ?></p>
<?php endif ?>
<label>Muelle<select name="muelle"><option value="1">Muelle 1</option>
<option value="2" <?= $v('muelle')==='2'?'selected':'' ?>>Muelle 2</option></select></label><div class="grid-form"><label>Llegada prevista (ETA)<input type="datetime-local" name="eta" value="<?= e($v('eta')) ?>" required></label><label>Salida prevista (ETD)<input type="datetime-local" name="etd" value="<?= e($v('etd')) ?>" required></label></div><label>Descripción de la visita<textarea name="descripcion" minlength="3" maxlength="1000" required><?= e($v('descripcion')) ?>
</textarea></label><button>Guardar programación</button></form></section>
<?php break;

    case 'm04/lista': ?>
<?php ?>
<div class="page-heading">
<div>
<p class="eyebrow">OPERACIONES MARÍTIMAS / M04</p>
<h1>Visitas de buques</h1>
<p class="muted">Programa llegadas, controla el atraque y conserva el historial operativo.</p>
</div>
<?php if(Permisos::puede('m04','crear')&&(int)Auth::usuario()['rol_id']!==4): ?>
<a class="button-link" href="/m04/nuevo">Programar visita</a><?php endif ?>
</div>
<div class="workflow-banner"><b>Del plan al atraque, con controles conectados</b>
<p>El atraque exige autorización PBIP, profundidad suficiente y un muelle disponible. Las horas reales de llegada y salida se toman del servidor.</p>
</div>
<section><h2>Programación de muelles</h2><div class="scroll"><table><thead><tr><th>VISITA / BUQUE</th>
<th>MUELLE</th>
<th>LLEGADA PREVISTA</th>
<th>SALIDA PREVISTA</th>
<th>ESTADO</th>
</tr>
</thead>
<tbody><?php foreach($filas as $f): ?>
<tr><td><a href="/m04/<?= (int)$f['id'] ?>"><?= e($f['codigo']) ?></a><small class="cell-secondary"><?= e($f['buque']) ?></small></td>
<td><?= isset($f['datos']['muelle'])?'Muelle '.(int)$f['datos']['muelle']:'Por asignar' ?></td>
<td><?= e($f['datos']['eta']??'Sin programación') ?></td>
<td><?= e($f['datos']['etd']??'Sin programación') ?></td>
<td><span class="neutral-badge"><?= e($f['estado']) ?></span></td>
</tr><?php endforeach ?>
<?php if(!$filas): ?>
<tr><td colspan="5">No hay visitas programadas.</td>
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
