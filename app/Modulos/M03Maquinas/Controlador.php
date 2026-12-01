<?php
namespace App\Modulos\M03Maquinas;
use App\Nucleo\{Csrf,Permisos,RutaNoEncontrada,Validador,Vista};
class Controlador
{
    private function id(string $id):int {
        if(!ctype_digit($id)||filter_var($id,FILTER_VALIDATE_INT)===false||(int)$id<1)throw new RutaNoEncontrada('Máquina inexistente.');return (int)$id;
    }
    public function lista(?string $error=null):void {
        $pagina=$_GET['pagina']??'1';if(Validador::validar(['pagina'=>$pagina],['pagina'=>'requerido|entero|min:1|max:100000'])){$pagina='1';http_response_code(422);}
        $filas=Modelo::listar((int)$pagina);
        Vista::mostrar('m03/lista',['titulo'=>'Máquinas','filas'=>array_slice($filas,0,20),'pagina'=>(int)$pagina,'siguiente'=>count($filas)>20,'error'=>$error]);
    }
    public function crear():void {
        Csrf::verificar();$d=$_POST;
        foreach(['tipo','numero','x','z'] as $k)if(!is_string($d[$k]??null)){http_response_code(422);$this->lista('Revise los datos de la máquina.');return;}
        if(!ctype_digit($d['numero'])){http_response_code(422);$this->lista('Indique un número de máquina válido.');return;}
        try{$id=Modelo::crear($d['tipo'],(int)$d['numero'],$d['x'],$d['z']);header('Location: /m03/'.$id,true,303);}
        catch(\InvalidArgumentException|\DomainException $e){http_response_code($e instanceof \DomainException?409:422);$this->lista($e->getMessage());}
    }
    public function detalle(string $id,?string $error=null):void {
        Vista::mostrar('m03/detalle',['titulo'=>'Máquina','fila'=>Modelo::obtener($this->id($id)),'error'=>$error]);
    }
    public function actualizar(string $id):void {
        Csrf::verificar();foreach(['horas_uso','x','z'] as $k)if(!is_string($_POST[$k]??null)){http_response_code(422);$this->detalle($id,'Revise horas y posición.');return;}
        try{Modelo::actualizar($this->id($id),$_POST['horas_uso'],$_POST['x'],$_POST['z']);header('Location: /m03/'.$id,true,303);}
        catch(\InvalidArgumentException|\DomainException $e){http_response_code($e instanceof \DomainException?409:422);$this->detalle($id,$e->getMessage());}
    }
    public function disponibilidad(string $id):void {
        Csrf::verificar();
        if(!is_string($_POST['estado']??null)){http_response_code(422);$this->detalle($id,'Estado inválido.');return;}
        try{Modelo::disponibilidad($this->id($id),$_POST['estado']);header('Location: /m03/'.$id,true,303);}
        catch(\InvalidArgumentException|\DomainException $e){http_response_code($e instanceof \DomainException?409:422);$this->detalle($id,$e->getMessage());}
    }
    public function vista3d():void {
        \App\Nucleo\Permisos::exigir('m03','ver');
        \App\Nucleo\Vista::mostrar('m03/maquinas3d',['titulo'=>'Maquinaria · Gemelo 3D','patio'=>\App\Nucleo\Permisos::puede('m02','ver')]);
    }
    public function api():void {\App\Nucleo\Permisos::exigir('m03','ver');\App\Nucleo\Vista::json(Gemelo::datos());}

    public static function rutas(): array
    {
        return [
         ['GET','/m03',[Controlador::class,'lista'],'m03.ver'],
         ['POST','/m03',[Controlador::class,'crear'],'m03.crear'],
         ['GET','/m03/3d',[Controlador::class,'vista3d'],'m03.ver'],
         ['GET','/api/3d/maquinas',[Controlador::class,'api'],'m03.ver'],
         ['GET','/m03/{id}',[Controlador::class,'detalle'],'m03.ver'],
         ['POST','/m03/{id}/actualizar',[Controlador::class,'actualizar'],'m03.editar'],
         ['POST','/m03/{id}/disponibilidad',[Controlador::class,'disponibilidad'],'m03.editar'],
        ];
    }
}
