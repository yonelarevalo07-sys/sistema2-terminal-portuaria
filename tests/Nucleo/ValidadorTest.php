<?php
namespace Tests\Nucleo;

use App\Nucleo\Validador;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidadorTest extends TestCase
{
    public static function casos(): array
    {
        return [
            'obligatorio vacío' => ['', 'requerido', false],
            'obligatorio espacios' => ['  ', 'requerido', false],
            'cero obligatorio' => ['0', 'requerido|entero', true],
            'opcional vacío' => ['', 'email', true],
            'entero válido' => ['-12', 'entero', true],
            'entero decimal' => ['2.5', 'entero', false],
            'entero enorme' => ['999999999999999999999999', 'entero', false],
            'decimal válido' => ['12.50', 'decimal', true],
            'decimal coma' => ['12,50', 'decimal', false],
            'decimal infinito' => [INF, 'decimal', false],
            'fecha bisiesta' => ['2024-02-29', 'fecha', true],
            'fecha inexistente' => ['2026-02-29', 'fecha', false],
            'fecha formato' => ['10/11/2026', 'fecha', false],
            'correo válido' => ['persona@tpbs.test', 'email', true],
            'correo inválido' => ['sin-arroba', 'email', false],
            'mínimo numérico' => ['3', 'entero|min:5', false],
            'máximo numérico' => ['10', 'entero|max:10', true],
            'longitud unicode' => ['Áéñ', 'min:3|max:3', true],
            'longitud excedida' => ['cuatro', 'max:3', false],
            'opción permitida' => ['activo', 'en:activo,inactivo', true],
            'opción desconocida' => ['otro', 'en:activo,inactivo', false],
            'JSON objeto' => ['{"a":1}', 'json', true],
            'JSON roto' => ['{"a":}', 'json', false],
            'POST array' => [['email@tpbs.test'], 'email', false],
        ];
    }

    #[DataProvider('casos')]
    public function test_reglas(mixed $valor, string $reglas, bool $valido): void
    {
        $errores = Validador::validar(['campo' => $valor], ['campo' => $reglas]);
        $this->assertSame($valido, $errores === []);
    }

    public function test_devuelve_errores_por_campo_y_admite_reglas_array(): void
    {
        $errores = Validador::validar(['correo' => 'mal'], [
            'nombre' => ['requerido', 'max:80'], 'correo' => 'email',
        ]);
        $this->assertSame(['nombre', 'correo'], array_keys($errores));
        $this->assertIsArray($errores['nombre']);
    }

    public function test_regla_desconocida_es_error_del_programador(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Validador::validar([], ['nombre' => 'requrido']);
    }
}
