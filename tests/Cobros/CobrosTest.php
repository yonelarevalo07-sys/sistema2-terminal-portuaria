<?php

namespace Tests\Cobros;

use App\Modulos\M09Tasas\{Reglas as TasasReglas, Modelo as Tasas};
use App\Modulos\M10Demoras\{Reglas as DemorasReglas, Modelo as Demoras};
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, Migrador, Roles};
use PHPUnit\Framework\TestCase;
class CobrosTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_cobros_' . uniqid();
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
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => ['jwt_privada' => self::$claves . '/jwt_privada.pem', 'jwt_publica' => self::$claves . '/jwt_publica.pem'],
            'zona_horaria' => 'America/Lima',
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Cobros','cobros@tpbs.test','x',8)");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'NAV','Naviera')");
        $p->exec("INSERT INTO tbl_2_buques(id,imo,nombre,naviera_id,eslora,calado) VALUES(1,'1234567','Buque',1,200,8)");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,naviera_id) VALUES(1,'BHSU0000001',20,1)");
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        $_COOKIE = [];
    }

    private function visita(): void
    {
        $d = [
            'ata' => '2026-01-01T08:00:00-05:00',
            'atd' => '2026-01-01T18:00:00-05:00',
            'secuencia' => [['estado' => 'Completada'], ['estado' => 'Completada']],
        ];
        Db::conexion()->prepare("INSERT INTO tbl_2_m4_base(id,codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(1,'VIS-1','Visita',(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Zarpó'),1,?)")->execute([json_encode($d)]);
    }

    private function gate(bool $conSalida = true): void
    {
        $p = Db::conexion();
        $pasos = [[1, 'entrada', '2026-01-01T10:00:00-05:00']];
        if ($conSalida) {
            $pasos[] = [2, 'salida', '2026-01-07T10:00:00-05:00'];
        }
        foreach ($pasos as [$id, $tipo, $fecha]) {
            $p->prepare("INSERT INTO tbl_2_m5_base(id,codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,?)")->execute([$id, 'G' . $id, $tipo, json_encode(['tipo' => $tipo, 'fecha_hora' => $fecha])]);
            $p->prepare('INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(1,?,?,?)')->execute(['m05', 'gate_' . $tipo, json_encode(['gate_id' => $id, 'tipo' => $tipo, 'fecha_hora' => $fecha])]);
        }
    }

    private function reefer(bool $completo = true): int
    {
        $p = Db::conexion();
        $inicio = '2026-01-02T08:00:00-05:00';
        $fin = '2026-01-02T12:00:00-05:00';
        $d = [
            'toma' => 1,
            'conectado_en' => $inicio,
            'desconectado_en' => $fin,
            'medidor' => [
                ['momento' => $completo ? 'conexion' : 'lectura', 'fecha_hora' => $inicio, 'kwh' => 20],
                ['momento' => 'desconexion', 'fecha_hora' => $fin, 'kwh' => 32.5],
            ],
        ];
        $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('REE-CARGO','Reefer',(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Desconectado'),1,?)")->execute([json_encode($d)]);
        return (int) $p->lastInsertId();
    }

    public function test_factura_unica_suma_almacenamiento_y_energia_y_conserva_fuentes(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $dem = Demoras::crear(1);
        $ree = $this->reefer();
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        Tasas::guardarCargos($id, [$dem], [$ree]);
        $d = Tasas::obtener($id)['datos'];
        $this->assertSame(259650, $d['total_centavos']);
        $this->assertCount(4, $d['conceptos']);
        $this->assertCount(2, $d['cargos_carga']);
        Tasas::emitir($id);
        $this->assertSame('Facturado', Demoras::obtener($dem)['estado']);
        $this->assertSame($id, Demoras::obtener($dem)['datos']['factura_m09_id']);
        $this->assertSame(150, Tasas::obtener($id)['datos']['conceptos'][3]['subtotal_centavos']);
        Contexto::establecerModulo('m10');
        $this->expectExceptionMessage('Anule primero');
        Demoras::anular($dem, 'Se intenta anular el cargo');
    }

    public function test_factura_rechaza_medicion_parcial_y_no_cambia_borrador(): void
    {
        $this->visita();
        $ree = $this->reefer(false);
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        $antes = Tasas::obtener($id);
        try {
            Tasas::guardarCargos($id, [], [$ree]);
            $this->fail('No debe facturar una medición parcial');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('medición completa', $e->getMessage());
        }
        $this->assertSame($antes, Tasas::obtener($id));
    }

    public function test_energia_no_se_duplica_entre_facturas_y_se_libera_al_anular(): void
    {
        $this->visita();
        $ree = $this->reefer();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_m4_base(id,codigo,descripcion,estatus_id,buque_id,datos_json) SELECT 2,'VIS-2',descripcion,estatus_id,buque_id,datos_json FROM tbl_2_m4_base WHERE id=1");
        Contexto::establecerModulo('m09');
        $a = Tasas::crear(1);
        $b = Tasas::crear(2);
        Tasas::guardarCargos($a, [], [$ree]);
        Tasas::guardarCargos($b, [], [$ree]);
        Tasas::emitir($a);
        try {
            Tasas::emitir($b);
            $this->fail('No debe cobrar la conexión dos veces');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ya está incluido', $e->getMessage());
        }
        $this->assertSame('Borrador', Tasas::obtener($b)['estado']);
        Tasas::anular($a, 'Se reemplaza esta factura');
        Tasas::emitir($b);
        $this->assertSame('Emitida', Tasas::obtener($b)['estado']);
    }

    public function test_cambio_tarifa_recalcula_al_emitir_y_no_altera_factura_emitida(): void
    {
        $this->visita();
        $ree = $this->reefer();
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        Tasas::guardarCargos($id, [], [$ree]);
        Db::conexion()->exec("UPDATE tbl_2_m9_config SET valor='20',version=version+1 WHERE parametro='tarifa_reefer_centavos_kwh'");
        Tasas::emitir($id);
        $this->assertSame(250, Tasas::obtener($id)['datos']['conceptos'][2]['subtotal_centavos']);
        $antes = Tasas::obtener($id);
        Db::conexion()->exec("UPDATE tbl_2_m9_config SET valor='30' WHERE parametro='tarifa_reefer_centavos_kwh'");
        $this->assertSame($antes, Tasas::obtener($id));
    }

    public function test_fallo_auditoria_emision_revierte_almacenamiento_y_factura(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $dem = Demoras::crear(1);
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        Tasas::guardarCargos($id, [$dem], []);
        $antes = Demoras::obtener($dem);
        Db::conexion()->exec("CREATE TRIGGER fallo_emitir BEFORE INSERT ON tbl_2_auditoria WHEN NEW.accion='emitir_liquidacion' BEGIN SELECT RAISE(ABORT,'fallo de prueba'); END");
        try {
            Tasas::emitir($id);
            $this->fail('Debe revertir');
        } catch (\PDOException) {
        }
        $this->assertSame('Borrador', Tasas::obtener($id)['estado']);
        $this->assertSame($antes, Demoras::obtener($dem));
    }

    public function test_energia_redondea_una_vez_y_cero_es_valido(): void
    {
        $this->assertSame(150, TasasReglas::energiaCentavos(12.5, 12));
        $this->assertSame(0, TasasReglas::energiaCentavos(0, 12));
        $this->assertSame(1, TasasReglas::energiaCentavos(0.05, 12));
    }

    public function test_factura_no_incluye_almacenamiento_si_cambio_la_naviera(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $dem = Demoras::crear(1);
        Db::conexion()->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(2,'OTRA','Otra naviera')");
        Db::conexion()->exec('UPDATE tbl_2_contenedores SET naviera_id=2 WHERE id=1');
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        $this->expectExceptionMessage('naviera del contenedor cambió');
        Tasas::guardarCargos($id, [$dem], []);
    }

    public function test_muellaje_prorratea_segundos_y_movimientos(): void
    {
        $this->assertSame(240000, TasasReglas::muellajeCentavos('200', '2026-01-01T08:00:00-05:00', '2026-01-01T18:00:00-05:00', 120));
        $this->assertSame(1, TasasReglas::muellajeCentavos('1', '2026-01-01T08:00:00-05:00', '2026-01-01T08:00:30-05:00', 120));
        $this->assertSame(2, TasasReglas::movimientos([['estado' => 'Completada'], ['estado' => 'Pendiente'], ['estado' => 'Completada']]));
    }

    public function test_liquidacion_recalcula_en_emision_y_queda_inmutable(): void
    {
        $this->visita();
        Contexto::establecerModulo('m09');
        $id = Tasas::crear(1);
        $this->assertSame(257000, Tasas::obtener($id)['datos']['total_centavos']);
        Db::conexion()->exec("UPDATE tbl_2_m9_config SET valor='130',version=version+1 WHERE parametro='tarifa_muellaje_centavos_metro_hora'");
        Tasas::emitir($id);
        $this->assertSame(277000, Tasas::obtener($id)['datos']['total_centavos']);
        $this->expectException(\DomainException::class);
        Tasas::emitir($id);
    }

    public function test_demoras_limites_obligatorios(): void
    {
        $tarifas = [['desde' => 6, 'hasta' => 10, 'tarifa_centavos' => 2500], ['desde' => 11, 'hasta' => null, 'tarifa_centavos' => 4000]];
        foreach ([0 => 0, 5 => 0, 6 => 2500, 10 => 12500, 11 => 16500, 30 => 92500] as $dias => $esperado) {
            $salida = (new \DateTimeImmutable('2026-01-01T10:00:00-05:00'))->modify("+{$dias} days")->format(DATE_ATOM);
            $r = DemorasReglas::calcular('2026-01-01T10:00:00-05:00', $salida, '2026-02-01T00:00:00-05:00', 5, $tarifas);
            $this->assertSame($dias, $r['dias_totales']);
            $this->assertSame($esperado, $r['total_centavos']);
        }
        $sinSalida = DemorasReglas::calcular('2026-01-01T10:00:00-05:00', null, '2026-01-07T10:00:00-05:00', 5, $tarifas);
        $this->assertNull($sinSalida['fecha_salida']);
        $this->assertSame(2500, $sinSalida['total_centavos']);
    }

    public function test_cobro_gate_solo_queda_facturado_cuando_m09_emite(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $id = Demoras::crear(1);
        Demoras::recalcular($id);
        $this->assertSame(2500, Demoras::obtener($id)['datos']['total_centavos']);
        $this->assertTrue(Demoras::cobroActivoPorPaso(1));
        $this->assertTrue(Demoras::cobroActivoPorPaso(2));
        Contexto::establecerModulo('m09');
        $factura = Tasas::crear(1);
        Tasas::guardarCargos($factura, [$id], []);
        $this->assertSame('Calculado', Demoras::obtener($id)['estado']);
        Tasas::emitir($factura);
        $cobro = Demoras::obtener($id);
        $this->assertSame('Facturado', $cobro['estado']);
        $this->assertSame($factura, $cobro['datos']['factura_m09_id']);
        Contexto::establecerModulo('m10');
        $this->expectException(\DomainException::class);
        Demoras::recalcular($id);
    }

    private function marcarComoFacturadoSinFactura(int $id): void
    {
        // Simula un cobro marcado desde M10 antes de registrar la salida Gate.
        Db::conexion()->prepare("UPDATE tbl_2_m10_base\n             SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m10' AND nombre='Facturado'),\n                 datos_json=json_set(datos_json, '\$.fecha_salida', NULL, '\$.gate_salida_id', NULL, '\$.total_centavos', 99999)\n             WHERE id=?")->execute([$id]);
    }

    public function test_m09_recupera_un_cobro_historico_sin_factura_y_evita_duplicados(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $id = Demoras::crear(1);
        $this->marcarComoFacturadoSinFactura($id);
        $cobroAnterior = Demoras::obtener($id);
        Contexto::establecerModulo('m09');
        $factura = Tasas::crear(1);
        $opciones = \App\Modulos\M09Tasas\CargosCarga::opciones(1, $factura);
        $this->assertSame($id, (int) $opciones[0]['id']);
        $this->assertNull($opciones[0]['error']);
        Tasas::guardarCargos($factura, [$id], []);
        $this->assertSame($cobroAnterior, Demoras::obtener($id));
        Tasas::emitir($factura);
        $emitida = Tasas::obtener($factura);
        $this->assertSame(259500, $emitida['datos']['total_centavos']);
        $this->assertSame($factura, Demoras::obtener($id)['datos']['factura_m09_id']);
        $this->assertSame(2500, Demoras::obtener($id)['datos']['total_centavos']);
        Db::conexion()->exec("INSERT INTO tbl_2_m4_base(id,codigo,descripcion,estatus_id,buque_id,datos_json)\n             SELECT 2,'VIS-2',descripcion,estatus_id,buque_id,datos_json FROM tbl_2_m4_base WHERE id=1");
        $otra = Tasas::crear(2);
        try {
            Tasas::guardarCargos($otra, [$id], []);
            $this->fail('El cobro ya pertenece a una factura vigente.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ya está incluido', $e->getMessage());
        }
        Tasas::anular($factura, 'Se reemplaza esta factura');
        Tasas::guardarCargos($otra, [$id], []);
        Tasas::emitir($otra);
        $this->assertSame($otra, Demoras::obtener($id)['datos']['factura_m09_id']);
        $this->assertSame($emitida['datos']['conceptos'], Tasas::obtener($factura)['datos']['conceptos']);
    }

    public function test_m09_espera_el_cierre_gate_de_un_cobro_historico(): void
    {
        $this->visita();
        $this->gate(false);
        Contexto::establecerModulo('m10');
        $id = Demoras::crear(1);
        $this->marcarComoFacturadoSinFactura($id);
        Contexto::establecerModulo('m09');
        $factura = Tasas::crear(1);
        $this->expectExceptionMessage('Cierre la estadía de almacenamiento');
        Tasas::guardarCargos($factura, [$id], []);
    }

    public function test_anular_cobro_desbloquea_correccion_gate(): void
    {
        $this->gate();
        Contexto::establecerModulo('m10');
        $id = Demoras::crear(1);
        Demoras::anular($id, 'Paso registrado por error');
        $this->assertFalse(Demoras::cobroActivoPorPaso(1));
        $this->assertFalse(Demoras::cobroActivoPorPaso(2));
    }

    public function test_detalle_factura_y_cobro_de_almacenamiento_se_muestran(): void
    {
        $this->visita();
        $this->gate();
        Contexto::establecerModulo('m10');
        $dem = Demoras::crear(1);
        $html = $this->htmlDetalle(new \App\Modulos\M10Demoras\Controlador(), $dem);
        $this->assertStringContainsString(e(Demoras::obtener($dem)['codigo']), $html);
        Contexto::establecerModulo('m09');
        $fac = Tasas::crear(1);
        $html = $this->htmlDetalle(new \App\Modulos\M09Tasas\Controlador(), $fac);
        $this->assertStringContainsString(e(Tasas::obtener($fac)['codigo']), $html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
