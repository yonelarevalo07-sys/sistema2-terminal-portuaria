<?php

namespace App\Modulos\M15Practicaje;

use App\Nucleo\{Csrf, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function lista(): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm15/lista',
            [
                'titulo' => 'Practicaje y remolques',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
            ]
        );
    }

    public function nuevo(?string $error = null): void
    {
        Vista::mostrar('m15/formulario', ['titulo' => 'Programar servicio marítimo', 'error' => $error, 'visitas' => Modelo::visitas()]);
    }

    public function guardar(): void
    {
        Csrf::verificar();
        try {
            $id = Modelo::programar($_POST);
            header('Location: /m15/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->nuevo($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        $id = $this->id($id);
        Vista::mostrar(
            'm15/detalle',
            [
                'titulo' => 'Detalle de servicio marítimo',
                'fila' => Modelo::obtener($id),
                'historial' => Modelo::historial($id),
                'error' => $error,
            ]
        );
    }

    public function estado(string $id): void
    {
        Csrf::verificar();
        if (!is_string($_POST['estado'] ?? null) || !is_string($_POST['motivo'] ?? null)) {
            http_response_code(422);
            $this->detalle($id, 'Revise el estado y el resultado o motivo.');
            return;
        }
        try {
            Modelo::cambiarEstado($this->id($id), $_POST['estado'], $_POST['motivo']);
            header('Location: /m15/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Servicio inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m15',[Controlador::class,'lista'],'m15.ver'],
         ['GET','/m15/nuevo',[Controlador::class,'nuevo'],'m15.crear'],
         ['POST','/m15/guardar',[Controlador::class,'guardar'],'m15.crear'],
         ['GET','/m15/{id}',[Controlador::class,'detalle'],'m15.ver'],
         ['POST','/m15/{id}/estado',[Controlador::class,'estado'],'m15.editar'],
        ];
    }
}
