<?php

use App\Nucleo\Csrf;
use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'admin': ?>
<?php $idsPendientes=array_fill_keys(array_column($solicitudes,'id'),true); ?>
<p class="eyebrow">ADMINISTRACIÓN</p><h1>Usuarios y permisos</h1><p>Solo el Administrador puede modificar accesos. Los cambios se registran en auditoría.</p>
<p><a class="button-outline" href="/admin/catalogo">Abrir catálogo operativo</a></p>
<?php if($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<section class="employee-requests" aria-labelledby="solicitudes-empleados">
<div class="registry-heading"><div><p class="eyebrow">ALTA DE PERSONAL</p><h2 id="solicitudes-empleados">Solicitudes de empleados</h2></div><span class="badge"><?= count($solicitudes) ?> <?= count($solicitudes)===1?'pendiente':'pendientes' ?></span></div>
<p>Revisa la identidad y el tipo de empleado antes de activar su acceso.</p>
<?php if(!$solicitudes): ?><p class="muted">No hay solicitudes pendientes de activación.</p><?php endif ?>
<?php foreach($solicitudes as $s): ?>
<article class="employee-request">
<div class="employee-request-person"><strong><?= e($s['nombre']) ?></strong><span><?= e($s['email']) ?></span><small>Solicita: <?= e($s['rol']) ?> · <?= e($s['created_at']) ?> UTC</small></div>
<?php if(Permisos::puede('admin','editar')): ?>
<form class="employee-approval" method="post" action="/admin/solicitudes/<?= (int)$s['id'] ?>/activar">
<?= Csrf::campo() ?>
<label for="rol-solicitud-<?= (int)$s['id'] ?>">Tipo de empleado a activar<select id="rol-solicitud-<?= (int)$s['id'] ?>" name="rol_id" required>
<?php foreach($rolesEmpleados as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)$r['id']===(int)$s['rol_id']?'selected':'' ?>><?= e($r['nombre']) ?></option><?php endforeach ?>
</select></label><button type="submit">Activar cuenta</button>
</form>
<?php endif ?>
</article>
<?php endforeach ?>
</section>
<section>
<h2>Cuentas registradas</h2>
<div class="scroll">
<table>
<tr>
<th>ID</th>
<th>Nombre</th>
<th>Correo</th>
<th>Rol</th>
<th>Estado</th>
</tr>
<?php foreach($usuarios as $u): ?>
<tr>
<td><?= e((string)$u['id']) ?></td>
<td><?= e($u['nombre']) ?></td>
<td><?= e($u['email']) ?></td>
<td><?= e($u['rol']) ?></td>
<td><?= $u['activo']?'Activo':(isset($idsPendientes[$u['id']])?'Pendiente de activación':'Inactivo') ?></td>
</tr>
<?php endforeach ?>
</table>
</div>
</section>
<section>
<h2>Crear o actualizar usuario</h2>
<p>Deje el ID en 0 para crear. Para editar, ingrese el ID de la tabla; una contraseña vacía conserva la actual.</p>
<form class="grid-form" method="post" action="/admin/usuarios"><?= Csrf::campo() ?><label>ID<input name="id" type="number" min="0" value="0" required></label><label>Nombre<input name="nombre" maxlength="120" required></label><label>Correo<input name="email" type="email" required></label><label>Contraseña<input name="clave" type="password" minlength="12" autocomplete="new-password"></label><label>Rol<select name="rol_id"><?php foreach($roles as $r): ?>
<option value="<?= e((string)$r['id']) ?>"><?= e($r['nombre']) ?></option><?php endforeach ?>
</select></label><label>Estado<select name="activo"><option value="1">Activo</option>
<option value="0">Inactivo</option>
</select></label><button>Guardar usuario</button></form>
</section>
<section>
<h2>Asignar permisos</h2>
<p>La asignación reemplaza los cuatro permisos del rol para el módulo seleccionado. El Administrador mantiene acceso completo.</p>
<form class="grid-form" method="post" action="/admin/permisos"><?= Csrf::campo() ?><label>Rol<select name="rol_id"><?php foreach($roles as $r): if($r['nombre']==='Administrador')continue; ?>
<option value="<?= e((string)$r['id']) ?>"><?= e($r['nombre']) ?></option><?php endforeach ?>
</select></label><label>Módulo<select name="modulo"><?php foreach(require dirname(__DIR__, 3).'/config/modulos.php' as $m): ?>
<option value="<?= e($m['codigo']) ?>"><?= e($m['codigo'].' · '.$m['nombre']) ?></option><?php endforeach ?>
</select></label><?php foreach(['ver','crear','editar','borrar'] as $a): ?>
<label class="check"><input type="checkbox" name="<?= e($a) ?>" value="1"> <?= e(ucfirst($a)) ?></label><?php endforeach ?>
<button>Guardar permisos</button></form>
<details><summary>Consultar matriz vigente</summary><div class="scroll"><table><tr><th>Rol</th>
<th>Módulo</th>
<th>Ver</th>
<th>Crear</th>
<th>Editar</th>
<th>Borrar</th>
</tr><?php foreach($permisos as $p): ?>
<tr><td><?= e($p['rol']) ?></td>
<td><?= e($p['modulo']) ?></td><?php foreach(['ver','crear','editar','borrar'] as $a): ?>
<td><?= $p['puede_'.$a]?'Sí':'—' ?></td><?php endforeach ?>
</tr><?php endforeach ?>
</table>
</div></details></section>
<section>
<h2>Últimos cambios auditados</h2>
<div class="scroll">
<table>
<tr>
<th>Fecha UTC</th>
<th>Responsable</th>
<th>Acción</th>
<th>Registro</th>
</tr>
<?php foreach($auditoria as $a): ?>
<tr>
<td><?= e($a['created_at']) ?></td>
<td><?= e($a['nombre']??'Sistema') ?></td>
<td><?= e($a['accion']) ?></td>
<td><?= e($a['tabla'].' #'.$a['registro_id']) ?></td>
</tr>
<?php endforeach ?>
</table>
</div>
</section>
<?php break;

    case 'admin/catalogo':
        $valor = static function (string $tipo, string $campo) use ($formulario, $entrada): string {
            $dato = $entrada[$campo] ?? '';
            return $formulario === $tipo && is_string($dato) ? $dato : '';
        };
        $consulta = $busqueda === '' ? '' : '?q=' . rawurlencode($busqueda);
        ?>
<div class="page-heading"><div><p class="eyebrow">ADMINISTRACIÓN</p><h1>Catálogo operativo</h1><p>Registra las navieras, buques y contenedores que se usarán en las operaciones.</p></div></div>
<p><a class="button-outline" href="/admin">Volver a usuarios y permisos</a></p>
<?php if ($error): ?><p class="error-acceso" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($pruebasCargadas): ?><p class="notice" role="status">Ejemplos guardados.</p><?php endif ?>
<?php if ($puedeCargarPruebas): ?>
<section class="form-card">
    <h2>Ejemplos para practicar</h2>
    <p>Crea registros identificados como «Prueba» en la misma base de datos, para usarlos desde las pantallas habituales.</p>
    <form method="post" action="/admin/catalogo/pruebas">
        <?= Csrf::campo() ?>
        <button type="submit">Crear ejemplos editables</button>
    </form>
</section>
<?php endif ?>

<form class="search-form" method="get" action="/admin/catalogo">
    <label for="buscar-catalogo">Buscar por código, nombre, IMO o número de contenedor</label>
    <input type="search" id="buscar-catalogo" name="q" maxlength="100" value="<?= e($busqueda) ?>">
    <button type="submit">Buscar</button>
    <?php if ($busqueda !== ''): ?><a href="/admin/catalogo">Limpiar búsqueda</a><?php endif ?>
</form>
<?php if ($masCoincidencias): ?>
<p class="notice" role="status">Se muestran hasta 20 coincidencias por tipo. Usa el código o número exacto para localizar un registro.</p>
<?php endif ?>

<section class="form-card" id="naviera">
    <h2>Registrar naviera</h2>
    <?php if ($guardado === 'naviera'): ?><p class="notice" role="status"><?= e($aviso) ?></p><?php endif ?>
    <?php if ($eliminado === 'naviera'): ?><p class="notice" role="status">La naviera se eliminó del catálogo.</p><?php endif ?>
    <form class="grid-form" method="post" action="/admin/catalogo/naviera">
        <?= Csrf::campo() ?>
        <label>Código <input name="codigo" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{0,31}" value="<?= e($valor('naviera', 'codigo')) ?>" required></label>
        <label>Nombre <input name="nombre" maxlength="120" value="<?= e($valor('naviera', 'nombre')) ?>" required></label>
        <button type="submit">Guardar naviera</button>
    </form>
    <h3><?= $busqueda === '' ? 'Últimas navieras registradas' : 'Navieras encontradas' ?></h3>
    <?php if ($navierasRecientes): ?>
    <div class="scroll"><table><thead><tr><th scope="col">Código</th><th scope="col">Nombre</th><th scope="col">Acción</th></tr></thead><tbody>
    <?php foreach ($navierasRecientes as $naviera): ?>
        <tr><td><?= e($naviera['codigo']) ?></td><td><?= e($naviera['nombre']) ?></td>
            <td><a href="/admin/catalogo/naviera/<?= (int) $naviera['id'] ?>/eliminar<?= e($consulta) ?>" aria-label="Eliminar naviera <?= e($naviera['codigo']) ?>">Eliminar</a></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php else: ?><p class="muted"><?= $busqueda === '' ? 'Todavía no hay navieras registradas.' : 'No se encontraron navieras con esa búsqueda.' ?></p><?php endif ?>
</section>

<section class="form-card" id="buque">
    <h2>Registrar buque</h2>
    <?php if ($guardado === 'buque'): ?><p class="notice" role="status"><?= e($aviso) ?></p><?php endif ?>
    <?php if ($eliminado === 'buque'): ?><p class="notice" role="status">El buque se eliminó del catálogo.</p><?php endif ?>
    <?php if (!$navieras): ?><p class="muted">Registra primero la naviera del buque.</p><?php endif ?>
    <form class="grid-form" method="post" action="/admin/catalogo/buque">
        <?= Csrf::campo() ?>
        <label>Número IMO <input name="imo" inputmode="numeric" maxlength="7" pattern="[0-9]{7}" value="<?= e($valor('buque', 'imo')) ?>" required></label>
        <label>Nombre <input name="nombre" maxlength="120" value="<?= e($valor('buque', 'nombre')) ?>" required></label>
        <label>Naviera <select name="naviera_id" required>
            <option value="">Seleccione</option>
            <?php foreach ($navieras as $naviera): ?>
            <option value="<?= (int) $naviera['id'] ?>" <?= $valor('buque', 'naviera_id') === (string) $naviera['id'] ? 'selected' : '' ?>><?= e($naviera['codigo'] . ' · ' . $naviera['nombre']) ?></option>
            <?php endforeach ?>
        </select></label>
        <label>Eslora (m) <input name="eslora" type="number" min="0" step="any" value="<?= e($valor('buque', 'eslora')) ?>" required></label>
        <label>Calado (m) <input name="calado" type="number" min="0" step="any" value="<?= e($valor('buque', 'calado')) ?>" required></label>
        <button type="submit" <?= $navieras ? '' : 'disabled' ?>>Guardar buque</button>
    </form>
    <h3><?= $busqueda === '' ? 'Últimos buques registrados' : 'Buques encontrados' ?></h3>
    <?php if ($buquesRecientes): ?>
    <div class="scroll"><table><thead><tr><th scope="col">IMO</th><th scope="col">Nombre</th><th scope="col">Naviera</th><th scope="col">Acción</th></tr></thead><tbody>
    <?php foreach ($buquesRecientes as $buque): ?>
        <tr><td><?= e($buque['imo']) ?></td><td><?= e($buque['nombre']) ?></td><td><?= e($buque['naviera']) ?></td>
            <td><a href="/admin/catalogo/buque/<?= (int) $buque['id'] ?>/eliminar<?= e($consulta) ?>" aria-label="Eliminar buque <?= e($buque['nombre']) ?>">Eliminar</a></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php else: ?><p class="muted"><?= $busqueda === '' ? 'Todavía no hay buques registrados.' : 'No se encontraron buques con esa búsqueda.' ?></p><?php endif ?>
</section>

<section class="form-card" id="contenedor">
    <h2>Registrar contenedor</h2>
    <?php if ($guardado === 'contenedor'): ?><p class="notice" role="status"><?= e($aviso) ?></p><?php endif ?>
    <?php if ($eliminado === 'contenedor'): ?><p class="notice" role="status">El contenedor se eliminó del catálogo.</p><?php endif ?>
    <form class="grid-form" method="post" action="/admin/catalogo/contenedor">
        <?= Csrf::campo() ?>
        <label>Número <input name="numero" maxlength="11" pattern="[A-Za-z]{3}[UJZujz][0-9]{7}" title="Cuatro letras y siete dígitos. La cuarta letra debe ser U, J o Z." value="<?= e($valor('contenedor', 'numero')) ?>" required></label>
        <label>Tamaño <select name="tamano" required>
            <option value="">Seleccione</option>
            <option value="20" <?= $valor('contenedor', 'tamano') === '20' ? 'selected' : '' ?>>20 pies</option>
            <option value="40" <?= $valor('contenedor', 'tamano') === '40' ? 'selected' : '' ?>>40 pies</option>
        </select></label>
        <label>Naviera <select name="naviera_id">
            <option value="">Sin naviera</option>
            <?php foreach ($navieras as $naviera): ?>
            <option value="<?= (int) $naviera['id'] ?>" <?= $valor('contenedor', 'naviera_id') === (string) $naviera['id'] ? 'selected' : '' ?>><?= e($naviera['codigo'] . ' · ' . $naviera['nombre']) ?></option>
            <?php endforeach ?>
        </select></label>
        <label class="check"><input type="checkbox" name="es_reefer" value="1" <?= $valor('contenedor', 'es_reefer') === '1' ? 'checked' : '' ?>> Reefer</label>
        <label class="check"><input type="checkbox" name="es_hazmat" value="1" <?= $valor('contenedor', 'es_hazmat') === '1' ? 'checked' : '' ?>> HAZMAT</label>
        <label class="check"><input type="checkbox" name="vacio" value="1" <?= $valor('contenedor', 'vacio') === '1' ? 'checked' : '' ?>> Vacío</label>
        <button type="submit">Guardar contenedor</button>
    </form>
    <h3><?= $busqueda === '' ? 'Últimos contenedores registrados' : 'Contenedores encontrados' ?></h3>
    <?php if ($contenedoresRecientes): ?>
    <div class="scroll"><table><thead><tr><th scope="col">Número</th><th scope="col">Tipo</th><th scope="col">Tamaño</th><th scope="col">Naviera</th><th scope="col">Acción</th></tr></thead><tbody>
    <?php foreach ($contenedoresRecientes as $contenedor): ?>
        <tr><td><?= e($contenedor['numero']) ?></td><td><?= e($contenedor['tipo']) ?></td><td><?= (int) $contenedor['tamano'] ?> pies</td><td><?= e($contenedor['naviera'] ?? 'Sin naviera') ?></td>
            <td><a href="/admin/catalogo/contenedor/<?= (int) $contenedor['id'] ?>/eliminar<?= e($consulta) ?>" aria-label="Eliminar contenedor <?= e($contenedor['numero']) ?>">Eliminar</a></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php else: ?><p class="muted"><?= $busqueda === '' ? 'Todavía no hay contenedores registrados.' : 'No se encontraron contenedores con esa búsqueda.' ?></p><?php endif ?>
</section>
<?php break;

    case 'admin/eliminar_catalogo':
        $consulta = $busqueda === '' ? '' : '?q=' . rawurlencode($busqueda);
        ?>
<div class="page-heading"><div><h1><?= e($titulo) ?></h1></div></div>
<section class="form-card">
    <p>Confirma que quieres eliminar <strong><?= e($identificador) ?></strong> del catálogo.</p>
    <form class="form-actions" method="post" action="/admin/catalogo/<?= e($tipo) ?>/<?= (int) $id ?>/eliminar<?= e($consulta) ?>">
        <?= Csrf::campo() ?>
        <a class="button-outline" href="/admin/catalogo<?= e($consulta) ?>#<?= e($tipo) ?>">Cancelar</a>
        <button type="submit">Confirmar eliminación</button>
    </form>
</section>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
