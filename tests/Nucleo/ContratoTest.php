<?php
namespace Tests\Nucleo;

use App\Modulos\M00Admin\{Controlador,Modelo};
use App\Nucleo\{Auditoria,Auth,Claves,Config,Contexto,Csrf,Db,Enrutador,ErrorHttp,Migrador,Movimientos,Roles,RutaNoEncontrada,Vista};
use PHPUnit\Framework\TestCase;

class ContratoTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass(): void
    {
        self::$claves = sys_get_temp_dir() . '/tpbs_contrato_' . uniqid();
        mkdir(self::$claves); Claves::crear(self::$claves);
    }
    public static function tearDownAfterClass(): void
    {
        foreach (glob(self::$claves . '/*') as $f) unlink($f);
        rmdir(self::$claves);
    }
    protected function setUp(): void
    {
        Db::reiniciar(); Auth::reiniciar(); Auth::fijarReloj(null); Csrf::reiniciar(); Contexto::reiniciar();
        $_GET = []; $_POST = []; $_COOKIE = [];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>[
            'jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem',
        ]]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones'); Roles::sembrar();
        Db::conexion()->prepare('INSERT INTO tbl_2_usuarios (id,nombre,email,password_hash,rol_id) VALUES (1,?,?,?,1)')->execute(['Admin','admin@test.test','no-usado']);
        $_COOKIE['tpbs_sesion'] = Auth::emitirToken(['id'=>1]);
    }
    protected function tearDown(): void
    {
        Db::reiniciar(); Auth::reiniciar(); Csrf::reiniciar(); Contexto::reiniciar(); Config::establecer([]);
        $_GET = []; $_POST = []; $_COOKIE = []; http_response_code(200);
    }
    private function crearNaviera(string $nombre): int
    {
        return Modelo::crearEnCatalogo('naviera', ['codigo' => 'CONTRATO', 'nombre' => $nombre]);
    }
    public function test_catalogo_se_crea_con_auditoria(): void
    {
        $id = $this->crearNaviera('Naviera de revisión');
        $this->assertSame('Naviera de revisión', Modelo::fichaCatalogo('naviera', $id)['nombre']);
        $this->assertCount(1, Modelo::catalogo()['navierasRecientes']);
        $this->assertSame('crear_naviera', Db::conexion()->query('SELECT accion FROM tbl_2_auditoria')->fetchColumn());
    }
    public function test_duplicado_no_genera_doble_auditoria(): void
    {
        $this->crearNaviera('Revisión');
        try {
            $this->crearNaviera('Revisión');
            $this->fail('Debe rechazar el código duplicado');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('ya está registrado', $error->getMessage());
        }
        $this->assertSame(1, (int)Db::conexion()->query('SELECT count(*) FROM tbl_2_auditoria')->fetchColumn());
    }
    public function test_busqueda_trata_inyeccion_y_porcentaje_como_texto(): void
    {
        $this->crearNaviera('Revisión 100%');
        $this->assertCount(0, Modelo::catalogo("' OR 1=1 --")['navierasRecientes']);
        $this->assertCount(1, Modelo::catalogo('%')['navierasRecientes']);
        $this->assertCount(0, Modelo::catalogo('_')['navierasRecientes']);
    }
    public function test_detalle_no_accede_a_otra_categoria_del_catalogo(): void
    {
        $id = $this->crearNaviera('Solo naviera');
        $this->expectException(RutaNoEncontrada::class);
        (new Controlador())->confirmarEliminacion('contenedor', (string) $id);
    }
    public function test_id_inyectado_da_404(): void
    {
        $this->expectException(RutaNoEncontrada::class);
        (new Controlador())->confirmarEliminacion('contenedor', '1 OR 1=1');
    }
    public function test_otro_rol_no_puede_entrar_al_catalogo(): void
    {
        Db::conexion()->prepare('UPDATE tbl_2_usuarios SET rol_id=5 WHERE id=1')->execute(); Auth::reiniciar();
        $this->expectException(ErrorHttp::class); Modelo::catalogo();
    }
    public function test_servidor_operativo_no_publica_rutas_de_simulacion(): void
    {
        Enrutador::vaciar();
        try {
            Enrutador::cargarModulos(__DIR__ . '/../../app/Modulos');
            foreach ([
                ['GET', '/ejemplo'],
                ['POST', '/ejemplo/guardar'],
                ['GET', '/m02/3d/rendimiento'],
                ['POST', '/m03/escenario'],
            ] as [$metodo, $ruta]) {
                try {
                    Enrutador::resolver($metodo, $ruta);
                    $this->fail('Se publicó una ruta de prueba: ' . $ruta);
                } catch (RutaNoEncontrada $error) {
                    $this->assertStringContainsString($ruta, $error->getMessage());
                }
            }
            $this->assertSame('m02.ver', Enrutador::resolver('GET', '/m02/3d')['permiso']);
            $this->assertSame('m03.ver', Enrutador::resolver('GET', '/api/3d/maquinas')['permiso']);
        } finally {
            Enrutador::vaciar();
        }
    }
    public function test_controlador_muestra_errores_sin_guardar(): void
    {
        $_COOKIE['tpbs_csrf'] = str_repeat('a',64);
        $_POST = ['_csrf'=>str_repeat('a',64),'codigo'=>'TEST','nombre'=>['manipulado']];
        ob_start(); (new Controlador())->guardarCatalogo('naviera'); $html=ob_get_clean();
        $this->assertSame(422,http_response_code());
        $this->assertStringContainsString('Escriba un nombre de hasta 120 caracteres.',$html);
        $this->assertCount(0,Modelo::catalogo()['navierasRecientes']);
    }
    public function test_controlador_verifica_csrf(): void
    {
        $this->expectException(ErrorHttp::class); (new Controlador())->guardarCatalogo('naviera');
    }
    public function test_html_escapa_xss_en_lista_y_detalle(): void
    {
        $id = $this->crearNaviera('<script>alert(1)</script>');
        $controlador = new Controlador();
        foreach ([fn() => $controlador->catalogo(), fn() => $controlador->confirmarEliminacion('naviera', (string) $id)] as $renderizar) {
            ob_start(); $renderizar(); $html=ob_get_clean();
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;',$html);
            $this->assertStringNotContainsString('<script>alert(1)</script>',$html);
            $this->assertStringContainsString('BASE SIN CIFRAR',$html);
        }
    }
    public function test_error_muestra_marco_y_aviso_sin_filtrar_detalles(): void
    {
        $html = \App\Nucleo\Http::paginaError(404);
        $this->assertStringContainsString('Usuarios y permisos',$html);
        $this->assertStringContainsString('BASE SIN CIFRAR',$html);
        $this->assertStringContainsString('Página no encontrada',$html);
        $this->assertSame(1,substr_count($html,'<!doctype html>'));
    }
    public function test_movimiento_toma_el_usuario_de_la_sesion(): void
    {
        Db::conexion()->prepare('INSERT INTO tbl_2_contenedores (id,numero,tamano) VALUES (1,?,20)')->execute(['BHSU0000012']);
        Contexto::establecerModulo('m05'); Movimientos::registrar(1,'gate_entrada',['usuario_id'=>999]);
        $this->assertSame(1,(int)Db::conexion()->query('SELECT usuario_id FROM tbl_2_movimientos')->fetchColumn());
    }
    public function test_json_conserva_unicode_y_codigo_http(): void
    {
        ob_start(); Vista::json(['nombre'=>'Bahía Serena'],201); $json=ob_get_clean();
        $this->assertSame(201,http_response_code());
        $this->assertSame(['nombre'=>'Bahía Serena'],json_decode($json,true));
    }
    public function test_vista_rechaza_traversal(): void
    {
        $this->expectException(\InvalidArgumentException::class); Vista::mostrar('../config/config');
    }
    private function visitasParaInicio(): void
    {
        $p = Db::conexion();
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'PANEL','Naviera de prueba')");
        $p->prepare('INSERT INTO tbl_2_buques(id,imo,nombre,calado,eslora,naviera_id) VALUES(1,?,?,?,?,1)')
            ->execute(['9000003', '<svg onload=alert(1)>', 8, 180]);
        $s = $p->prepare("INSERT INTO tbl_2_m4_base(codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Programada'),1,?)");
        for ($i = 1; $i <= 6; $i++) $s->execute(['VIS-CENTRO-'.$i, 'Visita de prueba', '{"muelle":1,"eta":"2026-11-15T08:00:00-05:00"}']);
    }

    public function test_inicio_presenta_las_cinco_visitas_recientes_y_escapa_sus_nombres(): void
    {
        $this->visitasParaInicio();
        ob_start(); (new \App\Modulos\M00Inicio\Controlador())->inicio(); $html = ob_get_clean();
        $this->assertStringContainsString('VIS-CENTRO-6', $html);
        $this->assertStringContainsString('VIS-CENTRO-2', $html);
        $this->assertStringNotContainsString('VIS-CENTRO-1', $html);
        $this->assertStringContainsString('&lt;svg onload=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<svg onload=alert(1)>', $html);
        $this->assertSame(6, (int)Db::conexion()->query('SELECT count(*) FROM tbl_2_m4_base')->fetchColumn());
    }

    public function test_inicio_no_expone_visitas_ni_patio_a_un_rol_sin_permiso_de_fuente(): void
    {
        $this->visitasParaInicio();
        Db::conexion()->exec("INSERT INTO tbl_2_roles(id,nombre) VALUES(99,'Solo inicio')");
        Db::conexion()->exec('UPDATE tbl_2_usuarios SET rol_id=99 WHERE id=1');
        Auth::reiniciar();
        ob_start(); (new \App\Modulos\M00Inicio\Controlador())->inicio(); $html = ob_get_clean();
        $this->assertStringContainsString('Centro de operaciones', $html);
        $this->assertStringNotContainsString('VIS-CENTRO-', $html);
        $this->assertStringNotContainsString('Últimas visitas', $html);
        $this->assertStringNotContainsString('Ocupación actual', $html);
    }

    public function test_auditoria_oculta_campos_sensibles(): void
    {
        Auditoria::registrar('prueba','tbl_2_usuarios',1,['password_hash'=>'secreto'],['clave'=>'secreto','token'=>'secreto','nombre'=>'Visible']);
        $fila=Db::conexion()->query('SELECT * FROM tbl_2_auditoria')->fetch();
        $this->assertStringNotContainsString('secreto',$fila['antes_json'].$fila['despues_json']);
        $this->assertSame('Visible',json_decode($fila['despues_json'],true)['nombre']);
    }
}
