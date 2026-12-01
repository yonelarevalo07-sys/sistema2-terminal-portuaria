<?php

namespace App\Nucleo;

class Http
{
    /** Cabeceras de seguridad que van en toda respuesta. */
    public static function cabecerasSeguridad(): array
    {
        return [
            'Content-Security-Policy' => "default-src 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
        ];
    }

    /** Aviso rojo si la base no está cifrada; solo en desarrollo (en producción el arranque ya se bloquea). */
    public static function avisoCifrado(bool $cifrada, string $entorno): string
    {
        if ($cifrada || $entorno !== 'desarrollo') {
            return '';
        }
        return '<div class="aviso-cifrado" role="alert">'
            . 'BASE SIN CIFRAR — solo desarrollo</div>';
    }

    /** HTML de la página de error; no imprime ningún dato de la petición. */
    public static function paginaError(int $codigo): string
    {
        ob_start();
        Vista::mostrarError($codigo);
        return (string) ob_get_clean();
    }
}
