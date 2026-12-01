<?php

namespace Tests\fixtures\ModulosDuplicados\MB;

class Controlador
{
    public static function rutas(): array
    {
        return [
            ['GET', '/repetida', ['Tests\fixtures\Controlador', 'index'], 'dup.ver'],
        ];
    }
}
