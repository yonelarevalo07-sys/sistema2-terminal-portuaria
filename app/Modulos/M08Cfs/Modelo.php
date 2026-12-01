<?php

namespace App\Modulos\M08Cfs;

use App\Nucleo\{Auditoria,Auth,Contexto,Db,Movimientos,Permisos,Presencia,RutaNoEncontrada};

class Modelo
{
    private static function buscar(int $id):array {
        $s=Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m8_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m08' WHERE b.id=?");
        $s->execute([$id]);$f=$s->fetch();if(!$f)throw new RutaNoEncontrada('Orden CFS inexistente.');
        $f['datos']=json_decode($f['datos_json'],true,512,JSON_THROW_ON_ERROR);unset($f['datos_json']);return $f;
    }
    public static function obtener(int $id):array {Permisos::exigir('m08','ver');return self::buscar($id);}
    private static function contexto():void {if(Contexto::modulo()!=='m08')throw new \LogicException('Contexto CFS incorrecto.');}
    private static function config(string $parametro):int {
        $s=Db::conexion()->prepare('SELECT valor FROM tbl_2_m8_config WHERE parametro=?');$s->execute([$parametro]);$v=$s->fetchColumn();
        if(filter_var($v,FILTER_VALIDATE_INT)===false||(int)$v<0)throw new \RuntimeException('Configuración CFS inválida.');
        return (int)$v;
    }
    public static function capacidad():array {
        Permisos::exigir('m08','ver');return ['maximo'=>self::config('capacidad_almacen_bultos'),'actual'=>self::config('stock_actual_bultos')];
    }
    private static function cantidad(array $bultos):int {return array_sum(array_column($bultos,'cantidad'));}
    private static function bultos(array $bultos):array {
        if(!$bultos||count($bultos)>100)throw new \InvalidArgumentException('Registre entre 1 y 100 tipos de bulto.');
        $limpios=[];
        foreach($bultos as $b){
            if(!is_array($b)||!is_string($b['descripcion']??null)||!is_scalar($b['cantidad']??null)||!is_scalar($b['peso_kg']??null))throw new \InvalidArgumentException('Revise cada bulto.');
            $descripcion=trim($b['descripcion']);$cantidad=filter_var($b['cantidad'],FILTER_VALIDATE_INT);$peso=$b['peso_kg'];
            if($descripcion===''||mb_strlen($descripcion)>160||$cantidad===false||$cantidad<1||$cantidad>5000||!is_numeric($peso)||!is_finite((float)$peso)||(float)$peso<=0||(float)$peso>100000)throw new \InvalidArgumentException('Revise descripción, cantidad y peso de los bultos.');
            $limpios[]=['descripcion'=>$descripcion,'cantidad'=>$cantidad,'peso_kg'=>round((float)$peso,3)];
        }
        if(self::cantidad($limpios)>5000)throw new \InvalidArgumentException('La orden supera 5000 bultos.');
        return $limpios;
    }
    public static function activa(int $contenedor):bool {
        $s=Db::conexion()->prepare("SELECT 1 FROM tbl_2_m8_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m08' AND e.nombre<>'Terminada' WHERE b.contenedor_id=? LIMIT 1");
        $s->execute([$contenedor]);return (bool)$s->fetchColumn();
    }
    public static function registradoEnEstadia(int $contenedor,string $estadia):bool {
        $s=Db::conexion()->prepare("SELECT 1 FROM tbl_2_m8_base WHERE contenedor_id=? AND json_extract(datos_json,'$.estadia_id')=? LIMIT 1");
        $s->execute([$contenedor,$estadia]);return (bool)$s->fetchColumn();
    }
    public static function crear(int $contenedor,string $tipo,array $bultos):int {
        Permisos::exigir('m08','crear');self::contexto();
        if(!in_array($tipo,['llenado','vaciado'],true))throw new \InvalidArgumentException('Seleccione llenado o vaciado.');
        $bultos=self::bultos($bultos);
        return Db::transaccion(function()use($contenedor,$tipo,$bultos):int {
            $p=Db::conexion();$s=$p->prepare('SELECT numero FROM tbl_2_contenedores WHERE id=?');$s->execute([$contenedor]);$numero=$s->fetchColumn();
            if($numero===false)throw new \InvalidArgumentException('Contenedor inexistente.');
            $presencia=Presencia::estado($contenedor);if($presencia['ubicacion']!=='terminal')throw new \DomainException('El contenedor debe estar en la terminal.');
            if(self::activa($contenedor))throw new \DomainException('El contenedor ya tiene una orden CFS activa.');
            $datos=['tipo'=>$tipo,'bultos'=>$bultos,'estadia_id'=>$presencia['estadia_id']];
            $p->prepare("INSERT INTO tbl_2_m8_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m08' AND nombre='Pendiente'),?,?)")->execute(['CFS-'.strtoupper(bin2hex(random_bytes(5))),ucfirst($tipo).' '.$numero,$contenedor,json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $id=(int)$p->lastInsertId();$p->prepare('INSERT INTO rel_2_m8_entidad(m8_id,usuario_id) VALUES(?,?)')->execute([$id,Auth::usuario()['id']]);
            Auditoria::registrar('crear_orden_cfs','tbl_2_m8_base',$id,null,self::buscar($id));return $id;
        });
    }
    private static function reservas(string $tipo,int $excepto=0):int {
        $s=Db::conexion()->prepare("SELECT b.datos_json FROM tbl_2_m8_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m08' AND e.nombre='En proceso' WHERE b.id<>? AND json_extract(b.datos_json,'$.tipo')=?");
        $s->execute([$excepto,$tipo]);$total=0;
        foreach($s as $f)$total+=self::cantidad(json_decode($f['datos_json'],true,512,JSON_THROW_ON_ERROR)['bultos']);
        return $total;
    }
    public static function avanzar(int $id):void {
        Permisos::exigir('m08','editar');self::contexto();
        Db::transaccion(function()use($id):void {
            $antes=self::buscar($id);if($antes['estado']==='Terminada')throw new \DomainException('La orden CFS ya terminó.');
            $presencia=Presencia::estado((int)$antes['contenedor_id']);
            if($presencia['ubicacion']!=='terminal'||$presencia['estadia_id']!==$antes['datos']['estadia_id'])throw new \DomainException('La estadía de la orden CFS ya no está activa.');
            $tipo=$antes['datos']['tipo'];$cantidad=self::cantidad($antes['datos']['bultos']);
            $max=self::config('capacidad_almacen_bultos');$actual=self::config('stock_actual_bultos');
            if($antes['estado']==='Pendiente'){
                if($tipo==='vaciado'&&$actual+self::reservas('vaciado')+$cantidad>$max)throw new \DomainException('No hay capacidad para recibir esos bultos.');
                if($tipo==='llenado'&&$actual-self::reservas('llenado')<$cantidad)throw new \DomainException('No hay bultos suficientes en el almacén.');
                $nuevo='En proceso';
            }else{
                $nuevo='Terminada';$actual+=$tipo==='vaciado'?$cantidad:-$cantidad;
                if($actual<0||$actual>$max)throw new \DomainException('La orden excede el stock o la capacidad del almacén.');
                Db::conexion()->prepare("UPDATE tbl_2_m8_config SET valor=CAST(? AS TEXT),version=version+1 WHERE parametro='stock_actual_bultos'")->execute([$actual]);
            }
            Db::conexion()->prepare('UPDATE tbl_2_m8_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?) WHERE id=?')->execute(['m08',$nuevo,$id]);
            if($nuevo==='Terminada')Movimientos::registrar((int)$antes['contenedor_id'],'cfs_'.$tipo,['orden_id'=>$id,'bultos'=>$cantidad]);
            Auditoria::registrar($nuevo==='Terminada'?'terminar_cfs':'iniciar_cfs','tbl_2_m8_base',$id,$antes,self::buscar($id));
        });
    }
    public static function listar(int $pagina=1):array {
        Permisos::exigir('m08','ver');$s=Db::conexion()->prepare('SELECT id FROM tbl_2_m8_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1,(max(1,$pagina)-1)*20,\PDO::PARAM_INT);$s->execute();return array_map(fn($id)=>self::buscar((int)$id),$s->fetchAll(\PDO::FETCH_COLUMN));
    }
    public static function contenedores():array {
        Permisos::exigir('m08','crear');$s=Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores ORDER BY numero');
        return array_values(array_filter($s->fetchAll(),fn($c)=>Presencia::estado((int)$c['id'])['ubicacion']==='terminal'&&!self::activa((int)$c['id'])));
    }
}
