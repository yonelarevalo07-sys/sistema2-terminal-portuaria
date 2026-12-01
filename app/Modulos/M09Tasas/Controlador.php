<?php

namespace App\Modulos\M09Tasas;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Liquidación inexistente.');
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
            'm09/lista',
            [
                'titulo' => 'Tasas y muellaje',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'visitas' => Permisos::puede('m09', 'crear') ? Modelo::visitas() : [],
                'tarifa' => CargosCarga::tarifa(),
                'error' => $error,
            ]
        );
    }

    public function crear(): void
    {
        Csrf::verificar();
        $visita = $_POST['visita_id'] ?? null;
        if (!is_string($visita) || !ctype_digit($visita)) {
            http_response_code(422);
            $this->lista('Seleccione una visita válida.');
            return;
        }
        try {
            $id = Modelo::crear((int) $visita);
            header('Location: /m09/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        $fila = Modelo::obtener($this->id($id));
        Vista::mostrar(
            'm09/detalle',
            [
                'titulo' => 'Liquidación',
                'fila' => $fila,
                'cargos' => $fila['estado'] === 'Borrador' ? CargosCarga::opciones((int) $fila['naviera_id'], (int) $fila['id']) : [],
                'tarifa' => CargosCarga::tarifa(),
                'error' => $error,
            ]
        );
    }

    public function cargos(string $id): void
    {
        Csrf::verificar();
        $a = $_POST['almacenamiento'] ?? [];
        $r = $_POST['reefer'] ?? [];
        if (!is_array($a) || !is_array($r)) {
            http_response_code(422);
            $this->detalle($id, 'Seleccione cargos válidos.');
            return;
        }
        try {
            Modelo::guardarCargos($this->id($id), $a, $r);
            header('Location: /m09/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function tarifa(): void
    {
        Csrf::verificar();
        $v = $_POST['centavos_kwh'] ?? null;
        if (!is_string($v)) {
            http_response_code(422);
            $this->lista('Indique la tarifa.');
            return;
        }
        try {
            Modelo::configurarEnergia($v);
            header('Location: /m09', true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        }
    }

    public function emitir(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::emitir($this->id($id));
            header('Location: /m09/' . $id, true, 303);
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
            header('Location: /m09/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['POST','/m09/{id}/cargos',[Controlador::class,'cargos'],'m09.editar'],
         ['POST','/m09/tarifa-energia',[Controlador::class,'tarifa'],'m09.editar'],
         ['GET','/m09',[Controlador::class,'lista'],'m09.ver'],
         ['POST','/m09',[Controlador::class,'crear'],'m09.crear'],
         ['GET','/m09/{id}',[Controlador::class,'detalle'],'m09.ver'],
         ['POST','/m09/{id}/emitir',[Controlador::class,'emitir'],'m09.editar'],
         ['POST','/m09/{id}/anular',[Controlador::class,'anular'],'m09.borrar'],
        ];
    }
}
