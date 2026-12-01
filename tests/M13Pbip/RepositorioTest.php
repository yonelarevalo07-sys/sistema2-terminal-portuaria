<?php

namespace Tests\M13Pbip;

use App\Modulos\M13Pbip\{Modelo, Reglas};
use App\Nucleo\{Auth, Claves, Config, Csrf, Db, ErrorHttp, Migrador, Roles, RutaNoEncontrada};
use PHPUnit\Framework\TestCase;
class RepositorioTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_m13_' . uniqid();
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
        Csrf::reiniciar();
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        http_response_code(200);
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => ['jwt_privada' => self::$claves . '/jwt_privada.pem', 'jwt_publica' => self::$claves . '/jwt_publica.pem'],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->prepare('INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id) VALUES (1,?,?,?,10)')->execute(['Oficial', 'oficial@tpbs.test', 'no-usado']);
        $p->prepare('INSERT INTO tbl_2_navieras (id,codigo,nombre) VALUES (1,?,?)')->execute(['TEST', 'Naviera']);
        $p->prepare('INSERT INTO tbl_2_buques (id,imo,nombre,naviera_id) VALUES (1,?,?,1)')->execute(['9000000', 'Buque prueba']);
        $p->prepare('INSERT INTO tbl_2_m4_base (id,codigo,descripcion,estatus_id,buque_id,datos_json) VALUES (1,?,?,(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?),1,?)')->execute(['VIS-TEST', 'Visita prueba', 'm04', 'Programada', '{}']);
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Config::establecer([]);
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        http_response_code(200);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace(
            [
                'tipo' => 'control',
                'visita_id' => '1',
                'nivel_proteccion' => '1',
                'descripcion' => 'Documentación revisada',
                'resultado' => 'aprobado',
                'estado' => 'Cerrado',
            ],
            $cambios
        );
    }

    public function test_crea_audita_y_asigna_al_responsable(): void
    {
        $id = Modelo::guardar(null, $this->datos());
        $fila = Modelo::obtener($id);
        $this->assertSame('Cerrado', $fila['estado']);
        $this->assertSame('aprobado', $fila['datos']['resultado']);
        $this->assertSame(1, (int) Db::conexion()->query('SELECT usuario_id FROM rel_2_m13_entidad')->fetchColumn());
        $this->assertSame('crear_pbip', Db::conexion()->query('SELECT accion FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_autorizacion_usa_el_ultimo_control_y_rechazo_revoca(): void
    {
        $this->assertFalse(Reglas::buqueAutorizado(1));
        Modelo::guardar(null, $this->datos());
        $this->assertTrue(Reglas::buqueAutorizado(1));
        Modelo::guardar(null, $this->datos(['resultado' => 'rechazado']));
        $this->assertFalse(Reglas::buqueAutorizado(1));
    }

    public function test_incidente_no_otorga_autorizacion(): void
    {
        Modelo::guardar(null, $this->datos(['tipo' => 'incidente', 'resultado' => '', 'estado' => 'Abierto']));
        $this->assertFalse(Reglas::buqueAutorizado(1));
    }

    public function test_control_nuevo_abierto_bloquea_hasta_resolverse(): void
    {
        Modelo::guardar(null, $this->datos());
        Modelo::guardar(null, $this->datos(['estado' => 'Abierto', 'resultado' => '']));
        $this->assertFalse(Reglas::buqueAutorizado(1));
    }

    public function test_edita_abierto_y_cierra_sin_cambiar_codigo(): void
    {
        $id = Modelo::guardar(null, $this->datos(['tipo' => 'incidente', 'estado' => 'Abierto', 'resultado' => '']));
        $antes = Modelo::obtener($id);
        Modelo::guardar($id, $this->datos(['tipo' => 'incidente', 'estado' => 'Cerrado', 'resultado' => '', 'descripcion' => 'Incidente resuelto']));
        $this->assertSame($antes['codigo'], Modelo::obtener($id)['codigo']);
        $this->assertSame('Cerrado', Modelo::obtener($id)['estado']);
    }

    public function test_incidente_cerrado_no_se_reabre(): void
    {
        $id = Modelo::guardar(null, $this->datos(['tipo' => 'incidente', 'resultado' => '']));
        $this->expectException(\DomainException::class);
        Modelo::guardar($id, $this->datos(['tipo' => 'incidente', 'resultado' => '', 'estado' => 'Abierto']));
    }

    public function test_visita_inexistente_no_se_guarda(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Modelo::guardar(null, $this->datos(['visita_id' => '999']));
    }

    public function test_rol_sin_permiso_no_crea(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Modelo::guardar(null, $this->datos());
    }

    public function test_busqueda_inyectada_no_devuelve_todo(): void
    {
        Modelo::guardar(null, $this->datos());
        $this->assertCount(0, Modelo::listar("' OR 1=1 --", ''));
    }

    public function test_id_inexistente_da_404(): void
    {
        $this->expectException(RutaNoEncontrada::class);
        Modelo::obtener(999);
    }

    public function test_configuracion_sube_version_y_se_audita(): void
    {
        $antes = Modelo::configuracion();
        Modelo::cambiarNivel(2);
        $despues = Modelo::configuracion();
        $this->assertSame(2, $despues['nivel']);
        $this->assertSame($antes['version'] + 1, $despues['version']);
        $this->assertSame('configurar_pbip', Db::conexion()->query('SELECT accion FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_repetir_migracion_conserva_configuracion_y_datos(): void
    {
        Modelo::guardar(null, $this->datos());
        Modelo::cambiarNivel(3);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        $this->assertCount(1, Modelo::listar('', ''));
        $this->assertSame(3, Modelo::configuracion()['nivel']);
    }

    public function test_fallo_en_auditoria_revierte_alta_y_asignacion(): void
    {
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Modelo::guardar(null, $this->datos());
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_m13_base')->fetchColumn());
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM rel_2_m13_entidad')->fetchColumn());
    }

    public function test_controlador_post_sin_csrf_da_419(): void
    {
        try {
            (new \App\Modulos\M13Pbip\Controlador())->guardar();
            $this->fail('Faltó CSRF');
        } catch (ErrorHttp $e) {
            $this->assertSame(419, $e->codigo);
        }
    }

    public function test_controlador_rechaza_post_manipulado_con_422(): void
    {
        $_COOKIE['tpbs_csrf'] = str_repeat('b', 64);
        $_POST = $this->datos(['descripcion' => ['manipulado']]) + ['_csrf' => str_repeat('b', 64)];
        ob_start();
        (new \App\Modulos\M13Pbip\Controlador())->guardar();
        $html = ob_get_clean();
        $this->assertSame(422, http_response_code());
        $this->assertStringContainsString('Debe enviar un valor simple.', $html);
        $this->assertCount(0, Modelo::listar());
    }

    public function test_controlador_crea_y_redirige_y_detalle_escapa_xss(): void
    {
        $_COOKIE['tpbs_csrf'] = str_repeat('b', 64);
        $_POST = $this->datos(['descripcion' => '<script>alert(1)</script>']) + ['_csrf' => str_repeat('b', 64)];
        $c = new \App\Modulos\M13Pbip\Controlador();
        $c->guardar();
        $this->assertSame(303, http_response_code());
        ob_start();
        $c->detalle('1');
        $html = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_pantalla_y_servicio_rechazan_otro_rol(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        (new \App\Modulos\M13Pbip\Controlador())->lista();
    }

    public function test_formulario_de_cerrado_devuelve_conflicto(): void
    {
        $id = Modelo::guardar(null, $this->datos());
        ob_start();
        (new \App\Modulos\M13Pbip\Controlador())->editar((string) $id);
        $html = ob_get_clean();
        $this->assertSame(409, http_response_code());
        $this->assertStringContainsString('no se puede modificar', $html);
    }

    public function test_visita_cancelada_no_queda_autorizada(): void
    {
        Modelo::guardar(null, $this->datos());
        $p = Db::conexion();
        $p->prepare('UPDATE tbl_2_m4_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?) WHERE id=1')->execute(['m04', 'Cancelada']);
        $this->assertFalse(Reglas::buqueAutorizado(1));
        $this->assertFalse(Reglas::buqueAutorizado(999));
    }

    public function test_configuracion_invalida_no_cambia_nivel(): void
    {
        try {
            Modelo::cambiarNivel(4);
            $this->fail('Debió rechazar el nivel');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(['nivel' => 1, 'version' => 1], Modelo::configuracion());
    }

    public function test_paginacion_separa_los_registros(): void
    {
        for ($i = 0; $i < 22; $i++) {
            Modelo::guardar(null, $this->datos());
        }
        $primera = Modelo::listar('', '', 1);
        $segunda = Modelo::listar('', '', 2);
        $this->assertCount(21, $primera);
        $this->assertCount(2, $segunda);
        $this->assertSame(22, (int) $primera[0]['id']);
        $this->assertSame(2, (int) $segunda[0]['id']);
    }
}
