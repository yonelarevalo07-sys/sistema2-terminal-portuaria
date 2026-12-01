<?php

namespace App\Nucleo;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/** Conexión única a SQLite (con SQLCipher si está disponible) y transacciones. */
class Db
{
    private static ?PDO $pdo = null;
    private static bool $cifrada = false;
    private static int $profundidad = 0;

    public static function conexion(): PDO
    {
        return self::$pdo ??= self::abrir();
    }

    public static function cifrada(): bool
    {
        self::conexion();
        return self::$cifrada;
    }

    /** Cierra y olvida la conexión (para pruebas). */
    public static function reiniciar(): void
    {
        self::$pdo = null;
        self::$cifrada = false;
        self::$profundidad = 0;
    }

    /**
     * BEGIN IMMEDIATE → COMMIT; si hay excepción hace ROLLBACK y la relanza.
     * Las llamadas anidadas se unen a la transacción externa (no hay savepoints): si la función externa captura
     * la excepción de una interna, los cambios de la interna se confirman con la externa.
     * Nunca usar PDO::beginTransaction directamente; usar solo Db::transaccion.
     */
    public static function transaccion(callable $fn): mixed
    {
        $pdo = self::conexion();
        if (self::$profundidad > 0) {
            self::$profundidad++;
            try {
                return $fn();
            } finally {
                self::$profundidad--;
            }
        }
        $pdo->exec('BEGIN IMMEDIATE');
        self::$profundidad = 1;
        try {
            $resultado = $fn();
            $pdo->exec('COMMIT');
            return $resultado;
        } catch (Throwable $e) {
            // PDO no ve el BEGIN manual (inTransaction() da falso). Solo se ignora "no hay transaccion activa";
            // si el ROLLBACK falla por otra causa, se descarta la conexion y se relanza el error original.
            try {
                $pdo->exec('ROLLBACK');
            } catch (PDOException $r) {
                if (!str_contains($r->getMessage(), 'no transaction is active')) {
                    self::$pdo = null;
                }
            }
            throw $e;
        } finally {
            self::$profundidad = 0;
        }
    }

    private static function abrir(): PDO
    {
        $ruta = (string) Config::get('db.ruta');
        if ($ruta === '') {
            throw new RuntimeException('Falta db.ruta en la configuración.');
        }
        $archivoClave = (string) Config::get('db.clave', __DIR__ . '/../../claves/sqlcipher.key');
        // Falla cerrado: todo lo que no sea exactamente 'desarrollo' cuenta como produccion.
        $produccion = Config::get('entorno') !== 'desarrollo';

        $carpeta = dirname($ruta);
        if (!is_dir($carpeta) && !@mkdir($carpeta, 0750, true) && !is_dir($carpeta)) {
            throw new RuntimeException("No se pudo crear la carpeta de la base de datos: $carpeta");
        }

        try {
            $pdo = new PDO('sqlite:' . $ruta, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            // Solo SQLCipher devuelve una fila en cipher_version.
            $hayCipher = $pdo->query('PRAGMA cipher_version')->fetch() !== false;
            $clave = is_file($archivoClave) ? trim((string) file_get_contents($archivoClave)) : '';
            $cifrada = $hayCipher && $clave !== '';

            if ($cifrada) {
                $pdo->exec("PRAGMA key = '" . str_replace("'", "''", $clave) . "'");
                $pdo->query('SELECT count(*) FROM sqlite_master')->fetchAll();
            }
            if (!$cifrada && $produccion) {
                throw new RuntimeException('La base de datos no está cifrada: SQLCipher es obligatorio en producción');
            }

            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA synchronous = NORMAL');
            $pdo->exec('PRAGMA temp_store = MEMORY');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } catch (PDOException) {
            // No se reenvía el mensaje original: podría incluir datos sensibles.
            throw new RuntimeException("No se pudo abrir la base de datos: $ruta");
        }

        if ($produccion && PHP_OS_FAMILY !== 'Windows') {
            @chmod($ruta, 0600);
        }
        self::$cifrada = $cifrada;
        return $pdo;
    }
}
