<?php
namespace Tests\M13Pbip;
use App\Modulos\M13Pbip\Reglas;
use PHPUnit\Framework\TestCase;

class ReglasTest extends TestCase
{
    private function datos(): array
    {
        return ['tipo'=>'control','visita_id'=>'1','nivel_proteccion'=>'1','descripcion'=>'Revisión documental','resultado'=>'aprobado','estado'=>'Cerrado'];
    }
    public function test_control_valido(): void { $this->assertSame([],Reglas::validar($this->datos())); }
    public function test_niveles_fuera_de_rango(): void
    {
        foreach (['0','4','texto'] as $nivel) $this->assertArrayHasKey('nivel_proteccion',Reglas::validar(array_replace($this->datos(),['nivel_proteccion'=>$nivel])));
    }
    public function test_control_cerrado_exige_resultado(): void
    {
        $this->assertArrayHasKey('resultado',Reglas::validar(array_replace($this->datos(),['resultado'=>''])));
    }
    public function test_incidente_no_es_aprobacion_de_buque(): void
    {
        $this->assertArrayHasKey('resultado',Reglas::validar(array_replace($this->datos(),['tipo'=>'incidente'])));
    }
    public function test_cerrado_no_admite_edicion(): void
    {
        $this->assertFalse(Reglas::editable('Cerrado'));
        $this->assertTrue(Reglas::editable('Abierto'));
    }
    public function test_decision_exige_control_cerrado_y_aprobado(): void
    {
        $this->assertTrue(Reglas::controlAutoriza(['tipo'=>'control','resultado'=>'aprobado','estado'=>'Cerrado']));
        foreach ([['tipo'=>'incidente'],['resultado'=>'rechazado'],['estado'=>'Abierto']] as $cambio) {
            $this->assertFalse(Reglas::controlAutoriza(array_replace(['tipo'=>'control','resultado'=>'aprobado','estado'=>'Cerrado'],$cambio)));
        }
        $this->assertFalse(Reglas::controlAutoriza(null));
    }
}
