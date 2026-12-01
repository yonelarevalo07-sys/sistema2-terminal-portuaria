<?php

namespace Tests\M01Estiba;

use App\Modulos\M01Estiba\Reglas;
use PHPUnit\Framework\TestCase;
class ReglasTest extends TestCase
{
    private const LIM = [
        'bahias' => 13,
        'filas' => 10,
        'niveles' => 8,
        'ancho_fila_m' => 2.5,
        'peso_max_bahia_t' => 400.0,
        'desvio_max_centro_m' => 1.0,
        'peso_max_contenedor_t' => 32.5,
    ];

    private function c(int $b, int $f, int $n, int $id, float $t): array
    {
        return ['bahia' => $b, 'fila' => $f, 'nivel' => $n, 'contenedor_id' => $id, 'peso_t' => $t];
    }

    public function test_bahias_segun_eslora(): void
    {
        $this->assertSame(13, Reglas::bahiasDeBuque(180, 13));
        $this->assertSame(1, Reglas::bahiasDeBuque(5, 13));
        $this->assertSame(40, Reglas::bahiasDeBuque(900, 13));
    }

    public function test_brazo_de_fila_respecto_al_eje(): void
    {
        $this->assertSame(-11.25, Reglas::brazoFila(1, 10, 2.5));
        $this->assertSame(11.25, Reglas::brazoFila(10, 10, 2.5));
        $this->assertSame(0.0, Reglas::brazoFila(3, 5, 2.5));
    }

    public function test_una_celda_un_contenedor(): void
    {
        $e = Reglas::contradicciones([$this->c(1, 1, 1, 1, 10), $this->c(1, 1, 1, 2, 10)]);
        $this->assertStringContainsString('más de un contenedor', $e[0]);
    }

    public function test_un_contenedor_no_ocupa_dos_celdas(): void
    {
        $e = Reglas::contradicciones([$this->c(1, 1, 1, 7, 10), $this->c(2, 1, 1, 7, 10)]);
        $this->assertStringContainsString('más de una celda', $e[0]);
    }

    public function test_contenedor_sin_apoyo_es_contradictorio(): void
    {
        $this->assertNotEmpty(Reglas::contradicciones([$this->c(1, 1, 2, 1, 10)]));
        $this->assertSame([], Reglas::contradicciones([$this->c(1, 1, 1, 1, 10), $this->c(1, 1, 2, 2, 10)]));
    }

    public function test_peso_por_bahia_en_el_limite_y_por_encima(): void
    {
        $en = [];
        for ($i = 1; $i <= 10; $i++) {
            $en[] = $this->c(1, $i, 1, $i, 20);
        }
        for ($i = 1; $i <= 10; $i++) {
            $en[] = $this->c(1, $i, 2, 10 + $i, 20);
        }
        $this->assertSame([1 => 400.0], Reglas::pesosPorBahia($en));
        $this->assertSame([], Reglas::bahiasExcedidas($en, 400));
        $en[] = $this->c(1, 1, 3, 99, 0.001);
        $this->assertSame([1], Reglas::bahiasExcedidas($en, 400));
    }

    public function test_centro_transversal_ponderado(): void
    {
        $this->assertSame(0.0, Reglas::centroTransversal([], 10, 2.5));
        $sim = [$this->c(1, 1, 1, 1, 20), $this->c(1, 10, 1, 2, 20)];
        $this->assertSame(0.0, Reglas::centroTransversal($sim, 10, 2.5));
        // 30 t a -11.25 m y 10 t a +11.25 m → (-337.5+112.5)/40 = -5.625 m (babor)
        $this->assertSame(-5.625, Reglas::centroTransversal([$this->c(1, 1, 1, 1, 30), $this->c(1, 10, 1, 2, 10)], 10, 2.5));
    }

    public function test_aprobacion_bloqueada_por_desvio_y_admitida_en_el_limite(): void
    {
        // Filas 5 y 6 están a -1.25 y +1.25. 30 t en 6 y 10 t en 5 → CG = +0.625 m (admitido)
        $ok = [$this->c(1, 6, 1, 1, 30), $this->c(1, 5, 1, 2, 10)];
        $this->assertSame([], Reglas::motivosNoAprobar($ok, self::LIM));
        // Solo en fila 6: CG = +1.25 m > 1.0
        $m = Reglas::motivosNoAprobar([$this->c(1, 6, 1, 1, 30)], self::LIM);
        $this->assertStringContainsString('centro de gravedad', $m[0]);
        // Exactamente 1.0 m se admite: fila 6 (+1.25) 4 t y fila 5 (-1.25) ... 1.25*(a-b)/(a+b)=1 → a=9,b=1
        $this->assertSame([], Reglas::motivosNoAprobar([$this->c(1, 6, 1, 1, 9), $this->c(1, 5, 1, 2, 1)], self::LIM));
    }

    public function test_plan_vacio_no_se_aprueba(): void
    {
        $this->assertSame(['El plan no tiene contenedores asignados.'], Reglas::motivosNoAprobar([], self::LIM));
    }

    public function test_valida_coordenadas_y_peso(): void
    {
        $this->assertSame([], Reglas::validarCelda($this->c(13, 10, 8, 1, 32.5), self::LIM));
        $this->assertCount(4, Reglas::validarCelda($this->c(14, 11, 9, 1, 32.6), self::LIM));
        $this->assertNotEmpty(Reglas::validarCelda($this->c(1, 1, 1, 1, 0), self::LIM));
    }

    public function test_peso_de_formulario(): void
    {
        $this->assertSame(12.5, Reglas::peso('12,5'));
        $this->assertSame(7.125, Reglas::peso('7.125'));
        $this->expectException(\InvalidArgumentException::class);
        Reglas::peso('1e3');
    }

    public function test_estabilidad_resume_lado_y_limite(): void
    {
        $e = Reglas::estabilidad([$this->c(1, 1, 1, 1, 10)], self::LIM);
        $this->assertSame('babor', $e['lado']);
        $this->assertFalse($e['dentro_limite']);
        $this->assertSame(10.0, $e['peso_total_t']);
    }
}
