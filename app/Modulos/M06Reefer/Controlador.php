<?php

namespace App\Modulos\M06Reefer;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Conexión Reefer inexistente.');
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
            'm06/lista',
            [
                'titulo' => 'Reefer',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'contenedores' => Permisos::puede('m06', 'crear') ? Modelo::contenedores() : [],
                'error' => $error,
            ]
        );
    }

    public function conectar(): void
    {
        Csrf::verificar();
        $c = $_POST['contenedor_id'] ?? null;
        $t = $_POST['toma'] ?? null;
        $o = $_POST['temp_objetivo'] ?? null;
        if (!is_string($c) || !is_string($t) || !is_string($o) || !ctype_digit($c) || !ctype_digit($t)) {
            http_response_code(422);
            $this->lista('Revise el contenedor, la toma y la temperatura.');
            return;
        }
        $m = $_POST['medidor_kwh'] ?? null;
        if ($m !== null && !is_string($m)) {
            http_response_code(422);
            $this->lista('Lectura de medidor inválida.');
            return;
        }
        try {
            $id = Modelo::conectar((int) $c, (int) $t, $o, $m);
            header('Location: /m06/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        $fila = Modelo::obtener($this->id($id));
        Vista::mostrar('m06/detalle', ['titulo' => 'Conexión Reefer', 'fila' => $fila, 'medicion' => Reglas::medicion($fila['datos']), 'error' => $error]);
    }

    public function lectura(string $id): void
    {
        Csrf::verificar();
        $v = $_POST['temp'] ?? null;
        if (!is_string($v)) {
            http_response_code(422);
            $this->detalle($id, 'Indique una temperatura válida.');
            return;
        }
        try {
            Modelo::lectura($this->id($id), $v);
            header('Location: /m06/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function medidor(string $id): void
    {
        Csrf::verificar();
        $v = $_POST['kwh'] ?? null;
        if (!is_string($v)) {
            http_response_code(422);
            $this->detalle($id, 'Indique la lectura del medidor en kWh.');
            return;
        }
        try {
            Modelo::lecturaMedidor($this->id($id), $v);
            header('Location: /m06/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function desconectar(string $id): void
    {
        Csrf::verificar();
        $m = $_POST['medidor_kwh'] ?? null;
        if ($m !== null && !is_string($m)) {
            http_response_code(422);
            $this->detalle($id, 'Lectura de medidor inválida.');
            return;
        }
        try {
            Modelo::desconectar($this->id($id), $m);
            header('Location: /m06/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m06',[Controlador::class,'lista'],'m06.ver'],
         ['POST','/m06',[Controlador::class,'conectar'],'m06.crear'],
         ['GET','/m06/{id}',[Controlador::class,'detalle'],'m06.ver'],
         ['POST','/m06/{id}/lectura',[Controlador::class,'lectura'],'m06.editar'],
         ['POST','/m06/{id}/medidor',[Controlador::class,'medidor'],'m06.editar'],
         ['POST','/m06/{id}/desconectar',[Controlador::class,'desconectar'],'m06.editar'],
        ];
    }
}
