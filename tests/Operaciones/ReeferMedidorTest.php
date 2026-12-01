<?php

namespace Tests\Operaciones;

use App\Modulos\M06Reefer\Reglas;
use App\Modulos\M09Tasas\Reglas as Tasas;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
class ReeferMedidorTest extends TestCase
{
    public static function coberturas(): array
    {
        return [
            'completa con consumo cero' => ['conexion', 'desconexion', true, 2, 0, 'completa'],
            'falta lectura inicial' => ['lectura', 'desconexion', true, 2, 5, 'parcial'],
            'falta lectura final' => ['conexion', 'lectura', true, 2, 5, 'parcial'],
            'lecturas históricas sin marcas' => [null, null, true, 2, 5, 'parcial'],
            'marcas con fechas distintas' => ['conexion', 'desconexion', false, 2, 5, 'parcial'],
            'conexión abierta' => ['conexion', 'lectura', true, 2, 5, 'en_curso'],
            'solo una lectura' => ['conexion', 'desconexion', true, 1, 5, 'sin_medicion'],
            'sin lecturas' => ['conexion', 'desconexion', true, 0, 5, 'sin_medicion'],
        ];
    }

    #[DataProvider('coberturas')]
    public function test_cobertura_no_infiere_consumos_ni_extremos(?string $inicio, ?string $fin, bool $fechas, int $cantidad, int $consumo, string $estado): void
    {
        $d = [
            'conectado_en' => '2026-11-10T08:00:00-05:00',
            'desconectado_en' => $estado === 'en_curso' ? null : '2026-11-10T12:00:00-05:00',
            'medidor' => array_slice(
                [
                    ['kwh' => 100, 'momento' => $inicio, 'fecha_hora' => $fechas ? '2026-11-10T13:00:00Z' : '2026-11-10T09:00:00-05:00'],
                    ['kwh' => 100 + $consumo, 'momento' => $fin, 'fecha_hora' => '2026-11-10T12:00:00-05:00'],
                ],
                0,
                $cantidad
            ),
        ];
        $this->assertSame(['estado' => $estado, 'kwh' => $cantidad < 2 ? null : (float) $consumo], Reglas::medicion($d));
    }

    public function test_consumo_requiere_dos_lecturas(): void
    {
        $this->assertNull(Reglas::consumo([]));
        $this->assertNull(Reglas::consumo([['kwh' => 10]]));
        $this->assertSame(12.5, Reglas::consumo([['kwh' => 100], ['kwh' => 105], ['kwh' => 112.5]]));
    }

    public function test_medidor_no_retrocede(): void
    {
        Reglas::exigirCreciente([['kwh' => 10]], 10.0);
        $this->expectException(\DomainException::class);
        Reglas::exigirCreciente([['kwh' => 10]], 9.999000000000001);
    }

    public function test_lectura_invalida(): void
    {
        $this->assertSame(1.235, Reglas::kwh('1.2345'));
        $this->expectException(\InvalidArgumentException::class);
        Reglas::kwh('-1');
    }

    public function test_remolque_prorratea_por_segundo(): void
    {
        $this->assertSame(180000, Tasas::remolqueCentavos(2, '2026-01-01T06:00:00-05:00', '2026-01-01T07:30:00-05:00', 60000));
        $this->assertSame(17, Tasas::remolqueCentavos(1, '2026-01-01T06:00:00-05:00', '2026-01-01T06:00:01-05:00', 60000));
        $this->expectException(\DomainException::class);
        Tasas::remolqueCentavos(1, '2026-01-01T07:00:00-05:00', '2026-01-01T06:00:00-05:00', 60000);
    }
}
