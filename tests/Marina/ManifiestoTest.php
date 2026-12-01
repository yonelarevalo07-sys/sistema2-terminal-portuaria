<?php

namespace Tests\Marina;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M14Batimetria\Modelo as Bat;
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M04OperacionesBuque\{Manifiesto, Secuencia};
use PHPUnit\Framework\TestCase;
use Tests\Soporte\PlanEstiba;
class ManifiestoTest extends TestCase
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

    private function preparar(): int
    {
        $id = $this->listo();
        foreach ([1, 2, 3] as $n) {
            Db::conexion()->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(?,?,20)')->execute([$n, 'BHSU' . sprintf('%07d', $n)]);
        }
        return $id;
    }

    private function manifiesto(): array
    {
        return Visitas::obtener(1)['datos']['manifiesto'] ?? [];
    }

    private function confirmar(): void
    {
        Manifiesto::agregar(1, 1, 0);
        Manifiesto::confirmar(1, 1);
    }

    public function test_borrador_y_confirmacion_fijan_actor_hora_y_revision(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        $this->assertSame('Borrador', $this->manifiesto()['estado']);
        Manifiesto::confirmar(1, 1);
        $m = $this->manifiesto();
        $this->assertSame('Confirmado', $m['estado']);
        $this->assertSame(1, $m['confirmado_por']);
        $this->assertNotEmpty($m['confirmado_en']);
        $this->assertSame(2, $m['revision']);
    }

    public function test_confirmado_no_se_amplia_ni_se_retira(): void
    {
        $this->preparar();
        $this->confirmar();
        foreach (['agregar', 'retirar'] as $accion) {
            try {
                Manifiesto::$accion(1, 2, 2);
                $this->fail('Debió proteger confirmado');
            } catch (\DomainException) {
                $this->assertSame([1], $this->manifiesto()['contenedores']);
            }
        }
    }

    public function test_vacio_no_se_confirma(): void
    {
        $this->preparar();
        $this->expectException(\DomainException::class);
        Manifiesto::confirmar(1, 0);
    }

    public function test_no_repite_contenedor(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        $this->expectException(\DomainException::class);
        Manifiesto::agregar(1, 1, 1);
    }

    public function test_no_agrega_contenedor_inexistente(): void
    {
        $this->preparar();
        $this->expectException(\InvalidArgumentException::class);
        Manifiesto::agregar(1, 999, 0);
    }

    public function test_retira_borrador_sin_alterar_presencia(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        Manifiesto::retirar(1, 1, 1);
        $this->assertSame([], $this->manifiesto()['contenedores']);
        $this->assertSame('fuera', \App\Nucleo\Presencia::estado(1)['ubicacion']);
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_revision_antigua_no_sobrescribe(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        try {
            Manifiesto::agregar(1, 2, 0);
            $this->fail('Debió rechazar versión anterior');
        } catch (\DomainException) {
        }
        $this->assertSame([1], $this->manifiesto()['contenedores']);
    }

    public function test_no_planifica_descarga_sin_confirmacion(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        $this->expectException(\DomainException::class);
        Secuencia::agregar(1, 1, 'descarga', 0);
    }

    public function test_confirmacion_no_autoriza_contenedor_distinto(): void
    {
        $this->preparar();
        $this->confirmar();
        $this->expectException(\DomainException::class);
        Secuencia::agregar(1, 2, 'descarga', 0);
    }

    public function test_manifiesto_de_otra_visita_no_autoriza(): void
    {
        $this->preparar();
        $this->confirmar();
        $otro = Visitas::guardar(null, $this->visita(['muelle' => '2']));
        $this->expectException(\DomainException::class);
        Secuencia::agregar($otro, 1, 'descarga', 0);
    }

    public function test_descarga_vinculada_marca_recepcion_y_movimiento(): void
    {
        $this->preparar();
        $this->confirmar();
        Secuencia::agregar(1, 1, 'descarga', 0);
        Visitas::cambiarEstado(1, 'Atracada');
        PlanEstiba::aprobarParaVisita(1);
        Visitas::cambiarEstado(1, 'Operando');
        Secuencia::ejecutar(1, 1, 1);
        $v = Visitas::obtener(1);
        $this->assertTrue(Manifiesto::filas($v)[0]['recibido']);
        $this->assertSame(2, $v['datos']['secuencia'][0]['manifiesto_revision']);
        $d = json_decode(Db::conexion()->query("SELECT detalle_json FROM tbl_2_movimientos WHERE tipo_evento='buque_descarga'")->fetchColumn(), true);
        $this->assertSame(2, $d['manifiesto_revision']);
    }

    public function test_operacion_antigua_sin_declaracion_no_puede_descargar(): void
    {
        $this->preparar();
        Visitas::cambiarEstado(1, 'Atracada');
        PlanEstiba::aprobarParaVisita(1);
        Visitas::cambiarEstado(1, 'Operando');
        $v = Visitas::obtener(1)['datos'];
        $v['secuencia'] = [['contenedor_id' => 1, 'operacion' => 'descarga', 'orden' => 1, 'estado' => 'Pendiente']];
        Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=1')->execute([json_encode($v)]);
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 0);
    }

    public function test_no_comienza_operaciones_con_plan_historico_sin_manifiesto(): void
    {
        $this->preparar();
        Visitas::cambiarEstado(1, 'Atracada');
        $v = Visitas::obtener(1)['datos'];
        $v['secuencia'] = [['contenedor_id' => 1, 'operacion' => 'descarga', 'orden' => 1]];
        Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=1')->execute([json_encode($v)]);
        $this->expectException(\DomainException::class);
        Visitas::cambiarEstado(1, 'Operando');
    }

    public function test_carga_sin_descargas_no_exige_declaracion_de_llegada(): void
    {
        $this->preparar();
        Secuencia::agregar(1, 1, 'carga', 0);
        Visitas::cambiarEstado(1, 'Atracada');
        PlanEstiba::aprobarParaVisita(1);
        Visitas::cambiarEstado(1, 'Operando');
        $this->assertSame('Operando', Visitas::obtener(1)['estado']);
    }

    public function test_borrador_no_se_edita_operando(): void
    {
        $this->preparar();
        Visitas::cambiarEstado(1, 'Atracada');
        PlanEstiba::aprobarParaVisita(1);
        Visitas::cambiarEstado(1, 'Operando');
        $this->expectException(\DomainException::class);
        Manifiesto::agregar(1, 1, 0);
    }

    public function test_no_declara_como_llegada_lo_que_ya_esta_en_terminal(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        Contexto::establecerModulo('m05');
        (new \App\Modulos\M05Gate\Modelo(new \App\Modulos\M05Gate\ControlesSalida(), fn() => new \DateTimeImmutable('2026-11-10T10:00:00-05:00')))->registrar(['contenedor_id' => '1', 'tipo' => 'entrada', 'placa' => 'TEST-01', 'carril' => '1', 'chofer' => 'Conductor prueba']);
        Contexto::establecerModulo('m04');
        $this->expectException(\DomainException::class);
        Manifiesto::confirmar(1, 1);
    }

    public function test_fallo_auditoria_revierte_confirmacion(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Manifiesto::confirmar(1, 1);
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame('Borrador', $this->manifiesto()['estado']);
        $this->assertSame(1, $this->manifiesto()['revision']);
        $this->assertArrayNotHasKey('confirmado_por', $this->manifiesto());
    }

    public function test_rol_jefe_consulta_pero_no_declara(): void
    {
        $this->preparar();
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=4 WHERE id=1');
        Auth::reiniciar();
        $this->assertSame([], Manifiesto::filas(Visitas::obtener(1)));
        $this->expectException(ErrorHttp::class);
        Manifiesto::agregar(1, 1, 0);
    }

    public function test_reprogramar_visita_conserva_declaracion(): void
    {
        $this->preparar();
        $this->confirmar();
        Visitas::guardar(1, $this->visita(['descripcion' => 'Nueva descripción']));
        $this->assertSame('Confirmado', $this->manifiesto()['estado']);
        $this->assertSame([1], $this->manifiesto()['contenedores']);
    }

    public function test_muestra_declaracion_y_auditoria_en_detalle(): void
    {
        $this->preparar();
        $this->confirmar();
        ob_start();
        try {
            (new \App\Modulos\M04OperacionesBuque\Controlador())->detalle('1');
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $this->assertStringContainsString('Manifiesto de llegada', $html);
        $this->assertStringContainsString('BHSU0000001', $html);
        $this->assertStringContainsString('confirmar_manifiesto', $html);
    }

    public function test_confirmacion_cubre_descargas_ya_planificadas(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        $v = Visitas::obtener(1)['datos'];
        $v['secuencia'] = [['contenedor_id' => 2, 'operacion' => 'descarga', 'orden' => 1]];
        Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=1')->execute([json_encode($v)]);
        $this->expectException(\DomainException::class);
        Manifiesto::confirmar(1, 1);
    }

    public function test_lote_agrega_varios_y_conserva_confirmacion(): void
    {
        $this->preparar();
        Manifiesto::agregarVarios(1, ['1', '2', '3'], 0);
        $this->assertSame([1, 2, 3], $this->manifiesto()['contenedores']);
        $this->assertSame(3, $this->manifiesto()['revision']);
        Manifiesto::confirmar(1, 3);
        $this->assertSame('Confirmado', $this->manifiesto()['estado']);
    }

    public function test_lote_rechaza_selecciones_invalidas(): void
    {
        $this->preparar();
        foreach ([[], [1, 1], ['1', 1], [0], [[1]], ['1 OR 1=1'], array_fill(0, 201, 1)] as $seleccion) {
            try {
                Manifiesto::agregarVarios(1, $seleccion, 0);
                $this->fail('Se debe rechazar la selección inválida.');
            } catch (\InvalidArgumentException) {
                $this->assertSame([], $this->manifiesto());
            }
        }
    }

    public function test_lote_fallido_revierte_datos_revision_y_auditoria(): void
    {
        $this->preparar();
        $eventos = (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn();
        try {
            Manifiesto::agregarVarios(1, [1, 99999], 0);
            $this->fail('El último contenedor no existe.');
        } catch (\InvalidArgumentException) {
            $this->assertSame([], $this->manifiesto());
            $this->assertSame($eventos, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
        }
    }

    public function test_lote_no_agrega_repetidos_del_manifiesto(): void
    {
        $this->preparar();
        Manifiesto::agregar(1, 1, 0);
        $antes = $this->manifiesto();
        try {
            Manifiesto::agregarVarios(1, [2, 1], 1);
            $this->fail('La selección contiene una declaración repetida.');
        } catch (\DomainException) {
            $this->assertSame($antes, $this->manifiesto());
        }
    }

    public function test_lote_rechaza_revision_antigua_y_confirmado(): void
    {
        $this->preparar();
        Manifiesto::agregarVarios(1, [1, 2], 0);
        try {
            Manifiesto::agregarVarios(1, [3], 0);
            $this->fail('La revisión cambió.');
        } catch (\DomainException) {
            $this->assertSame([1, 2], $this->manifiesto()['contenedores']);
        }
        Manifiesto::confirmar(1, 2);
        $antes = $this->manifiesto();
        try {
            Manifiesto::agregarVarios(1, [3], 3);
            $this->fail('El manifiesto ya fue confirmado.');
        } catch (\DomainException) {
            $this->assertSame($antes, $this->manifiesto());
        }
    }

    public function test_lote_respeta_limite_total_de_quinientos(): void
    {
        $this->preparar();
        $p = Db::conexion();
        $s = $p->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(?,?,20)');
        foreach (range(4, 501) as $n) {
            $s->execute([$n, 'BHSU' . sprintf('%07d', $n)]);
        }
        foreach ([range(1, 200), range(201, 400), range(401, 499)] as $i => $lote) {
            Manifiesto::agregarVarios(1, $lote, $i * 200);
        }
        $antes = $this->manifiesto();
        try {
            Manifiesto::agregarVarios(1, [500, 501], 499);
            $this->fail('La selección excede el límite total.');
        } catch (\DomainException) {
            $this->assertSame($antes, $this->manifiesto());
            $this->assertCount(499, $this->manifiesto()['contenedores']);
        }
    }

    public function test_controlador_acepta_lista_de_contenedores(): void
    {
        $this->preparar();
        $_COOKIE['tpbs_csrf'] = str_repeat('d', 64);
        $_POST = ['accion' => 'agregar', 'revision' => '0', 'contenedores' => ['1', '2'], '_csrf' => str_repeat('d', 64)];
        (new \App\Modulos\M04OperacionesBuque\Controlador())->manifiesto('1');
        $this->assertSame(303, http_response_code());
        $this->assertSame([1, 2], $this->manifiesto()['contenedores']);
    }

    public function test_controlador_rechaza_lista_escalar_sin_guardar(): void
    {
        $this->preparar();
        $_COOKIE['tpbs_csrf'] = str_repeat('d', 64);
        $_POST = ['accion' => 'agregar', 'revision' => '0', 'contenedores' => '1', '_csrf' => str_repeat('d', 64)];
        ob_start();
        (new \App\Modulos\M04OperacionesBuque\Controlador())->manifiesto('1');
        $html = ob_get_clean();
        $this->assertSame(422, http_response_code());
        $this->assertSame([], $this->manifiesto());
        $this->assertStringContainsString('Seleccione los contenedores', $html);
    }

    public function test_controlador_conserva_entrada_individual_anterior(): void
    {
        $this->preparar();
        $_COOKIE['tpbs_csrf'] = str_repeat('d', 64);
        $_POST = ['accion' => 'agregar', 'revision' => '0', 'contenedor_id' => '1', '_csrf' => str_repeat('d', 64)];
        (new \App\Modulos\M04OperacionesBuque\Controlador())->manifiesto('1');
        $this->assertSame(303, http_response_code());
        $this->assertSame([1], $this->manifiesto()['contenedores']);
    }

}
