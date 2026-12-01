<?php

namespace Tests\Integral;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M01Estiba\Modelo as Estiba;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M02Patio3D\{Controlador as ControladorPatio3D, Modelo as Patio3D};
use App\Modulos\M03Maquinas\{Gemelo, Modelo as Maquinas};
use App\Modulos\M04OperacionesBuque\{Modelo as Visitas, Manifiesto, Secuencia};
use App\Modulos\M05Gate\{Modelo as Gate, ControlesSalida};
use App\Modulos\M06Reefer\Modelo as Reefer;
use App\Modulos\M09Tasas\Modelo as Tasas;
use App\Modulos\M11Mantenimiento\Modelo as Mantenimiento;
use App\Modulos\M12Eir\Modelo as Eir;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M14Batimetria\Modelo as Bat;
use App\Modulos\M15Practicaje\Modelo as Practicaje;
use App\Modulos\M17Reportes\{Fuentes, Modelo as Reportes};
use App\Modulos\M19Precintos\Modelo as Precintos;
use PHPUnit\Framework\TestCase;
/** Recorrido completo: manifiesto, estiba, descarga con grúa, patio y 3D, Reefer, mantenimiento, cobros, PDF y zarpe. */
class RecorridoTest extends TestCase
{
    private static string $claves;
    private static string $pdf;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_int_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
        self::$pdf = sys_get_temp_dir() . '/tpbs_int_pdf_' . uniqid();
        mkdir(self::$pdf);
    }

    public static function tearDownAfterClass(): void
    {
        foreach ([self::$claves, self::$pdf] as $d) {
            foreach (glob($d . '/*') as $f) {
                unlink($f);
            }
            rmdir($d);
        }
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
            'reportes' => ['ruta' => self::$pdf],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','int@test.test','x',1),(2,'Jefe','jefe@test.test','x',4),(3,'Gate','gate@test.test','x',5)");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'TEST','Naviera')");
        $p->exec("INSERT INTO tbl_2_buques(id,imo,nombre,calado,eslora,naviera_id) VALUES(1,'9000003','Buque integral',8,180,1)");
        foreach ([1, 2, 3] as $n) {
            $p->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano,naviera_id,es_reefer) VALUES(?,?,40,1,?)')->execute([$n, 'BHSU' . sprintf('%07d', $n), $n === 1 ? 1 : 0]);
        }
        // Las posiciones de patio de la semilla, solo las necesarias.
        $p->exec("INSERT INTO tbl_2_m2_base(codigo,descripcion,estatus_id,datos_json) VALUES('A-01-01-1','Posición',(SELECT id FROM tbl_2_estatus WHERE modulo='m02' AND nombre='Libre'),'{\"bloque\":\"A\",\"fila\":1,\"columna\":1,\"altura\":1}')");
        $this->como(1);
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
    }

    private function como(int $u): void
    {
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => $u]);
        Auth::reiniciar();
    }

    private function en(string $m): void
    {
        Contexto::establecerModulo($m);
    }

    private function rev(int $v): int
    {
        return (int) (Visitas::obtener($v)['datos']['revision_secuencia'] ?? 0);
    }

    public function test_recorrido_completo_coherente_entre_modulos_y_3d(): void
    {
        $hoy = (new \DateTimeImmutable('now', new \DateTimeZone('America/Lima')))->modify('-1 day')->format('Y-m-d');
        // Maquinaria del escenario fijo; una STS entra en mantenimiento.
        $this->en('m03');
        $this->assertSame(26, Gemelo::cargarEscenario());
        $this->assertSame(0, Gemelo::cargarEscenario());
        $sts = (int) Db::conexion()->query("SELECT id FROM tbl_2_m3_base WHERE codigo='STS-01'")->fetchColumn();
        $sts2 = (int) Db::conexion()->query("SELECT id FROM tbl_2_m3_base WHERE codigo='STS-02'")->fetchColumn();
        $this->en('m11');
        Mantenimiento::abrir($sts2, 'correctivo', 'Revisión del spreader');
        // Contenedor 3 entra por Gate para cargarse: EIR y precinto.
        $this->en('m05');
        (new Gate(new ControlesSalida(), fn() => new \DateTimeImmutable($hoy . 'T10:00:00-05:00')))->registrar(['contenedor_id' => '3', 'tipo' => 'entrada', 'placa' => 'INT-01', 'carril' => '1', 'chofer' => 'Conductor']);
        $this->en('m12');
        Eir::guardar(
            null,
            [
                'contenedor_id' => '3',
                'momento' => 'salida',
                'descripcion' => 'Sin daños',
                'estado' => 'Cerrado',
                'sin_danos' => '1',
                'danos' => [],
            ]
        );
        $this->en('m19');
        Precintos::emitir(3, 'TPBS-INT-3');
        // Visita: PBIP, batimetría, manifiesto (1 se descarga, 2 en tránsito) y secuencia.
        $this->en('m14');
        Bat::registrar(['muelle' => '1', 'punto' => 'P-01', 'profundidad_m' => '9.5', 'fecha' => $hoy]);
        $this->en('m04');
        $v = Visitas::guardar(
            null,
            ['buque_id' => '1', 'muelle' => '1', 'eta' => $hoy . 'T06:00', 'etd' => $hoy . 'T23:00', 'descripcion' => 'Visita integral']
        );
        $this->en('m13');
        Pbip::guardar(
            null,
            [
                'tipo' => 'control',
                'visita_id' => (string) $v,
                'nivel_proteccion' => '1',
                'descripcion' => 'Control',
                'resultado' => 'aprobado',
                'estado' => 'Cerrado',
            ]
        );
        $this->en('m04');
        Manifiesto::agregar($v, 1, 0);
        Manifiesto::agregar($v, 2, 1);
        Manifiesto::confirmar($v, 2);
        Secuencia::agregar($v, 1, 'descarga', 0);
        Secuencia::agregar($v, 3, 'carga', 1);
        // Estiba: la descarga no puede estibarse; tránsito y carga sí. El plan se aprueba equilibrado.
        $this->en('m01');
        $plan = Estiba::crear($v, 'Plan de salida');
        try {
            Estiba::asignar($plan, 0, 1, 5, 1, 1, 20);
            $this->fail('La descarga no va en el plan de salida');
        } catch (\DomainException) {
        }
        Estiba::asignar($plan, 0, 1, 5, 1, 2, 18);
        Estiba::asignar($plan, 1, 1, 6, 1, 3, 18);
        Estiba::aprobar($plan, 2);
        $this->assertSame('Aprobado', Estiba::obtener($plan)['estado']);
        // Practicaje realizado (ya terminó) para la liquidación.
        $this->en('m15');
        $serv = Practicaje::programar([
            'visita_id' => (string) $v,
            'practico' => 'Práctico integral',
            'remolcadores' => ['1', '2'],
            'inicio' => $hoy . 'T06:00',
            'fin' => $hoy . 'T07:30',
        ]);
        Practicaje::cambiarEstado($serv, 'Realizado', 'Maniobra de atraque realizada');
        // Operación: atraque, operar (plan aprobado coherente) y maniobras con grúa; la STS en mantenimiento se rechaza.
        $this->en('m04');
        Visitas::cambiarEstado($v, 'Atracada');
        Visitas::cambiarEstado($v, 'Operando');
        // El cierre manual no puede dejar las maniobras sin su plan aprobado.
        $this->en('m01');
        try {
            Estiba::cerrar($plan, 'Rehacer durante operaciones');
            $this->fail('Cierre manual con la visita Operando');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Operando', $e->getMessage());
        }
        $this->en('m04');
        // Un zarpe rechazado debe revertir también el intento de cierre automático del plan.
        try {
            Visitas::cambiarEstado($v, 'Zarpó');
            $this->fail('Zarpe con maniobras pendientes');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('maniobras pendientes', $e->getMessage());
        }
        $this->assertSame('Operando', Visitas::obtener($v)['estado']);
        $this->assertSame('Aprobado', Estiba::obtener($plan)['estado']);
        $this->assertSame(0, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='cerrar_plan_estiba'")->fetchColumn());
        try {
            Secuencia::ejecutar($v, 1, $this->rev($v), $sts2);
            $this->fail('Grúa en mantenimiento');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('no está operativa', $e->getMessage());
        }
        Secuencia::ejecutar($v, 1, $this->rev($v), $sts);
        // Patio: el contenedor descargado se ubica; el 3D muestra la misma posición que la grilla.
        $this->en('m02');
        $pos = Patio::destinoId(['bloque' => 'A', 'fila' => 1, 'columna' => 1, 'altura' => 1]);
        Patio::asignar($pos, 1);
        $api = Patio::posicionesOcupadas();
        $this->assertCount(1, $api);
        $this->assertSame(
            [
                'contenedor_id' => 1,
                'numero' => 'BHSU0000001',
                'tipo' => 'reefer',
                'bloque' => 'A',
                'fila' => 1,
                'columna' => 1,
                'altura' => 1,
            ],
            $api[0]
        );
        $ficha = Patio3D::datosFicha(1);
        $this->assertSame('A-01-01-1', $ficha['posicion']['codigo']);
        $this->assertSame(['patio_asignado', 'buque_descarga'], array_column($ficha['historial'], 'evento'));
        $this->assertArrayNotHasKey('usuario', $ficha['historial'][0]);
        // Reefer conectado con medidor.
        $this->en('m06');
        $r = Reefer::conectar(1, 12, '-18', '1500');
        Reefer::lectura($r, '-17.6');
        Reefer::lecturaMedidor($r, '1512.5');
        try {
            Reefer::lecturaMedidor($r, '1400');
            $this->fail('El medidor no retrocede');
        } catch (\DomainException) {
        }
        // Carga con grúa y zarpe: el plan se cierra en la misma transacción.
        $this->en('m04');
        Secuencia::ejecutar($v, 2, $this->rev($v), $sts);
        Visitas::cambiarEstado($v, 'Zarpó');
        $this->assertSame('Cerrado', Estiba::obtener($plan)['estado']);
        $this->assertStringContainsString('zarpe', Estiba::obtener($plan)['datos']['motivo_cierre']);
        // Gemelo de maquinaria: STS-02 roja y quieta; eventos de las dos maniobras, el primero con destino en patio.
        $this->en('m03');
        $g = Gemelo::datos();
        $m = array_column($g['maquinas'], null, 'codigo');
        $this->assertTrue($m['STS-02']['en_mantenimiento']);
        $this->assertFalse($m['STS-02']['movil']);
        $this->assertTrue($m['STS-01']['movil']);
        $this->assertSame(['descarga', 'carga'], array_column($g['eventos'], 'tipo'));
        $this->assertSame('A-01-01-1', $g['eventos'][0]['patio']['codigo']);
        $this->assertSame($sts, $g['eventos'][1]['maquina_id']);
        // Cobros: muellaje, movimientos, practicaje y remolque (2 remolcadores × 1,5 h).
        $this->en('m09');
        $liq = Tasas::obtener(Tasas::crear($v));
        $c = array_column($liq['datos']['conceptos'], null, 'concepto');
        $this->assertSame(2, $c['Movimientos de contenedor']['cantidad']);
        $this->assertSame(1, $c['Practicaje']['cantidad']);
        $this->assertEquals(3, $c['Remolque']['cantidad']);
        $this->assertSame(180000, $c['Remolque']['subtotal_centavos']);
        $this->assertSame(array_sum(array_column($liq['datos']['conceptos'], 'subtotal_centavos')), $liq['datos']['total_centavos']);
        // Documentos: reportes con métricas de lo ocurrido.
        $this->en('m17');
        $estiba = Fuentes::informe(1, 200);
        $this->assertSame(['010501', '010601'], array_column($estiba['tablas'][1]['filas'], 1));
        $this->assertSame('Cerrado', $estiba['tablas'][0]['filas'][0][3]);
        $prod = Fuentes::informe(5, 200);
        $this->assertSame('STS-01', $prod['tablas'][0]['filas'][0][0]);
        $this->assertSame('2', $prod['tablas'][0]['filas'][0][2]);
        $kwh = Fuentes::informe(10, 200);
        $this->assertSame('12,500 kWh', $kwh['tablas'][0]['filas'][0][8]);
        $this->assertSame('En curso', $kwh['tablas'][0]['filas'][0][9]);
        $this->assertSame('0,000 kWh', array_column($kwh['resumen'], 1, 0)['Consumo completo']);
        $patio = Fuentes::informe(2, 200);
        $this->assertSame('En patio', $patio['tablas'][0]['filas'][0][4]);
        foreach ([1, 2, 5, 8, 10] as $t) {
            $this->assertSame('Auténtico', Reportes::verificar(Reportes::archivo(Reportes::generar($t))));
        }
    }

    public function test_apis_3d_exigen_su_permiso(): void
    {
        $this->como(3);
        // Agente de puerta: sin m01, m02 ni m03.
        foreach ([fn() => Gemelo::datos(), fn() => Patio3D::datosFicha(1), fn() => Estiba::datos3d(1)] as $f) {
            try {
                $f();
                $this->fail('Debió responder 403');
            } catch (ErrorHttp $e) {
                $this->assertSame(403, $e->codigo);
            }
        }
        $this->como(2);
        $this->en('m03');
        // Jefe de operaciones: ve M03 pero no carga el escenario.
        $this->assertSame([], Gemelo::datos()['maquinas']);
        $this->expectException(ErrorHttp::class);
        Gemelo::cargarEscenario();
    }

    public function test_jefe_consulta_patio_3d_y_se_rechaza_su_escritura(): void
    {
        $this->como(2);
        $this->en('m02');
        $this->assertSame([], Patio::posicionesOcupadas());
        ob_start();
        (new ControladorPatio3D())->vista();
        $html = ob_get_clean();
        $this->assertStringContainsString('Modelo 3D del patio', $html);
        $this->assertStringNotContainsString('/m02/3d/rendimiento', $html);
        try {
            Patio::asignar(1, 1);
            $this->fail('Jefe no debe asignar posiciones');
        } catch (ErrorHttp $e) {
            $this->assertSame(403, $e->codigo);
        }
    }
}
