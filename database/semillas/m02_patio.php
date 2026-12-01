<?php
// Grilla de 8 bloques x 20 filas x 10 columnas x 5 alturas = 8 000 posiciones.
// INSERT OR IGNORE conserva ocupaciones y bloqueos existentes.
$patioPdo=\App\Nucleo\Db::conexion();
$patioEstado=$patioPdo->prepare('SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?');$patioEstado->execute(['m02','Libre']);$patioLibre=$patioEstado->fetchColumn();
$patioInsert=$patioPdo->prepare('INSERT OR IGNORE INTO tbl_2_m2_base(codigo,descripcion,estatus_id,datos_json) VALUES (?,?,?,?)');
foreach(range('A','H') as $bloque)for($fila=1;$fila<=20;$fila++)for($columna=1;$columna<=10;$columna++)for($altura=1;$altura<=5;$altura++){
    $codigo=sprintf('%s-%02d-%02d-%d',$bloque,$fila,$columna,$altura);
    $patioInsert->execute([$codigo,'Posición '.$codigo,$patioLibre,json_encode(compact('bloque','fila','columna','altura'),JSON_THROW_ON_ERROR)]);
}
