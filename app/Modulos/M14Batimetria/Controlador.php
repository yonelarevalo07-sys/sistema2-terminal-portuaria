<?php

namespace App\Modulos\M14Batimetria;

use App\Nucleo\{Csrf, Validador, Vista};
class Controlador
{
    public function lista(?string $error = null): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm14/lista',
            [
                'titulo' => 'Batimetría de muelles',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'error' => $error,
                'capacidades' => [1 => Reglas::capacidad(1), 2 => Reglas::capacidad(2)],
            ]
        );
    }

    public function guardar(): void
    {
        Csrf::verificar();
        try {
            Modelo::registrar($_POST);
            header('Location: /m14', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [['GET','/m14',[Controlador::class,'lista'],'m14.ver'],['POST','/m14/guardar',[Controlador::class,'guardar'],'m14.crear']];
    }
}
