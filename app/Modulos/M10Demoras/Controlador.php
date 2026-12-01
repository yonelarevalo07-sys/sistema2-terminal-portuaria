<?php

namespace App\Modulos\M10Demoras;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Cobro inexistente.');
        }
        return (int) $id;
    }

    public function lista(?string $error = null): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm10/lista',
            [
                'titulo' => 'Demoras y almacenamiento',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'entradas' => Permisos::puede('m10', 'crear') ? Modelo::entradas() : [],
                'error' => $error,
            ]
        );
    }

    public function crear(): void
    {
        Csrf::verificar();
        $gate = $_POST['gate_entrada_id'] ?? null;
        if (!is_string($gate) || !ctype_digit($gate)) {
            http_response_code(422);
            $this->lista('Seleccione una entrada Gate válida.');
            return;
        }
        try {
            $id = Modelo::crear((int) $gate);
            header('Location: /m10/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Vista::mostrar('m10/detalle', ['titulo' => 'Cobro de almacenamiento', 'fila' => Modelo::obtener($this->id($id)), 'error' => $error]);
    }

    public function recalcular(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::recalcular($this->id($id));
            header('Location: /m10/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function anular(string $id): void
    {
        Csrf::verificar();
        $motivo = $_POST['motivo'] ?? null;
        if (!is_string($motivo)) {
            http_response_code(422);
            $this->detalle($id, 'Indique un motivo.');
            return;
        }
        try {
            Modelo::anular($this->id($id), $motivo);
            header('Location: /m10/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m10',[Controlador::class,'lista'],'m10.ver'],
         ['POST','/m10',[Controlador::class,'crear'],'m10.crear'],
         ['GET','/m10/{id}',[Controlador::class,'detalle'],'m10.ver'],
         ['POST','/m10/{id}/recalcular',[Controlador::class,'recalcular'],'m10.editar'],
         ['POST','/m10/{id}/anular',[Controlador::class,'anular'],'m10.borrar'],
        ];
    }
}
