<?php

namespace Tests\Nucleo;

use App\Nucleo\Enrutador;
use App\Nucleo\RutaNoEncontrada;
use LogicException;
use PHPUnit\Framework\TestCase;

class EnrutadorTest extends TestCase
{
    protected function setUp(): void
    {
        Enrutador::vaciar();
        Enrutador::registrar([
            ['GET', '/m05', ['Ctl', 'lista'], 'm05.ver'],
            ['GET', '/m05/ver/{id}', ['Ctl', 'ver'], 'm05.ver'],
            ['GET', '/', ['Ctl', 'inicio'], 'inicio.ver'],
        ]);
    }

    public function test_resuelve_ruta_simple(): void
    {
        $r = Enrutador::resolver('GET', '/m05');
        $this->assertSame('m05.ver', $r['permiso']);
        $this->assertSame(['Ctl', 'lista'], $r['accion']);
        $this->assertSame([], $r['params']);
    }

    public function test_resuelve_parametro(): void
    {
        $r = Enrutador::resolver('GET', '/m05/ver/7');
        $this->assertSame('7', $r['params']['id']);
    }

    public function test_ignora_barra_final(): void
    {
        $this->assertSame(Enrutador::resolver('GET', '/m05'), Enrutador::resolver('GET', '/m05/'));
    }

    public function test_raiz_se_mantiene(): void
    {
        $this->assertSame('inicio.ver', Enrutador::resolver('GET', '/')['permiso']);
    }

    public function test_ignora_query_string(): void
    {
        $this->assertSame('m05.ver', Enrutador::resolver('GET', '/m05?pagina=2')['permiso']);
    }

    public function test_metodo_en_minusculas(): void
    {
        $this->assertSame('m05.ver', Enrutador::resolver('get', '/m05')['permiso']);
    }

    public function test_head_resuelve_como_get(): void
    {
        $this->assertSame('m05.ver', Enrutador::resolver('HEAD', '/m05')['permiso']);
    }

    public function test_metodo_distinto_no_resuelve(): void
    {
        $this->expectException(RutaNoEncontrada::class);
        Enrutador::resolver('POST', '/m05');
    }

    public function test_ruta_inexistente_lanza_excepcion(): void
    {
        $this->expectException(RutaNoEncontrada::class);
        Enrutador::resolver('GET', '/nada');
    }

    public function test_carga_rutas_de_modulos(): void
    {
        Enrutador::cargarModulos(__DIR__ . '/../fixtures/Modulos', 'Tests\\fixtures\\Modulos');
        $this->assertSame('mprueba.ver', Enrutador::resolver('GET', '/mprueba')['permiso']);
    }

    public function test_ruta_duplicada_lanza_error(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('GET /repetida');
        Enrutador::cargarModulos(__DIR__ . '/../fixtures/ModulosDuplicados', 'Tests\\fixtures\\ModulosDuplicados');
    }

    public function test_caracteres_literales_se_escapan(): void
    {
        Enrutador::registrar([['GET', '/api/v1.0/x', ['Ctl', 'x'], 'api.ver']]);
        $this->assertSame('api.ver', Enrutador::resolver('GET', '/api/v1.0/x')['permiso']);
        $this->expectException(RutaNoEncontrada::class);
        Enrutador::resolver('GET', '/api/v1X0/x');
    }

    public function test_duplicado_con_distinto_nombre_de_parametro_lanza_error(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('GET /m05/ver/{codigo}');
        Enrutador::registrar([['GET', '/m05/ver/{codigo}', ['Ctl', 'otro'], 'm05.ver']]);
    }

    public function test_parametros_se_decodifican(): void
    {
        $this->assertSame('A B', Enrutador::resolver('GET', '/m05/ver/A%20B')['params']['id']);
    }

    public function test_parametro_con_barra_codificada_no_divide_segmentos(): void
    {
        $this->assertSame('A/B', Enrutador::resolver('GET', '/m05/ver/A%2FB')['params']['id']);
    }

    public function test_literal_declarado_despues_gana_sobre_parametro(): void
    {
        Enrutador::registrar([
            ['GET', '/mz/{id}', ['Ctl', 'ver'], 'mz.ver'],
            ['GET', '/mz/nuevo', ['Ctl', 'nuevo'], 'mz.crear'],
        ]);
        $this->assertSame(['Ctl', 'nuevo'], Enrutador::resolver('GET', '/mz/nuevo')['accion']);
        $r = Enrutador::resolver('GET', '/mz/7');
        $this->assertSame(['Ctl', 'ver'], $r['accion']);
        $this->assertSame('7', $r['params']['id']);
    }

    public function test_ruta_con_menos_de_cuatro_elementos_lanza_error(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('/corta');
        Enrutador::registrar([['GET', '/corta', ['Ctl', 'x']]]);
    }

    public function test_permiso_no_texto_lanza_error(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('/mala');
        Enrutador::registrar([['GET', '/mala', ['Ctl', 'x'], null]]);
    }
}
