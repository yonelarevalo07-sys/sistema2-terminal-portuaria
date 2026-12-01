<?php

namespace Tests\fixtures\Modulos\MPrueba;

class Controlador
{
    public static function rutas(): array
    {
        return [
            ['GET', '/mprueba', ['Tests\fixtures\Modulos\MPrueba\Controlador', 'index'], 'mprueba.ver'],
        ];
    }
}
