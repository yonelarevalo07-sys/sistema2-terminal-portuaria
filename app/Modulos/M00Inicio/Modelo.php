<?php

namespace App\Modulos\M00Inicio;

use App\Nucleo\{Db, Permisos};
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M02Patio\Modelo as Patio;

final class Modelo
{
    public static function datos(): array
    {
        $cifras = [];
        if (Permisos::puede('m04', 'ver')) {
            $cifras['navieras'] = (int)Db::conexion()->query('SELECT count(*) FROM tbl_2_navieras')->fetchColumn();
            $cifras['buques'] = (int)Db::conexion()->query('SELECT count(*) FROM tbl_2_buques')->fetchColumn();
        }
        if (Permisos::puede('m02', 'ver') || Permisos::puede('m05', 'ver')) {
            $cifras['contenedores'] = (int)Db::conexion()->query('SELECT count(*) FROM tbl_2_contenedores')->fetchColumn();
        }

        $visitas = Permisos::puede('m04', 'ver') ? array_slice(Visitas::listar(), 0, 5) : [];
        $patio = Permisos::puede('m02', 'ver') ? Patio::resumen() : null;
        return compact('cifras', 'visitas', 'patio');
    }
}
