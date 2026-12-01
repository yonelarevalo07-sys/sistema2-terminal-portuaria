<?php

namespace Tests\M01Estiba;

use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use App\Modulos\M01Estiba\{Controlador, Modelo as Estiba};
use App\Modulos\M04OperacionesBuque\{Modelo as Visitas, Manifiesto, Secuencia};
use App\Modulos\M13Pbip\Modelo as Pbip;
use App\Modulos\M14Batimetria\Modelo as Bat;
use PHPUnit\Framework\TestCase;
class RepositorioTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_m01_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$claves);
    }

    protected function setUp(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => [
                'jwt_privada' => self::$claves . '/jwt_privada.pem',
                'jwt_publica' => self::$claves . '/jwt_publica.pem',
                'hmac' => self::$claves . '/hmac.key',
            ],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','m01@test.test','x',1),(2,'Planificador','plan@test.test','x',2),(3,'Patio','patio@test.test','x',3)");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'TEST','Naviera')");
        $p->exec("INSERT INTO tbl_2_buques(id,imo,nombre,calado,eslora,naviera_id) VALUES(1,'9000003','Buque de prueba',8,180,1),(2,'9000004','Otro buque',8,200,1)");
        foreach (range(1, 6) as $n) {
            $p->prepare('INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(?,?,40)')->execute([$n, 'BHSU' . sprintf('%07d', $n)]);
        }
        $this->como(2);
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        $_COOKIE = [];
        $_POST = [];
        $_GET = [];
        http_response_code(200);
    }

    private function como(int $u): void
    {
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => $u]);
        Auth::reiniciar();
    }

    private function m04(): void
    {
        Contexto::establecerModulo('m04');
    }

    private function m01(): void
    {
        Contexto::establecerModulo('m01');
    }

    /** Visita con manifiesto: 1 y 2 en tránsito, 3 se descarga; 4 y 5 se cargan. */
    private function visita(): int
    {
        $this->como(1);
        $this->m04();
        $id = Visitas::guardar(
            null,
            [
                'buque_id' => '1',
                'muelle' => '1',
                'eta' => '2026-12-01T08:00',
                'etd' => '2026-12-01T20:00',
                'descripcion' => 'Visita de prueba',
            ]
        );
        Contexto::establecerModulo('m13');
        Pbip::guardar(
            null,
            [
                'tipo' => 'control',
                'visita_id' => (string) $id,
                'nivel_proteccion' => '1',
                'descripcion' => 'Control aprobado',
                'resultado' => 'aprobado',
                'estado' => 'Cerrado',
            ]
        );
        Contexto::establecerModulo('m14');
        Bat::registrar(['muelle' => '1', 'punto' => 'P-01', 'profundidad_m' => '9.5', 'fecha' => '2026-01-01']);
        $this->m04();
        foreach ([1, 2, 3] as $i => $c) {
            Manifiesto::agregar($id, $c, $i);
        }
        Manifiesto::confirmar($id, 3);
        Secuencia::agregar($id, 3, 'descarga', 0);
        Secuencia::agregar($id, 4, 'carga', 1);
        Secuencia::agregar($id, 5, 'carga', 2);
        $this->como(2);
        $this->m01();
        return $id;
    }

    private function plan(): int
    {
        $v = $this->visita();
        return Estiba::crear($v, 'Plan de salida');
    }

    private function rev(int $id): int
    {
        return (int) Estiba::obtener($id)['datos']['revision'];
    }

    private function asignar(int $id, int $b, int $f, int $n, int $c, float $t): void
    {
        Estiba::asignar($id, $this->rev($id), $b, $f, $n, $c, $t);
    }

    /** Plan equilibrado y completo: cargas 4 y 5 más tránsitos 1 y 2. */
    private function completo(int $id): void
    {
        $this->asignar($id, 1, 5, 1, 4, 20);
        $this->asignar($id, 1, 6, 1, 5, 20);
        $this->asignar($id, 2, 5, 1, 1, 15);
        $this->asignar($id, 2, 6, 1, 2, 15);
    }

    public function test_aprobacion_conserva_limites_versiones_y_eslora_en_la_misma_auditoria(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $d = Estiba::obtener($id)['datos'];
        $this->assertEquals(180, $d['configuracion_aprobada']['eslora_m']);
        $this->assertSame(13, $d['configuracion_aprobada']['limites']['bahias']);
        $this->assertEquals(400, $d['configuracion_aprobada']['limites']['peso_max_bahia_t']);
        $this->assertSame(1, $d['configuracion_aprobada']['versiones']['peso_max_bahia_t']);
        $audit = Db::conexion()->query("SELECT despues_json FROM tbl_2_auditoria WHERE accion='aprobar_plan_estiba'")->fetchColumn();
        $this->assertStringContainsString('configuracion_aprobada', $audit);
    }

    public function test_cambio_de_configuracion_no_reescribe_la_estabilidad_de_api_web_y_reporte(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $antes = Estiba::obtener($id);
        Estiba::configurar('peso_max_bahia_t', '35');
        $api = Estiba::datos3d($id);
        $this->assertSame([], $api['estabilidad']['bahias_excedidas']);
        $this->assertSame([1], $api['comparacion_actual']['estabilidad']['bahias_excedidas']);
        $this->assertTrue($api['referencia']['configuracion_cambio']);
        $this->assertSame('aprobacion', $api['referencia']['origen']);
        $this->assertSame('Aprobación conservada', $api['referencia']['etiqueta']);
        ob_start();
        (new Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('Aprobación conservada', $html);
        $this->assertStringContainsString('Recálculo con configuración actual', $html);
        $this->assertStringContainsString('Máximo por bahía: 400 t', $html);
        $i = \App\Modulos\M17Reportes\Fuentes::informe(1, 200);
        $this->assertSame('Ninguna', $i['tablas'][0]['filas'][0][8]);
        $this->assertSame('Aprobación conservada', $i['tablas'][0]['filas'][0][10]);
        $this->assertSame('1', $i['tablas'][2]['filas'][0][4]);
        $this->assertSame($antes, Estiba::obtener($id), 'Las consultas no reescriben el plan aprobado');
    }

    public function test_geometria_de_aprobacion_se_conserva_aunque_cambien_el_buque_y_las_filas(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        // Simula mantenimiento del catálogo y geometría por una versión futura del sistema.
        Db::conexion()->exec("UPDATE tbl_2_buques SET eslora=260 WHERE id=1");
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='12',version=version+1 WHERE parametro='filas_por_bahia'");
        $api = Estiba::datos3d($id);
        $this->assertEquals(180, $api['buque']['eslora_m']);
        $this->assertSame(10, $api['dimensiones']['filas']);
        $this->assertSame(13, $api['dimensiones']['bahias']);
        $this->assertEquals(0, $api['estabilidad']['cg_transversal_m']);
        $this->assertSame(12, $api['comparacion_actual']['dimensiones']['filas']);
        $this->assertEquals(-2.5, $api['comparacion_actual']['estabilidad']['cg_transversal_m']);
    }

    public function test_plan_cerrado_conserva_la_referencia_aprobada(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        Estiba::cerrar($id, 'Reemplazo antes de operar');
        Estiba::configurar('peso_max_bahia_t', '35');
        $api = Estiba::datos3d($id);
        $this->assertSame('Cerrado', $api['plan']['estado']);
        $this->assertSame('aprobacion', $api['referencia']['origen']);
        $this->assertSame([], $api['estabilidad']['bahias_excedidas']);
    }

    private function quitarHistorico(int $id, bool $resultado = false): array
    {
        $plan = Estiba::obtener($id);
        $d = $plan['datos'];
        unset($d['configuracion_aprobada']);
        if ($resultado) {
            unset($d['estabilidad_aprobada']);
        }
        Db::conexion()->prepare('UPDATE tbl_2_m1_base SET datos_json=? WHERE id=?')->execute([json_encode($d, JSON_THROW_ON_ERROR), $id]);
        return Estiba::obtener($id);
    }

    public function test_plan_antiguo_muestra_resultado_guardado_sin_inventar_configuracion(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $antes = $this->quitarHistorico($id);
        Estiba::configurar('peso_max_bahia_t', '35');
        $api = Estiba::datos3d($id);
        $this->assertSame('aprobacion', $api['referencia']['origen']);
        $this->assertFalse($api['referencia']['configuracion_historica_completa']);
        $this->assertNull($api['referencia']['configuracion_cambio']);
        $this->assertSame([], $api['estabilidad']['bahias_excedidas']);
        $this->assertStringContainsString('no conserva la configuración', $api['aviso']);
        $this->assertSame($antes, Estiba::obtener($id));
    }

    public function test_plan_antiguo_sin_resultado_identifica_recalculo_actual(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $antes = $this->quitarHistorico($id, true);
        Estiba::configurar('peso_max_bahia_t', '35');
        $api = Estiba::datos3d($id);
        $this->assertSame('actual_sin_historico', $api['referencia']['origen']);
        $this->assertSame([1], $api['estabilidad']['bahias_excedidas']);
        $this->assertStringContainsString('no conserva el resultado', $api['aviso']);
        $this->assertSame($antes, Estiba::obtener($id));
    }

    public function test_borrador_incluso_cerrado_usa_configuracion_actual_sin_fingir_aprobacion(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::configurar('peso_max_bahia_t', '35');
        $api = Estiba::datos3d($id);
        $this->assertSame('actual', $api['referencia']['origen']);
        $this->assertSame([1], $api['estabilidad']['bahias_excedidas']);
        Estiba::cerrar($id, 'Se descarta este borrador');
        $this->assertSame('actual', Estiba::datos3d($id)['referencia']['origen']);
    }

    public function test_conservar_aprobacion_no_omite_validacion_actual_antes_de_operar(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        Estiba::configurar('peso_max_bahia_t', '35');
        $this->assertSame([], Estiba::datos3d($id)['estabilidad']['bahias_excedidas']);
        $v = (int) Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Atracada');
        try {
            Visitas::cambiarEstado($v, 'Operando');
            $this->fail('Los límites vigentes deben seguir bloqueando la operación');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('supera', $e->getMessage());
        }
        $this->assertSame('Atracada', Visitas::obtener($v)['estado']);
    }

    public function test_fallo_de_auditoria_revierte_resultado_y_configuracion_de_aprobacion(): void
    {
        $id = $this->plan();
        $this->completo($id);
        $antes = Estiba::obtener($id);
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            Estiba::aprobar($id, $this->rev($id));
            $this->fail('Debió revertir la aprobación');
        } catch (\PDOException) {
        }
        $this->assertSame($antes, Estiba::obtener($id));
    }

    public function test_crea_plan_borrador_con_buque_de_la_visita_y_auditoria(): void
    {
        $id = $this->plan();
        $p = Estiba::obtener($id);
        $this->assertSame('Borrador', $p['estado']);
        $this->assertSame(1, (int) $p['buque_id']);
        $this->assertSame([], $p['datos']['celdas']);
        $this->assertSame('crear_plan_estiba', Db::conexion()->query("SELECT accion FROM tbl_2_auditoria WHERE tabla='tbl_2_m1_base'")->fetchColumn());
    }

    public function test_un_solo_plan_activo_por_visita(): void
    {
        $id = $this->plan();
        $v = Estiba::obtener($id)['datos']['visita_id'];
        $this->expectException(\DomainException::class);
        Estiba::crear($v, 'Otro plan');
    }

    public function test_reporte_estiba_declara_posiciones_omitidas_sin_reducir_peso_ni_conteo(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $i = \App\Modulos\M17Reportes\Fuentes::informe(1, 2);
        $this->assertSame(['disponibles' => 1, 'incluidos' => 1, 'omitidos' => 0], $i['alcance']);
        $this->assertSame(['disponibles' => 4, 'incluidas' => 2, 'omitidas' => 2], $i['tablas'][1]['alcance']);
        $this->assertCount(2, $i['tablas'][1]['filas']);
        $this->assertSame('70,000 t', $i['tablas'][0]['filas'][0][5]);
        $this->assertSame('4', array_column($i['resumen'], 1, 0)['Contenedores estibados']);
    }

    public function test_asigna_y_rechaza_celda_ocupada(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 1, 1, 4, 20);
        $this->expectExceptionMessage('ya tiene un contenedor');
        $this->asignar($id, 1, 1, 1, 5, 10);
    }

    public function test_un_contenedor_no_va_en_dos_celdas(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 1, 1, 4, 20);
        $this->expectExceptionMessage('ya tiene una celda');
        $this->asignar($id, 2, 1, 1, 4, 20);
    }

    public function test_rechaza_contenedor_sin_apoyo(): void
    {
        $id = $this->plan();
        $this->expectExceptionMessage('apoyo');
        $this->asignar($id, 1, 1, 2, 4, 20);
    }

    public function test_rechaza_descarga_y_contenedor_ajeno_a_la_visita(): void
    {
        $id = $this->plan();
        try {
            $this->asignar($id, 1, 1, 1, 3, 10);
            $this->fail('Una descarga no viaja en el plan de salida');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('se descarga', $e->getMessage());
        }
        $this->expectExceptionMessage('no figura');
        $this->asignar($id, 1, 1, 1, 6, 10);
    }

    public function test_peso_maximo_por_bahia_bloquea_asignacion(): void
    {
        $id = $this->plan();
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='35' WHERE parametro='peso_max_bahia_t'");
        $this->asignar($id, 1, 5, 1, 4, 20);
        $this->expectExceptionMessage('superaría el peso máximo');
        $this->asignar($id, 1, 6, 1, 5, 20);
    }

    public function test_revision_vieja_no_pisa_cambios(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 1, 1, 4, 20);
        $this->expectExceptionMessage('otra sesión');
        Estiba::asignar($id, 0, 1, 2, 1, 5, 20);
    }

    public function test_no_retira_con_contenedor_encima(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 1, 1, 4, 20);
        $this->asignar($id, 1, 1, 2, 5, 20);
        $this->expectExceptionMessage('encima');
        Estiba::retirar($id, $this->rev($id), 1, 1, 1);
    }

    public function test_desvio_transversal_bloquea_aprobacion(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 10, 1, 4, 20);
        $this->asignar($id, 2, 10, 1, 5, 20);
        $this->expectExceptionMessage('centro de gravedad');
        Estiba::aprobar($id, $this->rev($id));
    }

    public function test_aprobar_exige_todas_las_cargas_de_la_secuencia(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 5, 1, 4, 20);
        $this->asignar($id, 1, 6, 1, 1, 20);
        $this->expectExceptionMessage('no tiene celda');
        Estiba::aprobar($id, $this->rev($id));
    }

    public function test_aprobar_exige_todos_los_transitos_y_no_modifica_un_plan_incompleto(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 5, 1, 4, 20);
        $this->asignar($id, 1, 6, 1, 5, 20);
        $this->asignar($id, 2, 5, 1, 1, 15);
        $antes = Estiba::obtener($id);
        try {
            Estiba::aprobar($id, $this->rev($id));
            $this->fail('Falta el tránsito 2, aunque el peso y el centro de gravedad permiten aprobar');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('tránsito', $e->getMessage());
            $this->assertStringContainsString('BHSU0000002', $e->getMessage());
        }
        $this->assertSame($antes, Estiba::obtener($id));
        $this->assertSame(0, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='aprobar_plan_estiba'")->fetchColumn());
        $this->asignar($id, 2, 6, 1, 2, 15);
        Estiba::aprobar($id, $this->rev($id));
        $p = Estiba::obtener($id);
        $this->assertSame('Aprobado', $p['estado']);
        $this->assertEquals(70, $p['datos']['estabilidad_aprobada']['peso_total_t']);
        $this->assertCount(4, Estiba::datos3d($id)['celdas']);
    }

    public function test_retirar_descarga_en_borrador_obliga_a_estibar_el_nuevo_transito(): void
    {
        $id = $this->plan();
        $this->completo($id);
        $v = (int) Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        $rev = (int) Visitas::obtener($v)['datos']['revision_secuencia'];
        Secuencia::retirar($v, 1, $rev);
        $this->como(2);
        $this->m01();
        try {
            Estiba::aprobar($id, $this->rev($id));
            $this->fail('El contenedor que ya no se descarga debe viajar en el plan');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('tránsito', $e->getMessage());
            $this->assertStringContainsString('BHSU0000003', $e->getMessage());
        }
        $this->assertSame('Borrador', Estiba::obtener($id)['estado']);
        $this->asignar($id, 3, 5, 1, 3, 10);
        Estiba::aprobar($id, $this->rev($id));
        $this->assertSame('Aprobado', Estiba::obtener($id)['estado']);
    }

    public function test_plan_aprobado_impide_retirar_una_descarga_que_crearia_un_transito(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $v = (int) Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        $antes = Visitas::obtener($v);
        try {
            Secuencia::retirar($v, 1, (int) $antes['datos']['revision_secuencia']);
            $this->fail('Retirar una descarga dejaría carga de salida sin estibar');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('plan de estiba aprobado', $e->getMessage());
        }
        $this->assertSame($antes, Visitas::obtener($v));
        $this->assertSame('Aprobado', Estiba::obtener($id)['estado']);
    }

    public function test_plan_aprobado_impide_agregar_un_transito_al_manifiesto_borrador(): void
    {
        $this->como(1);
        $this->m04();
        $v = Visitas::guardar(
            null,
            [
                'buque_id' => '1',
                'muelle' => '1',
                'eta' => '2026-12-01T08:00',
                'etd' => '2026-12-01T20:00',
                'descripcion' => 'Visita sin descargas',
            ]
        );
        Manifiesto::agregar($v, 1, 0);
        Manifiesto::agregar($v, 2, 1);
        Secuencia::agregar($v, 4, 'carga', 0);
        Secuencia::agregar($v, 5, 'carga', 1);
        $this->como(2);
        $this->m01();
        $id = Estiba::crear($v, 'Plan de salida');
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $this->como(1);
        $this->m04();
        $antes = Visitas::obtener($v);
        try {
            Manifiesto::agregar($v, 6, 2);
            $this->fail('Un tránsito nuevo dejaría incompleto el plan aprobado');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('plan de estiba aprobado', $e->getMessage());
        }
        $this->assertSame($antes, Visitas::obtener($v));
        // Confirmar el mismo manifiesto sí es compatible: no cambia la carga de salida.
        Manifiesto::confirmar($v, 2);
        $this->assertSame('Confirmado', Visitas::obtener($v)['datos']['manifiesto']['estado']);
    }

    public function test_plan_aprobado_antiguo_sin_transito_no_permite_empezar_operaciones(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $p = Estiba::obtener($id);
        $v = (int) $p['datos']['visita_id'];
        // Simula un plan aprobado por la versión anterior: no se corrige ni se completa automáticamente.
        $datos = $p['datos'];
        $datos['celdas'] = array_values(array_filter($datos['celdas'], fn($c) => $c['contenedor_id'] !== 2));
        Db::conexion()->prepare('UPDATE tbl_2_m1_base SET datos_json=? WHERE id=?')->execute([json_encode($datos, JSON_THROW_ON_ERROR), $id]);
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Atracada');
        $antes = Estiba::obtener($id);
        try {
            Visitas::cambiarEstado($v, 'Operando');
            $this->fail('Un plan antiguo incompleto no puede habilitar operaciones');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ya no coincide', $e->getMessage());
            $this->assertStringContainsString('BHSU0000002', $e->getMessage());
        }
        $this->assertSame('Atracada', Visitas::obtener($v)['estado']);
        $this->assertSame($antes, Estiba::obtener($id));
    }

    public function test_aprueba_y_queda_inmutable(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $p = Estiba::obtener($id);
        $this->assertSame('Aprobado', $p['estado']);
        $this->assertEquals(0, $p['datos']['estabilidad_aprobada']['cg_transversal_m']);
        $this->assertSame(2, $p['datos']['aprobado_por']);
        $this->expectExceptionMessage('inmutable');
        Estiba::retirar($id, $this->rev($id), 2, 6, 1);
    }

    public function test_plan_aprobado_bloquea_cambios_de_secuencia_y_manifiesto_dependientes(): void
    {
        $id = $this->plan();
        $v = Estiba::obtener($id)['datos']['visita_id'];
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $this->como(1);
        $this->m04();
        $rev = Visitas::obtener($v)['datos']['revision_secuencia'];
        try {
            Secuencia::agregar($v, 6, 'carga', $rev);
            $this->fail('Debió bloquear una carga nueva');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('plan de estiba aprobado', $e->getMessage());
        }
        try {
            Secuencia::retirar($v, 2, $rev);
            $this->fail('Debió bloquear retirar una carga estibada');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('plan de estiba aprobado', $e->getMessage());
        }
        Secuencia::mover($v, 2, 'bajar', $rev);
        $this->assertSame(5, Visitas::obtener($v)['datos']['secuencia'][1]['contenedor_id']);
    }

    public function test_borrador_bloquea_operar_y_aprobado_permite_y_se_cierra_al_zarpar(): void
    {
        $id = $this->plan();
        $v = Estiba::obtener($id)['datos']['visita_id'];
        $this->completo($id);
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Atracada');
        try {
            Visitas::cambiarEstado($v, 'Operando');
            $this->fail('El borrador debía bloquear');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Borrador', $e->getMessage());
        }
        $this->m01();
        Estiba::aprobar($id, $this->rev($id));
        $this->m04();
        Visitas::cambiarEstado($v, 'Operando');
        $this->assertSame('Operando', Visitas::obtener($v)['estado']);
        // Cancelar no aplica a Operando; el cierre automático se comprueba con el zarpe en la prueba integral.
        $this->assertSame('Aprobado', Estiba::obtener($id)['estado']);
    }

    public function test_cancelar_visita_cierra_el_plan_en_la_misma_transaccion(): void
    {
        $id = $this->plan();
        $v = Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Cancelada');
        $p = Estiba::obtener($id);
        $this->assertSame('Cerrado', $p['estado']);
        $this->assertStringContainsString('cancelación', $p['datos']['motivo_cierre']);
    }

    public function test_la_politica_del_plan_no_se_puede_editar(): void
    {
        $this->como(1);
        $this->m01();
        $this->assertNotContains('exigir_plan_para_operar', array_column(Estiba::configuracion(), 'parametro'));
        $this->expectExceptionMessage('Parámetro no editable');
        Estiba::configurar('exigir_plan_para_operar', '0');
    }

    public function test_una_instalacion_con_la_bandera_antigua_en_cero_exige_plan(): void
    {
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='0' WHERE parametro='exigir_plan_para_operar'");
        $visita = $this->visita();
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($visita, 'Atracada');
        try {
            Visitas::cambiarEstado($visita, 'Operando');
            $this->fail('Una visita sin plan aprobado debe seguir atracada.');
        } catch (\DomainException $error) {
            $this->assertStringContainsString('exige un plan de estiba aprobado', $error->getMessage());
        }
        $this->assertSame('Atracada', Visitas::obtener($visita)['estado']);
    }

    public function test_el_limite_inicial_admite_una_sola_unidad_cerca_del_eje(): void
    {
        $limites = \App\Modulos\M01Estiba\Modelo::limites(180);
        $central = ['bahia' => 1, 'fila' => 5, 'nivel' => 1, 'contenedor_id' => 1, 'peso_t' => 20.0];
        $this->assertSame(1.25, $limites['desvio_max_centro_m']);
        $this->assertSame([], \App\Modulos\M01Estiba\Reglas::motivosNoAprobar([$central], $limites));
        $this->assertNotEmpty(\App\Modulos\M01Estiba\Reglas::motivosNoAprobar(
            [array_replace($central, ['fila' => 4])], $limites
        ));
    }

    public function test_instalacion_nueva_exige_plan_aprobado_por_defecto(): void
    {
        $visita = $this->visita();
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($visita, 'Atracada');
        $this->expectExceptionMessage('exige un plan');
        Visitas::cambiarEstado($visita, 'Operando');
    }

    public function test_visita_solo_descargas_puede_aprobar_plan_de_salida_vacio(): void
    {
        $v = $this->visita();
        $this->como(1);
        $this->m04();
        $datos = Visitas::obtener($v)['datos'];
        $datos['manifiesto']['contenedores'] = [3];
        $datos['secuencia'] = array_values(array_filter($datos['secuencia'], fn($c) => $c['operacion'] === 'descarga'));
        Db::conexion()->prepare('UPDATE tbl_2_m4_base SET datos_json=? WHERE id=?')->execute([json_encode($datos), $v]);
        $this->m01();
        $id = Estiba::crear($v, 'Salida sin contenedores');
        Estiba::aprobar($id, 0);
        $this->assertSame('Aprobado', Estiba::obtener($id)['estado']);
        $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
    }

    public function test_cierre_manual_permite_un_plan_nuevo(): void
    {
        $id = $this->plan();
        $v = Estiba::obtener($id)['datos']['visita_id'];
        Estiba::cerrar($id, 'Se rehace el plan');
        $this->assertSame('Cerrado', Estiba::obtener($id)['estado']);
        $this->assertGreaterThan($id, Estiba::crear($v, 'Plan corregido'));
    }

    public function test_no_cierra_manualmente_un_plan_durante_operaciones(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $v = (int) Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Atracada');
        Visitas::cambiarEstado($v, 'Operando');
        $this->como(2);
        $this->m01();
        $antes = Estiba::obtener($id);
        try {
            Estiba::cerrar($id, 'Quiero rehacer el plan');
            $this->fail('La visita no debe quedar Operando sin su plan');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Operando', $e->getMessage());
        }
        $this->assertSame($antes, Estiba::obtener($id));
        $this->assertSame($id, (int) Estiba::planActivoDeVisita($v)['id']);
        $this->assertSame(0, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='cerrar_plan_estiba'")->fetchColumn());
        ob_start();
        (new Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringNotContainsString('action="/m01/' . $id . '/cerrar"', $html);
        $this->assertStringContainsString('se conserva hasta el zarpe', $html);
    }

    public function test_plan_aprobado_se_puede_rehacer_antes_de_operar(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $v = (int) Estiba::obtener($id)['datos']['visita_id'];
        $this->como(1);
        $this->m04();
        Visitas::cambiarEstado($v, 'Atracada');
        $this->como(2);
        $this->m01();
        Estiba::cerrar($id, 'Corrección antes de operar');
        $p = Estiba::obtener($id);
        $this->assertSame('Cerrado', $p['estado']);
        $this->assertSame('Aprobado', $p['datos']['estado_al_cerrar']);
        $nuevo = Estiba::crear($v, 'Plan corregido');
        $this->assertNotSame($id, $nuevo);
        $this->assertSame('Borrador', Estiba::obtener($nuevo)['estado']);
        $this->como(1);
        $this->m04();
        $this->expectExceptionMessage('Borrador');
        Visitas::cambiarEstado($v, 'Operando');
    }

    public function test_contenedor_no_va_en_dos_planes_activos(): void
    {
        $id = $this->plan();
        $this->asignar($id, 1, 1, 1, 4, 20);
        $this->como(1);
        $this->m04();
        $v2 = Visitas::guardar(
            null,
            ['buque_id' => '2', 'muelle' => '2', 'eta' => '2026-12-02T08:00', 'etd' => '2026-12-02T20:00', 'descripcion' => 'Otra visita']
        );
        Secuencia::agregar($v2, 4, 'carga', 0);
        $this->como(2);
        $this->m01();
        $p2 = Estiba::crear($v2, 'Plan de otra visita');
        $this->expectExceptionMessage('otro plan de estiba activo');
        Estiba::asignar($p2, 0, 1, 1, 1, 4, 20);
    }

    public function test_api_3d_forma_y_permiso(): void
    {
        $id = $this->plan();
        $this->completo($id);
        $d = Estiba::datos3d($id);
        $this->assertSame(
            ['plan', 'visita', 'buque', 'dimensiones', 'celdas', 'estabilidad', 'aviso', 'referencia', 'comparacion_actual'],
            array_keys($d)
        );
        $this->assertSame(['bahias' => 13, 'filas' => 10, 'niveles' => 8, 'ancho_fila_m' => 2.5], $d['dimensiones']);
        $this->assertCount(4, $d['celdas']);
        $this->assertSame(['bahia', 'fila', 'nivel', 'contenedor_id', 'numero', 'peso_t', 'tipo', 'origen'], array_keys($d['celdas'][0]));
        $this->assertTrue($d['estabilidad']['dentro_limite']);
        ob_start();
        (new Controlador())->api((string) $id);
        $json = json_decode(ob_get_clean(), true);
        $this->assertEquals($d['celdas'], $json['celdas']);
        $this->como(3);
        $this->expectException(ErrorHttp::class);
        Estiba::datos3d($id);
    }

    public function test_rol_sin_permiso_no_crea_y_contexto_incorrecto_falla(): void
    {
        $v = $this->visita();
        Contexto::establecerModulo('m04');
        try {
            Estiba::crear($v, 'Plan');
            $this->fail('Contexto incorrecto');
        } catch (\LogicException) {
        }
        $this->como(3);
        $this->m01();
        $this->expectException(ErrorHttp::class);
        Estiba::crear($v, 'Plan');
    }

    public function test_post_sin_csrf_es_rechazado(): void
    {
        $id = $this->plan();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['revision' => '0'];
        $this->expectException(ErrorHttp::class);
        (new Controlador())->aprobar((string) $id);
    }

    public function test_error_de_auditoria_revierte_la_asignacion(): void
    {
        $id = $this->plan();
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            $this->asignar($id, 1, 1, 1, 4, 20);
            $this->fail('Debió revertir');
        } catch (\PDOException) {
        }
        $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
    }

    public function test_migracion_repetible(): void
    {
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        $this->assertSame(3, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_estatus WHERE modulo='m01'")->fetchColumn());
    }

    public function test_detalle_muestra_plan_visita_y_estabilidad(): void
    {
        $id = $this->plan();
        $this->completo($id);
        ob_start();
        (new Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('BHSU0000004', $html);
        $this->assertStringContainsString('Dentro del límite', $html);
        $this->assertStringContainsString('/api/3d/buque/' . $id, $html);
    }

    public function test_lote_distribuye_carga_equilibrada_y_permite_aprobar(): void
    {
        $id = $this->plan();
        Estiba::asignarVarios($id, 0, ['1', '2', '4', '5'], 20.0);
        $plan = Estiba::obtener($id);
        $this->assertCount(4, $plan['datos']['celdas']);
        $this->assertSame(4, $this->rev($id));
        $this->assertSame(0.0, \App\Modulos\M01Estiba\Reglas::centroTransversal($plan['datos']['celdas'], 10, 2.5));
        $this->assertSame([], Estiba::motivosNoAprobar($plan));
        Estiba::aprobar($id, $this->rev($id));
        $this->assertSame('Aprobado', Estiba::obtener($id)['estado']);
    }

    public function test_lote_superior_respeta_el_soporte(): void
    {
        $id = $this->plan();
        Db::conexion()->exec("UPDATE tbl_2_buques SET eslora=13 WHERE id=1");
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='2' WHERE parametro IN ('filas_por_bahia','niveles_max')");
        Estiba::asignarVarios($id, 0, [1, 2, 4, 5], 20);
        $celdas = Estiba::obtener($id)['datos']['celdas'];
        $this->assertCount(4, $celdas);
        $this->assertSame([1, 1, 2, 2], array_column($celdas, 'nivel'));
        $this->assertSame([], \App\Modulos\M01Estiba\Reglas::contradicciones($celdas));
    }

    public function test_lote_incompleto_revierte_revision_y_auditoria(): void
    {
        $id = $this->plan();
        $antes = Estiba::obtener($id);
        $eventos = (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn();
        try {
            Estiba::asignarVarios($id, 0, [1, 3], 20);
            $this->fail('El contenedor de descarga debe rechazar el lote.');
        } catch (\DomainException) {
            $this->assertSame($antes, Estiba::obtener($id));
            $this->assertSame($eventos, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
        }
    }

    public function test_lote_sin_capacidad_revierte_todas_las_celdas(): void
    {
        $id = $this->plan();
        Db::conexion()->exec('UPDATE tbl_2_buques SET eslora=13 WHERE id=1');
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='2' WHERE parametro='filas_por_bahia'");
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='1' WHERE parametro='niveles_max'");
        try {
            Estiba::asignarVarios($id, 0, [1, 2, 4, 5], 20);
            $this->fail('Faltan celdas para terminar el lote.');
        } catch (\DomainException) {
            $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
            $this->assertSame(0, $this->rev($id));
        }
    }

    public function test_lote_respeta_el_peso_maximo_por_bahia(): void
    {
        $id = $this->plan();
        Db::conexion()->exec('UPDATE tbl_2_buques SET eslora=13 WHERE id=1');
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='30' WHERE parametro='peso_max_bahia_t'");
        try {
            Estiba::asignarVarios($id, 0, [1, 2], 20);
            $this->fail('El lote supera el peso de la única bahía.');
        } catch (\DomainException) {
            $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
        }
    }

    public function test_lote_desbalanceado_no_se_guarda(): void
    {
        $id = $this->plan();
        Db::conexion()->exec("UPDATE tbl_2_m1_config SET valor='0.01' WHERE parametro='desvio_max_centro_m'");
        try {
            Estiba::asignarVarios($id, 0, [1], 20);
            $this->fail('Un lote que termina desequilibrado debe rechazarse.');
        } catch (\DomainException) {
            $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
            $this->assertSame(0, $this->rev($id));
        }
        Estiba::asignarVarios($id, 0, [1, 2], 20);
        $this->assertCount(2, Estiba::obtener($id)['datos']['celdas']);
    }

    public function test_lote_rechaza_entradas_y_pesos_invalidos(): void
    {
        $id = $this->plan();
        foreach ([[], [1, 1], ['1', 1], [0], [[1]], ['1 OR 1=1'], array_fill(0, 201, 1)] as $lote) {
            try {
                Estiba::asignarVarios($id, 0, $lote, 20);
                $this->fail('El lote inválido debe rechazarse.');
            } catch (\InvalidArgumentException) {
                $this->assertSame(0, $this->rev($id));
            }
        }
        foreach ([0.0, -1.0, 100.0, NAN, INF] as $peso) {
            try {
                Estiba::asignarVarios($id, 0, [1], $peso);
                $this->fail('El peso inválido debe rechazarse.');
            } catch (\InvalidArgumentException) {
                $this->assertSame([], Estiba::obtener($id)['datos']['celdas']);
            }
        }
    }

    public function test_lote_rechaza_revision_antigua_y_reenvio(): void
    {
        $id = $this->plan();
        Estiba::asignarVarios($id, 0, [1, 2], 20);
        $antes = Estiba::obtener($id);
        try {
            Estiba::asignarVarios($id, 0, [4, 5], 20);
            $this->fail('La revisión cambió.');
        } catch (\DomainException) {
            $this->assertSame($antes, Estiba::obtener($id));
        }
        try {
            Estiba::asignarVarios($id, 2, [1, 2], 20);
            $this->fail('Los contenedores ya están asignados.');
        } catch (\DomainException) {
            $this->assertSame($antes, Estiba::obtener($id));
        }
    }

    public function test_lote_conserva_el_plan_aprobado(): void
    {
        $id = $this->plan();
        $this->completo($id);
        Estiba::aprobar($id, $this->rev($id));
        $antes = Estiba::obtener($id);
        try {
            Estiba::asignarVarios($id, $this->rev($id), [6], 20);
            $this->fail('Un plan aprobado debe conservarse.');
        } catch (\DomainException) {
            $this->assertSame($antes, Estiba::obtener($id));
        }
    }

    public function test_lote_exige_permiso_de_estiba(): void
    {
        $id = $this->plan();
        $this->como(3);
        $this->expectException(ErrorHttp::class);
        Estiba::asignarVarios($id, 0, [1, 2], 20);
    }

    public function test_controlador_lote_estiba_exige_csrf(): void
    {
        $id = $this->plan();
        $_POST = ['revision' => '0', 'contenedores' => ['1', '2'], 'peso_t' => '20'];
        $this->expectException(ErrorHttp::class);
        (new Controlador())->asignarVarios((string) $id);
    }

    public function test_controlador_muestra_lote_y_redirige_al_guardar(): void
    {
        $id = $this->plan();
        ob_start();
        (new Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('/m01/' . $id . '/asignar-varios', $html);
        $this->assertStringContainsString('name="contenedores[]" multiple', $html);
        $_COOKIE['tpbs_csrf'] = str_repeat('b', 64);
        $_POST = ['revision' => '0', 'contenedores' => ['1', '2', '4', '5'], 'peso_t' => '20', '_csrf' => str_repeat('b', 64)];
        (new Controlador())->asignarVarios((string) $id);
        $this->assertSame(303, http_response_code());
        $this->assertCount(4, Estiba::obtener($id)['datos']['celdas']);
    }

}
