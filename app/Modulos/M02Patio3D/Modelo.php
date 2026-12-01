<?php

namespace App\Modulos\M02Patio3D;

use App\Modulos\M02Patio\Modelo as Patio;
use App\Nucleo\{Db, Permisos, RutaNoEncontrada};

final class Modelo
{
    public static function resumen(): array
    {
        return ['resumen' => Patio::resumen(), 'maxima' => Patio::alturaMaxima()];
    }

    /** Ficha del contenedor ubicado: datos del contenedor, su posición y su historial, sin nombres de usuarios. */
    public static function datosFicha(int $contenedor): array
    {
        Permisos::exigir('m02', 'ver');
        $ubicacion = Patio::ubicacionDe($contenedor);
        if ($ubicacion === null) {
            throw new RutaNoEncontrada('El contenedor no está en el patio.');
        }
        $s = Db::conexion()->prepare('SELECT c.numero,c.tipo,c.tamano,c.es_reefer,c.es_hazmat,c.vacio,n.nombre AS naviera FROM tbl_2_contenedores c LEFT JOIN tbl_2_navieras n ON n.id=c.naviera_id WHERE c.id=?');
        $s->execute([$contenedor]);
        $c = $s->fetch();
        if (!$c) {
            throw new RutaNoEncontrada('Contenedor inexistente.');
        }
        $h = Db::conexion()->prepare('SELECT modulo,tipo_evento,created_at FROM tbl_2_movimientos WHERE contenedor_id=? ORDER BY id DESC LIMIT 30');
        $h->execute([$contenedor]);
        return [
            'contenedor_id' => $contenedor,
            'numero' => $c['numero'],
            'tamano' => (int) $c['tamano'],
            'naviera' => $c['naviera'],
            'tipo' => $c['es_hazmat'] ? 'hazmat' : ($c['es_reefer'] ? 'reefer' : ($c['vacio'] ? 'vacio' : 'normal')),
            'posicion' => [
                'id' => $ubicacion['id'],
                'codigo' => sprintf('%s-%02d-%02d-%d', $ubicacion['bloque'], $ubicacion['fila'], $ubicacion['columna'], $ubicacion['altura']),
                'bloque' => $ubicacion['bloque'],
                'fila' => (int) $ubicacion['fila'],
                'columna' => (int) $ubicacion['columna'],
                'altura' => (int) $ubicacion['altura'],
            ],
            'historial' => array_map(fn($m) => ['modulo' => $m['modulo'], 'evento' => $m['tipo_evento'], 'fecha_utc' => $m['created_at']], $h->fetchAll()),
        ];
    }
}
