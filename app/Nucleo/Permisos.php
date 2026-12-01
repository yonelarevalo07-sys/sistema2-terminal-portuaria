<?php
namespace App\Nucleo;
class Permisos {
 private const ACCIONES=['ver'=>'puede_ver','crear'=>'puede_crear','editar'=>'puede_editar','borrar'=>'puede_borrar'];
 public static function puede(string $modulo,string $accion): bool { $u=Auth::usuario(); return $u!==null && self::paraRol($u['rol_id'],$modulo,$accion); }
 public static function exigir(string $modulo,string $accion): void { if(!self::puede($modulo,$accion)) throw new ErrorHttp(403); }
 public static function paraRol(int $rolId,string $modulo,string $accion): bool {
  if(!isset(self::ACCIONES[$accion]) || !preg_match('/^(m(0[1-9]|1[0-9]|20)|admin|inicio)$/D',$modulo)) return false;
  $s=Db::conexion()->prepare('SELECT nombre FROM tbl_2_roles WHERE id=?'); $s->execute([$rolId]); $admin=$s->fetchColumn()==='Administrador';
  if($modulo==='inicio') return $accion==='ver';
  if($modulo==='admin') return $admin;
  if($admin) return true;
  $s=Db::conexion()->prepare('SELECT puede_ver,puede_crear,puede_editar,puede_borrar FROM tbl_2_permisos WHERE rol_id=? AND modulo=?');
  $s->execute([$rolId,$modulo]); $fila=$s->fetch(); return $fila!==false && (int)$fila[self::ACCIONES[$accion]]===1;
 }
 public static function menu(): array { $modulos=require __DIR__.'/../../config/modulos.php'; return array_values(array_filter($modulos,fn($m)=>self::puede($m['codigo'],'ver'))); }
}
