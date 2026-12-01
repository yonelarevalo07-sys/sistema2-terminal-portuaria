<?php

namespace Tests\Marina;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M14Batimetria\{Modelo as Bat, Reglas};
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M15Practicaje\{Modelo as Servicios, Reglas as ReglasServicio};
use PHPUnit\Framework\TestCase;
class PracticajeTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_marina_' . uniqid();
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
        Contexto::reiniciar();
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => ['jwt_privada' => self::$claves . '/jwt_privada.pem', 'jwt_publica' => self::$claves . '/jwt_publica.pem'],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','demo@test.test','no-usado',1)");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'TEST','Naviera de prueba')");
        $p->exec("INSERT INTO tbl_2_buques(id,imo,nombre,calado,eslora,naviera_id) VALUES(1,'9000003','Buque de prueba',8,180,1)");
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        Contexto::establecerModulo('m04');
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        http_response_code(200);
    }

    private function medicion(array $c = []): array
    {
        return array_replace(['muelle' => '1', 'punto' => 'P-01', 'profundidad_m' => '9.5', 'fecha' => '2026-01-01'], $c);
    }

    private function visita(array $c = []): array
    {
        return array_replace(
            [
                'buque_id' => '1',
                'muelle' => '1',
                'eta' => '2026-12-01T08:00',
                'etd' => '2026-12-01T12:00',
                'descripcion' => 'Visita de prueba',
            ],
            $c
        );
    }

    private function aprobar(int $id): void
    {
        Pbip::guardar(
            null,
            [
                'tipo' => 'control',
                'visita_id' => (string) $id,
                'nivel_proteccion' => '1',
                'descripcion' => 'Inspección aprobada',
                'resultado' => 'aprobado',
                'estado' => 'Cerrado',
            ]
        );
    }

    private function listo(): int
    {
        $id = Visitas::guardar(null, $this->visita());
        $this->aprobar($id);
        Bat::registrar($this->medicion());
        return $id;
    }

    private function servicio(array $c = []): array
    {
        return array_replace(
            [
                'visita_id' => '1',
                'practico' => 'Práctico de prueba',
                'remolcadores' => ['1', '2'],
                'inicio' => '2026-01-01T09:00',
                'fin' => '2026-01-01T10:00',
            ],
            $c
        );
    }

    private function preparar(): void
    {
        Visitas::guardar(null, $this->visita());
        Bat::registrar($this->medicion());
    }

    public function test_rangos_por_eslora_incluyen_limites(): void
    {
        foreach ([150 => 1, 151 => 2, 250 => 2, 251 => 3, 9999 => 3] as $eslora => $n) {
            $this->assertSame($n, ReglasServicio::cantidad($eslora));
        }
        $this->expectException(\DomainException::class);
        ReglasServicio::cantidad(10000);
    }

    public function test_programacion_toma_buque_del_servidor(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio() + ['buque_id' => 999]);
        $f = Servicios::obtener($id);
        $this->assertSame(1, (int) $f['buque_id']);
        $this->assertSame([1, 2], $f['datos']['remolcadores']);
        $this->assertSame('Programado', $f['estado']);
        $this->assertCount(1, Servicios::historial($id));
    }

    public function test_rechaza_cantidad_incorrecta_para_eslora(): void
    {
        $this->preparar();
        $this->expectException(\DomainException::class);
        Servicios::programar($this->servicio(['remolcadores' => ['1']]));
    }

    public function test_rechaza_ids_duplicados_arrays_y_fechas_invalidas(): void
    {
        $this->preparar();
        foreach ([
            ['remolcadores' => ['1', '1']],
            ['remolcadores' => ['1', '4']],
            ['remolcadores' => [['1'], '2']],
            ['remolcadores' => '1'],
            ['practico' => ['x']],
            ['inicio' => '2026-02-30T09:00'],
            ['fin' => '2026-01-01T08:00'],
        ] as $c) {
            try {
                Servicios::programar($this->servicio($c));
                $this->fail('Debió rechazar');
            } catch (\InvalidArgumentException) {
                $this->assertSame([], Servicios::listar());
            }
        }
    }

    public function test_no_programa_sin_mediciones(): void
    {
        Visitas::guardar(null, $this->visita());
        $this->expectException(\DomainException::class);
        Servicios::programar($this->servicio());
    }

    public function test_no_programa_visita_cancelada(): void
    {
        $this->preparar();
        Visitas::cambiarEstado(1, 'Cancelada');
        $this->expectException(\DomainException::class);
        Servicios::programar($this->servicio());
    }

    public function test_no_reserva_remolcador_en_horario_cruzado(): void
    {
        $this->preparar();
        Servicios::programar($this->servicio());
        $this->expectException(\DomainException::class);
        Servicios::programar($this->servicio(['practico' => 'Otro práctico', 'inicio' => '2026-01-01T09:30']));
    }

    public function test_horarios_contiguos_son_permitidos(): void
    {
        $this->preparar();
        Servicios::programar($this->servicio());
        Servicios::programar($this->servicio(['inicio' => '2026-01-01T10:00', 'fin' => '2026-01-01T11:00']));
        $this->assertCount(2, Servicios::listar());
    }

    public function test_cancelado_libera_recursos_y_no_se_reabre(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio());
        Servicios::cambiarEstado($id, 'Cancelado', 'Cambio de programación');
        Servicios::programar($this->servicio());
        $this->assertCount(2, Servicios::listar());
        $this->expectException(\DomainException::class);
        Servicios::cambiarEstado($id, 'Realizado', 'Todo conforme');
    }

    public function test_realizado_queda_inmutable(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio());
        Servicios::cambiarEstado($id, 'Realizado', 'Servicio finalizado conforme');
        $f = Servicios::obtener($id);
        $this->assertSame('Realizado', $f['estado']);
        $this->assertNotEmpty($f['datos']['fecha_cierre']);
        $this->expectException(\DomainException::class);
        Servicios::cambiarEstado($id, 'Cancelado', 'Cambio posterior');
    }

    public function test_no_confirma_un_servicio_futuro(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio(['inicio' => '2999-01-01T09:00', 'fin' => '2999-01-01T10:00']));
        $this->expectException(\DomainException::class);
        Servicios::cambiarEstado($id, 'Realizado', 'Servicio conforme');
    }

    public function test_revalida_batimetria_antes_de_realizar(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio());
        Bat::registrar($this->medicion(['profundidad_m' => '7']));
        $this->expectException(\DomainException::class);
        Servicios::cambiarEstado($id, 'Realizado', 'Servicio conforme');
    }

    public function test_cambio_de_muelle_no_permite_realizar(): void
    {
        $this->preparar();
        Bat::registrar($this->medicion(['muelle' => '2']));
        $id = Servicios::programar($this->servicio());
        Visitas::guardar(1, $this->visita(['muelle' => '2']));
        $this->expectException(\DomainException::class);
        Servicios::cambiarEstado($id, 'Realizado', 'Servicio conforme');
    }

    public function test_fallo_auditoria_revierte_alta(): void
    {
        $this->preparar();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Servicios::programar($this->servicio());
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame([], Servicios::listar());
    }

    public function test_fallo_auditoria_revierte_cierre(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio());
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Servicios::cambiarEstado($id, 'Cancelado', 'Cambio de programación');
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame('Programado', Servicios::obtener($id)['estado']);
    }

    public function test_planificador_no_puede_programar_y_oficial_si(): void
    {
        $this->preparar();
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=10 WHERE id=1');
        Auth::reiniciar();
        $id = Servicios::programar($this->servicio());
        $this->assertSame('Programado', Servicios::obtener($id)['estado']);
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=2 WHERE id=1');
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Servicios::programar($this->servicio());
    }

    public function test_escapa_nombre_del_practico(): void
    {
        $this->preparar();
        $id = Servicios::programar($this->servicio(['practico' => '<script>alert(1)</script>']));
        ob_start();
        (new \App\Modulos\M15Practicaje\Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function test_practico_no_se_solapa_con_distintos_remolcadores(): void
    {
        $this->preparar();
        Db::conexion()->exec('UPDATE tbl_2_buques SET eslora=100 WHERE id=1');
        Servicios::programar($this->servicio(['remolcadores' => ['1']]));
        $this->expectException(\DomainException::class);
        Servicios::programar($this->servicio(['remolcadores' => ['2'], 'practico' => '  PRÁCTICO   de prueba  ']));
    }

    public function test_configuracion_invalida_falla_cerrado(): void
    {
        Db::conexion()->exec("UPDATE tbl_2_m15_config SET valor='[{\"hasta\":150,\"n\":0}]'");
        $this->expectException(\RuntimeException::class);
        ReglasServicio::cantidad(100);
    }
}
