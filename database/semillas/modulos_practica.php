<?php

use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M09Tasas\Modelo as Tasas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M14Batimetria\Modelo as Batimetria;
use App\Modulos\M15Practicaje\{Modelo as Practicaje, Reglas as ReglasPracticaje};
use App\Modulos\M20Tiempos\Modelo as Tiempos;
use App\Nucleo\{Contexto, Db};

return static function (DateTimeImmutable $ahora, int $visita): void {
    Contexto::establecerModulo('m04');
    $programada = Visitas::obtener($visita);
    $inicio = $ahora->modify('-2 days')->setTime(8, 0);
    $fin = $inicio->setTime(18, 0);
    $historica = Visitas::guardar(null, [
        'buque_id' => (string) $programada['buque_id'],
        'muelle' => '1',
        'eta' => $inicio->format('Y-m-d\TH:i'),
        'etd' => $fin->format('Y-m-d\TH:i'),
        'descripcion' => 'Práctica · Escala histórica para liquidación e indicadores.',
    ]);

    // Representa una escala ficticia ya terminada antes de instalar la demo.
    $datos = Visitas::obtener($historica)['datos'];
    $datos['ata'] = $inicio->format(DATE_ATOM);
    $datos['atd'] = $fin->format(DATE_ATOM);
    $consulta = Db::conexion()->prepare("UPDATE tbl_2_m4_base SET
        estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Zarpó'),
        datos_json=? WHERE id=?");
    $consulta->execute([json_encode($datos, JSON_THROW_ON_ERROR), $historica]);

    Contexto::establecerModulo('m13');
    Pbip::guardar(null, [
        'tipo' => 'control', 'visita_id' => (string) $visita, 'nivel_proteccion' => '1',
        'descripcion' => 'Práctica · Control portuario aprobado.',
        'resultado' => 'aprobado', 'estado' => 'Cerrado',
    ]);

    Contexto::establecerModulo('m14');
    foreach ([1, 2] as $muelle) {
        Batimetria::registrar([
            'muelle' => (string) $muelle, 'punto' => "DEMO-$muelle",
            'profundidad_m' => '14.5', 'fecha' => $ahora->format('Y-m-d'),
        ]);
    }

    Contexto::establecerModulo('m15');
    $reserva = new DateTimeImmutable($programada['datos']['eta']);
    $buque = Db::conexion()->prepare('SELECT eslora FROM tbl_2_buques WHERE id=?');
    $buque->execute([$programada['buque_id']]);
    $eslora = (float) $buque->fetchColumn();
    Practicaje::programar([
        'visita_id' => (string) $visita, 'practico' => 'Práctico de demostración',
        'remolcadores' => range(1, ReglasPracticaje::cantidad($eslora)),
        'inicio' => $reserva->modify('-30 minutes')->format('Y-m-d\TH:i'),
        'fin' => $reserva->modify('+30 minutes')->format('Y-m-d\TH:i'),
    ]);

    Contexto::establecerModulo('m09');
    Tasas::crear($historica);

    Contexto::establecerModulo('m20');
    Tiempos::sincronizar();
    Contexto::establecerModulo('admin');
};
