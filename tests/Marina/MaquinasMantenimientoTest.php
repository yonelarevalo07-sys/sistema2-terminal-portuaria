<?php
namespace Tests\Marina;
use App\Modulos\M03Maquinas\Modelo as Maquinas;
use App\Modulos\M11Mantenimiento\Modelo as Mantenimiento;
use App\Nucleo\{Auth,Claves,Config,Contexto,Csrf,Db,Migrador,Roles};
use PHPUnit\Framework\TestCase;

class MaquinasMantenimientoTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass():void {self::$claves=sys_get_temp_dir().'/tpbs_maquinas_'.uniqid();mkdir(self::$claves);Claves::crear(self::$claves);}
    public static function tearDownAfterClass():void {foreach(glob(self::$claves.'/*') as $f)unlink($f);rmdir(self::$claves);}
    protected function setUp():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();$_COOKIE=[];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>['jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem']]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones');Roles::sembrar();
        Db::conexion()->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','maquinas@tpbs.test','x',1)");
        $_COOKIE['tpbs_sesion']=Auth::emitirToken(['id'=>1]);Contexto::establecerModulo('m03');
    }
    protected function tearDown():void {Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();Config::establecer([]);$_COOKIE=[];}
    public function test_limites_y_numero_por_tipo():void {
        for($n=1;$n<=4;$n++)Maquinas::crear('STS',$n,$n,0);
        $this->assertCount(4,Maquinas::listar());
        try{Maquinas::crear('STS',5,0,0);$this->fail('Debe respetar máximo STS');}catch(\DomainException){}
        $this->assertGreaterThan(0,Maquinas::crear('RTG',1,0,0));
        $this->expectException(\DomainException::class);Maquinas::crear('RTG',1,1,1);
    }
    public function test_horas_acumuladas_no_disminuyen():void {
        $id=Maquinas::crear('AGV',1,0,0);Maquinas::actualizar($id,'251.5',10,20);
        $this->assertSame(251.5,Maquinas::obtener($id)['datos']['horas_uso']);
        $this->expectException(\DomainException::class);Maquinas::actualizar($id,250,10,20);
    }
    public function test_orden_cambia_maquina_y_reinicia_aviso_preventivo():void {
        $id=Maquinas::crear('RTG',1,0,0);Maquinas::actualizar($id,251,0,0);
        Contexto::establecerModulo('m11');$this->assertTrue(Mantenimiento::aviso($id)['vencido']);
        $orden=Mantenimiento::abrir($id,'preventivo','Revisión programada');
        $this->assertSame('En mantenimiento',Maquinas::obtener($id)['estado']);
        try{Mantenimiento::abrir($id,'correctivo','Otra orden');$this->fail('Debe bloquear otra orden');}catch(\DomainException){}
        Mantenimiento::avanzar($orden);$this->assertSame('En curso',Mantenimiento::obtener($orden)['estado']);
        Mantenimiento::avanzar($orden);$this->assertSame('Cerrada',Mantenimiento::obtener($orden)['estado']);
        $this->assertSame('Operativa',Maquinas::obtener($id)['estado']);
        $this->assertFalse(Mantenimiento::aviso($id)['vencido']);
    }
    public function test_fallo_de_auditoria_revierte_maquina_y_orden():void {
        $id=Maquinas::crear('STS',1,0,0);Contexto::establecerModulo('m11');Db::conexion()->exec('DROP TABLE tbl_2_auditoria');
        try{Mantenimiento::abrir($id,'correctivo','Reparar motor');$this->fail('Debe revertir');}catch(\PDOException){}
        $this->assertSame('Operativa',Maquinas::obtener($id)['estado']);
        $this->assertSame(0,(int)Db::conexion()->query('SELECT count(*) FROM tbl_2_m11_base')->fetchColumn());
    }

    public function test_detalle_orden_de_mantenimiento_se_muestra():void {
        $m=Maquinas::crear('RTG',1,0,0);
        Contexto::establecerModulo('m11');$orden=Mantenimiento::abrir($m,'preventivo','Revisión programada');
        $html=$this->htmlDetalle(new \App\Modulos\M11Mantenimiento\Controlador(),$orden);
        $this->assertStringContainsString(e(Mantenimiento::obtener($orden)['codigo']),$html);
    }

    /** Abre la página de detalle con el controlador real y devuelve el HTML. */
    private function htmlDetalle(object $controlador, int $id): string
    {
        ob_start();
        try { $controlador->detalle((string) $id); } finally { $html = ob_get_clean(); }
        return $html;
    }
}
