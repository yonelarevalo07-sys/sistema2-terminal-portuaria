<?php

namespace Tests\Nucleo;

use App\Nucleo\Config;
use App\Nucleo\Db;
use App\Nucleo\Migrador;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
class MigradorTest extends TestCase
{
    private const NUCLEO = __DIR__ . '/../../database/migraciones';
    private string $dir;

    protected function setUp(): void
    {
        Db::reiniciar();
        $this->dir = sys_get_temp_dir() . '/sistema2_mig_' . uniqid();
        mkdir($this->dir);
        Config::establecer(['entorno' => 'desarrollo', 'db' => ['ruta' => $this->dir . '/prueba.sqlite']]);
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
        Config::establecer([]);
    }

    private function sql(string $sql, array $params = []): void
    {
        Db::conexion()->prepare($sql)->execute($params);
    }

    private function nombresTablas(): array
    {
        $n = Db::conexion()->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
        return $n;
    }

    public function test_crea_las_9_tablas(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->assertSame(
            [
                'tbl_2_auditoria',
                'tbl_2_buques',
                'tbl_2_contenedores',
                'tbl_2_estatus',
                'tbl_2_movimientos',
                'tbl_2_navieras',
                'tbl_2_permisos',
                'tbl_2_roles',
                'tbl_2_usuarios',
            ],
            array_values(array_filter($this->nombresTablas(), fn($nombre) => !preg_match('/^(tbl_2_m\d+_|rel_2_m\d+_)/', $nombre)))
        );
    }

    public function test_correr_dos_veces_no_falla_ni_borra(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->sql("INSERT INTO tbl_2_navieras (codigo, nombre) VALUES ('MSC', 'MSC')");
        Migrador::ejecutar(self::NUCLEO);
        $this->assertSame(1, (int) Db::conexion()->query('SELECT COUNT(*) FROM tbl_2_navieras')->fetchColumn());
    }

    public function test_clave_foranea_rechaza_huerfano(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->expectException(PDOException::class);
        $this->sql("INSERT INTO tbl_2_buques (imo, nombre, naviera_id) VALUES ('IMO1234567', 'B', 999)");
    }

    public function test_json_invalido_rechazado(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->sql("INSERT INTO tbl_2_contenedores (numero, tamano) VALUES ('MSCU1234567', 20)");
        $this->expectException(PDOException::class);
        $this->sql("INSERT INTO tbl_2_movimientos (contenedor_id, modulo, tipo_evento, detalle_json) VALUES (1, 'patio', 'ingreso', '{malo')");
    }

    public function test_numero_contenedor_iso(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->sql("INSERT INTO tbl_2_contenedores (numero, tamano) VALUES ('MSCU1234567', 40)");
        $this->assertSame(1, (int) Db::conexion()->query('SELECT COUNT(*) FROM tbl_2_contenedores')->fetchColumn());
        $this->expectException(PDOException::class);
        $this->sql("INSERT INTO tbl_2_contenedores (numero, tamano) VALUES ('MSC-123', 20)");
    }

    public function test_auditoria_acepta_usuario_null(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $this->sql("INSERT INTO tbl_2_auditoria (usuario_id, accion, tabla) VALUES (NULL, 'arranque', 'tbl_2_usuarios')");
        $this->assertSame(1, (int) Db::conexion()->query('SELECT COUNT(*) FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_migracion_rota_revierte_ese_archivo(): void
    {
        try {
            Migrador::ejecutar(__DIR__ . '/../fixtures/migraciones_rotas');
            $this->fail('Debía lanzar RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('002_rota.sql', $e->getMessage());
        }
        $this->assertSame(['prueba_ok'], $this->nombresTablas());
    }

    public function test_devuelve_archivos_en_orden(): void
    {
        $this->assertSame(
            [
                '001_nucleo.sql',
                '002_m02_patio.sql',
                '003_m03_maquinas.sql',
                '004_m04_visitas.sql',
                '005_m05_gate.sql',
                '006_m06_reefer.sql',
                '007_m07_hazmat.sql',
                '008_m08_cfs.sql',
                '009_m09_tasas.sql',
                '010_m10_demoras.sql',
                '011_m11_mantenimiento.sql',
                '012_m12_eir.sql',
                '013_m13_pbip.sql',
                '014_m14_batimetria.sql',
                '015_m15_practicaje.sql',
                '016_m16_vacios.sql',
                '017_m17_reportes.sql',
                '018_m18_tickets.sql',
                '019_m19_precintos.sql',
                '020_m20_tiempos.sql',
                '021_m01_estiba.sql',
                '022_reglas_acordadas.sql',
            ],
            Migrador::ejecutar(self::NUCLEO)
        );
    }

    public function test_indices_de_claves_foraneas_existen(): void
    {
        Migrador::ejecutar(self::NUCLEO);
        $n = Db::conexion()->query("SELECT tbl_name || '.' || name FROM sqlite_master WHERE type='index'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ([
            'tbl_2_usuarios.idx_usuarios_rol_id',
            'tbl_2_buques.idx_buques_naviera_id',
            'tbl_2_contenedores.idx_contenedores_naviera_id',
            'tbl_2_movimientos.idx_movimientos_usuario_id',
            'tbl_2_auditoria.idx_auditoria_usuario_id',
        ] as $indice) {
            $this->assertContains($indice, $n);
        }
    }

    public function test_rechaza_migraciones_con_alter_update_o_delete(): void
    {
        foreach (['001_alter.sql', '001_update.sql', '001_delete.sql'] as $archivo) {
            $carpeta = $this->dir . '/' . $archivo . '_d';
            mkdir($carpeta);
            copy(__DIR__ . '/../fixtures/migraciones_prohibidas/' . $archivo, $carpeta . '/' . $archivo);
            try {
                Migrador::ejecutar($carpeta);
                $this->fail("Debía rechazar {$archivo}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($archivo, $e->getMessage());
                $this->assertStringContainsString('Reglas de migraciones', $e->getMessage());
            }
            unlink($carpeta . '/' . $archivo);
            rmdir($carpeta);
        }
    }

    public function test_comentarios_con_palabras_prohibidas_no_se_rechazan(): void
    {
        $carpeta = $this->dir . '/coment';
        mkdir($carpeta);
        file_put_contents($carpeta . '/001_c.sql', "-- nunca ALTER TABLE ni DELETE FROM\n/* UPDATE x */\nCREATE TABLE IF NOT EXISTS c (id INTEGER);");
        $this->assertSame(['001_c.sql'], Migrador::ejecutar($carpeta));
        unlink($carpeta . '/001_c.sql');
        rmdir($carpeta);
    }

    public function test_avisa_cada_archivo_en_orden_justo_al_aplicarlo(): void
    {
        $vistos = [];
        try {
            Migrador::ejecutar(
                __DIR__ . '/../fixtures/migraciones_rotas',
                function (string $n) use (&$vistos) {
                    $vistos[] = $n;
                }
            );
            $this->fail('Debía lanzar RuntimeException');
        } catch (RuntimeException) {
        }
        $this->assertSame(['001_ok.sql'], $vistos);
        $vistos = [];
        Migrador::ejecutar(
            self::NUCLEO,
            function (string $n) use (&$vistos) {
                $vistos[] = $n;
            }
        );
        $this->assertSame(
            [
                '001_nucleo.sql',
                '002_m02_patio.sql',
                '003_m03_maquinas.sql',
                '004_m04_visitas.sql',
                '005_m05_gate.sql',
                '006_m06_reefer.sql',
                '007_m07_hazmat.sql',
                '008_m08_cfs.sql',
                '009_m09_tasas.sql',
                '010_m10_demoras.sql',
                '011_m11_mantenimiento.sql',
                '012_m12_eir.sql',
                '013_m13_pbip.sql',
                '014_m14_batimetria.sql',
                '015_m15_practicaje.sql',
                '016_m16_vacios.sql',
                '017_m17_reportes.sql',
                '018_m18_tickets.sql',
                '019_m19_precintos.sql',
                '020_m20_tiempos.sql',
                '021_m01_estiba.sql',
                '022_reglas_acordadas.sql',
            ],
            $vistos
        );
    }

    public function test_la_pagina_de_inicio_muestra_el_aviso_y_la_hoja_de_estilos(): void
    {
        \App\Nucleo\Auth::reiniciar();
        unset($_COOKIE['tpbs_sesion']);
        ob_start();
        \App\Nucleo\Vista::mostrar('inicio', ['cifras' => []]);
        $html = ob_get_clean();
        $this->assertStringContainsString('BASE SIN CIFRAR', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="/assets/css/app.css">', $html);
    }
}
