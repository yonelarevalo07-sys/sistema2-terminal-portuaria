<?php

namespace Tests\Nucleo;

use App\Nucleo\Http;
use PHPUnit\Framework\TestCase;

class HttpTest extends TestCase
{
    public function test_cabeceras_incluyen_las_cuatro(): void
    {
        $this->assertSame([
            'Content-Security-Policy' => "default-src 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
        ], Http::cabecerasSeguridad());
    }

    public function test_pagina_404_en_espanol(): void
    {
        $this->assertStringContainsString('Página no encontrada', Http::paginaError(404));
    }

    public function test_pagina_403(): void
    {
        $this->assertStringContainsString('No tiene permiso', Http::paginaError(403));
    }

    public function test_pagina_419(): void
    {
        $this->assertStringContainsString('La sesión del formulario venció', Http::paginaError(419));
    }

    public function test_pagina_500_generica(): void
    {
        $this->assertStringContainsString('Ocurrió un error', Http::paginaError(500));
    }

    public function test_aviso_vacio_si_cifrada(): void
    {
        $this->assertSame('', Http::avisoCifrado(true, 'desarrollo'));
    }

    public function test_aviso_vacio_en_produccion(): void
    {
        $this->assertSame('', Http::avisoCifrado(false, 'produccion'));
    }

    public function test_aviso_en_desarrollo_sin_cifrar(): void
    {
        $html = Http::avisoCifrado(false, 'desarrollo');
        $this->assertStringContainsString('BASE SIN CIFRAR — solo desarrollo', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('class="aviso-cifrado"', $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_hoja_de_estilos_define_el_aviso(): void
    {
        $css = __DIR__ . '/../../public/assets/css/app.css';
        $this->assertFileExists($css);
        $this->assertStringContainsString('.aviso-cifrado', (string) file_get_contents($css));
    }
}
