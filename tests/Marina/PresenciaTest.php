<?php

namespace Tests\Marina;

use App\Nucleo\{Presencia, Movimientos, Auth, Claves, Config, Contexto, Csrf, Db, Migrador, Roles};
use App\Modulos\M14Batimetria\{Modelo as Bat, Reglas};
use App\Modulos\M04OperacionesBuque\Modelo as Visitas;
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M04OperacionesBuque\Secuencia;
use PHPUnit\Framework\TestCase;
use Tests\Soporte\PlanEstiba;
class PresenciaTest extends TestCase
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

    private function gate(): \App\Modulos\M05Gate\Modelo
    {
        return new \App\Modulos\M05Gate\Modelo(new \App\Modulos\M05Gate\ControlesSalida(), fn() => new \DateTimeImmutable('2026-11-10T10:00:00-05:00'));
    }

    private function paso(string $tipo): array
    {
        return ['contenedor_id' => '1', 'tipo' => $tipo, 'placa' => 'TEST-01', 'carril' => '1', 'chofer' => 'Conductor prueba'];
    }

    private function inspeccionar(int $c = 1): void
    {
        \App\Modulos\M12Eir\Modelo::guardar(
            null,
            [
                'contenedor_id' => (string) $c,
                'momento' => 'salida',
                'descripcion' => 'Inspección de prueba',
                'estado' => 'Cerrado',
                'sin_danos' => '1',
                'danos' => [],
            ]
        );
    }

    private function descargar(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'descarga', 0);
        $this->operar();
        Secuencia::ejecutar(1, 1, 1);
    }

    private function cargar(): int
    {
        $this->plan();
        $this->prepararCarga(1);
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        $id = (int) \App\Modulos\M19Precintos\Modelo::listar()[0]['id'];
        Secuencia::ejecutar(1, 1, 1);
        return $id;
    }

    private function siguienteVisita(int $buque = 1): int
    {
        Visitas::cambiarEstado(1, 'Zarpó');
        $id = Visitas::guardar(null, $this->visita(['buque_id' => (string) $buque, 'eta' => '2026-12-02T08:00', 'etd' => '2026-12-02T12:00']));
        $this->aprobar($id);
        \App\Modulos\M04OperacionesBuque\Manifiesto::agregar($id, 1, 0);
        \App\Modulos\M04OperacionesBuque\Manifiesto::confirmar($id, 1);
        return $id;
    }

    public function test_descarga_crea_estadia_y_habilita_asignacion_en_patio(): void
    {
        $this->descargar();
        $e = Presencia::estado(1);
        $this->assertSame('terminal', $e['ubicacion']);
        $this->assertStringStartsWith('mar:', $e['estadia_id']);
        $this->assertNull($e['gate_entrada_id']);
        Contexto::establecerModulo('m02');
        Db::conexion()->exec("INSERT INTO tbl_2_m2_base(id,codigo,descripcion,estatus_id,datos_json) VALUES(1,'A-01-01-1','Posición prueba',(SELECT id FROM tbl_2_estatus WHERE modulo='m02' AND nombre='Libre'),'{\"bloque\":\"A\",\"fila\":1,\"columna\":1,\"altura\":1}')");
        $this->assertSame([1], array_map(fn($c) => (int) $c['id'], \App\Modulos\M02Patio\Modelo::contenedoresDisponibles()));
        \App\Modulos\M02Patio\Modelo::asignar(1, 1);
        $this->assertTrue(\App\Modulos\M02Patio\Modelo::contenedorUbicado(1));
    }

    public function test_descarga_puede_salir_por_gate_con_eir_y_precinto_de_su_estadia(): void
    {
        $this->descargar();
        $this->inspeccionar();
        $id = \App\Modulos\M19Precintos\Modelo::emitir(1, 'MAR-TEST-001');
        Contexto::establecerModulo('m05');
        $this->gate()->registrar($this->paso('salida'));
        $this->assertSame('fuera', Presencia::estado(1)['ubicacion']);
        $this->assertSame('Retirado', \App\Modulos\M19Precintos\Modelo::obtener($id)['estado']);
    }

    public function test_no_permite_doble_entrada_gate_despues_de_descarga(): void
    {
        $this->descargar();
        Contexto::establecerModulo('m05');
        $this->expectException(\DomainException::class);
        $this->gate()->registrar($this->paso('entrada'));
    }

    public function test_carga_requiere_ingreso_y_controles(): void
    {
        $this->plan();
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 1);
    }

    public function test_carga_rechaza_falta_eir_aunque_exista_ingreso(): void
    {
        $this->plan();
        Contexto::establecerModulo('m05');
        $this->gate()->registrar($this->paso('entrada'));
        Contexto::establecerModulo('m04');
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 1);
    }

    public function test_carga_registra_a_bordo_y_retira_precinto(): void
    {
        $id = $this->cargar();
        $this->assertSame('buque', Presencia::estado(1)['ubicacion']);
        $this->assertSame(1, Presencia::estado(1)['buque_id']);
        $this->assertNull(Presencia::estadiaActual(1));
        $this->assertSame('Retirado', \App\Modulos\M19Precintos\Modelo::obtener($id)['estado']);
        $this->assertSame([], \App\Modulos\M02Patio\Modelo::contenedoresDisponibles());
    }

    public function test_a_bordo_no_permite_ingreso_por_camion(): void
    {
        $this->cargar();
        Contexto::establecerModulo('m05');
        $this->expectException(\DomainException::class);
        $this->gate()->registrar($this->paso('entrada'));
    }

    public function test_gate_antiguo_no_puede_anularse_tras_carga(): void
    {
        $this->cargar();
        Contexto::establecerModulo('m05');
        $this->expectException(\DomainException::class);
        $this->gate()->anular(1, 'Corrección de prueba');
    }

    public function test_no_descarga_un_contenedor_ya_en_terminal(): void
    {
        $this->plan();
        $this->prepararCarga(1);
        Secuencia::agregar(1, 1, 'descarga', 0);
        $this->operar();
        $this->expectException(\DomainException::class);
        Secuencia::ejecutar(1, 1, 1);
    }

    public function test_nueva_descarga_no_reutiliza_eir_del_ingreso_anterior(): void
    {
        $this->cargar();
        $id = $this->siguienteVisita();
        Secuencia::agregar($id, 1, 'descarga', 0);
        Visitas::cambiarEstado($id, 'Atracada');
        PlanEstiba::aprobarParaVisita($id);
        Visitas::cambiarEstado($id, 'Operando');
        Secuencia::ejecutar($id, 1, 1);
        $this->assertTrue(\App\Modulos\M12Eir\Reglas::bloqueaSalida(1));
        $this->assertFalse(\App\Modulos\M19Precintos\Reglas::precintoValido(1));
        $this->inspeccionar();
        $this->assertFalse(\App\Modulos\M12Eir\Reglas::bloqueaSalida(1));
    }

    public function test_no_descarga_desde_buque_distinto_al_registrado(): void
    {
        $this->cargar();
        Db::conexion()->exec("INSERT INTO tbl_2_buques(id,imo,nombre,naviera_id,eslora,calado) VALUES(2,'9000010','Otro buque',1,180,8)");
        $this->expectException(\DomainException::class);
        $this->siguienteVisita(2);
    }

    public function test_fallo_auditoria_revierte_carga_presencia_y_precinto(): void
    {
        $this->plan();
        $this->prepararCarga(1);
        Secuencia::agregar(1, 1, 'carga', 0);
        $this->operar();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Secuencia::ejecutar(1, 1, 1);
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame('terminal', Presencia::estado(1)['ubicacion']);
        $this->assertSame('Activo', \App\Modulos\M19Precintos\Modelo::obtener(1)['estado']);
        $this->assertSame('Pendiente', $this->pasos()[0]['estado']);
    }

    public function test_maniobras_documentales_antiguas_no_cambian_presencia(): void
    {
        $this->plan();
        Movimientos::registrar(1, 'buque_descarga', ['visita_id' => 1, 'buque_id' => 1]);
        $this->assertSame('fuera', Presencia::estado(1)['ubicacion']);
    }

    public function test_anular_salida_gate_restaura_estadia_maritima_sin_reactivar_precinto(): void
    {
        $this->descargar();
        $original = Presencia::estadiaActual(1);
        $this->inspeccionar();
        $p = \App\Modulos\M19Precintos\Modelo::emitir(1, 'MAR-TEST-001');
        Contexto::establecerModulo('m05');
        $id = $this->gate()->registrar($this->paso('salida'));
        $this->gate()->anular($id, 'Corrección de prueba');
        $this->assertSame($original, Presencia::estadiaActual(1));
        $this->assertSame('Retirado', \App\Modulos\M19Precintos\Modelo::obtener($p)['estado']);
    }
}
