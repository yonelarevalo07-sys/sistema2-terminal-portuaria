<?php

namespace App\Modulos\M08Cfs;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Orden CFS inexistente.');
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
            'm08/lista',
            [
                'titulo' => 'CFS',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'contenedores' => Permisos::puede('m08', 'crear') ? Modelo::contenedores() : [],
                'capacidad' => Modelo::capacidad(),
                'error' => $error,
            ]
        );
    }

    public function crear(): void
    {
        Csrf::verificar();
        $c = $_POST['contenedor_id'] ?? null;
        $t = $_POST['tipo'] ?? null;
        $b = $_POST['bultos'] ?? null;
        if (!is_string($c) || !ctype_digit($c) || !is_string($t) || !is_array($b)) {
            http_response_code(422);
            $this->lista('Revise el contenedor, tipo y bultos.');
            return;
        }
        try {
            $id = Modelo::crear((int) $c, $t, $b);
            header('Location: /m08/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Vista::mostrar('m08/detalle', ['titulo' => 'Orden CFS', 'fila' => Modelo::obtener($this->id($id)), 'error' => $error]);
    }

    public function avanzar(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::avanzar($this->id($id));
            header('Location: /m08/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m08',[Controlador::class,'lista'],'m08.ver'],
         ['POST','/m08',[Controlador::class,'crear'],'m08.crear'],
         ['GET','/m08/{id}',[Controlador::class,'detalle'],'m08.ver'],
         ['POST','/m08/{id}/avanzar',[Controlador::class,'avanzar'],'m08.editar'],
        ];
    }
}
