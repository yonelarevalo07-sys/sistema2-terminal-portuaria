<?php
namespace Tests\Operaciones;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M07Hazmat\Modelo as Hazmat;
use App\Modulos\M08Cfs\Modelo as Cfs;
use App\Modulos\M05Gate\ControlesSalida;
use App\Nucleo\{Auth,Claves,Config,Contexto,Csrf,Db,Migrador,Roles};
use PHPUnit\Framework\TestCase;

class CargaEspecialTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass():void {self::$claves=sys_get_temp_dir().'/tpbs_especial_'.uniqid();mkdir(self::$claves);Claves::crear(self::$claves);}
    public static function tearDownAfterClass():void {foreach(glob(self::$claves.'/*') as $f)unlink($f);rmdir(self::$claves);}
    protected function setUp():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();$_COOKIE=[];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>['jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem']]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones');Roles::sembrar();$p=Db::conexion();
        $p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','especial@tpbs.test','x',1)");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano,es_hazmat) VALUES(1,'BHSU0000001',20,1),(2,'BHSU0000002',20,1),(3,'BHSU0000003',20,0)");
        $_COOKIE['tpbs_sesion']=Auth::emitirToken(['id'=>1]);
        foreach([1,2,3] as $id){
            $p->prepare("INSERT INTO tbl_2_m5_base(codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),?,'{\"tipo\":\"entrada\"}')")->execute(['G'.$id,'Entrada',$id]);
            $p->prepare("INSERT INTO tbl_2_movimientos(contenedor_id,modulo,tipo_evento,detalle_json) VALUES(?,'m05','gate_entrada',?)")->execute([$id,json_encode(['gate_id'=>$id])]);
        }
        foreach([1,2,3] as $col)$p->prepare("INSERT INTO tbl_2_m2_base(codigo,descripcion,estatus_id,datos_json) VALUES(?,?,(SELECT id FROM tbl_2_estatus WHERE modulo='m02' AND nombre='Libre'),?)")->execute([sprintf('A-01-%02d-1',$col),'Prueba',json_encode(['bloque'=>'A','fila'=>1,'columna'=>$col,'altura'=>1])]);
    }
    protected function tearDown():void {Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();Config::establecer([]);$_COOKIE=[];}
    public function test_hazmat_bloquea_vecinos_incompatibles_en_patio():void {
        Contexto::establecerModulo('m07');$a=Hazmat::declarar(1,1,'1001','A');Hazmat::declarar(2,3,'1003','A');
        Contexto::establecerModulo('m02');Patio::asignar(1,1);
        try{Patio::asignar(2,2);$this->fail('Debe bloquear el vecino incompatible');}catch(\DomainException){}
        $this->assertFalse(Patio::contenedorUbicado(2));
        Patio::asignar(3,2);$this->assertTrue(Patio::contenedorUbicado(2));
        Contexto::establecerModulo('m07');
        Hazmat::ubicar($a);$this->assertSame('Ubicado',Hazmat::obtener($a)['estado']);
        $this->assertContains('Retire la declaración HAZMAT en M07 antes de registrar la salida.',(new ControlesSalida())->motivosBloqueo(1));
    }
    public function test_hazmat_retirar_exige_liberar_patio():void {
        Contexto::establecerModulo('m07');$id=Hazmat::declarar(1,1,'1001','A');
        Contexto::establecerModulo('m02');Patio::asignar(1,1);
        Contexto::establecerModulo('m07');
        try{Hazmat::retirar($id);$this->fail('Debe liberar patio');}catch(\DomainException){}
        Contexto::establecerModulo('m02');Patio::liberar(1);
        Contexto::establecerModulo('m07');Hazmat::retirar($id);
        $this->assertSame('Retirado',Hazmat::obtener($id)['estado']);
    }
    public function test_cfs_usa_estados_en_orden_y_controla_stock():void {
        Contexto::establecerModulo('m08');$b=[['descripcion'=>'Cajas','cantidad'=>'50','peso_kg'=>'2.5']];
        $id=Cfs::crear(1,'vaciado',$b);
        $this->assertTrue(Cfs::activa(1));
        Cfs::avanzar($id);$this->assertSame('En proceso',Cfs::obtener($id)['estado']);
        Cfs::avanzar($id);$this->assertSame('Terminada',Cfs::obtener($id)['estado']);
        $this->assertSame(50,Cfs::capacidad()['actual']);
        $llenado=Cfs::crear(2,'llenado',$b);Cfs::avanzar($llenado);Cfs::avanzar($llenado);
        $this->assertSame(0,Cfs::capacidad()['actual']);
        $this->assertSame('cfs_llenado',Db::conexion()->query('SELECT tipo_evento FROM tbl_2_movimientos ORDER BY id DESC LIMIT 1')->fetchColumn());
    }
    public function test_cfs_no_reserva_mas_de_la_capacidad():void {
        Contexto::establecerModulo('m08');$b=[['descripcion'=>'Cajas','cantidad'=>'5000','peso_kg'=>'1']];
        $id=Cfs::crear(1,'vaciado',$b);Cfs::avanzar($id);
        $otro=Cfs::crear(2,'vaciado',[['descripcion'=>'Caja','cantidad'=>'1','peso_kg'=>'1']]);
        $this->expectException(\DomainException::class);Cfs::avanzar($otro);
    }

    public function test_detalle_hazmat_y_cfs_se_muestran():void {
        Contexto::establecerModulo('m07');$h=Hazmat::declarar(1,1,'1001','A');
        $html=$this->htmlDetalle(new \App\Modulos\M07Hazmat\Controlador(),$h);
        $this->assertStringContainsString(e(Hazmat::obtener($h)['numero']),$html);
        Contexto::establecerModulo('m08');$c=Cfs::crear(2,'vaciado',[['descripcion'=>'Cajas','cantidad'=>'5','peso_kg'=>'2.5']]);
        $html=$this->htmlDetalle(new \App\Modulos\M08Cfs\Controlador(),$c);
        $this->assertStringContainsString(e(Cfs::obtener($c)['codigo']),$html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
