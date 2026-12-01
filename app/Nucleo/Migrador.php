<?php

namespace App\Nucleo;

use RuntimeException;
use Throwable;

/**
 * Aplica los archivos .sql de una carpeta, en orden alfabético.
 *
 * Reglas de migraciones (no hay tabla de control: cada archivo se vuelve a ejecutar en cada corrida):
 * - Cada archivo debe poder repetirse sin error.
 * - Solo se permite CREATE TABLE IF NOT EXISTS, CREATE INDEX IF NOT EXISTS e INSERT OR IGNORE.
 * - Nunca ALTER, UPDATE ni DELETE (esta clase rechaza ALTER TABLE, UPDATE y DELETE FROM fuera de comentarios).
 * - Para agregar un campo, se edita el CREATE TABLE del propio módulo y se recrea la base de desarrollo
 *   (borrar storage/app_data.sqlite y correr database/migrar.php).
 * - Archivos con nombre 0XX_mYY_nombre.sql.
 * Esto vale mientras no haya datos reales en producción.
 */
class Migrador
{
    /**
     * @param ?callable $alAplicar se llama con el nombre de cada archivo justo después de aplicarlo
     * @return string[] nombres de los archivos aplicados, en orden
     */
    public static function ejecutar(string $carpeta, ?callable $alAplicar = null): array
    {
        $archivos = glob($carpeta . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        sort($archivos);

        $aplicadas = [];
        foreach ($archivos as $ruta) {
            $nombre = basename($ruta);
            $sql = file_get_contents($ruta);
            if ($sql === false) {
                throw new RuntimeException("No se pudo leer la migración $nombre");
            }
            $sinComentarios = (string) preg_replace(['/--[^\n]*/', '/\/\*.*?\*\//s'], '', $sql);
            if (preg_match('/\b(ALTER\s+TABLE|UPDATE\s|DELETE\s+FROM)/i', $sinComentarios)) {
                throw new RuntimeException(
                    "La migración $nombre usa ALTER TABLE, UPDATE o DELETE FROM, prohibidos por las Reglas de migraciones: "
                    . 'solo CREATE TABLE/INDEX IF NOT EXISTS e INSERT OR IGNORE'
                );
            }
            try {
                Db::transaccion(fn() => Db::conexion()->exec($sql));
            } catch (Throwable $e) {
                throw new RuntimeException("Falló la migración $nombre: " . $e->getMessage(), 0, $e);
            }
            $aplicadas[] = $nombre;
            if ($alAplicar !== null) {
                $alAplicar($nombre);
            }
        }
        return $aplicadas;
    }
}
