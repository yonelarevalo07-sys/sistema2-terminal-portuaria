<?php

namespace Tests\Nucleo;

use App\Nucleo\Config;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ConfigTest extends TestCase
{
    public function test_get_lee_clave_con_punto(): void
    {
        Config::establecer(['db' => ['ruta' => 'x.sqlite']]);
        $this->assertSame('x.sqlite', Config::get('db.ruta'));
    }

    public function test_get_devuelve_defecto_si_no_existe(): void
    {
        Config::establecer([]);
        $this->assertSame('d', Config::get('no.existe', 'd'));
    }

    public function test_cargar_archivo_inexistente_lanza_error(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se encontró el archivo de configuración.');
        Config::cargar(__DIR__ . '/no-existe.php');
    }
}
