<?php

namespace Tests\Nucleo;

use App\Nucleo\Config;
use App\Nucleo\Db;
use DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DbTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        Db::reiniciar();
        $this->dir = sys_get_temp_dir() . '/sistema2_db_' . uniqid();
        mkdir($this->dir);
        $this->configurar();
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        $this->borrar($this->dir);
        Config::establecer([]);
    }

    private function configurar(array $extra = []): void
    {
        Config::establecer($extra + [
            'entorno' => 'desarrollo',
            'db' => ['ruta' => $this->dir . '/prueba.sqlite', 'clave' => $this->dir . '/no-existe.key'],
        ]);
    }

    private function borrar(string $ruta): void
    {
        if (is_file($ruta)) {
            unlink($ruta);
            return;
        }
        foreach (glob($ruta . '/*') ?: [] as $hijo) {
            $this->borrar($hijo);
        }
        if (is_dir($ruta)) {
            rmdir($ruta);
        }
    }

    private function crearTabla(): void
    {
        Db::conexion()->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT)');
    }

    private function cuenta(): int
    {
        return (int) Db::conexion()->query('SELECT COUNT(*) FROM t')->fetchColumn();
    }

    public function test_conexion_es_la_misma_en_la_peticion(): void
    {
        $this->assertSame(Db::conexion(), Db::conexion());
    }

    public function test_aplica_los_pragma(): void
    {
        $c = Db::conexion();
        $this->assertSame(1, (int) $c->query('PRAGMA foreign_keys')->fetchColumn());
        $this->assertSame('wal', $c->query('PRAGMA journal_mode')->fetchColumn());
        $this->assertSame(1, (int) $c->query('PRAGMA synchronous')->fetchColumn());
        $this->assertSame(2, (int) $c->query('PRAGMA temp_store')->fetchColumn());
        $this->assertSame(5000, (int) $c->query('PRAGMA busy_timeout')->fetchColumn());
    }

    public function test_crea_la_carpeta_si_no_existe(): void
    {
        $ruta = $this->dir . '/sub/carpeta/x.sqlite';
        $this->configurar(['db' => ['ruta' => $ruta]]);
        Db::conexion();
        $this->assertFileExists($ruta);
    }

    public function test_transaccion_confirma(): void
    {
        $this->crearTabla();
        Db::transaccion(fn() => Db::conexion()->exec("INSERT INTO t (v) VALUES ('a')"));
        $this->assertSame(1, $this->cuenta());
    }

    public function test_transaccion_revierte_y_relanza(): void
    {
        $this->crearTabla();
        try {
            Db::transaccion(function () {
                Db::conexion()->exec("INSERT INTO t (v) VALUES ('a')");
                throw new DomainException('falla');
            });
            $this->fail('Debía lanzar DomainException');
        } catch (DomainException) {
        }
        $this->assertSame(0, $this->cuenta());
    }

    public function test_transaccion_devuelve_el_valor_de_fn(): void
    {
        $this->assertSame(42, Db::transaccion(fn() => 42));
    }

    public function test_transaccion_anidada_no_abre_otro_begin(): void
    {
        $this->crearTabla();
        $r = Db::transaccion(fn() => Db::transaccion(function () {
            Db::conexion()->exec("INSERT INTO t (v) VALUES ('a')");
            return 'ok';
        }));
        $this->assertSame('ok', $r);
        $this->assertSame(1, $this->cuenta());

        try {
            Db::transaccion(function () {
                Db::conexion()->exec("INSERT INTO t (v) VALUES ('b')");
                Db::transaccion(function () {
                    Db::conexion()->exec("INSERT INTO t (v) VALUES ('c')");
                    throw new DomainException('falla');
                });
            });
            $this->fail('Debía lanzar DomainException');
        } catch (DomainException) {
        }
        $this->assertSame(1, $this->cuenta());
    }

    public function test_sin_sqlcipher_en_desarrollo_funciona_sin_cifrar(): void
    {
        Db::conexion();
        $this->assertFalse(Db::cifrada());
    }

    public function test_sin_sqlcipher_en_produccion_no_arranca(): void
    {
        $this->configurar(['entorno' => 'produccion']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La base de datos no está cifrada: SQLCipher es obligatorio en producción');
        Db::conexion();
    }

    public function test_entorno_mal_escrito_cuenta_como_produccion(): void
    {
        $this->configurar(['entorno' => 'producción']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La base de datos no está cifrada: SQLCipher es obligatorio en producción');
        Db::conexion();
    }

    public function test_entorno_ausente_cuenta_como_produccion(): void
    {
        Config::establecer(['db' => ['ruta' => $this->dir . '/prueba.sqlite']]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La base de datos no está cifrada: SQLCipher es obligatorio en producción');
        Db::conexion();
    }

    public function test_sin_db_ruta_lanza_mensaje_claro(): void
    {
        Config::establecer(['entorno' => 'desarrollo']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Falta db.ruta en la configuración.');
        Db::conexion();
    }

    public function test_db_ruta_vacia_lanza_mensaje_claro(): void
    {
        Config::establecer(['entorno' => 'desarrollo', 'db' => ['ruta' => '']]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Falta db.ruta en la configuración.');
        Db::conexion();
    }

    public function test_error_al_crear_carpeta_nombra_la_ruta(): void
    {
        $archivo = $this->dir . '/es_un_archivo';
        file_put_contents($archivo, 'x');
        $carpeta = $archivo . '/sub';
        $this->configurar(['db' => ['ruta' => $carpeta . '/x.sqlite']]);
        try {
            Db::conexion();
            $this->fail('Debía lanzar excepción');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($carpeta, $e->getMessage());
        }
    }

    public function test_error_al_abrir_nombra_la_ruta_y_no_muestra_la_clave(): void
    {
        $clave = 'clave-secreta-de-prueba-123';
        file_put_contents($this->dir . '/prueba.key', $clave);
        $ruta = $this->dir . '/soy_una_carpeta.sqlite';
        mkdir($ruta);
        $this->configurar(['db' => ['ruta' => $ruta, 'clave' => $this->dir . '/prueba.key']]);
        try {
            Db::conexion();
            $this->fail('Debía lanzar excepción');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($ruta, $e->getMessage());
            $this->assertStringNotContainsString($clave, $e->getMessage());
        }
    }

    public function test_transaccion_nueva_funciona_tras_una_fallida(): void
    {
        $this->crearTabla();
        try {
            Db::transaccion(fn() => throw new DomainException('falla'));
        } catch (DomainException) {
        }
        $this->assertSame('ok', Db::transaccion(fn() => 'ok'));
    }
}
