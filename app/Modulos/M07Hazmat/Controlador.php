<?php

namespace App\Modulos\M07Hazmat;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Declaración HAZMAT inexistente.');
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
            'm07/lista',
            [
                'titulo' => 'HAZMAT',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'contenedores' => Permisos::puede('m07', 'crear') ? Modelo::contenedores() : [],
                'error' => $error,
            ]
        );
    }

    public function declarar(): void
    {
        Csrf::verificar();
        $c = $_POST['contenedor_id'] ?? null;
        $clase = $_POST['clase_imo'] ?? null;
        $onu = $_POST['numero_onu'] ?? null;
        $zona = $_POST['zona'] ?? null;
        if (!is_string($c) || !is_string($clase) || !is_string($onu) || !is_string($zona) || !ctype_digit($c) || !ctype_digit($clase)) {
            http_response_code(422);
            $this->lista('Revise la declaración HAZMAT.');
            return;
        }
        try {
            $id = Modelo::declarar((int) $c, (int) $clase, $onu, $zona);
            header('Location: /m07/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Vista::mostrar('m07/detalle', ['titulo' => 'Declaración HAZMAT', 'fila' => Modelo::obtener($this->id($id)), 'error' => $error]);
    }

    public function ubicar(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::ubicar($this->id($id));
            header('Location: /m07/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function retirar(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::retirar($this->id($id));
            header('Location: /m07/' . $id, true, 303);
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m07',[Controlador::class,'lista'],'m07.ver'],
         ['POST','/m07',[Controlador::class,'declarar'],'m07.crear'],
         ['GET','/m07/{id}',[Controlador::class,'detalle'],'m07.ver'],
         ['POST','/m07/{id}/ubicar',[Controlador::class,'ubicar'],'m07.editar'],
         ['POST','/m07/{id}/retirar',[Controlador::class,'retirar'],'m07.editar'],
        ];
    }
}
