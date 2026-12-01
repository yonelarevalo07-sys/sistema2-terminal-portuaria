<?php

namespace Tests\Operaciones;

use App\Modulos\M05Gate\{Modelo as Gate, VerificadorSalida, ControlesSalida};
use App\Modulos\M02Patio\Modelo as Patio;
use App\Nucleo\{Auth, Claves, Config, Contexto, Csrf, Db, ErrorHttp, Migrador, Roles};
use PHPUnit\Framework\TestCase;
class GatePatioTest extends TestCase
{
    private static string $claves;

    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_operaciones_' . uniqid();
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
        http_response_code(200);
        Config::establecer([
            'entorno' => 'desarrollo',
            'db' => ['ruta' => ':memory:'],
            'claves' => ['jwt_privada' => self::$claves . '/jwt_privada.pem', 'jwt_publica' => self::$claves . '/jwt_publica.pem'],
        ]);
        Migrador::ejecutar(__DIR__ . '/../../database/migraciones');
        Roles::sembrar();
        $p = Db::conexion();
        $p->prepare('INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id) VALUES (1,?,?,?,1)')->execute(['Admin', 'test@tpbs.test', 'no-usado']);
        foreach ([1, 2, 3] as $n) {
            $p->prepare('INSERT INTO tbl_2_contenedores (id,numero,tamano,tipo) VALUES (?,?,20,?)')->execute([$n, 'BHSU' . sprintf('%07d', $n), 'Dry']);
        }
        $s = $p->prepare('INSERT INTO tbl_2_m2_base (codigo,descripcion,estatus_id,datos_json) VALUES (?,?,(SELECT id FROM tbl_2_estatus WHERE modulo=? AND nombre=?),?)');
        foreach ([[1, 1], [1, 2], [1, 3], [2, 1], [2, 2], [3, 1]] as [$col, $altura]) {
            $s->execute([
                sprintf('A-01-%02d-%d', $col, $altura),
                'Posición de prueba',
                'm02',
                'Libre',
                json_encode(['bloque' => 'A', 'fila' => 1, 'columna' => $col, 'altura' => $altura]),
            ]);
        }
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id' => 1]);
        Contexto::establecerModulo('m05');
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

    private function gate(bool $autoriza = true, string $hora = '10:00'): Gate
    {
        $v = $autoriza ? new class implements VerificadorSalida
        {
            public function motivosBloqueo(int $id): array
            {
                return [];
            }

            public function registrarSalida(int $contenedorId, string $entradaId, int $salidaId): void
            {
            }
        } : new ControlesSalida();
        return new Gate($v, fn() => new \DateTimeImmutable('2026-11-10 ' . $hora . ':00', new \DateTimeZone('America/Lima')));
    }

    private function datos(int $contenedor = 1, string $tipo = 'entrada'): array
    {
        return [
            'contenedor_id' => (string) $contenedor,
            'tipo' => $tipo,
            'placa' => 'ABC-123',
            'carril' => '1',
            'chofer' => 'Conductor de prueba',
        ];
    }

    private function entrar(int $id = 1): int
    {
        Contexto::establecerModulo('m05');
        return $this->gate()->registrar($this->datos($id));
    }

    private function patio(): void
    {
        Contexto::establecerModulo('m02');
    }

    public function test_entrada_registra_movimiento_auditoria_y_responsable(): void
    {
        $id = $this->entrar();
        $this->assertTrue(Gate::estaDentro(1));
        $this->assertSame('entrada', $this->gate()->obtener($id)['datos']['tipo']);
        $this->assertSame('gate_entrada', Db::conexion()->query('SELECT tipo_evento FROM tbl_2_movimientos')->fetchColumn());
        $this->assertSame(1, (int) Db::conexion()->query('SELECT usuario_id FROM rel_2_m5_entidad')->fetchColumn());
        $this->assertSame('crear_gate', Db::conexion()->query('SELECT accion FROM tbl_2_auditoria')->fetchColumn());
    }

    public function test_no_acepta_segunda_entrada(): void
    {
        $this->entrar();
        $this->expectException(\DomainException::class);
        $this->entrar();
    }

    public function test_no_sale_sin_entrada(): void
    {
        $this->expectException(\DomainException::class);
        $this->gate()->registrar($this->datos(1, 'salida'));
    }

    public function test_salida_con_controles_validos_y_reingreso(): void
    {
        $this->entrar();
        $this->gate()->registrar($this->datos(1, 'salida'));
        $this->assertFalse(Gate::estaDentro(1));
        $this->entrar();
        $this->assertTrue(Gate::estaDentro(1));
    }

    public function test_salida_bloqueada_si_faltan_eir_y_precinto(): void
    {
        $this->entrar();
        try {
            $this->gate(false)->registrar($this->datos(1, 'salida'));
            $this->fail('No debe salir sin comprobaciones');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('EIR', $e->getMessage());
        }
        $this->assertTrue(Gate::estaDentro(1));
        $this->assertSame(1, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_m5_base')->fetchColumn());
    }

    public function test_horario_se_toma_del_servidor_y_no_del_formulario(): void
    {
        $this->expectException(\DomainException::class);
        $this->gate(true, '23:00')->registrar($this->datos() + ['fecha_hora' => '2026-11-10T10:00:00-05:00']);
    }

    public function test_limites_horario(): void
    {
        $this->gate(true, '06:00')->registrar($this->datos());
        $this->assertTrue(Gate::estaDentro(1));
        $this->expectException(\DomainException::class);
        $this->gate(true, '22:00')->registrar($this->datos(2));
    }

    public function test_contador_y_busqueda_no_aceptan_inyeccion(): void
    {
        $this->entrar();
        $this->assertCount(0, $this->gate()->listar("' OR 1=1 --", 1));
        $this->assertSame(1, $this->gate()->resumen()['dentro']);
    }

    public function test_anular_ultima_entrada_revierte_presencia_sin_borrar_historial(): void
    {
        $id = $this->entrar();
        $this->gate()->anular($id, 'Error de registro de la demo');
        $this->assertFalse(Gate::estaDentro(1));
        $this->assertSame('Anulado', $this->gate()->obtener($id)['estado']);
        $this->assertSame(2, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_no_anula_un_paso_anterior_a_otro(): void
    {
        $id = $this->entrar();
        $this->gate()->registrar($this->datos(1, 'salida'));
        $this->expectException(\DomainException::class);
        $this->gate()->anular($id, 'Corrección');
    }

    public function test_rol_facturacion_no_puede_registrar_gate(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=8 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        $this->entrar();
    }

    public function test_fallo_auditoria_revierte_gate_y_movimientos(): void
    {
        Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try {
            $this->entrar();
            $this->fail('Debió revertirse');
        } catch (\PDOException) {
        }
        $this->assertFalse(Gate::estaDentro(1));
        $this->assertSame(0, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_asigna_posicion_y_registra_historial(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        $fila = Patio::obtener(1);
        $this->assertSame(1, (int) $fila['contenedor_id']);
        $this->assertSame('Ocupada', $fila['estado']);
        $api = Patio::posicionesOcupadas();
        $this->assertCount(1, $api);
        $this->assertSame('A', $api[0]['bloque']);
        $this->assertSame('normal', $api[0]['tipo']);
    }

    public function test_no_ubica_contenedor_fuera_de_terminal(): void
    {
        $this->patio();
        $this->expectException(\DomainException::class);
        Patio::asignar(1, 1);
    }

    public function test_no_ocupa_dos_posiciones_con_un_contenedor(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        $this->expectException(\DomainException::class);
        Patio::asignar(4, 1);
    }

    public function test_no_ocupa_posicion_ya_ocupada(): void
    {
        $this->entrar();
        $this->entrar(2);
        $this->patio();
        Patio::asignar(1, 1);
        $this->expectException(\DomainException::class);
        Patio::asignar(1, 2);
    }

    public function test_no_apila_sin_soporte(): void
    {
        $this->entrar();
        $this->patio();
        $this->expectException(\DomainException::class);
        Patio::asignar(2, 1);
    }

    public function test_apila_sobre_contenedor_y_no_retira_la_base(): void
    {
        $this->entrar();
        $this->entrar(2);
        $this->patio();
        Patio::asignar(1, 1);
        Patio::asignar(2, 2);
        $this->expectException(\DomainException::class);
        Patio::liberar(1);
    }

    public function test_mueve_contenedor_y_libera_origen(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        Patio::mover(1, 4);
        $this->assertNull(Patio::obtener(1)['contenedor_id']);
        $this->assertSame(1, (int) Patio::obtener(4)['contenedor_id']);
        $this->assertSame('patio_movido', Db::conexion()->query('SELECT tipo_evento FROM tbl_2_movimientos ORDER BY id DESC LIMIT 1')->fetchColumn());
    }

    public function test_mover_a_destino_ocupado_no_pierde_origen(): void
    {
        $this->entrar();
        $this->entrar(2);
        $this->patio();
        Patio::asignar(1, 1);
        Patio::asignar(4, 2);
        try {
            Patio::mover(1, 4);
            $this->fail('Destino ocupado');
        } catch (\DomainException) {
        }
        $this->assertSame(1, (int) Patio::obtener(1)['contenedor_id']);
    }

    public function test_libera_y_gate_puede_salir_solo_despues(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        Contexto::establecerModulo('m05');
        try {
            $this->gate()->registrar($this->datos(1, 'salida'));
            $this->fail('Debe liberar patio');
        } catch (\DomainException) {
        }
        $this->patio();
        Patio::liberar(1);
        Contexto::establecerModulo('m05');
        $this->gate()->registrar($this->datos(1, 'salida'));
        $this->assertFalse(Gate::estaDentro(1));
    }

    public function test_no_anula_entrada_si_contenedor_esta_en_patio(): void
    {
        $id = $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        Contexto::establecerModulo('m05');
        $this->expectException(\DomainException::class);
        $this->gate()->anular($id, 'Corrección');
    }

    public function test_bloquea_y_desbloquea_posicion_libre(): void
    {
        $this->entrar();
        $this->patio();
        Patio::bloquear(1, true);
        $this->assertSame('Bloqueada', Patio::obtener(1)['estado']);
        try {
            Patio::asignar(1, 1);
            $this->fail('Bloqueada');
        } catch (\DomainException) {
        }
        Patio::bloquear(1, false);
        Patio::asignar(1, 1);
        $this->assertSame('Ocupada', Patio::obtener(1)['estado']);
    }

    public function test_rol_gate_no_puede_modificar_patio(): void
    {
        $this->entrar();
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->patio();
        $this->expectException(ErrorHttp::class);
        Patio::asignar(1, 1);
    }

    public function test_limite_configurado_de_altura(): void
    {
        $this->entrar();
        $this->entrar(2);
        $this->patio();
        Patio::asignar(1, 1);
        Db::conexion()->prepare('UPDATE tbl_2_m2_config SET valor=? WHERE parametro=?')->execute(['1', 'altura_maxima']);
        $this->expectException(\DomainException::class);
        Patio::asignar(2, 2);
    }

    public function test_grilla_demo_tiene_8000_posiciones_y_es_repetible(): void
    {
        require __DIR__ . '/../../database/semillas/m02_patio.php';
        require __DIR__ . '/../../database/semillas/m02_patio.php';
        $this->assertSame(8000, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_m2_base')->fetchColumn());
    }

    public function test_fallo_movimiento_revierte_asignacion(): void
    {
        $this->entrar();
        $this->patio();
        Db::conexion()->exec('DROP TABLE tbl_2_movimientos');
        try {
            Patio::asignar(1, 1);
            $this->fail('Faltó revertir');
        } catch (\PDOException) {
        }
        $this->assertNull(Patio::obtener(1)['contenedor_id']);
    }

    public function test_no_mueve_la_base_con_otro_contenedor_encima(): void
    {
        $this->entrar();
        $this->entrar(2);
        $this->patio();
        Patio::asignar(1, 1);
        Patio::asignar(2, 2);
        $this->expectException(\DomainException::class);
        Patio::mover(1, 4);
    }

    public function test_no_usa_su_propio_origen_como_soporte_al_mover(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        try {
            Patio::mover(1, 2);
            $this->fail('La base quedaría libre');
        } catch (\DomainException) {
        }
        $this->assertSame(1, (int) Patio::obtener(1)['contenedor_id']);
        $this->assertNull(Patio::obtener(2)['contenedor_id']);
    }

    public function test_grilla_filtra_coordenadas_numericas_json(): void
    {
        $this->patio();
        $this->assertCount(3, Patio::grilla('A', 1));
        $this->assertCount(2, Patio::grilla('A', 2));
    }

    public function test_coordenadas_fuera_de_rango_no_se_aceptan(): void
    {
        $this->patio();
        $this->expectException(\InvalidArgumentException::class);
        Patio::destinoId(['bloque' => 'Z', 'fila' => '1', 'columna' => '1', 'altura' => '1']);
    }

    public function test_controlador_gate_exige_csrf(): void
    {
        try {
            (new \App\Modulos\M05Gate\Controlador($this->gate()))->guardar();
            $this->fail('Faltó CSRF');
        } catch (ErrorHttp $e) {
            $this->assertSame(419, $e->codigo);
        }
    }

    public function test_controlador_patio_exige_csrf(): void
    {
        $this->patio();
        try {
            (new \App\Modulos\M02Patio\Controlador())->asignar('1');
            $this->fail('Faltó CSRF');
        } catch (ErrorHttp $e) {
            $this->assertSame(419, $e->codigo);
        }
    }

    public function test_post_array_manipulado_da_422_y_no_crea_paso(): void
    {
        $_COOKIE['tpbs_csrf'] = str_repeat('c', 64);
        $_POST = $this->datos() + ['_csrf' => str_repeat('c', 64)];
        $_POST['chofer'] = ['manipulado'];
        ob_start();
        (new \App\Modulos\M05Gate\Controlador($this->gate()))->guardar();
        $html = ob_get_clean();
        $this->assertSame(422, http_response_code());
        $this->assertStringContainsString('Debe enviar un valor simple.', $html);
        $this->assertFalse(Gate::estaDentro(1));
    }

    public function test_detalle_gate_escapa_el_nombre_del_conductor(): void
    {
        $id = $this->gate()->registrar(array_replace($this->datos(), ['chofer' => '<script>alert(1)</script>']));
        ob_start();
        (new \App\Modulos\M05Gate\Controlador())->detalle((string) $id);
        $html = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_api_patio_devuelve_forma_sin_datos_personales(): void
    {
        $this->entrar();
        $this->patio();
        Patio::asignar(1, 1);
        ob_start();
        (new \App\Modulos\M02Patio\Controlador())->api();
        $json = ob_get_clean();
        $datos = json_decode($json, true);
        $this->assertSame(['contenedor_id', 'numero', 'tipo', 'bloque', 'fila', 'columna', 'altura'], array_keys($datos[0]));
        $this->assertSame(1, $datos[0]['altura']);
        $this->assertStringNotContainsString('chofer', $json);
    }

    public function test_api_patio_no_admite_rol_gate(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute();
        Auth::reiniciar();
        $this->expectException(ErrorHttp::class);
        (new \App\Modulos\M02Patio\Controlador())->api();
    }

    public function test_ids_inyectados_del_controlador_no_acceden_a_registros(): void
    {
        $this->expectException(\App\Nucleo\RutaNoEncontrada::class);
        (new \App\Modulos\M02Patio\Controlador())->detalle('1 OR 1=1');
    }

    public function test_salida_sin_integraciones_muestra_conflicto_sin_cambiar_presencia(): void
    {
        $this->entrar();
        $_COOKIE['tpbs_csrf'] = str_repeat('c', 64);
        $_POST = $this->datos(1, 'salida') + ['_csrf' => str_repeat('c', 64)];
        ob_start();
        (new \App\Modulos\M05Gate\Controlador($this->gate(false)))->guardar();
        $html = ob_get_clean();
        $this->assertSame(409, http_response_code());
        $this->assertStringContainsString('EIR', $html);
        $this->assertTrue(Gate::estaDentro(1));
    }

    public function test_anular_salida_restaura_presencia_y_conserva_eventos(): void
    {
        $this->entrar();
        $id = $this->gate()->registrar($this->datos(1, 'salida'));
        $this->gate()->anular($id, 'Salida registrada por error');
        $this->assertTrue(Gate::estaDentro(1));
        $this->assertSame(3, (int) Db::conexion()->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
    }

    public function test_carril_y_placa_invalidos_no_se_guardan(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->gate()->registrar(array_replace($this->datos(), ['carril' => '7', 'placa' => "' OR 1=1"]));
    }

    public function test_lote_asigna_de_abajo_hacia_arriba_y_conserva_movimientos(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->entrar($id);
        }
        $this->patio();
        $resultado = Patio::asignarVarios(['3', '1', '2'], 'A');
        $this->assertCount(3, $resultado);
        foreach ([1, 2, 3] as $id) {
            $this->assertSame(1, (int) Patio::ubicacionDe($id)['altura']);
        }
        $this->assertCount(3, Patio::posicionesOcupadas());
        $this->assertSame(3, (int) Db::conexion()->query("SELECT count(*) FROM tbl_2_movimientos WHERE tipo_evento='patio_asignado'")->fetchColumn());
    }

    public function test_lote_apila_solo_despues_de_asignar_el_soporte(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->entrar($id);
        }
        Db::conexion()->exec("DELETE FROM tbl_2_m2_base WHERE json_extract(datos_json,'$.columna')<>1");
        $this->patio();
        Patio::asignarVarios([1, 2, 3], 'A');
        $this->assertSame(1, (int) Patio::ubicacionDe(1)['altura']);
        $this->assertSame(2, (int) Patio::ubicacionDe(2)['altura']);
        $this->assertSame(3, (int) Patio::ubicacionDe(3)['altura']);
    }

    public function test_lote_fallido_revierte_posiciones_auditoria_y_movimientos(): void
    {
        $this->entrar(1);
        $this->patio();
        $p = Db::conexion();
        $auditoria = (int) $p->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn();
        $movimientos = (int) $p->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn();
        try {
            Patio::asignarVarios([1, 2], 'A');
            $this->fail('Un contenedor sin ingreso debe rechazar todo el lote.');
        } catch (\DomainException) {
            $this->assertCount(0, Patio::posicionesOcupadas());
            $this->assertSame($auditoria, (int) $p->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
            $this->assertSame($movimientos, (int) $p->query('SELECT count(*) FROM tbl_2_movimientos')->fetchColumn());
        }
    }

    public function test_lote_rechaza_duplicados_ids_invalidos_y_limites(): void
    {
        $this->patio();
        foreach ([[], [1, 1], ['1', 1], [0], ['1 OR 1=1'], [[1]], array_fill(0, 201, 1)] as $lote) {
            try {
                Patio::asignarVarios($lote, 'A');
                $this->fail('El lote inválido debe rechazarse.');
            } catch (\InvalidArgumentException) {
                $this->assertCount(0, Patio::posicionesOcupadas());
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        Patio::asignarVarios([1], 'Z');
    }

    public function test_lote_no_sustituye_un_contenedor_ya_ubicado(): void
    {
        $this->entrar(1);
        $this->patio();
        Patio::asignarVarios([1], 'A');
        $ubicacion = Patio::ubicacionDe(1);
        try {
            Patio::asignarVarios([1], 'A');
            $this->fail('Una repetición del lote debe rechazarse.');
        } catch (\DomainException) {
            $this->assertSame($ubicacion, Patio::ubicacionDe(1));
            $this->assertCount(1, Patio::posicionesOcupadas());
        }
    }

    public function test_lote_sin_soporte_no_deja_asignaciones(): void
    {
        $this->entrar(1);
        Db::conexion()->exec("DELETE FROM tbl_2_m2_base WHERE json_extract(datos_json,'$.altura')=1");
        $this->patio();
        $this->expectException(\DomainException::class);
        Patio::asignarVarios([1], 'A');
    }

    public function test_lote_respeta_la_zona_hazmat(): void
    {
        $this->entrar(1);
        Db::conexion()->exec('UPDATE tbl_2_contenedores SET es_hazmat=1 WHERE id=1');
        Contexto::establecerModulo('m07');
        \App\Modulos\M07Hazmat\Modelo::declarar(1, 3, '1203', 'B');
        $this->patio();
        try {
            Patio::asignarVarios([1], 'A');
            $this->fail('La carga debe quedar en su zona declarada.');
        } catch (\DomainException) {
            $this->assertNull(Patio::ubicacionDe(1));
        }
    }

    public function test_lote_rechaza_perfil_de_consulta(): void
    {
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=4 WHERE id=1');
        Auth::reiniciar();
        $this->patio();
        $this->expectException(ErrorHttp::class);
        Patio::asignarVarios([1], 'A');
    }

    public function test_controlador_lote_exige_csrf(): void
    {
        $this->patio();
        $_POST = ['bloque_destino' => 'A', 'contenedores' => ['1']];
        $this->expectException(ErrorHttp::class);
        (new \App\Modulos\M02Patio\Controlador())->asignarVarios();
    }

    public function test_controlador_lote_redirige_tras_asignar(): void
    {
        $this->entrar(1);
        $this->entrar(2);
        $this->patio();
        $_COOKIE['tpbs_csrf'] = str_repeat('a', 64);
        $_POST = ['bloque_destino' => 'A', 'contenedores' => ['1', '2'], '_csrf' => str_repeat('a', 64)];
        (new \App\Modulos\M02Patio\Controlador())->asignarVarios();
        $this->assertSame(303, http_response_code());
        $this->assertCount(2, Patio::posicionesOcupadas());
    }


}
