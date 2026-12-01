<?php
namespace Tests\Marina;
use App\Modulos\M20Tiempos\{Reglas,Modelo as Tiempos};
use App\Nucleo\{Auth,Claves,Config,Contexto,Csrf,Db,Migrador,Roles};
use PHPUnit\Framework\TestCase;

class TiemposTest extends TestCase
{
    private static string $claves;
    public static function setUpBeforeClass():void {self::$claves=sys_get_temp_dir().'/tpbs_tat_'.uniqid();mkdir(self::$claves);Claves::crear(self::$claves);}
    public static function tearDownAfterClass():void {foreach(glob(self::$claves.'/*') as $f)unlink($f);rmdir(self::$claves);}
    protected function setUp():void {
        Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();$_COOKIE=[];
        Config::establecer(['entorno'=>'desarrollo','db'=>['ruta'=>':memory:'],'claves'=>['jwt_privada'=>self::$claves.'/jwt_privada.pem','jwt_publica'=>self::$claves.'/jwt_publica.pem']]);
        Migrador::ejecutar(__DIR__.'/../../database/migraciones');Roles::sembrar();
        $p=Db::conexion();$p->exec("INSERT INTO tbl_2_usuarios(id,nombre,email,password_hash,rol_id) VALUES(1,'Admin','tat@tpbs.test','x',1)");
        $p->exec("INSERT INTO tbl_2_contenedores(id,numero,tamano) VALUES(1,'BHSU0000001',20)");
        $_COOKIE['tpbs_sesion']=Auth::emitirToken(['id'=>1]);Contexto::establecerModulo('m20');
    }
    protected function tearDown():void {Db::reiniciar();Auth::reiniciar();Csrf::reiniciar();Contexto::reiniciar();Config::establecer([]);$_COOKIE=[];}
    public function test_sincroniza_gate_y_buque_sin_duplicar_e_invalida_al_anular():void {
        $p=Db::conexion();
        $p->exec("INSERT INTO tbl_2_m5_base(id,codigo,descripcion,estatus_id,contenedor_id,datos_json) VALUES(1,'G-1','Entrada',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"entrada\"}'),(2,'G-2','Salida',(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Registrado'),1,'{\"tipo\":\"salida\"}')");
        $p->exec("INSERT INTO tbl_2_movimientos(id,contenedor_id,modulo,tipo_evento,detalle_json) VALUES(1,1,'m05','gate_entrada','{\"gate_id\":1,\"fecha_hora\":\"2026-11-10T10:00:00-05:00\"}'),(2,1,'m05','gate_salida','{\"gate_id\":2,\"fecha_hora\":\"2026-11-10T10:46:00-05:00\"}')");
        $p->exec("INSERT INTO tbl_2_navieras(id,codigo,nombre) VALUES(1,'NAV-1','Naviera prueba')");
        $p->exec("INSERT INTO tbl_2_buques(id,imo,nombre,naviera_id) VALUES(1,'1234567','Prueba',1)");
        $p->exec("INSERT INTO tbl_2_m4_base(id,codigo,descripcion,estatus_id,buque_id,datos_json) VALUES(1,'V-1','Visita',(SELECT id FROM tbl_2_estatus WHERE modulo='m04' AND nombre='Zarpó'),1,'{\"ata\":\"2026-11-10T00:00:00-05:00\",\"atd\":\"2026-11-11T01:00:00-05:00\"}')");
        $this->assertSame(['nuevas'=>2,'cambios'=>0],Tiempos::sincronizar());
        $this->assertSame(['nuevas'=>0,'cambios'=>0],Tiempos::sincronizar());
        $filas=Tiempos::listar();$this->assertCount(2,$filas);
        $this->assertSame(1500,$filas[0]['datos']['minutos']);$this->assertSame(46,$filas[1]['datos']['minutos']);
        $this->assertSame(45,Tiempos::tablero()['metas']['camion']);
        Tiempos::invalidarPaso(2);$this->assertFalse(Tiempos::listar()[1]['datos']['vigente']);
        $p->exec("UPDATE tbl_2_m5_base SET estatus_id=(SELECT id FROM tbl_2_estatus WHERE modulo='m05' AND nombre='Anulado') WHERE id=2");
        $this->assertSame(['nuevas'=>0,'cambios'=>0],Tiempos::sincronizar());
    }
    public function test_intervalos_y_porcentaje_meta():void {
        $this->assertSame(45,Reglas::minutos('2026-11-10T10:00:00-05:00','2026-11-10T10:45:00-05:00'));
        $this->assertSame(['cantidad'=>2,'promedio_minutos'=>45.5,'porcentaje_meta'=>50.0],Reglas::resumen([['minutos'=>45],['minutos'=>46]],45));
        $this->expectException(\DomainException::class);Reglas::minutos('2026-11-10T11:00:00-05:00','2026-11-10T10:00:00-05:00');
    }
}
