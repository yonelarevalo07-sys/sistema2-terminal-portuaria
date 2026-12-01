<?php
namespace App\Nucleo;

/** Proyección de ingresos y salidas. Las maniobras documentales antiguas no cambian presencia. */
class Presencia
{
    public static function estado(int $contenedor):array {
        $s=Db::conexion()->prepare("SELECT g.id AS gate_id,json_extract(g.datos_json,'$.tipo') AS tipo,COALESCE(max(m.id),0) AS evento_id,NULL AS detalle_json
            FROM tbl_2_m5_base g JOIN tbl_2_estatus e ON e.id=g.estatus_id AND e.modulo='m05' AND e.nombre='Registrado'
            LEFT JOIN tbl_2_movimientos m ON m.contenedor_id=g.contenedor_id AND m.modulo='m05' AND m.tipo_evento IN ('gate_entrada','gate_salida') AND json_extract(m.detalle_json,'$.gate_id')=g.id
            WHERE g.contenedor_id=? GROUP BY g.id
            UNION ALL
            SELECT NULL,m.tipo_evento,m.id,m.detalle_json FROM tbl_2_movimientos m WHERE m.contenedor_id=? AND m.modulo='m04' AND m.tipo_evento IN ('buque_carga','buque_descarga') AND json_extract(m.detalle_json,'$.presencia_version')=1
            ORDER BY evento_id DESC,gate_id DESC LIMIT 1");
        $s->execute([$contenedor,$contenedor]);$f=$s->fetch();
        if(!$f)return ['ubicacion'=>'fuera','estadia_id'=>null,'gate_entrada_id'=>null,'visita_id'=>null,'buque_id'=>null];
        $d=$f['detalle_json']?json_decode($f['detalle_json'],true,512,JSON_THROW_ON_ERROR):[];
        return ['ubicacion'=>match($f['tipo']){'entrada','buque_descarga'=>'terminal','buque_carga'=>'buque',default=>'fuera'},
            'estadia_id'=>match($f['tipo']){'entrada'=>'gate:'.$f['gate_id'],'buque_descarga'=>'mar:'.$f['evento_id'],default=>null},
            'gate_entrada_id'=>$f['tipo']==='entrada'?(int)$f['gate_id']:null,'visita_id'=>$d['visita_id']??null,'buque_id'=>$d['buque_id']??null];
    }
    public static function estadiaActual(int $id):?string {return self::estado($id)['estadia_id'];}
    public static function vinculo(array $datos):?string {return $datos['estadia_id']??(isset($datos['gate_entrada_id'])?'gate:'.$datos['gate_entrada_id']:null);}
    public static function etiqueta(array $datos):string {
        $v=self::vinculo($datos);if($v===null)return 'Sin estadía';return str_starts_with($v,'gate:')?'Ingreso Gate #'.substr($v,5):'Descarga marítima #'.substr($v,4);
    }
}
