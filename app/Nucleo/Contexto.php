<?php
namespace App\Nucleo;

/** Contexto establecido por la ruta, nunca por los datos enviados por el cliente. */
class Contexto
{
    private static ?string $modulo = null;

    public static function establecerModulo(string $modulo): void
    {
        if (!preg_match('/^(m(0[1-9]|1[0-9]|20)|admin|inicio)$/D', $modulo)) {
            throw new \InvalidArgumentException('Módulo de contexto inválido.');
        }
        self::$modulo = $modulo;
    }

    public static function modulo(): string
    {
        return self::$modulo ?? throw new \LogicException('Falta el contexto del módulo.');
    }

    public static function reiniciar(): void { self::$modulo = null; }
}
