<?php
namespace App\Nucleo;
class Roles {
 public const NOMBRES = [1=>'Administrador',2=>'Planificador de buques',3=>'Planificador de patio',4=>'Jefe de operaciones',5=>'Agente de puerta',6=>'Técnico Reefer y HAZMAT',7=>'Operador de CFS',8=>'Facturación',9=>'Mantenimiento e inspección',10=>'Oficial de seguridad y marina',11=>'Gerencia'];
 public const MATRIZ = [1=>[],2=>[1,4],3=>[2,16],4=>[2,3,4],5=>[5,18,19],6=>[6,7],7=>[8],8=>[9,10],9=>[3,11,12],10=>[13,14,15],11=>[9,17,20]];
 public static function sembrar(): void {
  Db::transaccion(function(){
   $pdo=Db::conexion();
   $rol=$pdo->prepare('INSERT OR IGNORE INTO tbl_2_roles (id,nombre,descripcion) VALUES (?,?,?)');
   $p=$pdo->prepare('INSERT OR IGNORE INTO tbl_2_permisos (rol_id,modulo,puede_ver,puede_crear,puede_editar,puede_borrar) VALUES (?,?,?,?,?,?)');
   foreach(self::NOMBRES as $id=>$nombre){
    $rol->execute([$id,$nombre,'Rol de Terminal Portuaria Bahía Serena']);
    $modulos=$id===1?range(1,20):self::MATRIZ[$id];
    foreach($modulos as $n){$escritura=$id===11||($id===9&&$n===3)||($id===4&&$n===2)?0:1; $p->execute([$id,sprintf('m%02d',$n),1,$escritura,$escritura,$escritura]);}
   }
  });
 }
}
