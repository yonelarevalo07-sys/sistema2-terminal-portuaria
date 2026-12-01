<?php

namespace Tests\Nucleo;

use App\Modulos\M00Acceso\Controlador;
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AccesoEmpleadoTest extends TestCase
{
    private const CLAVE = 'Acceso-Empleado-2026';
    private const CORREO = 'ana@tpbs.test';
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private static string $claves;
    private static string $hash;
    private int $ana;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_acceso_empleado_' . bin2hex(random_bytes(8));
        mkdir(self::$claves);
        Claves::crear(self::$claves);
        self::$hash = Auth::crearHash(self::CLAVE);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') ?: [] as $archivo) {
            unlink($archivo);
        }
        rmdir(self::$claves);
    }

    protected function setUp(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(1_800_000_000);
        Csrf::reiniciar();
        Contexto::reiniciar();
        $_GET = $_POST = $_COOKIE = [];
        http_response_code(200);
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:', 'clave' => self::$claves . '/sqlcipher.key'],
            'claves' => [
                'jwt_privada' => self::$claves . '/jwt_privada.pem',
                'jwt_publica' => self::$claves . '/jwt_publica.pem',
            ],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $this->ana = $this->crearUsuario(self::CORREO, 2);
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(null);
        Csrf::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        $_GET = $_POST = $_COOKIE = [];
        http_response_code(200);
    }

    public function test_correo_y_clave_devuelven_solo_los_datos_publicos_del_rol_guardado(): void
    {
        $r = Auth::intentar(self::CORREO, self::CLAVE);

        $this->assertSame('ok', $r['resultado']);
        $this->assertSame($this->ana, $r['usuario']['id']);
        $this->assertSame(2, $r['usuario']['rol_id']);
        $this->assertSame(Roles::NOMBRES[2], $r['usuario']['rol']);
        $this->assertSame(['id', 'nombre', 'email', 'rol_id', 'rol'], array_keys($r['usuario']));
    }

    public function test_cinco_claves_incorrectas_bloquean_el_acceso_durante_quince_minutos(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $r = Auth::intentar(self::CORREO, 'clave-incorrecta');
            $this->assertSame(['resultado' => 'invalido', 'usuario' => null], $r);
            $this->assertSame($i < 5 ? $i : 0, (int) $this->fila($this->ana)['intentos_fallidos']);
        }

        $this->assertSame(gmdate('Y-m-d H:i:s', 1_800_000_000 + 900), $this->fila($this->ana)['bloqueado_hasta']);
        $this->assertSame(['resultado' => 'bloqueado', 'usuario' => null], Auth::intentar(self::CORREO, self::CLAVE));
        Auth::fijarReloj(1_800_000_900);
        $this->assertSame('ok', Auth::intentar(self::CORREO, self::CLAVE)['resultado']);
        $this->assertSame(2, (int) $this->fila($this->ana)['rol_id']);
    }

    public function test_una_cuenta_inactiva_no_entra_aunque_la_clave_sea_correcta(): void
    {
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET activo = 0');

        $this->assertSame(['resultado' => 'invalido', 'usuario' => null], Auth::intentar(self::CORREO, self::CLAVE));
        $this->assertNull(Auth::usuario());
    }

    public function test_el_correo_admite_espacios_y_otra_capitalizacion_si_identifica_una_sola_cuenta(): void
    {
        $r = Auth::intentar('  ANA@TPBS.TEST  ', self::CLAVE);

        $this->assertSame('ok', $r['resultado']);
        $this->assertSame($this->ana, $r['usuario']['id']);
        $this->assertSame(self::CORREO, $r['usuario']['email']);
        $this->assertSame(self::CORREO, $this->fila($this->ana)['email']);
    }

    public function test_con_correos_heredados_distintos_solo_en_mayusculas_gana_la_coincidencia_exacta(): void
    {
        $otra = $this->crearUsuario('ANA@TPBS.TEST', 3);

        $minusculas = Auth::intentar(self::CORREO, self::CLAVE)['usuario'];
        $mayusculas = Auth::intentar('ANA@TPBS.TEST', self::CLAVE)['usuario'];
        $this->assertSame($this->ana, $minusculas['id']);
        $this->assertSame(2, $minusculas['rol_id']);
        $this->assertSame($otra, $mayusculas['id']);
        $this->assertSame(3, $mayusculas['rol_id']);
        $this->assertSame(2, (int) $this->fila($this->ana)['rol_id']);
        $this->assertSame(3, (int) $this->fila($otra)['rol_id']);
    }

    public function test_otra_capitalizacion_ambigua_no_elige_una_cuenta_ni_le_imputa_fallos(): void
    {
        $otra = $this->crearUsuario('ANA@TPBS.TEST', 3);

        $this->assertSame(['resultado' => 'invalido', 'usuario' => null], Auth::intentar('Ana@Tpbs.Test', self::CLAVE));
        $this->assertSame(0, (int) $this->fila($this->ana)['intentos_fallidos']);
        $this->assertSame(0, (int) $this->fila($otra)['intentos_fallidos']);
    }

    public function test_la_pantalla_de_login_pide_correo_y_clave_sin_selector_de_empleado(): void
    {
        $html = $this->capturar(fn () => (new Controlador())->mostrar());

        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="clave"', $html);
        $this->assertStringNotContainsString('name="rol_id"', $html);
        $this->assertStringNotContainsString('Tipo de empleado', $html);
    }

    #[DataProvider('tiposIgnorados')]
    public function test_el_login_ignora_cualquier_rol_posteado_y_conserva_el_rol_de_la_cuenta(mixed $tipo): void
    {
        $this->postConCsrf(['email' => self::CORREO, 'clave' => self::CLAVE, 'rol_id' => $tipo]);

        $html = $this->capturar(fn () => (new Controlador())->entrar());

        $this->assertSame(303, http_response_code());
        $this->assertSame('', $html);
        $this->assertSame($this->ana, Auth::usuario()['id']);
        $this->assertSame(2, Auth::usuario()['rol_id']);
        $this->assertSame(Roles::NOMBRES[2], Auth::usuario()['rol']);
        $this->assertSame(2, (int) $this->fila($this->ana)['rol_id']);
        $this->assertSame(0, (int) $this->fila($this->ana)['intentos_fallidos']);
    }

    public static function tiposIgnorados(): array
    {
        return [
            'Administrador' => [1],
            'otro empleado' => [3],
            'array manipulado' => [[1]],
            'rol inexistente' => [999],
            'valor compuesto' => ['2 OR 1=1'],
        ];
    }

    public function test_postear_un_rol_no_evade_la_contrasena_ni_su_contador_de_fallos(): void
    {
        $this->postConCsrf(['email' => self::CORREO, 'clave' => 'clave-incorrecta', 'rol_id' => [1]]);

        $html = $this->capturar(fn () => (new Controlador())->entrar());

        $this->assertStringContainsString('Correo o contraseña incorrectos', $html);
        $this->assertNull(Auth::usuario());
        $this->assertArrayNotHasKey(Auth::COOKIE, $_COOKIE);
        $this->assertSame(2, (int) $this->fila($this->ana)['rol_id']);
        $this->assertSame(1, (int) $this->fila($this->ana)['intentos_fallidos']);
        $this->assertStringNotContainsString(self::CLAVE, $html);
    }

    public function test_el_login_sin_enviar_rol_abre_sesion_con_el_rol_asignado(): void
    {
        $this->postConCsrf(['email' => ' ANA@TPBS.TEST ', 'clave' => self::CLAVE]);

        $html = $this->capturar(fn () => (new Controlador())->entrar());

        $this->assertSame(303, http_response_code());
        $this->assertSame('', $html);
        $this->assertSame($this->ana, Auth::usuario()['id']);
        $this->assertSame(2, Auth::usuario()['rol_id']);
    }

    public function test_el_login_de_cuenta_pendiente_no_abre_sesion(): void
    {
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET activo = 0');
        $this->postConCsrf(['email' => self::CORREO, 'clave' => self::CLAVE]);

        $html = $this->capturar(fn () => (new Controlador())->entrar());

        $this->assertStringContainsString('cuenta pendiente de activación.', $html);
        $this->assertNull(Auth::usuario());
        $this->assertArrayNotHasKey(Auth::COOKIE, $_COOKIE);
        $this->assertSame(0, (int) $this->fila($this->ana)['activo']);
    }

    #[DataProvider('accionesConCsrf')]
    public function test_los_formularios_rechazan_csrf_antes_de_procesar_credenciales(string $accion): void
    {
        $this->postConCsrf(['email' => self::CORREO, 'clave' => self::CLAVE]);
        $_POST['_csrf'] = str_repeat('b', 64);

        try {
            (new Controlador())->$accion();
            $this->fail('La petición sin CSRF válido debe rechazarse.');
        } catch (ErrorHttp $e) {
            $this->assertSame(419, $e->codigo);
        }
        $this->assertNull(Auth::usuario());
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
    }

    public static function accionesConCsrf(): array
    {
        return ['login' => ['entrar'], 'registro' => ['registrar']];
    }

    public function test_el_registro_invalido_escapa_los_datos_y_no_reenvia_las_contrasenas(): void
    {
        $nombre = '"><script>alert("nombre")</script>';
        $email = '"><img src=x onerror=alert("correo")>';
        $clave = 'Secreto-que-no-debe-aparecer-2026';
        $confirmacion = 'Confirmacion-tampoco-visible-2026';
        $this->postConCsrf([
            'nombre' => $nombre, 'email' => $email, 'rol_id' => '2',
            'clave' => $clave, 'confirmacion_clave' => $confirmacion,
        ]);

        $html = $this->capturar(fn () => (new Controlador())->registrar());

        $this->assertSame(422, http_response_code());
        $this->assertStringContainsString(e($nombre), $html);
        $this->assertStringContainsString(e($email), $html);
        $this->assertStringNotContainsString($nombre, $html);
        $this->assertStringNotContainsString($email, $html);
        $this->assertStringNotContainsString($clave, $html);
        $this->assertStringNotContainsString($confirmacion, $html);
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
        $this->assertNull(Auth::usuario());
    }

    public function test_enviar_la_solicitud_muestra_confirmacion_sin_iniciar_sesion(): void
    {
        $this->postConCsrf([
            'nombre' => 'Personal nuevo', 'email' => 'nuevo@tpbs.test', 'rol_id' => '2',
            'clave' => self::CLAVE, 'confirmacion_clave' => self::CLAVE,
        ]);

        $html = $this->capturar(fn () => (new Controlador())->registrar());

        $this->assertSame(201, http_response_code());
        $this->assertStringContainsString('Solicitud enviada', $html);
        $this->assertStringContainsString('pendiente de aprobación', $html);
        $this->assertStringNotContainsString(self::CLAVE, $html);
        $this->assertNull(Auth::usuario());
        $this->assertArrayNotHasKey(Auth::COOKIE, $_COOKIE);
    }

    #[DataProvider('accionesPublicas')]
    public function test_una_sesion_autenticada_vuelve_a_inicio_sin_repetir_login_o_registro(string $accion): void
    {
        $_COOKIE[Auth::COOKIE] = Auth::emitirToken(['id' => $this->ana]);
        $this->postConCsrf(['nombre' => 'No crear', 'email' => 'otra@tpbs.test', 'rol_id' => '3']);

        $html = $this->capturar(fn () => (new Controlador())->$accion());

        $this->assertSame(303, http_response_code());
        $this->assertSame('', $html);
        $this->assertSame($this->ana, Auth::usuario()['id']);
        $this->assertSame(2, Auth::usuario()['rol_id']);
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
    }

    public static function accionesPublicas(): array
    {
        return [
            'pantalla login' => ['mostrar'],
            'pantalla registro' => ['mostrarRegistro'],
            'enviar login' => ['entrar'],
            'enviar registro' => ['registrar'],
        ];
    }

    private function crearUsuario(string $email, int $rol): int
    {
        Db::conexion()->prepare('INSERT INTO tbl_2_usuarios (nombre, email, password_hash, rol_id) VALUES (?, ?, ?, ?)')
            ->execute(['Personal de prueba', $email, self::$hash, $rol]);
        return (int) Db::conexion()->lastInsertId();
    }

    private function fila(int $id): array
    {
        $q = Db::conexion()->prepare('SELECT * FROM tbl_2_usuarios WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch();
    }

    private function postConCsrf(array $datos): void
    {
        $_COOKIE['tpbs_csrf'] = self::CSRF;
        $_POST = ['_csrf' => self::CSRF] + $datos;
    }

    private function capturar(callable $accion): string
    {
        ob_start();
        try {
            $accion();
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
