<?php

namespace App\Modulos\M14Batimetria;

use App\Nucleo\Auditoria;
use App\Nucleo\Auth;
use App\Nucleo\Db;
use App\Nucleo\Permisos;
use App\Nucleo\Validador;

class Reglas
{
    public static function capacidad(int $muelle):?float {
        if(!in_array($muelle,[1,2],true))return null;
        $s=Db::conexion()->prepare("SELECT min(CAST(json_extract(b.datos_json,'$.profundidad_m') AS REAL)) FROM tbl_2_m14_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m14' WHERE e.nombre='Vigente' AND json_extract(b.datos_json,'$.muelle')=CAST(? AS INTEGER)");$s->execute([$muelle]);$min=$s->fetchColumn();
        $m=Db::conexion()->query("SELECT valor FROM tbl_2_m14_config WHERE parametro='margen_seguridad_m'")->fetchColumn();
        if($min===null||$min===false||!is_numeric($m)||!is_finite((float)$m)||(float)$m<0)return null;
        return round((float)$min-(float)$m,3);
    }
    public static function puedeAtracar(float $caladoBuque,int $muelle):bool {
        $cap=self::capacidad($muelle);return is_finite($caladoBuque)&&$caladoBuque>0&&$cap!==null&&$cap>=$caladoBuque;
    }
}

class Modelo
{
    public static function registrar(array $d): int
    {
        Permisos::exigir('m14', 'crear');
        if (Validador::validar(
            $d,
            [
                'muelle' => 'requerido|entero|en:1,2',
                'punto' => 'requerido|min:1|max:60',
                'profundidad_m' => 'requerido|decimal|min:0.001|max:100',
                'fecha' => 'requerido|fecha',
            ]
        )) {
            throw new \InvalidArgumentException('Indique muelle, punto, profundidad mayor que cero y fecha válida.');
        }
        $punto = strtoupper(trim($d['punto']));
        if (!preg_match('/^[A-Z0-9][A-Z0-9 _-]{0,59}$/D', $punto)) {
            throw new \InvalidArgumentException('El punto admite letras sin tildes, números, espacios y guiones.');
        }
        if ($d['fecha'] > (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->format('Y-m-d')) {
            throw new \InvalidArgumentException('La medición no puede tener fecha futura.');
        }
        return Db::transaccion(function () use ($d, $punto) {
            $p = Db::conexion();
            $s = $p->prepare("SELECT b.* FROM tbl_2_m14_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m14' WHERE e.nombre='Vigente' AND json_extract(b.datos_json,'\$.muelle')=CAST(? AS INTEGER) AND json_extract(b.datos_json,'\$.punto')=?");
            $s->execute([(int) $d['muelle'], $punto]);
            foreach ($s->fetchAll() as $antes) {
                $viejo = json_decode($antes['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                if ($d['fecha'] < $viejo['fecha']) {
                    throw new \DomainException('Una medición anterior en fecha no reemplaza a la vigente.');
                }
                $p->prepare("UPDATE tbl_2_m14_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m14' AND nombre='Reemplazada') WHERE id=?")->execute([$antes['id']]);
                Auditoria::registrar('reemplazar_medicion', 'tbl_2_m14_base', (int) $antes['id'], $antes, ['estado' => 'Reemplazada']);
            }
            $datos = ['muelle' => (int) $d['muelle'], 'punto' => $punto, 'profundidad_m' => (float) $d['profundidad_m'], 'fecha' => $d['fecha']];
            $p->prepare("INSERT INTO tbl_2_m14_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m14' AND nombre='Vigente'),?)")->execute(['BAT-' . strtoupper(bin2hex(random_bytes(5))), 'Medición ' . $punto, json_encode($datos, JSON_THROW_ON_ERROR)]);
            $id = (int) $p->lastInsertId();
            $p->prepare('INSERT INTO rel_2_m14_entidad(m14_id,usuario_id) VALUES(?,?)')->execute([$id, Auth::usuario()['id']]);
            Auditoria::registrar('registrar_medicion', 'tbl_2_m14_base', $id, null, $datos);
            return $id;
        });
    }

    public static function listar(int $pagina = 1): array
    {
        Permisos::exigir('m14', 'ver');
        $s = Db::conexion()->prepare("SELECT b.*,e.nombre AS estado FROM tbl_2_m14_base b JOIN tbl_2_estatus e ON e.id=b.estatus_id AND e.modulo='m14' ORDER BY b.id DESC LIMIT 21 OFFSET ?");
        $s->bindValue(1, (max(1, $pagina) - 1) * 20, \PDO::PARAM_INT);
        $s->execute();
        return array_map(
            function ($f) {
                $f['datos'] = json_decode($f['datos_json'], true, 512, JSON_THROW_ON_ERROR);
                unset($f['datos_json']);
                return $f;
            },
            $s->fetchAll()
        );
    }
}
