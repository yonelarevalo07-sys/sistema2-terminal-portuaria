<?php

namespace Tests\Nucleo;

use App\Nucleo\Claves;
use PHPUnit\Framework\TestCase;

class ClavesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sistema2_claves_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $archivo) {
            unlink($archivo);
        }
        rmdir($this->dir);
    }

    public function test_crea_los_cuatro_archivos(): void
    {
        $creados = Claves::crear($this->dir);

        $this->assertSame(['jwt_privada.pem', 'jwt_publica.pem', 'hmac.key', 'sqlcipher.key'], $creados);
        foreach ($creados as $nombre) {
            $this->assertFileExists($this->dir . '/' . $nombre);
        }
    }

    public function test_la_privada_firma_y_la_publica_verifica(): void
    {
        Claves::crear($this->dir);
        $privada = file_get_contents($this->dir . '/jwt_privada.pem');
        $publica = file_get_contents($this->dir . '/jwt_publica.pem');

        $this->assertTrue(openssl_sign('dato', $firma, $privada, OPENSSL_ALGO_SHA256));
        $this->assertSame(1, openssl_verify('dato', $firma, $publica, OPENSSL_ALGO_SHA256));
        $this->assertGreaterThanOrEqual(2048, openssl_pkey_get_details(openssl_pkey_get_public($publica))['bits']);
    }

    public function test_hmac_y_sqlcipher_son_64_hexadecimales(): void
    {
        Claves::crear($this->dir);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', file_get_contents($this->dir . '/hmac.key'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', file_get_contents($this->dir . '/sqlcipher.key'));
        $this->assertNotSame(file_get_contents($this->dir . '/hmac.key'), file_get_contents($this->dir . '/sqlcipher.key'));
    }

    public function test_no_sobrescribe_claves_existentes(): void
    {
        file_put_contents($this->dir . '/hmac.key', 'ya-existia');

        $creados = Claves::crear($this->dir);

        $this->assertSame('ya-existia', file_get_contents($this->dir . '/hmac.key'));
        $this->assertNotContains('hmac.key', $creados);
    }

    public function test_si_existe_una_sola_clave_jwt_no_crea_la_otra(): void
    {
        file_put_contents($this->dir . '/jwt_privada.pem', 'ya-existia');

        $creados = Claves::crear($this->dir);

        $this->assertNotContains('jwt_publica.pem', $creados);
        $this->assertFileDoesNotExist($this->dir . '/jwt_publica.pem');
    }
}
