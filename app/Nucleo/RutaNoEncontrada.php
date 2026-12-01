<?php

namespace App\Nucleo;

use RuntimeException;

/** Se lanza cuando ninguna ruta registrada coincide con el método y la URI. */
class RutaNoEncontrada extends RuntimeException
{
}
