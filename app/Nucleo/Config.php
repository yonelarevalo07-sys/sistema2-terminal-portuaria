<?php

namespace App\Nucleo;

use RuntimeException;

/** Configuración de la aplicación, con claves anidadas separadas por punto. */
class Config
{
    private static array $datos = [];

    public static function cargar(string $archivo): void
    {
        if (!is_file($archivo)) {
            throw new RuntimeException('No se encontró el archivo de configuración.');
        }
        self::$datos = require $archivo;
    }

    /** Fija los datos directamente (útil en pruebas). */
    public static function establecer(array $datos): void
    {
        self::$datos = $datos;
    }

    public static function get(string $clave, mixed $defecto = null): mixed
    {
        $valor = self::$datos;
        foreach (explode('.', $clave) as $parte) {
            if (!is_array($valor) || !array_key_exists($parte, $valor)) {
                return $defecto;
            }
            $valor = $valor[$parte];
        }
        return $valor;
    }
}
