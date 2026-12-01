<?php

namespace Tests\Documentos;

use App\Modulos\M18Tickets\{Reglas, Modelo as Tickets};
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, Migrador, Roles};
use PHPUnit\Framework\TestCase;
class TicketsTest extends TestCase
{
    private static string $claves;
    private static string $archivos;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_tickets_claves_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
        self::$archivos = sys_get_temp_dir() . '/tpbs_tickets_files_' . uniqid();
        mkdir(self::$archivos);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$claves);
        foreach (glob(self::$archivos . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$archivos);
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
            'tickets' => ['ruta' => self::$archivos],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Gate','tickets@tpbs.test','x',5)");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(1,'BHSU0000001',20)");
        $p->exec("INSERT INTO tbl_2_m5_base(id,codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(1,'GATE-1','Entrada',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"entrada\",\"placa\":\"ABC-123\",\"fecha_hora\":\"2026-11-10T10:00:00-05:00\"}')");
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        Contexto::establecerModulo('m18');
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

    public function test_gate_emite_archivo_y_reimpresion_auditada(): void
    {
        $id = Tickets::emitirGate(1);
        $f = Tickets::obtener($id);
        $this->assertSame('Emitido', $f['estado']);
        $this->assertTrue(Tickets::ticketActivoPorPaso(1));
        $ruta = self::$archivos . '/' . $f['datos']['archivos'][0];
        $this->assertFileExists($ruta);
        $this->assertStringStartsWith("\x1b@", file_get_contents($ruta));
        Tickets::reimprimir($id);
        $f = Tickets::obtener($id);
        $this->assertSame('Reimpreso', $f['estado']);
        $this->assertCount(2, $f['datos']['archivos']);
        $this->assertSame(1, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='reimprimir_ticket'")->fetchColumn());
        Tickets::anular($id, 'Paso incorrecto');
        $this->assertFalse(Tickets::ticketActivoPorPaso(1));
    }

    public function test_vgm_positivo_y_archivo(): void
    {
        $id = Tickets::emitirVgm(1, '12345.678');
        $f = Tickets::obtener($id);
        $this->assertSame('12345.678', $f['datos']['peso_vgm_kg']);
        $this->assertStringContainsString('12345.678 kg', $f['datos']['contenido_texto']);
        $this->assertFileExists(self::$archivos . '/' . $f['datos']['archivos'][0]);
    }

    public function test_vgm_cero_se_rechaza(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Tickets::emitirVgm(1, '0');
    }

    public function test_texto_control_no_llega_a_escpos(): void
    {
        $texto = Reglas::seguro("ABC\x1b[2J", 48);
        $this->assertStringNotContainsString("\x1b[2J", Reglas::escpos($texto));
    }

    public function test_detalle_ticket_se_muestra(): void
    {
        $id = Tickets::emitirGate(1);
        $html = $this->htmlDetalle(new \App\Modulos\M18Tickets\Controlador(), $id);
        $this->assertStringContainsString(e(Tickets::obtener($id)['codigo']), $html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
