<?php
namespace Tests\Nucleo;
use App\Nucleo\Secretos;
use PHPUnit\Framework\TestCase;

class SecretosTest extends TestCase
{
    public function test_no_hay_claves_en_el_codigo_distribuible(): void
    {
        $this->assertSame([], Secretos::detectar(dirname(__DIR__,2)), 'Se detectaron secretos fuera de las rutas privadas.');
    }

    public function test_detecta_clave_fuera_de_ruta_privada_y_admite_almacenamiento_local(): void
    {
        $raiz = sys_get_temp_dir().'/tpbs_secretos_'.uniqid(); mkdir($raiz); mkdir($raiz.'/claves'); mkdir($raiz.'/app');
        $marcador = '-----BEGIN ' . 'PRIVATE KEY-----';
        try {
            file_put_contents($raiz.'/claves/local.pem',$marcador);
            file_put_contents($raiz.'/app/filtrada.txt',$marcador);
            $this->assertSame(['app/filtrada.txt'],Secretos::detectar($raiz));
        } finally {
            unlink($raiz.'/claves/local.pem'); unlink($raiz.'/app/filtrada.txt'); rmdir($raiz.'/claves'); rmdir($raiz.'/app'); rmdir($raiz);
        }
    }
}
