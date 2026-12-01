<?php

namespace Tests\Marina;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M14Batimetria\Modelo as Bat;
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M04OperacionesBuque\Secuencia;
use PHPUnit\Framework\TestCase;
use Tests\Soporte\PlanEstiba;
class SecuenciaTest extends TestCase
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
            'claves' => [
                'jwt_privada' => self::$claves . '/jwt_privada.pem',
                'jwt_publica' => self::$claves . '/jwt_publica.pem',
                'hmac' => self::$claves . '/hmac.key',
            ],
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

    private function plan(): int
    {
        $id = $this->listo();
        $p = Db::conexion();
        foreach ([1, 2, 3] as $n) {
            $p->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(?,?,20)')->execute([$n, 'BHSU' . sprintf('%07d', $n)]);
        }
        foreach ([1, 2, 3] as $i) {
            \App\Modulos\M04OperacionesBuque\Manifiesto::agregar($id, $i, $i - 1);
        }
        \App\Modulos\M04OperacionesBuque\Manifiesto::confirmar($id, 3);
        return $id;
    }

    private function prepararCarga(int $contenedor): void
    {
        Contexto::establecerModulo('m05');
        (new \App\Modulos\M05Gate\Modelo(new \App\Modulos\M05Gate\ControlesSalida(), fn() => new \DateTimeImmutable('2026-11-10T10:00:00-05:00')))->registrar([
            'contenedor_id' => (string) $contenedor,
            'tipo' => 'entrada',
            'placa' => 'TEST-01',
            'carril' => '1',
            'chofer' => 'Conductor prueba',
        ]);
        \App\Modulos\M12Eir\Modelo::guardar(
            null,
            [
                'contenedor_id' => (string) $contenedor,
                'momento' => 'salida',
                'descripcion' => 'Inspección de prueba',
                'estado' => 'Cerrado',
                'sin_danos' => '1',
                'danos' => [],
            ]
        );
        \App\Modulos\M19Precintos\Modelo::emitir($contenedor, 'TPBS-TEST-' . $contenedor);
        Contexto::establecerModulo('m04');
    }

    private function revision(): int
    {
        return Visitas::obtener(1)['datos']['revision_secuencia'] ?? 0;
    }

    private function operar(): void
    {
        Visitas::cambiarEstado(1, 'Atracada');
        PlanEstiba::aprobarParaVisita(1);
        Visitas::cambiarEstado(1, 'Operando');
    }

    private function pasos(): array
    {
        return Visitas::obtener(1)['datos']['secuencia'];
    }

    public function test_agrega_dos_operaciones_con_orden_y_estado(): void
    {
        $id = $this->plan();
        Secuencia::agregar($id, 1, 'descarga', 0);
        Secuencia::agregar($id, 2, 'carga', 1);
        $this->assertSame([1, 2], array_column($this->pasos(), 'orden'));
        $this->assertSame(['Pendiente', 'Pendiente'], array_column($this->pasos(), 'estado'));
        $this->assertSame(2, $this->revision());
    }

    public function test_no_permite_contenedor_repetido(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->expectException(\DomainException::class);
        Secuencia::agregar(1, 1, 'descarga', 1);
    }

    public function test_no_permite_contenedor_inexistente(): void
    {
        $this->plan();
        $this->expectException(\InvalidArgumentException::class);
        Secuencia::agregar(1, 999, 'carga', 0);
    }

    public function test_tipo_maniobra_invalido_no_altera_plan(): void
    {
        $this->plan();
        $this->expectException(\InvalidArgumentException::class);
        Secuencia::agregar(1, 1, 'inventada', 0);
    }

    public function test_reordena_y_retira_conservando_orden(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        Secuencia::agregar(1, 2, 'descarga', 1);
        Secuencia::mover(1, 2, 'subir', 2);
        $this->assertSame([2, 1], array_column($this->pasos(), 'contenedor_id'));
        Secuencia::retirar(1, 1, 3);
        $this->assertSame(1, $this->pasos()[0]['contenedor_id']);
        $this->assertSame(1, $this->pasos()[0]['orden']);
        $this->assertGreaterThanOrEqual(4, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='planificar_secuencia'")->fetchColumn());
    }

    public function test_rechaza_cambios_con_revision_vieja(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        try {
            Secuencia::agregar(1, 2, 'descarga', 0);
            $this->fail('Debió rechazar revisión vieja');
        } catch (\DomainException) {
        }
        $this->assertCount(1, $this->pasos());
    }

    public function test_no_ejecuta_antes_de_operando(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 1);
    }

    public function test_plan_congelado_al_iniciar_operaciones(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        $this->expectException(\DomainException::class);
        Secuencia::retirar(1, 1, 1);
    }

    public function test_ejecuta_en_orden_y_registra_movimientos_con_responsable(): void
    {
        $this->plan();
        $this->prepararCarga(2);
        Secuencia::agregar(1, 1, 'descarga', 0);
        Secuencia::agregar(1, 2, 'carga', 1);
        $this->operar();
        Secuencia::ejecutar(1, 1, 2);
        Secuencia::ejecutar(1, 2, 3);
        $this->assertSame(['Completada', 'Completada'], array_column($this->pasos(), 'estado'));
        $this->assertSame(1, $this->pasos()[0]['usuario_id']);
        $this->assertNotEmpty($this->pasos()[0]['fecha_real']);
        $f = Db::conexion()->query("SELECT modulo,tipo_evento,usuario_id FROM tbl_2_movimientos WHERE modulo='m04' ORDER BY id")->fetchAll();
        $this->assertSame('buque_descarga', $f[0]['tipo_evento']);
        $this->assertSame('buque_carga', $f[1]['tipo_evento']);
        $this->assertSame('m04', $f[0]['modulo']);
        $this->assertSame(1, (int) $f[0]['usuario_id']);
    }

    public function test_no_salta_maniobras(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        Secuencia::agregar(1, 2, 'descarga', 1);
        $this->operar();
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 2, 2);
    }

    public function test_reenvio_no_duplica_movimiento_ni_ejecuta_siguiente(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        Secuencia::agregar(1, 2, 'descarga', 1);
        $this->operar();
        Secuencia::ejecutar(1, 1, 2);
        try {
            Secuencia::ejecutar(1, 1, 2);
            $this->fail('Debió rechazar duplicado');
        } catch (\DomainException) {
        }
        $this->assertSame('Pendiente', $this->pasos()[1]['estado']);
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_no_zarpa_con_maniobras_pendientes(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado(1, 'Zarpó');
    }

    public function test_zarpa_al_completar_secuencia_y_plan_es_inmutable(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        $this->operar();
        Secuencia::ejecutar(1, 1, 1);
        Visitas::cambiarEstado(1, 'Zarpó');
        $this->assertSame('Zarpó', Visitas::obtener(1)['estado']);
        $this->expectException(\DomainException::class);
        Secuencia::agregar(1, 2, 'carga', 2);
    }

    public function test_rechaza_contenedor_ubicado_en_patio(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        Db::conexion()->exec("INSERT INTO tbl_2_m2_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('A-01-01-1','Posición de prueba',(SELECT id FROM tbl_2_estatus WHERE modulo='m02' AND nombre='Ocupada'),1,'{\"bloque\":\"A\",\"fila\":1,\"columna\":1,\"altura\":1}')");
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 1);
    }

    public function test_error_auditoria_revierte_maniobra_y_movimiento(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        $this->operar();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Secuencia::ejecutar(1, 1, 1);
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame('Pendiente', $this->pasos()[0]['estado']);
        $this->assertSame(1, $this->revision());
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_jefe_no_planifica_pero_confirma_maniobras(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        $this->operar();
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=4 WHERE id=1');
        Auth::reiniciar();
        Secuencia::ejecutar(1, 1, 1);
        $this->assertSame('Completada', $this->pasos()[0]['estado']);
        $this->expectException(ErrorHttp::class);
        Secuencia::agregar(1, 2, 'carga', 2);
    }

    public function test_contexto_incorrecto_no_registra_evento(): void
    {
        $this->plan();
        Contexto::establecerModulo('m15');
        $this->expectException(\LogicException::class);
        Secuencia::agregar(1, 1, 'carga', 0);
    }

    public function test_guardar_visita_no_sobrescribe_el_plan(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        Visitas::guardar(1, $this->visita(['descripcion' => 'Actualización de programación']));
        $this->assertCount(1, $this->pasos());
        $this->assertSame(1, $this->revision());
    }

    public function test_numero_contenedor_se_muestra_en_detalle(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        ob_start();
        (new \App\Modulos\M04OperacionesBuque\Controlador())->detalle('1');
        $html = ob_get_clean();
        $this->assertStringContainsString('BHSU0000001', $html);
        $this->assertStringContainsString('0 de 1 completadas', $html);
    }
}
