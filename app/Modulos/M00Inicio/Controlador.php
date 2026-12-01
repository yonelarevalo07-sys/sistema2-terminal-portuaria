<?php

namespace App\Modulos\M00Inicio;

use App\Nucleo\Vista;

class Controlador
{
    public function inicio(): void
    {
        Vista::mostrar('inicio', [
            'titulo' => 'Centro de operaciones',
        ] + Modelo::datos());
    }

    public static function rutas(): array
    {
        return [
            ['GET', '/', [Controlador::class, 'inicio'], 'inicio.ver'],
        ];
    }
}
