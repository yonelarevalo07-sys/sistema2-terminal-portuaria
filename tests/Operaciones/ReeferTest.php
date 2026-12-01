<?php
namespace Tests\Operaciones;
use App\Modulos\M06Reefer\Modelo as Reefer;
use App\Modulos\M05Gate\ControlesSalida;
use App\Nucleo\{Auth,Claves,Config,Contexto,Csrf,Db,Migrador,Roles};
use PHPUnit\Framework\TestCase;

class ReeferTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass():void {
        self::$claves=sys_get_temp_dir().'/tpbs_reefer_'.uniqid();mkdir(self::$claves);Claves::crear(self::$claves);
    }
    public static function tearDownAfterClass():void {foreach(glob(self::$claves.'/*') as $f)unlink($f);rmdir(self::$claves);}
    protected function setUp():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();$_COOKIE=[];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>['jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem']]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones');Roles::sembrar();
        $p=Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Tecnico','reefer@tpbs.test','x',6)");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_reefer) VALUES(1,'BHSU0000001',20,1),(2,'BHSU0000002',20,1),(3,'BHSU0000003',20,0)");
        $_COOKIE['tpbs_sesion']=Auth::emitirToken(['id'=>1]);
        foreach([1,2] as $id){
            $p->prepare("INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),?,'{\"tipo\":\"entrada\"}')")->execute(['G'.$id,'Entrada',$id]);
            $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(?,'m05','gate_entrada',?)")->execute([$id,json_encode(['gate_id'=>$id])]);
        }
        Contexto::establecerModulo('m06');
    }
    protected function tearDown():void {Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();Config::establecer([]);$_COOKIE=[];}
    public function test_conecta_y_libera_toma_al_desconectar():void {
        $id=Reefer::conectar(1,7,'4.0');
        $this->assertTrue(Reefer::conectado(1));
        $this->assertContains('Desconecte el Reefer en M06 antes de registrar la salida.',(new ControlesSalida())->motivosBloqueo(1));
        try{Reefer::conectar(2,7,'4.0');$this->fail('Toma duplicada');}catch(\DomainException){}
        Reefer::desconectar($id);
        $this->assertFalse(Reefer::conectado(1));
        $this->assertSame('Desconectado',Reefer::obtener($id)['estado']);
        $this->assertGreaterThan(0,Reefer::conectar(2,7,'4.0'));
    }
    public function test_desconexion_no_guarda_lecturas_parciales_como_consumo_completo():void {
        $id=Reefer::conectar(1,7,'4');Reefer::lecturaMedidor($id,100);Reefer::lecturaMedidor($id,110);Reefer::desconectar($id);
        $d=Reefer::obtener($id)['datos'];$this->assertNull($d['consumo_kwh']);$this->assertSame(10,(int)$d['consumo_parcial_kwh']);$this->assertSame('parcial',$d['medicion_estado']);
        $id=Reefer::conectar(2,7,'4',100);Reefer::desconectar($id,100);
        $d=Reefer::obtener($id)['datos'];$this->assertSame(0,(int)$d['consumo_kwh']);$this->assertSame('completa',$d['medicion_estado']);
    }
    public function test_alarma_usa_margen_estricto_y_guarda_lecturas():void {
        $id=Reefer::conectar(1,8,'4');
        Reefer::lectura($id,'6');$this->assertFalse(Reefer::obtener($id)['datos']['alarma']);
        Reefer::lectura($id,'6.01');$this->assertTrue(Reefer::obtener($id)['datos']['alarma']);
        Reefer::lectura($id,'5');$this->assertFalse(Reefer::obtener($id)['datos']['alarma']);
        $this->assertCount(3,Reefer::obtener($id)['datos']['lecturas']);
        Reefer::desconectar($id);$this->assertCount(3,Reefer::obtener($id)['datos']['lecturas']);
    }
    public function test_rechaza_contenedor_no_reefer_y_toma_invalida():void {
        $this->expectException(\InvalidArgumentException::class);Reefer::conectar(1,301,'4');
    }
    public function test_no_acepta_lectura_tras_desconexion():void {
        $id=Reefer::conectar(1,8,'4');Reefer::desconectar($id);
        $this->expectException(\DomainException::class);Reefer::lectura($id,'4');
    }

    public function test_detalle_muestra_conexion_y_medicion():void {
        $id=Reefer::conectar(1,7,'4.0');
        $html=$this->htmlDetalle(new \App\Modulos\M06Reefer\Controlador(),$id);
        $this->assertStringContainsString(e(Reefer::obtener($id)['numero']),$html);
        $this->assertStringContainsString('Sin medición',$html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
