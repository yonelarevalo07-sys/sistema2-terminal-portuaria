<?php

namespace Tests\Soporte;

use App\Modulos\M01Estiba\Modelo as Estiba;
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Nucleo\Contexto;

final class PlanEstiba
{
    public static function aprobarParaVisita(int $visita): void
    {
        $contenedores = array_keys(Estiba::elegibles(Visitas::obtener($visita)));
        Contexto::establecerModulo('m01');
        try {
            $plan = Estiba::crear($visita, 'Plan de salida de prueba');
            foreach ($contenedores as $i => $contenedor) {
                Estiba::asignar($plan, $i, intdiv($i, 2) + 1, 5 + $i % 2, 1, $contenedor, 20.0);
            }
            Estiba::aprobar($plan, count($contenedores));
        } finally {
            Contexto::establecerModulo('m04');
        }
    }
}
