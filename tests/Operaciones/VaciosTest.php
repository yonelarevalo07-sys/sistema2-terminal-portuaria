<?php
namespace Tests\Operaciones;

use App\Modulos\M16Vacios\Modelo as Vacios;
use App\Modulos\M05Gate\ControlesSalida;
use App\Nucleo\{Auth,Claves,Config,Contexto,Csrf,Db,Migrador,Roles};
use PHPUnit\Framework\TestCase;

class VaciosTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass():void {
        self::$claves=sys_get_temp_dir().'/tpbs_vacios_'.uniqid();mkdir(self::$claves);Claves::crear(self::$claves);
    }
    public static function tearDownAfterClass():void {
        foreach(glob(self::$claves.'/*') as $f)unlink($f);rmdir(self::$claves);
    }
    protected function setUp():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();$_COOKIE=[];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>['jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem']]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones');Roles::sembrar();
        $p=Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Patio','patio@tpbs.test','x',3)");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'NAV','Naviera')");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,naviera_id,vacio) VALUES(1,'BHSU0000001',20,1,1),(2,'BHSU0000002',20,1,0)");
        $_COOKIE['tpbs_sesion']=Auth::emitirToken(['id'=>1]);
        $p->exec("INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES('G1','Entrada',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"entrada\"}')");
        $p->exec("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(1,'m05','gate_entrada','{\"gate_id\":1}')");
        Contexto::establecerModulo('m16');
    }
    protected function tearDown():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();Config::establecer([]);$_COOKIE=[];
    }
    public function test_registra_stock_y_avisa_minimo():void {
        $id=Vacios::registrar(1,'apto');
        $this->assertSame('En stock',Vacios::obtener($id)['estado']);
        $this->assertSame(1,(int)Vacios::stockPorNaviera()[0]['stock']);
        $this->assertTrue(Vacios::stockPorNaviera()[0]['alerta']);
        $this->assertTrue(Vacios::enStock(1));
        $this->assertContains('Entregue el vacío en M16 antes de registrar la salida.',(new ControlesSalida())->motivosBloqueo(1));
        $this->assertSame(1,(int)Db::conexion()->query("SELECT count(*) FROM tbl_2_auditoria WHERE accion='registrar_vacio'")->fetchColumn());
    }
    public function test_no_duplica_stock_de_la_misma_estadia():void {
        Vacios::registrar(1,'apto');$this->expectException(\DomainException::class);Vacios::registrar(1,'apto');
    }
    public function test_no_admite_contenedor_fuera_o_no_vacio():void {
        $this->expectException(\DomainException::class);Vacios::registrar(2,'apto');
    }
    public function test_entrega_no_apto_se_rechaza_y_no_cambia_stock():void {
        $id=Vacios::registrar(1,'no_apto');
        try{Vacios::entregar($id);$this->fail('Debe rechazar no apto');}catch(\DomainException){}
        $this->assertTrue(Vacios::enStock(1));
    }
    public function test_entrega_apto_no_registra_salida_fisica():void {
        $id=Vacios::registrar(1,'apto');Vacios::entregar($id);
        $this->assertSame('Entregado',Vacios::obtener($id)['estado']);
        $this->assertFalse(Vacios::enStock(1));
        $this->assertSame('terminal',\App\Nucleo\Presencia::estado(1)['ubicacion']);
        $this->assertSame('vacio_entregado',Db::conexion()->query('SELECT tipo_evento FROM tbl_2_movimientos ORDER BY id DESC LIMIT 1')->fetchColumn());
    }
    public function test_condicion_se_actualiza_y_entrega_sigue_bloqueada_hasta_ser_apto():void {
        $id=Vacios::registrar(1,'no_apto');Vacios::cambiarCondicion($id,'apto');Vacios::entregar($id);
        $this->assertSame('Entregado',Vacios::obtener($id)['estado']);
        $this->assertSame('actualizar_condicion_vacio',Db::conexion()->query("SELECT accion FROM tbl_2_auditoria WHERE registro_id=$id AND accion='actualizar_condicion_vacio'")->fetchColumn());
        $this->expectException(\DomainException::class);Vacios::registrar(1,'apto');
    }

    public function test_detalle_vacio_se_muestra():void {
        $id=Vacios::registrar(1,'apto');
        $html=$this->htmlDetalle(new \App\Modulos\M16Vacios\Controlador(),$id);
        $this->assertStringContainsString(e(Vacios::obtener($id)['codigo']),$html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
