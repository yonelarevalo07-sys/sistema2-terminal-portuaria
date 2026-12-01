<?php

namespace Tests\Marina;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M14Batimetria\{Modelo as Bat, Reglas};
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use PHPUnit\Framework\TestCase;
use Tests\Soporte\PlanEstiba;
class MarinaTest extends TestCase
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

    public function test_sin_mediciones_no_hay_atraque(): void
    {
        $this->assertNull(Reglas::capacidad(1));
        $this->assertFalse(Reglas::puedeAtracar(8, 1));
    }

    public function test_minimo_menos_margen_y_limite_exacto(): void
    {
        Bat::registrar($this->medicion());
        Bat::registrar($this->medicion(['punto' => 'P-02', 'profundidad_m' => '8.5']));
        $this->assertSame(8.0, Reglas::capacidad(1));
        $this->assertTrue(Reglas::puedeAtracar(8, 1));
        $this->assertFalse(Reglas::puedeAtracar(8.000999999999999, 1));
        $this->assertFalse(Reglas::puedeAtracar(8, 2));
        $this->assertFalse(Reglas::puedeAtracar(NAN, 1));
    }

    public function test_reemplaza_solo_mismo_muelle_y_punto(): void
    {
        Bat::registrar($this->medicion());
        Bat::registrar($this->medicion(['muelle' => '2']));
        Bat::registrar($this->medicion(['punto' => 'p-01', 'profundidad_m' => '8.5']));
        $f = Bat::listar();
        $this->assertSame('Reemplazada', $f[2]['estado']);
        $this->assertSame('Vigente', $f[1]['estado']);
        $this->assertSame(8.0, Reglas::capacidad(1));
    }

    public function test_medicion_antigua_no_reemplaza_vigente(): void
    {
        Bat::registrar($this->medicion());
        $this->expectException(\DomainException::class);
        Bat::registrar($this->medicion(['fecha' => '2025-01-01']));
    }

    public function test_rechaza_cero_fechas_invalidas_arrays_y_futuro(): void
    {
        foreach ([
            ['profundidad_m' => '0'],
            ['profundidad_m' => 'nan'],
            ['fecha' => '2026-02-30'],
            ['fecha' => '2999-01-01'],
            ['punto' => ['x']],
            ['muelle' => '3'],
        ] as $c) {
            try {
                Bat::registrar($this->medicion($c));
                $this->fail('Debió rechazar');
            } catch (\InvalidArgumentException) {
                $this->assertCount(0, Bat::listar());
            }
        }
    }

    public function test_fallo_auditoria_revierte_reemplazo(): void
    {
        Bat::registrar($this->medicion());
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Bat::registrar($this->medicion(['profundidad_m' => '7']));
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertCount(1, Bat::listar());
        $this->assertSame(9.0, Reglas::capacidad(1));
    }

    public function test_reservas_superpuestas_rechazadas(): void
    {
        Visitas::guardar(null, $this->visita());
        $this->expectException(\DomainException::class);
        Visitas::guardar(null, $this->visita(['eta' => '2026-12-01T10:00']));
    }

    public function test_reservas_contiguas_y_otro_muelle_permitidas(): void
    {
        Visitas::guardar(null, $this->visita());
        Visitas::guardar(null, $this->visita(['eta' => '2026-12-01T12:00', 'etd' => '2026-12-01T14:00']));
        Visitas::guardar(null, $this->visita(['muelle' => '2']));
        $this->assertCount(3, Visitas::listar());
    }

    public function test_etd_debe_ser_posterior_y_fecha_real(): void
    {
        foreach ([['etd' => '2026-12-01T07:00'], ['eta' => '2026-02-30T08:00']] as $c) {
            try {
                Visitas::guardar(null, $this->visita($c));
                $this->fail('Debió rechazar');
            } catch (\InvalidArgumentException) {
                $this->assertCount(0, Visitas::listar());
            }
        }
    }

    public function test_falta_pbip_bloquea(): void
    {
        $id = Visitas::guardar(null, $this->visita());
        Bat::registrar($this->medicion());
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado($id, 'Atracada');
    }

    public function test_calado_insuficiente_bloquea(): void
    {
        $id = Visitas::guardar(null, $this->visita());
        $this->aprobar($id);
        Bat::registrar($this->medicion(['profundidad_m' => '8.4']));
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado($id, 'Atracada');
    }

    public function test_ciclo_completo_fija_horas_reales_y_no_reabre(): void
    {
        $id = $this->listo();
        Visitas::cambiarEstado($id, 'Atracada');
        $this->assertNotEmpty(Visitas::obtener($id)['datos']['ata']);
        PlanEstiba::aprobarParaVisita($id);
        Visitas::cambiarEstado($id, 'Operando');
        Visitas::cambiarEstado($id, 'Zarpó');
        $this->assertNotEmpty(Visitas::obtener($id)['datos']['atd']);
        $this->expectException(\DomainException::class);
        Visitas::guardar($id, $this->visita());
    }

    public function test_no_salta_de_programada_a_operando(): void
    {
        $id = $this->listo();
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado($id, 'Operando');
    }

    public function test_cancelada_libera_reserva_y_es_terminal(): void
    {
        $id = Visitas::guardar(null, $this->visita());
        Visitas::cambiarEstado($id, 'Cancelada');
        Visitas::guardar(null, $this->visita());
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado($id, 'Atracada');
    }

    public function test_ocupacion_real_impide_atraque_de_reserva_contigua(): void
    {
        $id = $this->listo();
        Visitas::cambiarEstado($id, 'Atracada');
        $otro = Visitas::guardar(null, $this->visita(['eta' => '2026-12-01T12:00', 'etd' => '2026-12-01T14:00']));
        $this->aprobar($otro);
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado($otro, 'Atracada');
    }

    public function test_jefe_solo_cambia_estado(): void
    {
        $id = $this->listo();
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=4 WHERE id=1');
        Auth::reiniciar();
        Visitas::cambiarEstado($id, 'Atracada');
        $this->assertSame('Atracada', Visitas::obtener($id)['estado']);
        $this->expectException(ErrorHttp::class);
        Visitas::guardar(null, $this->visita());
    }

    public function test_planificador_no_registra_batimetria(): void
    {
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=2 WHERE id=1');
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Bat::registrar($this->medicion());
    }

    public function test_fallo_auditoria_revierte_estado_visita(): void
    {
        $id = $this->listo();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Visitas::cambiarEstado($id, 'Atracada');
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $f = Visitas::obtener($id);
        $this->assertSame('Programada', $f['estado']);
        $this->assertNull($f['datos']['ata']);
    }

    public function test_detalle_escapa_descripcion(): void
    {
        $id = Visitas::guardar(null, $this->visita(['descripcion' => '<script>alert(1)</script>']));
        ob_start();
        (new \App\Modulos\M04OperacionesBuque\Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }
}
