<?php

namespace Tests\Nucleo;

use App\Nucleo\Auth;
use App\Nucleo\Claves;
use App\Nucleo\Config;
use App\Nucleo\Db;
use App\Nucleo\Migrador;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

class AuthTest extends TestCase
{
    private const CLAVE = 'Clave-Segura-2026';
    private static string $claves;
    private static string $otrasClaves;
    private string $dir;

    public static function setUpBeforeClass(): void
    {
        // Generar RSA es lento: un par para el sistema y otro ajeno, una sola vez.
        self::$claves = sys_get_temp_dir() . '/sistema2_auth_claves_' . uniqid();
        self::$otrasClaves = self::$claves . '_otras';
        mkdir(self::$claves);
        mkdir(self::$otrasClaves);
        Claves::crear(self::$claves);
        Claves::crear(self::$otrasClaves);
    }

    public static function tearDownAfterClass(): void
    {
        foreach ([self::$claves, self::$otrasClaves] as $carpeta) {
            array_map('unlink', glob($carpeta . '/*') ?: []);
            rmdir($carpeta);
        }
    }

    protected function setUp(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(null);
        unset($_COOKIE['tpbs_sesion']);
        $this->dir = sys_get_temp_dir() . '/sistema2_auth_' . uniqid();
        mkdir($this->dir);
        $this->configurar('desarrollo');
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Db::conexion()->exec("INSERT INTO tbl_2_roles (id, nombre) VALUES (1, 'Administrador')");
        $this->crearUsuario('ana@tpbs.test', 'Ana Pérez');
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(null);
        unset($_COOKIE['tpbs_sesion']);
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
        Config::establecer([]);
    }

    private function configurar(string $entorno, ?string $claves = null): void
    {
        $claves ??= self::$claves;
        Config::establecer([
            'entorno' => $entorno,
            'db' => ['ruta' => $this->dir . '/prueba.sqlite'],
            'claves' => [
                'jwt_privada' => $claves . '/jwt_privada.pem',
                'jwt_publica' => $claves . '/jwt_publica.pem',
            ],
        ]);
    }

    private function crearUsuario(string $email, string $nombre, int $activo = 1): void
    {
        $st = Db::conexion()->prepare(
            'INSERT INTO tbl_2_usuarios (nombre, email, password_hash, rol_id, activo) VALUES (?, ?, ?, 1, ?)'
        );
        $st->execute([$nombre, $email, Auth::crearHash(self::CLAVE), $activo]);
    }

    private function fila(string $email): array
    {
        $st = Db::conexion()->prepare('SELECT * FROM tbl_2_usuarios WHERE email = ?');
        $st->execute([$email]);
        return $st->fetch();
    }

    private function tokenDeAna(): string
    {
        return Auth::emitirToken(Auth::intentar('ana@tpbs.test', self::CLAVE)['usuario']);
    }

    public function test_el_hash_es_argon2id(): void
    {
        $this->assertStringStartsWith('$argon2id$', Auth::crearHash('x'));
    }

    public function test_login_correcto(): void
    {
        $r = Auth::intentar('ana@tpbs.test', self::CLAVE);

        $this->assertSame('ok', $r['resultado']);
        $this->assertSame('Ana Pérez', $r['usuario']['nombre']);
        $this->assertSame('Administrador', $r['usuario']['rol']);
    }

    public function test_contrasena_incorrecta(): void
    {
        $r = Auth::intentar('ana@tpbs.test', 'otra');

        $this->assertSame('invalido', $r['resultado']);
        $this->assertNull($r['usuario']);
        $this->assertSame(1, (int) $this->fila('ana@tpbs.test')['intentos_fallidos']);
    }

    public function test_correo_inexistente(): void
    {
        $this->assertSame('invalido', Auth::intentar('nadie@tpbs.test', self::CLAVE)['resultado']);
    }

    public function test_usuario_inactivo_no_entra(): void
    {
        $this->crearUsuario('beto@tpbs.test', 'Beto', activo: 0);

        $this->assertSame('invalido', Auth::intentar('beto@tpbs.test', self::CLAVE)['resultado']);
    }

    public function test_cinco_fallos_bloquean_aunque_la_clave_sea_correcta(): void
    {
        Auth::fijarReloj(1_800_000_000);
        for ($i = 0; $i < 5; $i++) {
            Auth::intentar('ana@tpbs.test', 'mal');
        }

        $this->assertSame('bloqueado', Auth::intentar('ana@tpbs.test', self::CLAVE)['resultado']);
    }

    public function test_cuatro_fallos_no_bloquean(): void
    {
        for ($i = 0; $i < 4; $i++) {
            Auth::intentar('ana@tpbs.test', 'mal');
        }

        $this->assertSame('ok', Auth::intentar('ana@tpbs.test', self::CLAVE)['resultado']);
    }

    public function test_el_bloqueo_termina_a_los_15_minutos(): void
    {
        Auth::fijarReloj(1_800_000_000);
        for ($i = 0; $i < 5; $i++) {
            Auth::intentar('ana@tpbs.test', 'mal');
        }

        Auth::fijarReloj(1_800_000_000 + 14 * 60);
        $this->assertSame('bloqueado', Auth::intentar('ana@tpbs.test', self::CLAVE)['resultado']);

        Auth::fijarReloj(1_800_000_000 + 15 * 60);
        $this->assertSame('ok', Auth::intentar('ana@tpbs.test', self::CLAVE)['resultado']);
    }

    public function test_login_correcto_reinicia_el_contador(): void
    {
        Auth::intentar('ana@tpbs.test', 'mal');
        Auth::intentar('ana@tpbs.test', self::CLAVE);

        $fila = $this->fila('ana@tpbs.test');
        $this->assertSame(0, (int) $fila['intentos_fallidos']);
        $this->assertNull($fila['bloqueado_hasta']);
    }

    public function test_token_valido_devuelve_las_cinco_claves(): void
    {
        $usuario = Auth::usuarioDesdeToken($this->tokenDeAna());

        $this->assertSame(['id', 'nombre', 'email', 'rol_id', 'rol'], array_keys($usuario));
        $this->assertSame('ana@tpbs.test', $usuario['email']);
        $this->assertSame('Administrador', $usuario['rol']);
    }

    public function test_token_vence_a_las_8_horas(): void
    {
        Auth::fijarReloj(1_800_000_000);
        $token = $this->tokenDeAna();

        Auth::fijarReloj(1_800_000_000 + 8 * 3600 - 1);
        $this->assertNotNull(Auth::usuarioDesdeToken($token));

        Auth::fijarReloj(1_800_000_000 + 8 * 3600);
        $this->assertNull(Auth::usuarioDesdeToken($token));
    }

    public function test_token_alterado_no_abre_sesion(): void
    {
        [$cabecera, $cuerpo, $firma] = explode('.', $this->tokenDeAna());
        $datos = json_decode(JWT::urlsafeB64Decode($cuerpo), true);
        $datos['sub'] = 999;
        $alterado = $cabecera . '.' . JWT::urlsafeB64Encode(json_encode($datos)) . '.' . $firma;

        $this->assertNull(Auth::usuarioDesdeToken($alterado));
    }

    public function test_token_firmado_con_otra_clave_no_abre_sesion(): void
    {
        $this->configurar('desarrollo', self::$otrasClaves);
        $ajeno = $this->tokenDeAna();
        $this->configurar('desarrollo');

        $this->assertNull(Auth::usuarioDesdeToken($ajeno));
    }

    public function test_token_hs256_con_la_clave_publica_no_abre_sesion(): void
    {
        $publica = file_get_contents(self::$claves . '/jwt_publica.pem');
        $falso = JWT::encode(['sub' => 1, 'iat' => time(), 'exp' => time() + 3600], $publica, 'HS256');

        $this->assertNull(Auth::usuarioDesdeToken($falso));
    }

    public function test_token_sin_firma_alg_none_no_abre_sesion(): void
    {
        $cabecera = JWT::urlsafeB64Encode('{"typ":"JWT","alg":"none"}');
        $cuerpo = JWT::urlsafeB64Encode(json_encode(['sub' => 1, 'iat' => time(), 'exp' => time() + 3600]));

        $this->assertNull(Auth::usuarioDesdeToken($cabecera . '.' . $cuerpo . '.'));
    }

    public function test_basura_o_vacio_no_abre_sesion(): void
    {
        $this->assertNull(Auth::usuarioDesdeToken(null));
        $this->assertNull(Auth::usuarioDesdeToken(''));
        $this->assertNull(Auth::usuarioDesdeToken('no.es.jwt'));
    }

    public function test_usuario_desactivado_pierde_la_sesion(): void
    {
        $token = $this->tokenDeAna();
        Db::conexion()->exec("UPDATE tbl_2_usuarios SET activo = 0 WHERE email = 'ana@tpbs.test'");

        $this->assertNull(Auth::usuarioDesdeToken($token));
    }

    public function test_usuario_lee_la_cookie_de_sesion(): void
    {
        $_COOKIE['tpbs_sesion'] = $this->tokenDeAna();

        $this->assertSame('ana@tpbs.test', Auth::usuario()['email']);
    }

    public function test_sin_cookie_no_hay_usuario(): void
    {
        $this->assertNull(Auth::usuario());
    }

    public function test_opciones_de_la_cookie_en_desarrollo(): void
    {
        $op = Auth::opcionesCookie(123);

        $this->assertSame(123, $op['expires']);
        $this->assertSame('/', $op['path']);
        $this->assertTrue($op['httponly']);
        $this->assertSame('Strict', $op['samesite']);
        $this->assertFalse($op['secure']);
    }

    public function test_cookie_segura_fuera_de_desarrollo(): void
    {
        $this->configurar('produccion');

        $this->assertTrue(Auth::opcionesCookie(123)['secure']);
    }
}
