<?php

namespace Tests\Nucleo;

use App\Nucleo\{Config, Db, Migrador, Permisos, Roles, Enrutador, ErrorHttp};
use PHPUnit\Framework\TestCase;
class PermisosTest extends TestCase
{
    protected function setUp(): void
    {
        Db::reiniciar();
        Config::establecer(['entorno' => 'desarrollo', 'db' => ['ruta' => ':memory:']]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Config::establecer([]);
    }

    public function test_semilla_repetible_y_matriz_completa(): void
    {
        Roles::sembrar();
        $this->assertSame(11, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_roles')->fetchColumn());
        foreach (Roles::MATRIZ as $id => $modulos) {
            for ($i = 1; $i <= 20; $i++) {
                $m = sprintf('m%02d', $i);
                $this->assertSame($id === 1 || in_array($i, $modulos, true), Permisos::paraRol($id, $m, 'ver'), "rol {$id} {$m}");
            }
        }
    }

    public function test_gerencia_solo_lectura(): void
    {
        $this->assertTrue(Permisos::paraRol(11, 'm17', 'ver'));
        foreach (['crear', 'editar', 'borrar'] as $a) {
            $this->assertFalse(Permisos::paraRol(11, 'm17', $a));
        }
    }

    public function test_jefe_consulta_patio_sin_escritura(): void
    {
        $this->assertTrue(Permisos::paraRol(4, 'm02', 'ver'));
        foreach (['crear', 'editar', 'borrar'] as $a) {
            $this->assertFalse(Permisos::paraRol(4, 'm02', $a));
        }
    }

    public function test_mantenimiento_ve_maquinas_sin_poder_editarlas(): void
    {
        $this->assertTrue(Permisos::paraRol(9, 'm03', 'ver'));
        foreach (['crear', 'editar', 'borrar'] as $a) {
            $this->assertFalse(Permisos::paraRol(9, 'm03', $a));
        }
    }

    public function test_gerencia_ve_tasas_sin_emitirlas(): void
    {
        $this->assertTrue(Permisos::paraRol(11, 'm09', 'ver'));
        foreach (['crear', 'editar', 'borrar'] as $a) {
            $this->assertFalse(Permisos::paraRol(11, 'm09', $a));
        }
    }

    public function test_administracion_solo_admin(): void
    {
        $this->assertTrue(Permisos::paraRol(1, 'admin', 'editar'));
        $this->assertFalse(Permisos::paraRol(9, 'admin', 'editar'));
    }

    public function test_permiso_desconocido_falla_cerrado(): void
    {
        $this->assertFalse(Permisos::paraRol(1, 'm99', 'ver'));
        $this->assertFalse(Permisos::paraRol(1, 'm01', 'ejecutar'));
    }

    public function test_sin_sesion_no_autoriza(): void
    {
        \App\Nucleo\Auth::reiniciar();
        unset($_COOKIE['tpbs_sesion']);
        $this->assertFalse(Permisos::puede('m05', 'ver'));
        $this->expectException(ErrorHttp::class);
        Permisos::exigir('m05', 'ver');
    }

    public function test_permiso_ruta_malformado_rechazado(): void
    {
        Enrutador::vaciar();
        $this->expectException(\LogicException::class);
        Enrutador::registrar([['GET', '/insegura', ['C', 'a'], 'm05.ejecutar']]);
    }
}
