<?php

namespace App\Nucleo;

use RuntimeException;

/**
 * Genera las claves del sistema en una carpeta, sin sobrescribir ninguna que ya exista.
 * El par JWT se crea solo si faltan las dos partes: una pública suelta no serviría.
 */
class Claves
{
    /** @return string[] nombres de los archivos creados, en orden */
    public static function crear(string $carpeta): array
    {
        $creados = [];
        $privada = $carpeta . '/jwt_privada.pem';
        $publica = $carpeta . '/jwt_publica.pem';

        if (!is_file($privada) && !is_file($publica)) {
            [$pemPrivada, $pemPublica] = self::parRsa();
            self::escribir($privada, $pemPrivada);
            self::escribir($publica, $pemPublica);
            $creados[] = 'jwt_privada.pem';
            $creados[] = 'jwt_publica.pem';
        }

        foreach (['hmac.key', 'sqlcipher.key'] as $nombre) {
            if (!is_file($carpeta . '/' . $nombre)) {
                self::escribir($carpeta . '/' . $nombre, bin2hex(random_bytes(32)));
                $creados[] = $nombre;
            }
        }

        return $creados;
    }

    /** @return array{0: string, 1: string} PEM privado y PEM público (RSA 2048) */
    private static function parRsa(): array
    {
        $opciones = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // En Windows, PHP trae su openssl.cnf aparte; sin él, openssl_pkey_new falla.
        $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
        if (is_file($cnf)) {
            $opciones['config'] = $cnf;
        }

        $clave = openssl_pkey_new($opciones);
        if ($clave === false || !openssl_pkey_export($clave, $pemPrivada, null, $opciones)) {
            throw new RuntimeException('No se pudo generar la clave RSA: revise la extensión openssl');
        }
        return [$pemPrivada, openssl_pkey_get_details($clave)['key']];
    }

    private static function escribir(string $ruta, string $contenido): void
    {
        if (file_put_contents($ruta, $contenido) === false) {
            throw new RuntimeException("No se pudo escribir la clave: $ruta");
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            chmod($ruta, 0600);
        }
    }
}
