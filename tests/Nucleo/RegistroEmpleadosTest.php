<?php

namespace Tests\Nucleo;

use App\Compartido\{Administracion, RegistroEmpleados};
use App\Nucleo\{Auth, Claves, Config, Db, ErrorHttp, Migrador, Permisos, Roles};
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RegistroEmpleadosTest extends TestCase
{
    private const CLAVE = 'Clave-empleado-2026';
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_registro_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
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
        Auth::fijarReloj(null);
        unset($_COOKIE[Auth::COOKIE]);
        Config::establecer([
            'entorno' => 'desarrollo', 'db' => ['ruta' => ':memory:', 'clave' => self::$claves . '/sqlcipher.key'],
            'claves' => [
                'jwt_privada' => self::$claves . '/jwt_privada.pem',
                'jwt_publica' => self::$claves . '/jwt_publica.pem',
            ],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id)"
            . " VALUES (1,'Administración','Admin@Test.Test','hash-no-usado',1)");
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(null);
        Config::establecer([]);
        unset($_COOKIE[Auth::COOKIE], $_SERVER['REMOTE_ADDR']);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'nombre' => 'María Operadora', 'email' => 'maria@test.test', 'rol_id' => '5',
            'clave' => self::CLAVE, 'confirmacion_clave' => self::CLAVE,
        ], $cambios);
    }

    private function sesion(int $id = 1): void
    {
        $_COOKIE[Auth::COOKIE] = Auth::emitirToken(['id' => $id]);
        Auth::reiniciar();
    }

    private function fila(int $id): array
    {
        $q = Db::conexion()->prepare('SELECT * FROM tbl_2_usuarios WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch();
    }

    public function test_roles_proceden_del_catalogo_real_y_ocultan_administrador_por_defecto(): void
    {
        Db::conexion()->exec("INSERT INTO tbl_2_roles (id,nombre) VALUES (42,'Empleado especializado')");
        $roles = RegistroEmpleados::roles();
        $this->assertCount(11, $roles);
        $this->assertNotContains('Administrador', array_column($roles, 'nombre'));
        $this->assertContains(['id' => 42, 'nombre' => 'Empleado especializado'], $roles);
        $this->assertContains(['id' => 1, 'nombre' => 'Administrador'], RegistroEmpleados::roles(true));
        $id = RegistroEmpleados::solicitar($this->datos(['rol_id' => '42']));
        $this->assertSame(42, (int) $this->fila($id)['rol_id']);
    }

    public function test_solicitud_publica_ignora_privilegios_inyectados_y_no_abre_sesion(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos([
            'id' => 1, 'nombre' => '  María Operadora  ', 'email' => '  MARIA@Test.Test  ',
            'activo' => '1', 'password_hash' => 'hash-inyectado', 'usuario_id' => 1,
            'intentos_fallidos' => 99, 'bloqueado_hasta' => '2099-01-01', 'rol' => 'Administrador',
        ]));
        $fila = $this->fila($id);
        $this->assertSame(2, $id);
        $this->assertSame('María Operadora', $fila['nombre']);
        $this->assertSame('maria@test.test', $fila['email']);
        $this->assertSame(0, (int) $fila['activo']);
        $this->assertSame(5, (int) $fila['rol_id']);
        $this->assertSame(0, (int) $fila['intentos_fallidos']);
        $this->assertNull($fila['bloqueado_hasta']);
        $this->assertStringStartsWith('$argon2id$', $fila['password_hash']);
        $this->assertTrue(password_verify(self::CLAVE, $fila['password_hash']));
        $this->assertNull(Auth::usuario());
        $this->assertArrayNotHasKey(Auth::COOKIE, $_COOKIE);
        $a = Db::conexion()->query('SELECT * FROM tbl_2_auditoria')->fetch();
        $this->assertNull($a['usuario_id']);
        $this->assertNull($a['antes_json']);
        $this->assertSame('solicitar_cuenta', $a['accion']);
        $this->assertSame($id, (int) $a['registro_id']);
        $this->assertSame('127.0.0.1', $a['ip']);
        $this->assertSame([
            'nombre' => 'María Operadora', 'email' => 'maria@test.test', 'rol_id' => 5, 'activo' => 0,
        ], json_decode($a['despues_json'], true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_una_solicitud_pendiente_no_puede_iniciar_sesion(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->assertSame(['resultado' => 'invalido', 'usuario' => null], Auth::intentar('maria@test.test', self::CLAVE));
        $this->assertNull(Auth::usuarioDesdeToken(Auth::emitirToken(['id' => $id])));
    }

    #[DataProvider('entradasInvalidas')]
    public function test_rechaza_entradas_invalidas_sin_escribir(array $cambios): void
    {
        try {
            RegistroEmpleados::solicitar($this->datos($cambios));
            $this->fail('Una solicitud inválida no debe guardarse.');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
    }

    public static function entradasInvalidas(): array
    {
        return [
            'nombre array' => [['nombre' => ['María']]],
            'nombre vacío' => [['nombre' => '  ']],
            'nombre extenso' => [['nombre' => str_repeat('á', 121)]],
            'nombre con control' => [['nombre' => "María\0Operadora"]],
            'nombre utf8 inválido' => [['nombre' => "María\xFF"]],
            'correo array' => [['email' => ['maria@test.test']]],
            'correo inválido' => [['email' => 'maria.test.test']],
            'correo demasiado extenso' => [['email' => str_repeat('a', 250) . '@test.test']],
            'rol array' => [['rol_id' => ['5']]],
            'rol booleano' => [['rol_id' => true]],
            'rol decimal' => [['rol_id' => 5.0]],
            'rol cero' => [['rol_id' => '0']],
            'rol negativo' => [['rol_id' => '-5']],
            'rol notación exponencial' => [['rol_id' => '5e0']],
            'rol fuera de rango entero' => [['rol_id' => str_repeat('9', 50)]],
            'rol inexistente' => [['rol_id' => '999']],
            'rol administrador' => [['rol_id' => '1']],
            'clave array' => [['clave' => ['clave']]],
            'clave numérica' => [['clave' => 123456789012]],
            'clave corta' => [['clave' => '12345678901', 'confirmacion_clave' => '12345678901']],
            'clave demasiado extensa' => [['clave' => str_repeat('a', 1025), 'confirmacion_clave' => str_repeat('a', 1025)]],
            'clave con byte nulo' => [['clave' => "Clave-2026\0segura", 'confirmacion_clave' => "Clave-2026\0segura"]],
            'confirmación array' => [['confirmacion_clave' => [self::CLAVE]]],
            'confirmación vacía' => [['confirmacion_clave' => null]],
            'confirmación distinta' => [['confirmacion_clave' => 'Otra-clave-2026']],
        ];
    }

    public function test_admite_limites_de_nombre_y_contrasena(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos([
            'nombre' => str_repeat('á', 120), 'clave' => str_repeat('a', 12), 'confirmacion_clave' => str_repeat('a', 12),
        ]));
        $this->assertSame(str_repeat('á', 120), $this->fila($id)['nombre']);
        $this->assertTrue(password_verify(str_repeat('a', 12), $this->fila($id)['password_hash']));
        $id = RegistroEmpleados::solicitar($this->datos([
            'email' => 'segunda@test.test', 'clave' => str_repeat('a', 1024), 'confirmacion_clave' => str_repeat('a', 1024),
        ]));
        $this->assertTrue(password_verify(str_repeat('a', 1024), $this->fila($id)['password_hash']));
    }

    public function test_rechaza_correo_duplicado_aun_con_mayusculas_de_cuentas_existentes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RegistroEmpleados::solicitar($this->datos(['email' => 'admin@test.test']));
    }

    public function test_no_duplica_solicitudes_ni_sus_eventos(): void
    {
        RegistroEmpleados::solicitar($this->datos());
        try {
            RegistroEmpleados::solicitar($this->datos(['email' => 'MARIA@Test.Test']));
            $this->fail('El correo ya tiene una solicitud.');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(2, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_si_falla_auditoria_la_solicitud_se_revierte(): void
    {
        Db::conexion()->exec("CREATE TRIGGER rechazar_solicitud BEFORE INSERT ON tbl_2_auditoria"
            . " WHEN NEW.accion = 'solicitar_cuenta' BEGIN SELECT RAISE(ABORT, 'auditoría fallida'); END");
        try {
            RegistroEmpleados::solicitar($this->datos());
            $this->fail('Debe propagarse el error de auditoría.');
        } catch (PDOException) {
        }
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
    }

    public function test_solo_administracion_puede_consultar_pendientes(): void
    {
        $this->expectException(ErrorHttp::class);
        RegistroEmpleados::pendientes();
    }

    public function test_un_empleado_activo_no_puede_activar_solicitudes(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id)"
            . " VALUES (100,'Gate','gate@test.test','hash-no-usado',5)");
        $this->sesion(100);
        $this->expectException(ErrorHttp::class);
        RegistroEmpleados::activar($id, 5);
    }

    public function test_un_visitante_no_puede_activar_solicitudes(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->expectException(ErrorHttp::class);
        RegistroEmpleados::activar($id, 5);
    }

    public function test_pendientes_solo_expone_datos_de_revision_y_conserva_solicitud_tras_otro_evento(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios (nombre,email,password_hash,rol_id,activo)"
            . " VALUES ('Cuenta antigua','antigua@test.test','hash-no-usado',5,0)");
        Db::conexion()->prepare("INSERT INTO tbl_2_auditoria (accion,tabla,registro_id) VALUES ('otro_evento','tbl_2_usuarios',?)")
            ->execute([$id]);
        $this->sesion();
        $pendientes = RegistroEmpleados::pendientes();
        $this->assertCount(1, $pendientes);
        $this->assertSame(['id', 'nombre', 'email', 'rol_id', 'rol', 'created_at'], array_keys($pendientes[0]));
        $this->assertSame($id, $pendientes[0]['id']);
        $this->assertSame('Agente de puerta', $pendientes[0]['rol']);
    }

    public function test_administracion_revisa_rol_activa_y_el_acceso_usa_sus_permisos(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $antes = $this->fila($id);
        $this->sesion();
        RegistroEmpleados::activar($id, 8);
        $this->assertSame(array_replace($antes, ['rol_id' => 8, 'activo' => 1]), $this->fila($id));
        $this->assertSame([], RegistroEmpleados::pendientes());
        $a = Db::conexion()->query("SELECT * FROM tbl_2_auditoria WHERE accion='activar_cuenta'")->fetch();
        $this->assertSame(1, (int) $a['usuario_id']);
        $this->assertStringNotContainsString('password_hash', $a['antes_json'] . $a['despues_json']);
        $this->assertStringNotContainsString(self::CLAVE, $a['antes_json'] . $a['despues_json']);
        $this->assertSame(0, json_decode($a['antes_json'], true)['activo']);
        $this->assertSame(8, json_decode($a['despues_json'], true)['rol_id']);
        $r = Auth::intentar('maria@test.test', self::CLAVE);
        $this->assertSame('ok', $r['resultado']);
        $this->assertSame('Facturación', $r['usuario']['rol']);
        $this->sesion($id);
        $this->assertTrue(Permisos::puede('m09', 'crear'));
        $this->assertFalse(Permisos::puede('m05', 'ver'));
        $this->assertFalse(Permisos::puede('admin', 'ver'));
    }

    #[DataProvider('rolesNoActivables')]
    public function test_activacion_no_admite_administrador_ni_rol_inexistente(int $rol): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->sesion();
        try {
            RegistroEmpleados::activar($id, $rol);
            $this->fail('No debe asignarse ese rol al activar.');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(0, (int) $this->fila($id)['activo']);
        $this->assertCount(1, RegistroEmpleados::pendientes());
    }

    public static function rolesNoActivables(): array
    {
        return ['administrador' => [1], 'inexistente' => [999], 'cero' => [0], 'negativo' => [-5]];
    }

    public function test_si_falla_auditoria_se_revierte_la_activacion_y_el_rol(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $antes = $this->fila($id);
        Db::conexion()->exec("CREATE TRIGGER rechazar_activacion BEFORE INSERT ON tbl_2_auditoria"
            . " WHEN NEW.accion = 'activar_cuenta' BEGIN SELECT RAISE(ABORT, 'auditoría fallida'); END");
        $this->sesion();
        try {
            RegistroEmpleados::activar($id, 8);
            $this->fail('Debe propagarse el error de auditoría.');
        } catch (PDOException) {
        }
        $this->assertSame($antes, $this->fila($id));
        $this->assertCount(1, RegistroEmpleados::pendientes());
    }

    public function test_no_permite_activar_dos_veces_la_misma_solicitud(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->sesion();
        RegistroEmpleados::activar($id, 5);
        $this->expectException(InvalidArgumentException::class);
        RegistroEmpleados::activar($id, 8);
    }

    public function test_no_permite_activar_una_cuenta_inactiva_sin_solicitud(): void
    {
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id,activo)"
            . " VALUES (2,'Cuenta antigua','antigua@test.test','hash-no-usado',5,0)");
        $this->sesion();
        $this->expectException(InvalidArgumentException::class);
        RegistroEmpleados::activar(2, 5);
    }

    public function test_una_cuenta_desactivada_por_administracion_no_reaparece_como_solicitud(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->sesion();
        RegistroEmpleados::activar($id, 5);
        Administracion::usuario([
            'id' => (string) $id, 'nombre' => 'María Operadora', 'email' => 'maria@test.test',
            'rol_id' => '5', 'activo' => '0', 'clave' => '',
        ]);
        $this->assertSame([], RegistroEmpleados::pendientes());
        $this->expectException(InvalidArgumentException::class);
        RegistroEmpleados::activar($id, 5);
    }

    public function test_revisar_una_solicitud_con_editor_existente_la_retira_de_pendientes(): void
    {
        $id = RegistroEmpleados::solicitar($this->datos());
        $this->sesion();
        Administracion::usuario([
            'id' => (string) $id, 'nombre' => 'María Operadora', 'email' => 'maria@test.test',
            'rol_id' => '5', 'activo' => '0', 'clave' => '',
        ]);
        $this->assertSame([], RegistroEmpleados::pendientes());
    }
}
