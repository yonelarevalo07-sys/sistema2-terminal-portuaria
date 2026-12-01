<?php

namespace Tests\Soporte;

use App\Nucleo\{Config, Db};
final class PatioLleno
{
    public static function poblar(): void
    {
        if (Config::get('db.ruta') !== ':memory:') {
            throw new \LogicException('El escenario de rendimiento solo se permite en memoria.');
        }
        Db::transaccion(function () {
            $p = Db::conexion();
            require __DIR__ . '/../../database/semillas/m02_patio.php';
            $c = $p->prepare("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer,es_hazmat,vacio) VALUES(?,?,40,?,?,?)");
            $u = $p->prepare("UPDATE tbl_2_m2_base SET contenedor_id=?,estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m02' AND nombre='Ocupada') WHERE id=?");
            $g = $p->prepare("INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,'Prueba sintética',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),?,?)");
            for ($i = 1; $i <= 8000; $i++) {
                $c->execute([$i, 'TSTU' . sprintf('%07d', $i), $i % 4 === 1 ? 1 : 0, $i % 4 === 2 ? 1 : 0, $i % 4 === 3 ? 1 : 0]);
                $u->execute([$i, $i]);
                $g->execute(['G-' . $i, $i, json_encode(['tipo' => 'entrada', 'fecha_hora' => '2026-11-11T08:00:00-05:00'])]);
            }
        });
    }
}
