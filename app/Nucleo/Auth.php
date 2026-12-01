<?php

namespace App\Nucleo;

use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Login y sesión: contraseñas Argon2id, bloqueo tras 5 fallos y sesión JWT RS256 en la cookie tpbs_sesion.
 */
class Auth
{
    public const COOKIE = 'tpbs_sesion';
    private const MAX_INTENTOS = 5;
    private const MINUTOS_BLOQUEO = 15;
    private const HORAS_SESION = 8;

    private static ?int $reloj = null;
    private static bool $leido = false;
    private static ?array $usuario = null;
    private static ?string $hashFicticio = null;

    public static function crearHash(string $clave): string
    {
        return password_hash($clave, PASSWORD_ARGON2ID);
    }

    /**
     * Comprueba las credenciales. El tipo de empleado procede siempre de la cuenta.
     * @return array{resultado: 'ok'|'invalido'|'bloqueado', usuario: ?array}
     */
    public static function intentar(string $email, string $clave): array
    {
        $email = trim($email);
        $fila = self::buscar('u.email = ?', [$email]);
        if ($fila === null) {
            // Conservar la coincidencia exacta de cuentas antiguas; aceptar otra
            // capitalización sólo si identifica una única cuenta.
            $coincidencias = Db::conexion()->prepare('SELECT count(*) FROM tbl_2_usuarios WHERE lower(email) = lower(?)');
            $coincidencias->execute([$email]);
            if ((int) $coincidencias->fetchColumn() === 1) {
                $fila = self::buscar('lower(u.email) = lower(?)', [$email]);
            }
        }

        if ($fila === null) {
            // Se verifica igual contra un hash cualquiera para que el tiempo no delate si el correo existe.
            password_verify($clave, self::hashFicticio());
            return ['resultado' => 'invalido', 'usuario' => null];
        }
        if ($fila['bloqueado_hasta'] !== null && strtotime($fila['bloqueado_hasta'] . ' UTC') > self::ahora()) {
            return ['resultado' => 'bloqueado', 'usuario' => null];
        }
        if (!password_verify($clave, $fila['password_hash'])) {
            self::registrarFallo((int) $fila['id']);
            return ['resultado' => 'invalido', 'usuario' => null];
        }
        if ((int) $fila['activo'] !== 1) {
            return ['resultado' => 'invalido', 'usuario' => null];
        }

        self::registrarAcierto((int) $fila['id'], $clave, $fila['password_hash']);
        return ['resultado' => 'ok', 'usuario' => self::publico($fila)];
    }

    public static function emitirToken(array $usuario): string
    {
        $ahora = self::ahora();
        $datos = ['sub' => (int) $usuario['id'], 'iat' => $ahora, 'exp' => $ahora + self::HORAS_SESION * 3600];
        return JWT::encode($datos, self::leerClave('jwt_privada'), 'RS256');
    }

    /** Usuario activo del token, o null si el token falta, venció, está alterado o no es RS256. */
    public static function usuarioDesdeToken(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        $publica = self::leerClave('jwt_publica');
        try {
            $datos = JWT::decode($token, new Key($publica, 'RS256'));
        } catch (UnexpectedValueException | DomainException | InvalidArgumentException) {
            return null;
        }
        if (!isset($datos->sub) || !is_int($datos->sub)) {
            return null;
        }
        $fila = self::buscar('u.id = ? AND u.activo = 1', [$datos->sub]);
        return $fila === null ? null : self::publico($fila);
    }

    /** Usuario de la sesión actual (cookie tpbs_sesion), leído una sola vez por petición. */
    public static function usuario(): ?array
    {
        if (!self::$leido) {
            $cookie = $_COOKIE[Config::get('cookies.sesion', self::COOKIE)] ?? null;
            self::$usuario = self::usuarioDesdeToken(is_string($cookie) ? $cookie : null);
            self::$leido = true;
        }
        return self::$usuario;
    }

    public static function iniciarSesion(array $usuario): void
    {
        setcookie(Config::get('cookies.sesion', self::COOKIE), self::emitirToken($usuario), self::opcionesCookie(self::ahora() + self::HORAS_SESION * 3600));
        self::$usuario = $usuario;
        self::$leido = true;
    }

    public static function cerrarSesion(): void
    {
        setcookie(Config::get('cookies.sesion', self::COOKIE), '', self::opcionesCookie(1));
        self::$usuario = null;
        self::$leido = true;
    }

    public static function opcionesCookie(int $expira): array
    {
        return [
            'expires' => $expira,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => Config::get('entorno') !== 'desarrollo',
        ];
    }

    /** Fija la hora para las pruebas (null = hora real). También la usa la verificación del JWT. */
    public static function fijarReloj(?int $ahora): void
    {
        self::$reloj = $ahora;
        JWT::$timestamp = $ahora;
    }

    /** Olvida el usuario leído en esta petición (para pruebas). */
    public static function reiniciar(): void
    {
        self::$leido = false;
        self::$usuario = null;
    }

    private static function ahora(): int
    {
        return self::$reloj ?? time();
    }

    private static function buscar(string $condicion, array $parametros): ?array
    {
        $st = Db::conexion()->prepare(
            'SELECT u.id, u.nombre, u.email, u.password_hash, u.rol_id, u.activo, u.bloqueado_hasta, r.nombre AS rol'
            . ' FROM tbl_2_usuarios u JOIN tbl_2_roles r ON r.id = u.rol_id WHERE ' . $condicion
        );
        $st->execute($parametros);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    private static function publico(array $fila): array
    {
        return [
            'id' => (int) $fila['id'],
            'nombre' => $fila['nombre'],
            'email' => $fila['email'],
            'rol_id' => (int) $fila['rol_id'],
            'rol' => $fila['rol'],
        ];
    }

    private static function registrarFallo(int $id): void
    {
        Db::transaccion(function () use ($id): void {
            $pdo = Db::conexion();
            $pdo->prepare('UPDATE tbl_2_usuarios SET intentos_fallidos = intentos_fallidos + 1 WHERE id = ?')->execute([$id]);
            $st = $pdo->prepare('SELECT intentos_fallidos FROM tbl_2_usuarios WHERE id = ?');
            $st->execute([$id]);
            if ((int) $st->fetchColumn() >= self::MAX_INTENTOS) {
                // Al bloquear se reinicia el contador: pasado el bloqueo vuelve a tener 5 intentos.
                $hasta = gmdate('Y-m-d H:i:s', self::ahora() + self::MINUTOS_BLOQUEO * 60);
                $pdo->prepare('UPDATE tbl_2_usuarios SET intentos_fallidos = 0, bloqueado_hasta = ? WHERE id = ?')
                    ->execute([$hasta, $id]);
            }
        });
    }

    private static function registrarAcierto(int $id, string $clave, string $hash): void
    {
        $pdo = Db::conexion();
        $pdo->prepare('UPDATE tbl_2_usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')->execute([$id]);
        if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
            $pdo->prepare('UPDATE tbl_2_usuarios SET password_hash = ? WHERE id = ?')->execute([self::crearHash($clave), $id]);
        }
    }

    private static function hashFicticio(): string
    {
        return self::$hashFicticio ??= self::crearHash(bin2hex(random_bytes(16)));
    }

    private static function leerClave(string $nombre): string
    {
        $ruta = (string) Config::get('claves.' . $nombre, '');
        $contenido = $ruta !== '' && is_file($ruta) ? file_get_contents($ruta) : false;
        if ($contenido === false || $contenido === '') {
            throw new RuntimeException("Falta la clave $nombre ($ruta): ejecute php herramientas/crear_claves.php");
        }
        return $contenido;
    }
}
