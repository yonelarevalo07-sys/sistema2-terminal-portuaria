<?php

namespace App\Modulos\M13Pbip;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\RutaNoEncontrada;
use App\Nucleo\Validador;

class Reglas
{
    public static function validar(array $datos): array
    {
        $errores = Validador::validar($datos, [
            'tipo'=>'requerido|en:control,incidente', 'visita_id'=>'entero|min:1',
            'nivel_proteccion'=>'requerido|entero|min:1|max:3', 'descripcion'=>'requerido|max:2000',
            'resultado'=>'en:aprobado,rechazado', 'estado'=>'requerido|en:Abierto,Cerrado',
        ]);
        if (($datos['tipo'] ?? '') === 'control' && ($datos['estado'] ?? '') === 'Cerrado'
            && !in_array($datos['resultado'] ?? '', ['aprobado','rechazado'], true)) {
            $errores['resultado'][] = 'Seleccione el resultado antes de cerrar el control.';
        }
        if (($datos['tipo'] ?? '') === 'incidente' && ($datos['resultado'] ?? '') !== '' && ($datos['resultado'] ?? null) !== null) {
            $errores['resultado'][] = 'Un incidente no concede una aprobación de buque.';
        }
        return $errores;
    }

    public static function editable(string $estado): bool { return $estado === 'Abierto'; }

    /** Regla pura, separada de la lectura del último control. */
    public static function controlAutoriza(?array $control): bool
    {
        return $control !== null && ($control['tipo'] ?? null) === 'control'
            && ($control['resultado'] ?? null) === 'aprobado' && ($control['estado'] ?? null) === 'Cerrado';
    }

    /** Contrato para m04. No exige leer el módulo m13 para consultar solo esta decisión. */
    public static function buqueAutorizado(int $visitaId): bool
    {
        if ($visitaId < 1) return false;
        return self::controlAutoriza(Modelo::ultimoControl($visitaId));
    }
}

class Modelo
{
    public static function listar(string $busqueda = '', string $estado = '', int $pagina = 1): array
    {
        Permisos::exigir('m13','ver');
        $st = Db::conexion()->prepare(
            "SELECT b.id,b.codigo,b.descripcion,b.created_at,b.datos_json,e.nombre AS estado
            FROM tbl_2_m13_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m13'
            WHERE (b.codigo LIKE :q ESCAPE '\' OR b.descripcion LIKE :q ESCAPE '\')
            AND (:estado='' OR e.nombre=:estado) ORDER BY b.id DESC LIMIT 21 OFFSET :offset"
        );
        $st->bindValue(':q','%'.strtr($busqueda,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%');
        $st->bindValue(':estado',$estado);
        $st->bindValue(':offset',(max(1,$pagina)-1)*20,\PDO::PARAM_INT);
        $st->execute();
        return array_map(self::describir(...),$st->fetchAll());
    }

    public static function obtener(int $id): array
    {
        Permisos::exigir('m13','ver');
        return self::buscar($id);
    }

    private static function buscar(int $id): array
    {
        $st=Db::conexion()->prepare("SELECT b.*,e.nombre AS estado FROM tbl_2_m13_base b
            JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m13' WHERE b.id=?");
        $st->execute([$id]);
        return ($fila=$st->fetch()) ? self::describir($fila) : throw new RutaNoEncontrada('Registro PBIP inexistente.');
    }

    private static function describir(array $fila): array
    {
        $fila['datos']=json_decode($fila['datos_json'],true,512,JSON_THROW_ON_ERROR);
        unset($fila['datos_json']);
        return $fila;
    }

    public static function guardar(?int $id, array $datos): int
    {
        Permisos::exigir('m13',$id===null?'crear':'editar');
        if (Reglas::validar($datos)) throw new \InvalidArgumentException('Revise los datos del control o incidente.');
        return Db::transaccion(function()use($id,$datos):int {
            $p=Db::conexion();$antes=$id===null?null:self::buscar($id);
            if ($antes!==null && !Reglas::editable($antes['estado'])) throw new \DomainException('El registro está cerrado y no puede modificarse.');
            $visita=($datos['visita_id']??'')==='' || ($datos['visita_id']??null)===null ? null : (int)$datos['visita_id'];
            if($visita!==null){
                $st=$p->prepare("SELECT v.id FROM tbl_2_m4_base v JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' WHERE v.id=? AND e.nombre<>'Cancelada'");
                $st->execute([$visita]);if(!$st->fetch())throw new \InvalidArgumentException('La visita no existe o está cancelada.');
            }
            $json=['tipo'=>$datos['tipo'],'visita_id'=>$visita,'nivel_proteccion'=>(int)$datos['nivel_proteccion'],
                'descripcion'=>trim($datos['descripcion']),'resultado'=>($datos['resultado']??'')===''?null:$datos['resultado']];
            $st=$p->prepare('SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?');$st->execute(['m13',$datos['estado']]);
            $estatus=$st->fetchColumn();if($estatus===false)throw new \RuntimeException('Faltan estados PBIP.');
            if($id===null){
                $codigo='PBIP-'.strtoupper(bin2hex(random_bytes(5)));
                $p->prepare('INSERT INTO tbl_2_m13_base (codigo,descripcion,estatus_id,datos_json) VALUES (?,?,?,?)')->execute([$codigo,$json['descripcion'],$estatus,json_encode($json,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                $id=(int)$p->lastInsertId();
                $p->prepare('INSERT INTO rel_2_m13_entidad (m13_id,usuario_id,estado) VALUES (?,?,?)')->execute([$id,Auth::usuario()['id'],'Activo']);
            }else{
                $p->prepare('UPDATE tbl_2_m13_base SET descripcion=?,estatus_id=?,datos_json=? WHERE id=?')->execute([$json['descripcion'],$estatus,json_encode($json,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            }
            Auditoria::registrar($antes===null?'crear_pbip':'editar_pbip','tbl_2_m13_base',$id,$antes,self::buscar($id));
            return $id;
        });
    }

    public static function visitas(): array
    {
        Permisos::exigir('m13','ver');
        return Db::conexion()->query("SELECT v.id,v.codigo,v.datos_json,b.nombre AS buque,e.nombre AS estado
            FROM tbl_2_m4_base v JOIN tbl_2_buques b ON b.id=v.buque_id
            JOIN tbl_2_estatus e ON e.id=v.estatus_id AND e.modulo='m04' WHERE e.nombre<>'Cancelada' ORDER BY v.id DESC")->fetchAll();
    }

    /** Solo datos mínimos para la decisión transversal; no devuelve descripciones. */
    public static function ultimoControl(int $visitaId): ?array
    {
        $st=Db::conexion()->prepare("SELECT json_extract(c.datos_json,'$.tipo') AS tipo,
            json_extract(c.datos_json,'$.resultado') AS resultado,e.nombre AS estado
            FROM tbl_2_m13_base c JOIN tbl_2_estatus e ON e.id=c.estatus_id AND e.modulo='m13'
            JOIN tbl_2_m4_base v ON v.id=json_extract(c.datos_json,'$.visita_id')
            JOIN tbl_2_estatus ve ON ve.id=v.estatus_id AND ve.modulo='m04'
            WHERE v.id=? AND ve.nombre<>'Cancelada' AND json_extract(c.datos_json,'$.tipo')='control'
            ORDER BY c.id DESC LIMIT 1");
        $st->execute([$visitaId]);return $st->fetch()?:null;
    }

    public static function configuracion(): array
    {
        Permisos::exigir('m13','ver');
        $st=Db::conexion()->prepare('SELECT valor,version FROM tbl_2_m13_config WHERE parametro=?');
        $st->execute(['nivel_proteccion_vigente']);$fila=$st->fetch();
        if(!$fila)throw new \RuntimeException('Falta la configuración PBIP.');
        return ['nivel'=>(int)$fila['valor'],'version'=>(int)$fila['version']];
    }

    public static function cambiarNivel(int $nivel): void
    {
        Permisos::exigir('m13','editar');
        if($nivel<1 || $nivel>3)throw new \InvalidArgumentException('El nivel debe estar entre 1 y 3.');
        Db::transaccion(function()use($nivel){
            $antes=self::configuracion();$p=Db::conexion();
            $p->prepare('UPDATE tbl_2_m13_config SET valor=?,version=version+1 WHERE parametro=?')->execute([(string)$nivel,'nivel_proteccion_vigente']);
            $st=$p->prepare('SELECT id FROM tbl_2_m13_config WHERE parametro=?');$st->execute(['nivel_proteccion_vigente']);
            Auditoria::registrar('configurar_pbip','tbl_2_m13_config',(int)$st->fetchColumn(),$antes,self::configuracion());
        });
    }

    public static function historial(int $id): array
    {
        Permisos::exigir('m13','ver');self::buscar($id);
        $st=Db::conexion()->prepare('SELECT a.accion,a.created_at,u.nombre AS usuario FROM tbl_2_auditoria a LEFT JOIN tbl_2_usuarios u ON u.id=a.usuario_id WHERE a.tabla=? AND a.registro_id=? ORDER BY a.id DESC');
        $st->execute(['tbl_2_m13_base',$id]);return $st->fetchAll();
    }
}
