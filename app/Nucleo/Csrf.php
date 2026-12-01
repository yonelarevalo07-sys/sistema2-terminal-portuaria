<?php

namespace App\Nucleo;

/**
 * Protección CSRF sin sesión PHP: el token va en la cookie tpbs_csrf y se repite en el campo _csrf.
 * Un sitio ajeno no puede leer la cookie, así que no puede poner el mismo valor en el formulario.
 */
class Csrf
{
    private const COOKIE = 'tpbs_csrf';
    private const CAMPO = '_csrf';
    private static ?string $token = null;

    public static function token(): string
    {
        if (self::$token !== null) {
            return self::$token;
        }
        $nombreCookie = Config::get('cookies.csrf', self::COOKIE);
        $cookie = $_COOKIE[$nombreCookie] ?? null;
        if (is_string($cookie) && preg_match('/^[0-9a-f]{64}$/', $cookie)) {
            return self::$token = $cookie;
        }

        self::$token = bin2hex(random_bytes(32));
        if (!headers_sent()) {
            setcookie($nombreCookie, self::$token, [
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Strict',
                'secure' => Config::get('entorno') !== 'desarrollo',
            ]);
        }
        return self::$token;
    }

    public static function campo(): string
    {
        return '<input type="hidden" name="' . self::CAMPO . '" value="' . e(self::token()) . '">';
    }

    /** Corta con 419 si el token del formulario no coincide con el de la cookie. */
    public static function verificar(): void
    {
        $cookie = $_COOKIE[Config::get('cookies.csrf', self::COOKIE)] ?? null;
        $enviado = $_POST[self::CAMPO] ?? null;
        self::verificarDatos(is_string($cookie) ? $cookie : null, is_string($enviado) ? $enviado : null);
    }

    public static function verificarDatos(?string $cookie, ?string $enviado): void
    {
        if ($cookie === null || $enviado === null || $cookie === '' || !hash_equals($cookie, $enviado)) {
            throw new ErrorHttp(419);
        }
    }

    /** Olvida el token de la petición (para pruebas). */
    public static function reiniciar(): void
    {
        self::$token = null;
    }
}
