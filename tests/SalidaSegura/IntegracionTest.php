<?php

namespace Tests\SalidaSegura;

use App\Modulos\M12Eir\{Modelo as Eir, Reglas as ReglasEir};
use App\Modulos\M19Precintos\{Modelo as Precintos, Reglas as ReglasPrecinto};
use App\Modulos\M05Gate\{Modelo as Gate, ControlesSalida};
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use PHPUnit\Framework\TestCase;
class IntegracionTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_salida_' . uniqid();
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
        http_response_code(200);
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
        $p->prepare('INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,?,?,?,1)')->execute(['Admin', 'demo@test.test', 'no-usado']);
        foreach ([1, 2] as $i) {
            $p->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(?,?,20)')->execute([$i, 'BHSU' . sprintf('%07d', $i)]);
        }
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        Contexto::establecerModulo('m05');
        $this->gate()->registrar($this->paso('entrada'));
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

    private function gate(): Gate
    {
        return new Gate(new ControlesSalida(), fn() => new \DateTimeImmutable('2026-11-10 10:00:00', new \DateTimeZone('America/Lima')));
    }

    private function paso(string $tipo): array
    {
        return ['contenedor_id' => '1', 'tipo' => $tipo, 'placa' => 'DEMO-01', 'carril' => '1', 'chofer' => 'Conductor demo'];
    }

    private function informe(array $cambios = []): array
    {
        return array_replace(
            [
                'contenedor_id' => '1',
                'momento' => 'salida',
                'descripcion' => 'Inspección de demostración',
                'estado' => 'Abierto',
                'sin_danos' => '1',
                'danos' => [],
            ],
            $cambios
        );
    }

    private function grave(): array
    {
        return [['tipo' => 'abolladura', 'ubicacion' => 'Puerta derecha', 'gravedad' => 'grave']];
    }

    private function prepararSalida(): int
    {
        Eir::guardar(null, $this->informe(['estado' => 'Cerrado']));
        return Precintos::emitir(1, 'TPBS-TEST-001');
    }

    public function test_sin_inspeccion_no_habilita_salida(): void
    {
        $this->assertTrue(ReglasEir::bloqueaSalida(1));
        Precintos::emitir(1, 'TPBS-TEST-001');
        $this->expectException(\DomainException::class);
        $this->gate()->registrar($this->paso('salida'));
    }

    public function test_inspeccion_sin_danos_habilita_comprobacion_eir(): void
    {
        Eir::guardar(null, $this->informe());
        $this->assertFalse(ReglasEir::bloqueaSalida(1));
    }

    public function test_grave_abierto_bloquea_y_cerrado_libera(): void
    {
        $d = $this->informe(['sin_danos' => '0', 'danos' => $this->grave()]);
        $id = Eir::guardar(null, $d);
        $this->assertTrue(ReglasEir::bloqueaSalida(1));
        Eir::guardar($id, array_replace($d, ['estado' => 'Cerrado']));
        $this->assertFalse(ReglasEir::bloqueaSalida(1));
    }

    public function test_otro_informe_limpio_no_oculta_grave_abierto(): void
    {
        Eir::guardar(null, $this->informe(['sin_danos' => '0', 'danos' => $this->grave()]));
        Eir::guardar(null, $this->informe());
        $this->assertTrue(ReglasEir::bloqueaSalida(1));
    }

    public function test_dano_leve_no_bloquea(): void
    {
        $d = $this->grave();
        $d[0]['gravedad'] = 'leve';
        Eir::guardar(null, $this->informe(['sin_danos' => '0', 'danos' => $d]));
        $this->assertFalse(ReglasEir::bloqueaSalida(1));
    }

    public function test_tipo_dano_no_configurado_rechazado(): void
    {
        $d = $this->grave();
        $d[0]['tipo'] = 'inventado';
        $this->expectException(\InvalidArgumentException::class);
        Eir::guardar(null, $this->informe(['sin_danos' => '0', 'danos' => $d]));
    }

    public function test_reportar_sin_danos_y_con_danos_es_invalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Eir::guardar(null, $this->informe(['danos' => $this->grave()]));
    }

    public function test_informe_cerrado_inmutable(): void
    {
        $d = $this->informe(['estado' => 'Cerrado']);
        $id = Eir::guardar(null, $d);
        $this->expectException(\DomainException::class);
        Eir::guardar($id, $d);
    }

    public function test_inspector_y_estadia_son_del_servidor(): void
    {
        $id = Eir::guardar(null, $this->informe() + ['inspector_id' => 999, 'gate_entrada_id' => 999]);
        $f = Eir::obtener($id);
        $this->assertSame(1, $f['datos']['inspector_id']);
        $this->assertSame(Gate::entradaActivaId(1), $f['datos']['gate_entrada_id']);
    }

    public function test_no_emite_informe_para_contenedor_fuera(): void
    {
        $this->expectException(\DomainException::class);
        Eir::guardar(null, $this->informe(['contenedor_id' => '2']));
    }

    public function test_no_se_puede_cambiar_el_contenedor_de_un_informe(): void
    {
        $id = Eir::guardar(null, $this->informe());
        $this->expectException(\InvalidArgumentException::class);
        Eir::guardar($id, $this->informe(['contenedor_id' => '2']));
    }

    public function test_precinto_firmado_se_verifica_y_qr_svg_es_local(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        $texto = Precintos::textoQr($id);
        $this->assertSame('autentico', ReglasPrecinto::verificarTexto($texto));
        $this->assertTrue(ReglasPrecinto::precintoValido(1));
        $svg = Precintos::svg($id);
        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($svg, LIBXML_NONET));
        $this->assertSame('svg', $xml->documentElement->localName);
        $this->assertGreaterThan(0, $xml->getElementsByTagName('path')->length);
    }

    public function test_cambiar_un_caracter_de_firma_da_falso(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        $qr = json_decode(Precintos::textoQr($id), true);
        $qr['firma_hmac'][0] = $qr['firma_hmac'][0] === '0' ? '1' : '0';
        $this->assertSame('falso', ReglasPrecinto::verificarTexto(json_encode($qr)));
    }

    public function test_payload_alterado_da_falso(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        $qr = json_decode(Precintos::textoQr($id), true);
        $qr['payload'] = str_replace('TPBS-TEST-001', 'TPBS-TEST-002', $qr['payload']);
        $this->assertSame('falso', ReglasPrecinto::verificarTexto(json_encode($qr)));
    }

    public function test_numero_global_no_se_reutiliza_tras_retiro(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        Precintos::cambiarEstado($id, 'Retirado', 'Sustitución de prueba');
        $this->expectException(\DomainException::class);
        Precintos::emitir(1, 'TPBS-TEST-001');
    }

    public function test_un_solo_precinto_activo_por_contenedor(): void
    {
        Precintos::emitir(1, 'TPBS-TEST-001');
        $this->expectException(\DomainException::class);
        Precintos::emitir(1, 'TPBS-TEST-002');
    }

    public function test_retirado_y_rechazado_no_autorizan_gate(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        $texto = Precintos::textoQr($id);
        Precintos::cambiarEstado($id, 'Rechazado', 'Precinto dañado');
        $this->assertFalse(ReglasPrecinto::precintoValido(1));
        $this->assertSame('no_vigente', ReglasPrecinto::verificarTexto($texto));
    }

    public function test_una_salida_real_retira_precinto_en_misma_transaccion(): void
    {
        $id = $this->prepararSalida();
        $texto = Precintos::textoQr($id);
        $this->gate()->registrar($this->paso('salida'));
        $this->assertFalse(Gate::estaDentro(1));
        $this->assertSame('Retirado', Precintos::obtener($id)['estado']);
        $this->assertSame('no_vigente', ReglasPrecinto::verificarTexto($texto));
    }

    public function test_no_reutiliza_inspeccion_ni_precinto_en_nueva_estadia(): void
    {
        $id = $this->prepararSalida();
        $texto = Precintos::textoQr($id);
        $this->gate()->registrar($this->paso('salida'));
        $this->gate()->registrar($this->paso('entrada'));
        $this->assertTrue(ReglasEir::bloqueaSalida(1));
        $this->assertFalse(ReglasPrecinto::precintoValido(1));
        $this->assertSame('no_vigente', ReglasPrecinto::verificarTexto($texto));
    }

    public function test_bloquea_grave_aunque_precinto_sea_valido(): void
    {
        $this->prepararSalida();
        Eir::guardar(null, $this->informe(['sin_danos' => '0', 'danos' => $this->grave()]));
        $this->expectException(\DomainException::class);
        $this->gate()->registrar($this->paso('salida'));
    }

    public function test_si_falla_auditoria_no_consume_precinto_ni_confirma_salida(): void
    {
        $id = $this->prepararSalida();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            $this->gate()->registrar($this->paso('salida'));
            $this->fail('Debió revertirse');
        } catch (\PDOException) {
        }
        $this->assertTrue(Gate::estaDentro(1));
        $this->assertSame('Activo', Precintos::obtener($id)['estado']);
    }

    public function test_gate_no_puede_leer_expedientes_eir(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Eir::listar();
    }

    public function test_inspector_no_puede_emitir_precintos(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=9 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Precintos::emitir(1, 'TPBS-TEST-001');
    }

    public function test_verificacion_no_acepta_json_malformado(): void
    {
        foreach (['', '{}', '{"payload":[]}', 'not-json'] as $texto) {
            $this->assertSame('falso', ReglasPrecinto::verificarTexto($texto));
        }
    }

    public function test_migraciones_repetidas_conservan_informes_y_precintos(): void
    {
        $this->prepararSalida();
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        $this->assertCount(1, Eir::listar());
        $this->assertCount(1, Precintos::listar());
        $this->assertTrue(ReglasPrecinto::precintoValido(1));
    }

    public function test_editar_precarga_contenedor_observaciones_y_danos(): void
    {
        $id = Eir::guardar(null, $this->informe(['sin_danos' => '0', 'danos' => $this->grave()]));
        ob_start();
        (new \App\Modulos\M12Eir\Controlador())->editar((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('value="1" selected', $html);
        $this->assertStringContainsString('Inspección de demostración</textarea>', $html);
        $this->assertStringContainsString('value="Puerta derecha"', $html);
        $this->assertStringContainsString('value="grave" selected', $html);
    }

    public function test_escapa_observaciones_y_ubicacion_en_web(): void
    {
        $danos = $this->grave();
        $danos[0]['ubicacion'] = '<script>alert(1)</script>';
        $id = Eir::guardar(null, $this->informe(['descripcion' => '<script>alert(2)</script>', 'sin_danos' => '0', 'danos' => $danos]));
        ob_start();
        (new \App\Modulos\M12Eir\Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(2)', $html);
    }

    public function test_rechaza_demasiados_danos_y_falta_confirmacion(): void
    {
        foreach ([$this->informe(['sin_danos' => '0']), $this->informe(['sin_danos' => '0', 'danos' => array_fill(0, 21, $this->grave()[0])])] as $d) {
            try {
                Eir::guardar(null, $d);
                $this->fail('Debió rechazar datos incompletos');
            } catch (\InvalidArgumentException) {
                $this->assertSame([], Eir::listar());
            }
        }
    }

    public function test_anular_salida_no_reactiva_precinto(): void
    {
        $id = $this->prepararSalida();
        $salida = $this->gate()->registrar($this->paso('salida'));
        $this->gate()->anular($salida, 'Corrección de demostración');
        $this->assertTrue(Gate::estaDentro(1));
        $this->assertFalse(ReglasPrecinto::precintoValido(1));
        $this->assertSame('Retirado', Precintos::obtener($id)['estado']);
    }

    public function test_qr_consulta_usa_permiso_m19(): void
    {
        $id = Precintos::emitir(1, 'TPBS-TEST-001');
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=9 WHERE id=1');
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        Precintos::svg($id);
    }
}
