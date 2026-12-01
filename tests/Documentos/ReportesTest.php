<?php

namespace Tests\Documentos;

use App\Modulos\M17Reportes\Modelo as Reportes;
use App\Modulos\M17Reportes\{Fuentes, Pdf};
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, Migrador, Roles};
use PHPUnit\Framework\TestCase;
class ReportesTest extends TestCase
{
    private static string $claves;
    private static string $archivos;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_pdf_keys_' . uniqid();
        mkdir(self::$claves);
        Claves::crear(self::$claves);
        self::$archivos = sys_get_temp_dir() . '/tpbs_pdf_files_' . uniqid();
        mkdir(self::$archivos);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$claves);
        foreach (glob(self::$archivos . '/*') as $f) {
            unlink($f);
        }
        rmdir(self::$archivos);
    }

    protected function setUp(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        $_COOKIE = [];
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => [
                'jwt_privada' => self::$claves . '/jwt_privada.pem',
                'jwt_publica' => self::$claves . '/jwt_publica.pem',
                'hmac' => self::$claves . '/hmac.key',
            ],
            'reportes' => ['ruta' => self::$archivos],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','pdf@tpbs.test','x',1)");
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        Contexto::establecerModulo('m17');
    }

    protected function tearDown(): void
    {
        Db::reiniciar();
        Auth::reiniciar();
        Csrf::reiniciar();
        Contexto::reiniciar();
        Config::establecer([]);
        $_COOKIE = [];
    }

    public function test_pdf_firmado_se_verifica_y_un_byte_alterado_se_rechaza(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(1,'BHSU0000001',20)");
        $p->exec("INSERT INTO tbl_2_m5_base(id,codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(1,'GATE-1','Entrada',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"entrada\",\"placa\":\"ABC-123\",\"fecha_hora\":\"2026-11-10T10:00:00-05:00\"}')");
        $p->exec("INSERT INTO rel_2_m5_entidad(m5_id,usuario_id) VALUES(1,1)");
        $id = Reportes::generar(7);
        $f = Reportes::obtener($id);
        $ruta = Reportes::archivo($id);
        $this->assertSame('Generado', $f['estado']);
        $this->assertSame(1, $f['datos']['filas']);
        $this->assertStringStartsWith('%PDF-', file_get_contents($ruta));
        $this->assertSame('Auténtico', Reportes::verificar($ruta));
        $alterado = self::$archivos . '/alterado.pdf';
        $bytes = file_get_contents($ruta);
        $bytes[100] = $bytes[100] === 'X' ? 'Y' : 'X';
        file_put_contents($alterado, $bytes);
        $this->assertSame('Alterado', Reportes::verificar($alterado));
        unlink($alterado);
    }

    private function como(int $rol, int $id): void
    {
        Db::conexion()->prepare("INSERT OR IGNORE INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(?,?,?,'x',?)")->execute([$id, 'Usuario ' . $id, 'u' . $id . '@tpbs.test', $rol]);
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => $id]);
        Auth::reiniciar();
    }

    private function tabla(array $informe, int $i = 0): array
    {
        return $informe['tablas'][$i]['filas'];
    }

    private function resumen(array $informe): array
    {
        return array_column($informe['resumen'], 1, 0);
    }

    public function test_filtro_gate_usa_dias_completos_de_lima_antes_del_limite(): void
    {
        $this->pasosGate(4);
        $p = Db::conexion();
        $s = $p->prepare('UPDATE tbl_2_m5_base SET datos_json=? WHERE id=?');
        foreach ([1 => '2026-11-10T04:59:59Z', 2 => '2026-11-10T05:00:00Z', 3 => '2026-11-11T04:59:59Z', 4 => '2026-11-11T05:00:00Z'] as $id => $fecha) {
            $s->execute([json_encode(['tipo' => 'entrada', 'fecha_hora' => $fecha]), $id]);
        }
        $f = ['desde' => '2026-11-10', 'hasta' => '2026-11-10'];
        $i = Fuentes::informe(7, 1, $f);
        $this->assertSame(['disponibles' => 2, 'incluidos' => 1, 'omitidos' => 1], $i['alcance']);
        $this->assertSame('GATE-3', $this->tabla($i)[0][0]);
        $id = Reportes::generar(7, $f);
        $this->assertSame($f + ['visita_id' => null], Reportes::obtener($id)['datos']['filtros']);
        $this->assertSame('Auténtico', Reportes::verificar(Reportes::archivo($id)));
    }

    public function test_exportacion_completa_no_aplica_limite_pdf_y_neutraliza_formulas(): void
    {
        $this->pasosGate(3);
        Db::conexion()->exec("UPDATE tbl_2_m17_config SET valor='1' WHERE parametro='max_filas'");
        Db::conexion()->exec("UPDATE tbl_2_m5_base SET codigo='=HYPERLINK(1)' WHERE id=1");
        $f = Reportes::exportar(7);
        $contenido = stream_get_contents($f);
        fclose($f);
        $this->assertStringContainsString('GATE-2', $contenido);
        $this->assertStringContainsString('GATE-3', $contenido);
        $this->assertStringContainsString("'=HYPERLINK(1)", $contenido);
        $this->assertStringNotContainsString('Selección parcial', $contenido);
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_m17_base')->fetchColumn());
        $this->assertSame(1, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='exportar_csv'")->fetchColumn());
        $this->assertStringNotContainsString('\r\n', $contenido);
    }

    public function test_exportacion_y_filtros_no_amplian_permisos_de_gerencia(): void
    {
        $this->como(11, 2);
        $f = Reportes::exportar(8);
        $this->assertIsResource($f);
        fclose($f);
        $this->expectException(\App\Nucleo\ErrorHttp::class);
        Reportes::exportar(10);
    }

    public function test_permanencia_y_productividad_usan_la_tabla_de_movimientos(): void
    {
        Db::conexion()->exec('DROP TABLE tbl_2_m2_base');
        $archivo = Reportes::exportar(2);
        $this->assertIsResource($archivo);
        fclose($archivo);
        Db::conexion()->exec('DROP TABLE tbl_2_movimientos');
        foreach ([2, 5] as $tipo) {
            try {
                Reportes::exportar($tipo);
                $this->fail('El reporte necesita la tabla de movimientos.');
            } catch (\DomainException $error) {
                $this->assertStringContainsString('tabla de origen', $error->getMessage());
            }
        }
    }

    public function test_las_diez_fuentes_exportan_csv_y_sus_filas_conservan_columnas(): void
    {
        foreach (range(1, 10) as $tipo) {
            $f = Reportes::exportar($tipo);
            $cab = fgetcsv($f, 0, ',', '"', '');
            $this->assertIsArray($cab);
            $ancho = count($cab);
            $filas = 0;
            while (($fila = fgetcsv($f, 0, ',', '"', '')) !== false) {
                $this->assertCount($ancho, $fila);
                $filas++;
            }
            fclose($f);
            $this->assertGreaterThan(0, $filas);
        }
    }

    public function test_filtro_no_inventa_fecha_para_lecturas_sin_momento(): void
    {
        $f = new \App\Modulos\M17Reportes\Filtro(['desde' => '2026-11-11']);
        $this->assertFalse($f->aceptaFecha(''));
        $this->assertFalse($f->aceptaFecha('fecha-invalida'));
    }

    public function test_filtros_invalidos_no_crean_documentos(): void
    {
        foreach ([
            ['desde' => '2026-02-30'],
            ['desde' => '2026-11-11', 'hasta' => '2026-11-10'],
            ['visita_id' => '1'],
            ['desde' => []],
            ['visita_id' => '1 OR 1=1'],
        ] as $f) {
            try {
                Reportes::generar(7, $f);
                $this->fail('Debió rechazar un filtro inválido');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_m17_base')->fetchColumn());
    }

    public function test_temperaturas_filtra_lecturas_y_no_la_fecha_de_conexion(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(1,'BHSU0000001',20,1)");
        $d = [
            'toma' => 1,
            'temp_objetivo' => 4,
            'conectado_en' => '2026-11-01T08:00:00-05:00',
            'lecturas' => [['fecha_hora' => '2026-11-09T12:00:00-05:00', 'temp' => 4], ['fecha_hora' => '2026-11-10T12:00:00-05:00', 'temp' => 7]],
        ];
        $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('REE-1','R',(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Conectado'),1,?)")->execute([json_encode($d)]);
        $i = Fuentes::informe(4, 200, ['desde' => '2026-11-10', 'hasta' => '2026-11-10']);
        $this->assertCount(1, $this->tabla($i));
        $this->assertSame('7,00 °C', $this->tabla($i)[0][5]);
        $this->assertSame('1', $this->resumen($i)['Lecturas registradas']);
    }

    public function test_pbip_filtra_por_visita_y_por_fecha_en_conjunto(): void
    {
        $p = Db::conexion();
        $s = $p->prepare("INSERT INTO tbl_2_m13_base(codigo,descripcion,estatus_id,datos_json,created_at) VALUES(?,'Control',(SELECT id FROM tbl_2_estatus WHERE modulo='m13' AND nombre='Cerrado'),?,'2026-11-10 15:00:00')");
        foreach ([1, 2] as $v) {
            $s->execute(['PBIP-' . $v, json_encode(['visita_id' => $v, 'tipo' => 'control', 'nivel_proteccion' => 1])]);
        }
        $i = Fuentes::informe(6, null, ['desde' => '2026-11-10', 'hasta' => '2026-11-10', 'visita_id' => '2']);
        $this->assertSame('PBIP-2', $this->tabla($i)[0][0]);
        $this->assertSame(1, $i['registros']);
    }

    public function test_productividad_no_mezcla_visitas_sin_intervalo_con_horas_calculables(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(2,'BHSU0000002',20)");
        $p->exec("INSERT INTO tbl_2_m3_base(id,codigo,descripcion,estatus_id,datos_json) VALUES(1,'STS-01','Grúa',(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre='Operativa'),'{}')");
        $ins = $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(2,'m04','buque_descarga',?)");
        // Tres visitas distintas, incluso si ya no se encuentra su cabecera.
        foreach ([[9, '08:00:00'], [9, '08:15:00'], [10, '09:00:00'], [11, '10:00:00'], [11, '10:00:00']] as [$v, $h]) {
            $ins->execute([json_encode(['visita_id' => $v, 'presencia_version' => 1, 'maquina_id' => 1, 'fecha_real' => "2026-11-10T{$h}-05:00"])]);
        }
        $i = Fuentes::informe(5, 200);
        $this->assertCount(3, $this->tabla($i));
        $this->assertSame(['STS-01', '2', '0,25', '8,00 mov/h'], $this->tabla($i, 1)[0]);
        $this->assertSame('3', $this->resumen($i)['Maniobras sin intervalo calculable']);
        $this->assertSame('2', $this->resumen($i)['Visitas-grúa sin intervalo calculable']);
    }

    public function test_productividad_conserva_segundos_antes_de_calcular_el_cociente(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(2,'BHSU0000002',20)");
        $p->exec("INSERT INTO tbl_2_m3_base(id,codigo,descripcion,estatus_id,datos_json) VALUES(1,'STS-01','Grúa',(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre='Operativa'),'{}')");
        $ins = $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(2,'m04','buque_descarga',?)");
        foreach (['00', '01'] as $s) {
            $ins->execute([json_encode(['visita_id' => 9, 'presencia_version' => 1, 'maquina_id' => 1, 'fecha_real' => "2026-11-10T08:00:{$s}-05:00"])]);
        }
        $this->assertSame('7 200,00 mov/h', $this->tabla(Fuentes::informe(5, 200), 1)[0][3]);
    }

    private function pasosGate(int $cantidad): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(1,'BHSU0000001',20)");
        $s = $p->prepare("INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,'Paso',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"entrada\"}')");
        foreach (range(1, $cantidad) as $n) {
            $s->execute(['GATE-' . $n]);
        }
    }

    public function test_limite_declara_seleccion_parcial_y_la_conserva_en_el_reporte_firmado(): void
    {
        $this->pasosGate(3);
        $i = Fuentes::informe(7, 2);
        $this->assertSame(['disponibles' => 3, 'incluidos' => 2, 'omitidos' => 1], $i['alcance']);
        $this->assertSame(['GATE-3', 'GATE-2'], array_column($this->tabla($i), 0));
        $this->assertStringContainsString('Selección parcial', implode(' ', $i['notas']));
        $this->assertStringContainsString('Selección parcial', Pdf::html(7, 'PDF-X', $i, '2026-11-11'));
        Db::conexion()->exec("UPDATE tbl_2_m17_config SET valor='2' WHERE parametro='max_filas'");
        $id = Reportes::generar(7);
        $d = Reportes::obtener($id)['datos'];
        $this->assertSame($i['alcance'], $d['alcance']);
        $this->assertSame($i['notas'], $d['notas']);
        $this->assertSame('Auténtico', Reportes::verificar(Reportes::archivo($id)));
    }

    public function test_llegar_exactamente_al_limite_no_declara_omisiones(): void
    {
        $this->pasosGate(2);
        $i = Fuentes::informe(7, 2);
        $this->assertSame(['disponibles' => 2, 'incluidos' => 2, 'omitidos' => 0], $i['alcance']);
        $this->assertStringNotContainsString('Selección parcial', implode(' ', $i['notas']));
        $this->assertSame(0, $i['tablas'][0]['alcance']['omitidas']);
    }

    public function test_limite_de_lecturas_advierte_recorte_aunque_incluya_todas_las_conexiones(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(1,'BHSU0000001',20,1)");
        $d = [
            'toma' => 1,
            'temp_objetivo' => 4,
            'lecturas' => array_map(fn($h) => ['fecha_hora' => "2026-11-10T{$h}:00:00-05:00", 'temp' => 4], [10, 11, 12]),
        ];
        $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('REE-1','R',(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Conectado'),1,?)")->execute([json_encode($d)]);
        $i = Fuentes::informe(4, 2);
        $t = $i['tablas'][0];
        $this->assertSame(0, $i['alcance']['omitidos']);
        $this->assertCount(2, $t['filas']);
        $this->assertSame(['disponibles' => 3, 'incluidas' => 2, 'omitidas' => 1], $t['alcance']);
        $this->assertSame('3', $this->resumen($i)['Lecturas registradas']);
        $this->assertStringContainsString('1 filas omitidas', Pdf::html(4, 'PDF-X', $i, '2026-11-11'));
    }

    public function test_consume_separando_cobertura_completa_parcial_y_abierta(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(1,'BHSU0000001',20,1)");
        $s = $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,'R',(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre=?),1,?)");
        foreach (['completa', 'parcial', 'en_curso', 'sin_medicion'] as $n => $estado) {
            $inicio = '2026-11-10T08:00:00-05:00';
            $fin = '2026-11-10T12:00:00-05:00';
            $d = [
                'toma' => $n + 1,
                'conectado_en' => $inicio,
                'desconectado_en' => $estado === 'en_curso' ? null : $fin,
                'medidor' => $estado === 'sin_medicion' ? [] : [
                    ['fecha_hora' => $inicio, 'momento' => $estado === 'parcial' ? 'lectura' : 'conexion', 'kwh' => 100],
                    ['fecha_hora' => $fin, 'momento' => $estado === 'completa' ? 'desconexion' : 'lectura', 'kwh' => 110 + $n],
                ],
            ];
            $s->execute(['REE-' . $n, $estado === 'en_curso' ? 'Conectado' : 'Desconectado', json_encode($d)]);
        }
        $i = Fuentes::informe(10, 200);
        $r = $this->resumen($i);
        $this->assertSame(['Sin medición', 'En curso', 'Parcial', 'Completa'], array_column($this->tabla($i), 9));
        $this->assertSame('10,000 kWh', $r['Consumo completo']);
        $this->assertSame('11,000 kWh', $r['Consumo parcial (cerradas)']);
        $this->assertSame('12,000 kWh', $r['Consumo en curso']);
    }

    public function test_estiba_genera_pdf_con_la_fuente_m01(): void
    {
        $id = Reportes::generar(1);
        $this->assertSame('m01', Reportes::obtener($id)['datos']['modulo_origen']);
        $this->assertSame('Auténtico', Reportes::verificar(Reportes::archivo($id)));
    }

    public function test_las_diez_fuentes_generan_pdf_aun_sin_datos(): void
    {
        foreach (range(1, 10) as $tipo) {
            $id = Reportes::generar($tipo);
            $d = Reportes::obtener($id)['datos'];
            $this->assertSame($tipo, $d['tipo']);
            $this->assertSame(['disponibles' => 0, 'incluidos' => 0, 'omitidos' => 0], $d['alcance']);
            $this->assertSame('Auténtico', Reportes::verificar(Reportes::archivo($id)));
        }
    }

    public function test_consulta_y_descarga_exigen_permiso_del_modulo_de_origen(): void
    {
        // Administración genera un Reefer (m06) y un tasas (m09); Gerencia solo ve m09.
        $p = Db::conexion();
        $reefer = Reportes::generar(4);
        $tasas = Reportes::generar(8);
        $this->como(11, 2);
        $this->assertSame([$tasas], array_column(Reportes::listar(), 'id'));
        $this->assertSame('m09', Reportes::obtener($tasas)['datos']['modulo_origen']);
        $this->assertSame([], Reportes::tiposGenerables(), "Gerencia consulta pero no genera");
        foreach ([fn() => Reportes::obtener($reefer), fn() => Reportes::archivo($reefer)] as $intento) {
            try {
                $intento();
                $this->fail('Debió responder 403');
            } catch (\App\Nucleo\ErrorHttp $e) {
                $this->assertSame(403, $e->codigo);
            }
        }
        $this->como(6, 3);
        Contexto::establecerModulo('m17');
        // Técnico Reefer no tiene m17: no ve ningún reporte aunque tenga m06.
        try {
            Reportes::listar();
            $this->fail('Debió responder 403');
        } catch (\App\Nucleo\ErrorHttp) {
        }
        $p->exec("INSERT OR IGNORE INTO tbl_2_permisos(rol_id,modulo,puede_ver,puede_crear,puede_editar,puede_borrar) VALUES(6,'m17',1,0,0,0)");
        $this->assertSame([$reefer], array_column(Reportes::listar(), 'id'));
        $this->assertSame([], Reportes::tiposGenerables());
        $this->expectException(\App\Nucleo\ErrorHttp::class);
        Reportes::obtener($tasas);
    }

    public function test_descarga_por_http_rechaza_rol_sin_fuente(): void
    {
        $id = Reportes::generar(4);
        $this->como(11, 2);
        $this->expectException(\App\Nucleo\ErrorHttp::class);
        (new \App\Modulos\M17Reportes\Controlador())->descargar((string) $id);
    }

    public function test_pbip_muestra_el_nivel_de_proteccion(): void
    {
        $p = Db::conexion();
        $st = "(SELECT id FROM tbl_2_estatus WHERE modulo='m13' AND nombre='Cerrado')";
        $p->exec("INSERT INTO tbl_2_m13_base(codigo,descripcion,estatus_id,datos_json) VALUES('PBIP-1','Control',{$st},'{\"tipo\":\"control\",\"visita_id\":null,\"nivel_proteccion\":2,\"descripcion\":\"Ronda\",\"resultado\":\"aprobado\"}'),('PBIP-2','Incidente',{$st},'{\"tipo\":\"incidente\",\"visita_id\":null,\"nivel_proteccion\":3,\"descripcion\":\"Acceso\",\"resultado\":null}')");
        $i = Fuentes::informe(6, 200);
        $filas = $this->tabla($i);
        $this->assertSame('Nivel 3', $filas[0][3]);
        $this->assertSame('Nivel 2', $filas[1][3]);
        $this->assertSame('1', $this->resumen($i)['Incidentes']);
        $this->assertStringContainsString('Nivel 2', Pdf::html(6, 'PDF-X', $i, '2026-11-11'));
    }

    public function test_reefer_desarrolla_el_historico_con_fechas_y_temperaturas(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(5,'BHSU0000005',40,1)");
        $d = [
            'toma' => 7,
            'temp_objetivo' => -18,
            'lecturas' => [
                ['fecha_hora' => '2026-11-10T08:00:00-05:00', 'temp' => -18.5],
                ['fecha_hora' => '2026-11-10T12:00:00-05:00', 'temp' => -15.2],
            ],
            'alarma' => true,
            'conectado_en' => '2026-11-10T07:00:00-05:00',
            'desconectado_en' => null,
        ];
        $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('REE-1','Reefer',(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Conectado'),5,?)")->execute([json_encode($d)]);
        $i = Fuentes::informe(4, 200);
        $f = $this->tabla($i);
        $this->assertCount(2, $f);
        $this->assertSame('2026-11-10T12:00:00-05:00', $f[1][4]);
        $this->assertSame('-15,20 °C', $f[1][5]);
        $this->assertSame('+2,80 °C', $f[1][6]);
        $this->assertSame('Fuera de margen', $f[1][7]);
        $this->assertSame('Normal', $f[0][7]);
        $this->assertSame('1', $this->resumen($i)['Lecturas fuera de margen']);
    }

    public function test_permanencia_mide_solo_el_tiempo_en_posiciones_de_patio(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(2,'BHSU0000002',20),(3,'BHSU0000003',20)");
        $ins = $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json,created_at) VALUES(?,?,?,?,?)");
        $pos = ['bloque' => 'A', 'fila' => 1, 'columna' => 1, 'altura' => 1];
        // Gate no cuenta; patio: 10:00 asignado, 16:00 movido, 22:00 liberado = 12 h.
        $ins->execute([2, 'm05', 'gate_entrada', '{}', '2026-11-01 08:00:00']);
        $ins->execute([2, 'm02', 'patio_asignado', json_encode($pos), '2026-11-01 10:00:00']);
        $ins->execute([
            2,
            'm02',
            'patio_movido',
            json_encode(['destino' => ['bloque' => 'B', 'fila' => 2, 'columna' => 3, 'altura' => 1]]),
            '2026-11-01 16:00:00',
        ]);
        $ins->execute([2, 'm02', 'patio_liberado', json_encode($pos), '2026-11-01 22:00:00']);
        $ins->execute([3, 'm02', 'patio_asignado', json_encode($pos), '2026-11-02 00:00:00']);
        $ahora = (new \DateTimeImmutable('2026-11-02 06:00:00', new \DateTimeZone('UTC')))->getTimestamp();
        $i = Fuentes::permanenciaPatio(200, $ahora);
        $f = $this->tabla($i);
        $r = $this->resumen($i);
        $this->assertSame('12,00 h', $r['Permanencia media (cerradas)']);
        $this->assertSame('1', $r['Contenedores en patio ahora']);
        $this->assertSame(['BHSU0000003', 'A-01-01-1', 'A-01-01-1', '2026-11-01 19:00', 'En patio', '0', '6,00', '0,25'], $f[0]);
        $this->assertSame('B-02-03-1', $f[1][2]);
        $this->assertSame('1', $f[1][5]);
        $limitado = Fuentes::permanenciaPatio(1, $ahora);
        $this->assertSame(['disponibles' => 2, 'incluidos' => 2, 'omitidos' => 0], $limitado['alcance']);
        $this->assertSame(['disponibles' => 2, 'incluidas' => 1, 'omitidas' => 1], $limitado['tablas'][0]['alcance']);
        $this->assertSame('12,00 h', $this->resumen($limitado)['Permanencia media (cerradas)']);
    }

    public function test_productividad_por_hora_grua(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(2,'BHSU0000002',20)");
        $p->exec("INSERT INTO tbl_2_m3_base(id,codigo,descripcion,estatus_id,datos_json) VALUES(1,'STS-01','Grúa',(SELECT id FROM tbl_2_estatus WHERE modulo='m03' AND nombre='Operativa'),'{\"tipo\":\"STS\",\"numero\":1,\"horas_uso\":0,\"posicion\":{\"x\":0,\"z\":0}}')");
        $ins = $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(2,'m04','buque_descarga',?)");
        // 5 movimientos entre 08:00 y 08:15 → 0,25 h → 20 mov/h; uno sin grúa.
        foreach (['08:00', '08:03', '08:07', '08:12', '08:15'] as $h) {
            $ins->execute([json_encode(['visita_id' => 9, 'presencia_version' => 1, 'maquina_id' => 1, 'fecha_real' => "2026-11-10T{$h}:00-05:00"])]);
        }
        $ins->execute([json_encode(['visita_id' => 9, 'presencia_version' => 1, 'fecha_real' => '2026-11-10T09:00:00-05:00'])]);
        $i = Fuentes::informe(5, 200);
        $f = $this->tabla($i);
        $this->assertSame('5', $f[0][2]);
        $this->assertSame('0,25', $f[0][5]);
        $this->assertSame('20,00 mov/h', $f[0][6]);
        $this->assertSame('1', $this->resumen($i)['Maniobras sin grúa registrada']);
        $this->assertSame(['STS-01', '5', '0,25', '20,00 mov/h'], $this->tabla($i, 1)[0]);
    }

    public function test_consumo_reefer_en_kwh_desde_el_medidor(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(5,'BHSU0000005',40,1),(6,'BHSU0000006',40,1)");
        $ins = $p->prepare("INSERT INTO tbl_2_m6_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m06' AND nombre='Desconectado'),?,?)");
        $ins->execute([
            'REE-1',
            'R',
            5,
            json_encode([
                'toma' => 1,
                'temp_objetivo' => -18,
                'lecturas' => [],
                'conectado_en' => '2026-11-10T08:00:00-05:00',
                'desconectado_en' => '2026-11-10T20:00:00-05:00',
                'medidor' => [
                    ['fecha_hora' => '2026-11-10T08:00:00-05:00', 'kwh' => 1000.5, 'momento' => 'conexion'],
                    ['fecha_hora' => '2026-11-10T20:00:00-05:00', 'kwh' => 1042.75, 'momento' => 'desconexion'],
                ],
            ]),
        ]);
        $ins->execute([
            'REE-2',
            'R',
            6,
            json_encode([
                'toma' => 2,
                'temp_objetivo' => 4,
                'lecturas' => [],
                'conectado_en' => '2026-11-10T08:00:00-05:00',
                'desconectado_en' => '2026-11-10T09:00:00-05:00',
            ]),
        ]);
        $i = Fuentes::informe(10, 200);
        $f = $this->tabla($i);
        $r = $this->resumen($i);
        $this->assertSame('Sin medición', $f[0][8]);
        $this->assertSame('42,250 kWh', $f[1][8]);
        $this->assertSame('12,00', $f[1][5]);
        $this->assertSame('42,250 kWh', $r['Consumo completo']);
        $this->assertSame('1', $r['Medición completa']);
    }

    public function test_liquidacion_detalla_todas_las_partidas_m09(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'N1','Naviera')");
        $d = [
            'visita_id' => 1,
            'conceptos' => [
                [
                    'concepto' => 'Muellaje',
                    'cantidad' => 1800,
                    'unidad' => 'metro-hora',
                    'tarifa_centavos' => 120,
                    'subtotal_centavos' => 216000,
                ],
                ['concepto' => 'Practicaje', 'cantidad' => 1, 'unidad' => 'servicio', 'tarifa_centavos' => 45000, 'subtotal_centavos' => 45000],
            ],
            'total_centavos' => 261000,
            'moneda' => 'USD',
            'ata' => 'x',
            'atd' => 'y',
        ];
        $p->prepare("INSERT INTO tbl_2_m9_base(codigo,descripcion,estatus_id,naviera_id,datos_json) VALUES('TAS-1','L',(SELECT id FROM tbl_2_estatus WHERE modulo='m09' AND nombre='Emitida'),1,?)")->execute([json_encode($d)]);
        $i = Fuentes::informe(8, 200);
        $this->assertSame('USD 2610.00', $this->resumen($i)['Importe vigente (sin anuladas)']);
        $this->assertSame(['Muellaje', 'Practicaje'], array_column($this->tabla($i, 1), 1));
        $limitado = Fuentes::informe(8, 1);
        $this->assertCount(1, $this->tabla($limitado, 1));
        $this->assertSame(['disponibles' => 2, 'incluidas' => 1, 'omitidas' => 1], $limitado['tablas'][1]['alcance']);
        $this->assertSame('USD 2610.00', $this->resumen($limitado)['Importe vigente (sin anuladas)']);
    }

    public function test_detalle_reporte_se_muestra(): void
    {
        $id = Reportes::generar(7);
        $html = $this->htmlDetalle(new \App\Modulos\M17Reportes\Controlador(), $id);
        $this->assertStringContainsString(e(Reportes::obtener($id)['codigo']), $html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
