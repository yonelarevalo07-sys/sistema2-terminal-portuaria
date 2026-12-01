<?php

namespace App\Modulos\M06Reefer;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Config;
use App\Nucleo\Contexto;
use App\Nucleo\Db;
use App\Nucleo\Movimientos;
use App\Nucleo\Permisos;
use App\Nucleo\Presencia;
use App\Nucleo\RutaNoEncontrada;

/** Cálculo de consumo eléctrico a partir de lecturas del medidor de la toma (kWh acumulados). */
class Reglas
{
    public static function kwh(mixed $v):float
    {
        if(!is_scalar($v)||!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>99999999)throw new \InvalidArgumentException('La lectura del medidor debe estar entre 0 y 99 999 999 kWh.');
        return round((float)$v,3);
    }
    /** Una lectura nueva no puede ser menor que la anterior: el medidor es acumulativo. */
    public static function exigirCreciente(array $medidor,float $kwh):void
    {
        $ultima=$medidor?end($medidor)['kwh']:null;
        if($ultima!==null&&$kwh<(float)$ultima)throw new \DomainException('La lectura del medidor no puede ser menor que la anterior ('.$ultima.' kWh).');
    }
    /** kWh consumidos entre la primera y la última lectura; null si no hay al menos dos lecturas. */
    public static function consumo(array $medidor):?float
    {
        if(count($medidor)<2)return null;return round((float)end($medidor)['kwh']-(float)reset($medidor)['kwh'],3);
    }

    /** La diferencia medida solo cubre toda la conexión si ambas lecturas son de sus extremos. */
    public static function medicion(array $datos):array
    {
        $m=$datos['medidor']??[];$kwh=self::consumo($m);
        if($kwh===null)return ['estado'=>'sin_medicion','kwh'=>null];
        if(empty($datos['desconectado_en']))return ['estado'=>'en_curso','kwh'=>$kwh];
        $primera=reset($m);$ultima=end($m);
        $completa=($primera['momento']??null)==='conexion'&&($ultima['momento']??null)==='desconexion'
            &&self::mismaFecha($primera['fecha_hora']??null,$datos['conectado_en']??null)
            &&self::mismaFecha($ultima['fecha_hora']??null,$datos['desconectado_en']);
        return ['estado'=>$completa?'completa':'parcial','kwh'=>$kwh];
    }

    private static function mismaFecha(?string $lectura,?string $extremo):bool
    {
        if(!$lectura||!$extremo)return false;
        try{return (new \DateTimeImmutable($lectura))->getTimestamp()===(new \DateTimeImmutable($extremo))->getTimestamp();}
        catch(\Exception){return false;}
    }
}

class Modelo
{
    private static function buscar(int $id):array {
        $s=Db::conexion()->prepare("SELECT b.*,c.numero,e.nombre AS estado FROM tbl_2_m6_base b JOIN tbl_2_contenedores c ON c.id=b.contenedor_id JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m06' WHERE b.id=?");
        $s->execute([$id]);$f=$s->fetch();if(!$f)throw new RutaNoEncontrada('Conexión Reefer inexistente.');
        $f['datos']=json_decode($f['datos_json'],true,512,JSON_THROW_ON_ERROR);unset($f['datos_json']);return $f;
    }
    public static function obtener(int $id):array {Permisos::exigir('m06','ver');return self::buscar($id);}
    private static function contexto():void {if(Contexto::modulo()!=='m06')throw new \LogicException('Contexto Reefer incorrecto.');}
    private static function temperatura(mixed $valor):float {
        if(!is_scalar($valor)||!is_numeric($valor)||!is_finite((float)$valor)||(float)$valor< -40||(float)$valor>40)throw new \InvalidArgumentException('La temperatura debe estar entre -40 y 40 °C.');
        return round((float)$valor,2);
    }
    private static function margen():float {
        $v=Db::conexion()->query("SELECT valor FROM tbl_2_m6_config WHERE parametro='margen_alarma_c'")->fetchColumn();
        if(!is_numeric($v)||(float)$v<0||(float)$v>20)throw new \RuntimeException('Margen de alarma Reefer inválido.');
        return (float)$v;
    }
    private static function ahora():string {return (new \DateTimeImmutable('now',new \DateTimeZone((string)Config::get('zona_horaria','America/Lima'))))->format(DATE_ATOM);}
    public static function conectado(int $contenedor):bool {
        $s=Db::conexion()->prepare("SELECT 1 FROM tbl_2_m6_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m06' AND e.nombre='Conectado' WHERE b.contenedor_id=? LIMIT 1");
        $s->execute([$contenedor]);return (bool)$s->fetchColumn();
    }
    public static function registradoEnEstadia(int $contenedor,string $estadia):bool {
        $s=Db::conexion()->prepare("SELECT 1 FROM tbl_2_m6_base WHERE contenedor_id=? AND json_extract(datos_json,'$.estadia_id')=? LIMIT 1");
        $s->execute([$contenedor,$estadia]);return (bool)$s->fetchColumn();
    }
    public static function conectar(int $contenedor,int $toma,mixed $objetivo,mixed $medidor=null):int {
        Permisos::exigir('m06','crear');self::contexto();$medidor=$medidor===null||$medidor===''?null:Reglas::kwh($medidor);
        if($toma<1||$toma>300)throw new \InvalidArgumentException('Seleccione una toma entre 1 y 300.');
        $objetivo=self::temperatura($objetivo);
        return Db::transaccion(function()use($contenedor,$toma,$objetivo,$medidor):int {
            $p=Db::conexion();$s=$p->prepare('SELECT numero,es_reefer FROM tbl_2_contenedores WHERE id=?');$s->execute([$contenedor]);$c=$s->fetch();
            if(!$c||(int)$c['es_reefer']!==1)throw new \DomainException('El contenedor no está marcado como Reefer.');
            $presencia=Presencia::estado($contenedor);
            if($presencia['ubicacion']!=='terminal')throw new \DomainException('El Reefer debe estar en la terminal.');
            if(self::conectado($contenedor))throw new \DomainException('El Reefer ya está conectado.');
            $s=$p->prepare("SELECT 1 FROM tbl_2_m6_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m06' AND e.nombre='Conectado' WHERE CAST(json_extract(b.datos_json,'$.toma') AS INTEGER)=? LIMIT 1");$s->execute([$toma]);
            if($s->fetchColumn())throw new \DomainException('La toma ya está ocupada.');
            $datos=['toma'=>$toma,'temp_objetivo'=>$objetivo,'lecturas'=>[],'alarma'=>false,'estadia_id'=>$presencia['estadia_id'],'conectado_en'=>self::ahora(),'desconectado_en'=>null,'medidor'=>[]];
            if($medidor!==null)$datos['medidor'][]=['fecha_hora'=>$datos['conectado_en'],'kwh'=>$medidor,'momento'=>'conexion'];
            $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Conectado'),?,?)")->execute(['REE-'.strtoupper(bin2hex(random_bytes(5))),'Reefer '.$c['numero'],$contenedor,json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $id=(int)$p->lastInsertId();$p->prepare('INSERT INTO rel_2_m6_entidad(m6_id,usuario_id) VALUES(?,?)')->execute([$id,Auth::usuario()['id']]);
            Movimientos::registrar($contenedor,'reefer_conectado',['registro_id'=>$id,'toma'=>$toma]);
            Auditoria::registrar('conectar_reefer','tbl_2_m6_base',$id,null,self::buscar($id));return $id;
        });
    }
    public static function lectura(int $id,mixed $temperatura):void {
        Permisos::exigir('m06','editar');self::contexto();$temperatura=self::temperatura($temperatura);
        Db::transaccion(function()use($id,$temperatura):void {
            $antes=self::buscar($id);if($antes['estado']!=='Conectado')throw new \DomainException('La conexión Reefer ya terminó.');
            $presencia=Presencia::estado((int)$antes['contenedor_id']);
            if($presencia['estadia_id']!==$antes['datos']['estadia_id'])throw new \DomainException('La estadía Reefer ya no está activa.');
            $datos=$antes['datos'];$datos['lecturas'][]=['fecha_hora'=>self::ahora(),'temp'=>$temperatura];
            $datos['alarma']=abs($temperatura-(float)$datos['temp_objetivo'])>self::margen();
            Db::conexion()->prepare('UPDATE tbl_2_m6_base SET datos_json=? WHERE id=?')->execute([json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            Auditoria::registrar('lectura_reefer','tbl_2_m6_base',$id,$antes,self::buscar($id));
        });
    }
    /** Lectura del medidor eléctrico de la toma mientras está conectada. */
    public static function lecturaMedidor(int $id,mixed $kwh):void {
        Permisos::exigir('m06','editar');self::contexto();$kwh=Reglas::kwh($kwh);
        Db::transaccion(function()use($id,$kwh):void {
            $antes=self::buscar($id);if($antes['estado']!=='Conectado')throw new \DomainException('La conexión Reefer ya terminó.');
            $datos=$antes['datos'];$datos['medidor']??=[];Reglas::exigirCreciente($datos['medidor'],$kwh);
            $datos['medidor'][]=['fecha_hora'=>self::ahora(),'kwh'=>$kwh,'momento'=>'lectura'];
            Db::conexion()->prepare('UPDATE tbl_2_m6_base SET datos_json=? WHERE id=?')->execute([json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            Auditoria::registrar('lectura_medidor_reefer','tbl_2_m6_base',$id,$antes,self::buscar($id));
        });
    }
    public static function desconectar(int $id,mixed $medidor=null):void {
        Permisos::exigir('m06','editar');self::contexto();$medidor=$medidor===null||$medidor===''?null:Reglas::kwh($medidor);
        Db::transaccion(function()use($id,$medidor):void {
            $antes=self::buscar($id);if($antes['estado']!=='Conectado')throw new \DomainException('El Reefer ya está desconectado.');
            $datos=$antes['datos'];$datos['desconectado_en']=self::ahora();$datos['medidor']??=[];
            if($medidor!==null){Reglas::exigirCreciente($datos['medidor'],$medidor);$datos['medidor'][]=['fecha_hora'=>$datos['desconectado_en'],'kwh'=>$medidor,'momento'=>'desconexion'];}
            $medicion=Reglas::medicion($datos);$datos['medicion_estado']=$medicion['estado'];
            $datos['consumo_kwh']=$medicion['estado']==='completa'?$medicion['kwh']:null;
            $datos['consumo_parcial_kwh']=$medicion['estado']==='parcial'?$medicion['kwh']:null;
            Db::conexion()->prepare("UPDATE tbl_2_m6_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Desconectado'),datos_json=? WHERE id=?")->execute([json_encode($datos,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            Movimientos::registrar((int)$antes['contenedor_id'],'reefer_desconectado',['registro_id'=>$id,'toma'=>$datos['toma']]);
            Auditoria::registrar('desconectar_reefer','tbl_2_m6_base',$id,$antes,self::buscar($id));
        });
    }
    public static function listar(int $pagina=1):array {
        Permisos::exigir('m06','ver');$s=Db::conexion()->prepare('SELECT id FROM tbl_2_m6_base ORDER BY id DESC LIMIT 21 OFFSET ?');
        $s->bindValue(1,(max(1,$pagina)-1)*20,\PDO::PARAM_INT);$s->execute();return array_map(fn($id)=>self::buscar((int)$id),$s->fetchAll(\PDO::FETCH_COLUMN));
    }
    public static function contenedores():array {
        Permisos::exigir('m06','crear');$s=Db::conexion()->query('SELECT id,numero FROM tbl_2_contenedores WHERE es_reefer=1 ORDER BY numero');
        return array_values(array_filter($s->fetchAll(),fn($c)=>Presencia::estado((int)$c['id'])['ubicacion']==='terminal'&&!self::conectado((int)$c['id'])));
    }
}
