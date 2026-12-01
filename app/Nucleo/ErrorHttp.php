<?php

namespace App\Nucleo;

use RuntimeException;

/** Corta la petición con un código HTTP (403, 419…); index.php muestra la página de error que corresponde. */
class ErrorHttp extends RuntimeException
{
    public function __construct(public readonly int $codigo)
    {
        parent::__construct("Error HTTP $codigo", $codigo);
    }
}
