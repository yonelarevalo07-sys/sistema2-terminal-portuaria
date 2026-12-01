<?php
namespace App\Compartido;
use App\Nucleo\{Auth,Db,Permisos,Auditoria};
class Administracion {
 public static function usuario(array $d): void {
  Permisos::exigir('admin','editar');
  $id=filter_var($d['id']??0,FILTER_VALIDATE_INT); $rol=filter_var($d['rol_id']??null,FILTER_VALIDATE_INT);
  $nombre=trim(is_string($d['nombre']??null)?$d['nombre']:''); $email=is_string($d['email']??null)?trim($d['email']):''; $clave=is_string($d['clave']??null)?$d['clave']:''; $activo=($d['activo']??'0')==='1'?1:0;
  if($id===false || $id<0 || !$rol || $nombre==='' || mb_strlen($nombre)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL) || ($id===0 && strlen($clave)<12) || ($clave!=='' && strlen($clave)<12)) throw new \InvalidArgumentException('Revise nombre, correo, rol y contraseña (mínimo 12 caracteres).');
  if($id===(Auth::usuario()['id']??null)) throw new \InvalidArgumentException('Use otra cuenta administradora para modificar su propio acceso.');
  Db::transaccion(function()use($id,$rol,$nombre,$email,$clave,$activo){
   $pdo=Db::conexion(); $q=$pdo->prepare('SELECT id FROM tbl_2_roles WHERE id=?');$q->execute([$rol]);if(!$q->fetch())throw new \InvalidArgumentException('Rol inexistente.');
   $antes=null;
   if($id>0){$q=$pdo->prepare('SELECT id,nombre,email,rol_id,activo FROM tbl_2_usuarios WHERE id=?');$q->execute([$id]);$antes=$q->fetch();if(!$antes)throw new \InvalidArgumentException('Usuario inexistente.');}
   $q=$pdo->prepare('SELECT id FROM tbl_2_usuarios WHERE email=? AND id<>?');$q->execute([$email,$id]);if($q->fetch())throw new \InvalidArgumentException('El correo ya está registrado.');
   if($id===0){$pdo->prepare('INSERT INTO tbl_2_usuarios (nombre,email,password_hash,rol_id,activo) VALUES (?,?,?,?,?)')->execute([$nombre,$email,Auth::crearHash($clave),$rol,$activo]);$id=(int)$pdo->lastInsertId();}
   else {$pdo->prepare('UPDATE tbl_2_usuarios SET nombre=?,email=?,rol_id=?,activo=? WHERE id=?')->execute([$nombre,$email,$rol,$activo,$id]);if($clave!=='')$pdo->prepare('UPDATE tbl_2_usuarios SET password_hash=? WHERE id=?')->execute([Auth::crearHash($clave),$id]);}
   Auditoria::registrar($antes?'editar_usuario':'crear_usuario','tbl_2_usuarios',$id,$antes,['nombre'=>$nombre,'email'=>$email,'rol_id'=>$rol,'activo'=>$activo,'cambio_clave'=>$clave!=='']);
  });
 }
 public static function permiso(array $d): void {
  Permisos::exigir('admin','editar'); $rol=filter_var($d['rol_id']??null,FILTER_VALIDATE_INT); $modulo=$d['modulo']??'';
  $q=Db::conexion()->prepare('SELECT nombre FROM tbl_2_roles WHERE id=?');$q->execute([$rol]);$nombre=$q->fetchColumn();
  if(!$nombre || $nombre==='Administrador' || !is_string($modulo) || !preg_match('/^m(0[1-9]|1[0-9]|20)$/D',$modulo))throw new \InvalidArgumentException('Seleccione un rol distinto del Administrador y un módulo válido.');
  $valores=[];foreach(['ver','crear','editar','borrar'] as $a)$valores[]=($d[$a]??'0')==='1'?1:0;
  if(!$valores[0] && array_sum($valores)>0)throw new \InvalidArgumentException('Para modificar registros se requiere permiso de lectura.');
  Db::transaccion(function()use($rol,$modulo,$valores){
   $pdo=Db::conexion();$q=$pdo->prepare('SELECT * FROM tbl_2_permisos WHERE rol_id=? AND modulo=?');$q->execute([$rol,$modulo]);$antes=$q->fetch()?:null;
   $pdo->prepare('INSERT INTO tbl_2_permisos (rol_id,modulo,puede_ver,puede_crear,puede_editar,puede_borrar) VALUES (?,?,?,?,?,?) ON CONFLICT(rol_id,modulo) DO UPDATE SET puede_ver=excluded.puede_ver,puede_crear=excluded.puede_crear,puede_editar=excluded.puede_editar,puede_borrar=excluded.puede_borrar')->execute([$rol,$modulo,...$valores]);
   $q->execute([$rol,$modulo]);$despues=$q->fetch();Auditoria::registrar('editar_permiso','tbl_2_permisos',(int)$despues['id'],$antes,$despues);
  });
 }
}
