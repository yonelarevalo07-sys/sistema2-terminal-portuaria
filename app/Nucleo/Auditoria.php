<?php
namespace App\Nucleo;
class Auditoria {
 public static function registrar(string $accion,string $tabla,int $id,?array $antes,?array $despues): void {
  // Nunca registrar contraseñas ni tokens, ni siquiera sus hashes.
  foreach(['password_hash','clave','token'] as $campo){ if($antes!==null) unset($antes[$campo]); if($despues!==null) unset($despues[$campo]); }
  $s=Db::conexion()->prepare('INSERT INTO tbl_2_auditoria (usuario_id,accion,tabla,registro_id,antes_json,despues_json,ip) VALUES (?,?,?,?,?,?,?)');
  $s->execute([Auth::usuario()['id']??null,$accion,$tabla,$id,$antes===null?null:json_encode($antes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$despues===null?null:json_encode($despues,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$_SERVER['REMOTE_ADDR']??null]);
 }
}
