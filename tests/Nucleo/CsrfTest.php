<?php

namespace Tests\Nucleo;

use App\Nucleo\Csrf;
use App\Nucleo\ErrorHttp;
use PHPUnit\Framework\TestCase;

class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        Csrf::reiniciar();
        unset($_COOKIE['tpbs_csrf']);
    }

    protected function tearDown(): void
    {
        Csrf::reiniciar();
        unset($_COOKIE['tpbs_csrf']);
    }

    public function test_token_igual_pasa(): void
    {
        $token = str_repeat('ab', 32);
        Csrf::verificarDatos($token, $token);
        $this->addToAssertionCount(1);
    }

    public function test_token_distinto_corta_con_419(): void
    {
        $this->esperar419(fn () => Csrf::verificarDatos(str_repeat('ab', 32), str_repeat('cd', 32)));
    }

    public function test_token_enviado_faltante_corta_con_419(): void
    {
        $this->esperar419(fn () => Csrf::verificarDatos(str_repeat('ab', 32), null));
    }

    public function test_cookie_faltante_corta_con_419(): void
    {
        $this->esperar419(fn () => Csrf::verificarDatos(null, str_repeat('ab', 32)));
    }

    public function test_tokens_vacios_cortan_con_419(): void
    {
        $this->esperar419(fn () => Csrf::verificarDatos('', ''));
    }

    public function test_token_nuevo_es_64_hexadecimales_y_se_reutiliza(): void
    {
        $token = Csrf::token();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, Csrf::token());
    }

    public function test_token_reutiliza_el_de_la_cookie_valida(): void
    {
        $_COOKIE['tpbs_csrf'] = str_repeat('12', 32);

        $this->assertSame(str_repeat('12', 32), Csrf::token());
    }

    public function test_cookie_con_formato_raro_no_se_reutiliza(): void
    {
        $_COOKIE['tpbs_csrf'] = '<script>';

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', Csrf::token());
    }

    public function test_campo_tiene_nombre_y_token(): void
    {
        $campo = Csrf::campo();

        $this->assertStringContainsString('type="hidden"', $campo);
        $this->assertStringContainsString('name="_csrf"', $campo);
        $this->assertStringContainsString('value="' . Csrf::token() . '"', $campo);
    }

    public function test_error_http_guarda_el_codigo(): void
    {
        $this->assertSame(403, (new ErrorHttp(403))->codigo);
    }

    private function esperar419(callable $accion): void
    {
        try {
            $accion();
            $this->fail('Se esperaba ErrorHttp 419');
        } catch (ErrorHttp $e) {
            $this->assertSame(419, $e->codigo);
        }
    }
}
