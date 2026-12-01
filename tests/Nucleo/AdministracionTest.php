<?php

namespace Tests\Nucleo;

use App\Nucleo\{Auth, Claves, Config, Contexto, Db, Migrador, Roles, Permisos, ErrorHttp};
use App\Compartido\{Administracion, DatosPrueba};
use App\Modulos\M00Admin\Modelo as Catalogo;
use PHPUnit\Framework\TestCase;
class AdministracionTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_admin_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$claves);
    }

    protected function setUp(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Auth::fijarReloj(null);
        Config::establecer([
            'entorno' => 'desarrollo',
            'registros_propios' => true,
            'db' => ['ruta' => ':memory:'],
            'claves' => ['jwt_privada' => self::$claves . '/jwt_privada.pem', 'jwt_publica' => self::$claves . '/jwt_publica.pem'],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        Db::conexion()->prepare('INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id) VALUES (1,?,?,?,1)')->execute(['Admin', 'admin@test.test', 'hash-no-usado']);
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        unset($_COOKIE['tpbs_sesion'], $_SERVER['REMOTE_ADDR']);
    }

    private function datos(): array
    {
        return [
            'id' => '0',
            'nombre' => 'Operador',
            'email' => 'operador@test.test',
            'clave' => 'Clave-temporal-2026',
            'rol_id' => '5',
            'activo' => '1',
        ];
    }

    public function test_crear_usuario_registra_autor_ip_y_no_claves(): void
    {
        Administracion::usuario($this->datos());
        $u = Db::conexion()->query('SELECT * FROM tbl_2_usuarios WHERE id=2')->fetch();
        $this->assertTrue(password_verify('Clave-temporal-2026', $u['password_hash']));
        $a = Db::conexion()->query('SELECT * FROM tbl_2_auditoria')->fetch();
        $this->assertSame(1, (int) $a['usuario_id']);
        $this->assertSame('127.0.0.1', $a['ip']);
        $this->assertStringNotContainsString('Clave-temporal', $a['despues_json']);
        $this->assertStringNotContainsString('password_hash', $a['despues_json']);
    }

    public function test_actualiza_usuario_y_conserva_hash_si_clave_vacia(): void
    {
        Administracion::usuario($this->datos());
        $hash = Db::conexion()->query('SELECT password_hash FROM tbl_2_usuarios WHERE id=2')->fetchColumn();
        Administracion::usuario(array_replace($this->datos(), ['id' => '2', 'clave' => '', 'rol_id' => '8', 'activo' => '0']));
        $u = Db::conexion()->query('SELECT * FROM tbl_2_usuarios WHERE id=2')->fetch();
        $this->assertSame($hash, $u['password_hash']);
        $this->assertSame(8, (int) $u['rol_id']);
        $this->assertSame(0, (int) $u['activo']);
        $this->assertSame(2, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_rol_no_admin_no_puede_modificar(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=? WHERE id=1')->execute([5]);
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Administracion::usuario($this->datos());
    }

    public function test_contrasena_corta_rechazada(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Administracion::usuario(array_replace($this->datos(), ['clave' => 'corta']));
    }

    public function test_correo_duplicado_rechazado(): void
    {
        Administracion::usuario($this->datos());
        $this->expectException(\InvalidArgumentException::class);
        Administracion::usuario($this->datos());
    }

    public function test_no_se_puede_desactivar_a_si_mismo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Administracion::usuario(array_replace($this->datos(), ['id' => '1', 'activo' => '0']));
    }

    public function test_permiso_se_guarda_y_audita(): void
    {
        Administracion::permiso(['rol_id' => '5', 'modulo' => 'm01', 'ver' => '1']);
        $this->assertTrue(Permisos::paraRol(5, 'm01', 'ver'));
        $this->assertFalse(Permisos::paraRol(5, 'm01', 'crear'));
        $this->assertSame('editar_permiso', Db::conexion()->query('SELECT accion FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_si_falla_auditoria_no_queda_cambio_parcial(): void
    {
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Administracion::usuario($this->datos());
            $this->fail('Debió fallar');
        } catch (\PDOException) {
        }
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_usuarios')->fetchColumn());
    }

    public function test_eliminar_dos_veces_no_duplica_auditoria_ni_reutiliza_id(): void
    {
        $datos = ['numero' => 'TSTU0000010', 'tamano' => '20'];
        $idOriginal = Catalogo::crearEnCatalogo('contenedor', $datos);
        Catalogo::eliminarDeCatalogo('contenedor', $idOriginal);
        Catalogo::eliminarDeCatalogo('contenedor', $idOriginal);

        self::assertNull(Catalogo::fichaCatalogo('contenedor', $idOriginal));
        self::assertGreaterThan($idOriginal, Catalogo::crearEnCatalogo('contenedor', $datos));
        self::assertSame(1, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='eliminar_contenedor'")->fetchColumn());
    }

    public function test_no_se_elimina_un_contenedor_vinculado_solo_en_el_manifiesto(): void
    {
        $naviera = Catalogo::crearEnCatalogo('naviera', ['codigo' => 'TST', 'nombre' => 'Naviera de prueba']);
        $buque = Catalogo::crearEnCatalogo('buque', [
            'imo' => '9000120', 'nombre' => 'Buque de prueba', 'naviera_id' => (string) $naviera,
            'eslora' => '160', 'calado' => '7',
        ]);
        $contenedor = Catalogo::crearEnCatalogo('contenedor', ['numero' => 'TSTU0000010', 'tamano' => '20']);
        $visita = Db::conexion()->prepare("INSERT INTO tbl_2_m4_base(codigo,descripcion,estatus_id,buque_id,datos_json)
            VALUES ('TEST-VIS','Visita de prueba',(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Programada'),?,?)");
        $visita->execute([$buque, json_encode(['manifiesto' => ['contenedores' => [$contenedor]]], JSON_THROW_ON_ERROR)]);

        $this->expectException(\DomainException::class);
        Catalogo::eliminarDeCatalogo('contenedor', $contenedor);
    }

    public function test_cargar_ejemplos_preserva_altas_y_no_repone_ejemplos_eliminados(): void
    {
        Contexto::establecerModulo('admin');
        require __DIR__ . '/../../database/semillas/m02_patio.php';
        $propia = Catalogo::crearEnCatalogo('naviera', ['codigo' => 'PROPIA', 'nombre' => 'Naviera propia']);

        self::assertTrue(DatosPrueba::cargar());
        $ejemplo = (int) Db::conexion()->query("SELECT id FROM tbl_2_navieras WHERE codigo='PRUEBA-SUR'")->fetchColumn();
        self::assertGreaterThan(0, $ejemplo);
        Catalogo::eliminarDeCatalogo('naviera', $ejemplo);

        self::assertFalse(DatosPrueba::cargar());
        self::assertNull(Catalogo::fichaCatalogo('naviera', $ejemplo));
        self::assertSame('PROPIA', Catalogo::fichaCatalogo('naviera', $propia)['codigo']);
    }
}
