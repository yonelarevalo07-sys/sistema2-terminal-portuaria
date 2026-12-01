<?php

namespace App\Modulos\M07Hazmat;

use App\Modulos\M02Patio\Modelo as Patio;
use App\Nucleo\{Auditoria,Auth,Contexto,Db,Movimientos,Permisos,Presencia,RutaNoEncontrada};

class Modelo
{
    private static function buscar(int $id):array {
        $s=Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m7_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m07' WHERE b.id=?");
        $s->execute([$id]);$f=$s->fetch();if(!$f)throw new RutaNoEncontrada('Declaración HAZMAT inexistente.');
        $f['datos']=json_decode($f['datos_json'],true,512,JSON_THROW_ON_ERROR);unset($f['datos_json']);return $f;
    }
    public static function obtener(int $id):array {Permisos::exigir('m07','ver');return self::buscar($id);}
    private static function contexto():void {if(Contexto::modulo()!=='m07')throw new \LogicException('Contexto HAZMAT incorrecto.');}
    private static function activo(int $contenedor):?array {
        $s=Db::conexion()->prepare("SELECT b.id FROM tbl_2_m7_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m07' AND e.nombre<>'Retirado' WHERE b.contenedor_id=? ORDER BY b.id DESC LIMIT 1");
        $s->execute([$contenedor]);$id=$s->fetchColumn();return $id===false?null:self::buscar((int)$id);
    }
    public static function pendienteRetiro(int $contenedor):bool {return self::activo($contenedor)!==null;}
    public static function registradoEnEstadia(int $contenedor,string $estadia):bool {
        $s=Db::conexion()->prepare("SELECT 1 FROM tbl_2_m7_base WHERE contenedor_id=? AND json_extract(datos_json,'$.estadia_id')=? LIMIT 1");
        $s->execute([$contenedor,$estadia]);return (bool)$s->fetchColumn();
    }
    private static function incompatibles():array {
        $valor=Db::conexion()->query("SELECT valor FROM tbl_2_m7_config WHERE parametro='clases_incompatibles'")->fetchColumn();
        $pares=json_decode((string)$valor,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($pares))throw new \RuntimeException('Configuración HAZMAT inválida.');
        return $pares;
    }
    public static function validarPosicion(int $contenedor,int $posicion):void {
        $actual=self::activo($contenedor);if(!$actual)return;
        $sitio=Patio::datosPosicion($posicion);
        if($sitio['bloque']!==$actual['datos']['zona'])throw new \DomainException('La posición no pertenece a la zona HAZMAT declarada.');
        foreach(Patio::adyacentes($posicion) as $vecinoId){
            if($vecinoId===$contenedor)continue;
            $vecino=self::activo($vecinoId);if(!$vecino)continue;
            foreach(self::incompatibles() as $par){
                if(!is_array($par)||count($par)!==2)throw new \RuntimeException('Pares HAZMAT inválidos.');
                if(in_array((int)$actual['datos']['clase_imo'],$par,true)&&in_array((int)$vecino['datos']['clase_imo'],$par,true)&&$actual['datos']['clase_imo']!==$vecino['datos']['clase_imo'])
                    throw new \DomainException('Hay una clase IMO incompatible en la posición adyacente.');
            }
        }
    }
    public static function declarar(int $contenedor,int $clase,string $onu,string $zona):int {
        Permisos::exigir('m07','crear');self::contexto();
        $zona=strtoupper(trim($zona));$onu=trim($onu);
        if($clase<1||$clase>9||!preg_match('/^[0-9]{4}$/D',$onu)||!preg_match('/^[A-H]$/D',$zona))throw new \InvalidArgumentException('Revise clase IMO, número ONU y zona A-H.');
        return Db::transaccion(function()use($contenedor,$clase,$onu,$zona):int {
            $p=Db::conexion();$s=$p->prepare('SELECT numero,es_hazmat FROM tbl_2_contenedores WHERE id=?');$s->execute([$contenedor]);$c=$s->fetch();
            if(!$c||(int)$c['es_hazmat']!==1)throw new \DomainException('El contenedor no está marcado HAZMAT.');
            $presencia=Presencia::estado($contenedor);if($presencia['ubicacion']!=='terminal')throw new \DomainException('El contenedor HAZMAT debe estar en la terminal.');
            if(self::activo($contenedor))throw new \DomainException('Ya existe una declaración HAZMAT activa.');
            if(self::registradoEnEstadia($contenedor,$presencia['estadia_id']))throw new \DomainException('Esta estadía ya tiene una declaración HAZMAT.');
            $datos=['clase_imo'=>$clase,'numero_onu'=>$onu,'zona'=>$zona,'estadia_id'=>$presencia['estadia_id']];
            $p->prepare("INSERT INTO tbl_2_m7_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m07' AND nombre='Declarado'),?,?)")->execute(['HAZ-'.strtoupper(bin2hex(random_bytes(5))),'HAZMAT '.$c['numero'],$contenedor,json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $id=(int)$p->lastInsertId();$p->prepare('INSERT INTO rel_2_m7_entidad(m7_id,usuario_id) VALUES(?,?)')->execute([$id,Auth::usuario()['id']]);
            $ubicacion=Patio::ubicacionDe($contenedor);if($ubicacion)self::validarPosicion($contenedor,(int)$ubicacion['id']);
            Movimientos::registrar($contenedor,'hazmat_declarado',['registro_id'=>$id,'clase_imo'=>$clase]);
            Auditoria::registrar('declarar_hazmat','tbl_2_m7_base',$id,null,self::buscar($id));return $id;
        });
    }
    public static function ubicar(int $id):void {
        Permisos::exigir('m07','editar');self::contexto();
        Db::transaccion(function()use($id):void {
            $antes=self::buscar($id);if($antes['estado']!=='Declarado')throw new \DomainException('Solo se ubica una declaración pendiente.');
            $ubicacion=Patio::ubicacionDe((int)$antes['contenedor_id']);
            if(!$ubicacion)throw new \DomainException('Primero asigne una posición de patio.');
            self::validarPosicion((int)$antes['contenedor_id'],(int)$ubicacion['id']);
            Db::conexion()->prepare("UPDATE tbl_2_m7_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m07' AND nombre='Ubicado') WHERE id=?")->execute([$id]);
            Auditoria::registrar('ubicar_hazmat','tbl_2_m7_base',$id,$antes,self::buscar($id));
        });
    }
    public static function retirar(int $id):void {
        Permisos::exigir('m07','editar');self::contexto();
        Db::transaccion(function()use($id):void {
            $antes=self::buscar($id);if($antes['estado']==='Retirado')throw new \DomainException('El HAZMAT ya fue retirado.');
            if(Patio::contenedorUbicado((int)$antes['contenedor_id']))throw new \DomainException('Libere primero la posición de patio.');
            $presencia=Presencia::estado((int)$antes['contenedor_id']);
            if($presencia['estadia_id']!==$antes['datos']['estadia_id'])throw new \DomainException('La estadía declarada ya no está activa.');
            Db::conexion()->prepare("UPDATE tbl_2_m7_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m07' AND nombre='Retirado') WHERE id=?")->execute([$id]);
            Movimientos::registrar((int)$antes['contenedor_id'],'hazmat_retirado',['registro_id'=>$id]);
            Auditoria::registrar('retirar_hazmat','tbl_2_m7_base',$id,$antes,self::buscar($id));
        });
    }
    public static function listar(int $pagina=1):array {
        Permisos::exigir('m07','ver');$s=Db::conexion()->prepare('SELECT id FROM tbl_2_m7_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1,(max(1,$pagina)-1)*20,\PDO::PARAM_INT);$s->execute();return array_map(fn($id)=>self::buscar((int)$id),$s->fetchAll(\PDO::FETCH_COLUMN));
    }
    public static function contenedores():array {
        Permisos::exigir('m07','crear');$s=Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores WHERE es_hazmat=1 ORDER BY numero');
        return array_values(array_filter($s->fetchAll(),fn($c)=>Presencia::estado((int)$c['id'])['ubicacion']==='terminal'&&!self::activo((int)$c['id'])));
    }
}
