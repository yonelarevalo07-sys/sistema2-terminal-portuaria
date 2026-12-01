<?php
namespace Tests\Nucleo;

use App\Nucleo\{Auth,Config,Contexto,Db,Migrador,Movimientos};
use PHPUnit\Framework\TestCase;

class MovimientosTest extends TestCase
{
    protected function setUp(): void
    {
        Db::reiniciar(); Auth::reiniciar(); unset($_COOKIE['tpbs_sesion']);
        Config::establecer(['entorno' => 'desarrollo', 'db' => ['ruta' => ':memory:']]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Db::conexion()->prepare('INSERT INTO tbl_2_contenedores (id,numero,tamano) VALUES (1,?,20)')->execute(['BHSU0000012']);
    }

    protected function tearDown(): void
    {
        Db::reiniciar(); Auth::reiniciar(); Contexto::reiniciar(); Config::establecer([]);
    }

    public function test_modulo_viene_del_contexto_y_datos_se_guardan_como_json(): void
    {
        Contexto::establecerModulo('m05');
        Movimientos::registrar(1, 'gate_entrada', ['modulo' => 'm19', 'usuario_id' => 99, 'carril' => 2]);
        $fila = Db::conexion()->query('SELECT * FROM tbl_2_movimientos')->fetch();
        $this->assertSame('m05', $fila['modulo']);
        $this->assertNull($fila['usuario_id']);
        $this->assertSame(2, json_decode($fila['detalle_json'], true)['carril']);
        $this->assertNotEmpty($fila['created_at']);
    }

    public function test_sin_contexto_falla_en_lugar_de_inventar_modulo(): void
    {
        Contexto::reiniciar(); $this->expectException(\LogicException::class);
        Movimientos::registrar(1, 'entrada');
    }

    public function test_contenedor_inexistente_rechazado_por_fk(): void
    {
        Contexto::establecerModulo('m05'); $this->expectException(\PDOException::class);
        Movimientos::registrar(999, 'gate_entrada');
    }

    public function test_participa_en_transaccion_externa(): void
    {
        Contexto::establecerModulo('m05');
        try {
            Db::transaccion(function () { Movimientos::registrar(1, 'gate_entrada'); throw new \RuntimeException('anular'); });
        } catch (\RuntimeException) {}
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_evento_vacio_rechazado(): void
    {
        Contexto::establecerModulo('m05'); $this->expectException(\InvalidArgumentException::class);
        Movimientos::registrar(1, '');
    }
}
