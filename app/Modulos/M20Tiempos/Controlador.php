<?php
namespace App\Modulos\M20Tiempos;
use App\Nucleo\{Csrf,Validador,Vista};
class Controlador
{
    public function tablero():void {
        $pagina=$_GET['pagina']??'1';
        if(Validador::validar(['pagina'=>$pagina],['pagina'=>'requerido|entero|min:1|max:100000'])){$pagina='1';http_response_code(422);}
        $filas=Modelo::listar((int)$pagina);
        Vista::mostrar('m20/tablero',['titulo'=>'Turnaround Time','tablero'=>Modelo::tablero(),'filas'=>array_slice($filas,0,20),'pagina'=>(int)$pagina,'siguiente'=>count($filas)>20]);
    }
    public function sincronizar():void {
        Csrf::verificar();Modelo::sincronizar();header('Location: /m20',true,303);
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m20',[Controlador::class,'tablero'],'m20.ver'],
         ['POST','/m20/sincronizar',[Controlador::class,'sincronizar'],'m20.crear'],
        ];
    }
}
