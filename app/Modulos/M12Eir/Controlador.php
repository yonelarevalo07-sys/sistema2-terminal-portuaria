<?php

namespace App\Modulos\M12Eir;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    public function lista(): void
    {
        $q = $_GET['q'] ?? '';
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['q' => $q, 'pagina' => $pagina], ['q' => 'max:100', 'pagina' => 'entero|min:1|max:100000'])) {
            $q = '';
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar($q, (int) $pagina);
        $siguiente = count($filas) > 20;
        Vista::mostrar(
            'm12/lista',
            [
                'titulo' => 'Inspección y daños EIR',
                'filas' => array_slice($filas, 0, 20),
                'q' => $q,
                'pagina' => (int) $pagina,
                'siguiente' => $siguiente,
            ]
        );
    }

    public function nuevo(): void
    {
        $this->formulario(
            null,
            ['contenedor_id' => '', 'momento' => 'salida', 'descripcion' => '', 'estado' => 'Abierto', 'sin_danos' => '0', 'danos' => []]
        );
    }

    public function editar(string $id): void
    {
        $f = Modelo::obtener($this->id($id));
        if ($f['estado'] === 'Cerrado') {
            http_response_code(409);
            $this->detalle($id);
            return;
        }
        $this->formulario(
            $f['id'],
            $f['datos'] + [
                'contenedor_id' => (string) $f['contenedor_id'],
                'descripcion' => $f['descripcion'],
                'estado' => $f['estado'],
                'sin_danos' => $f['datos']['danos'] ? '0' : '1',
            ]
        );
    }

    private function formulario(?int $id, array $datos, ?string $error = null): void
    {
        Permisos::exigir('m12', $id === null ? 'crear' : 'editar');
        $contenedores = Modelo::contenedores();
        Vista::mostrar(
            'm12/formulario',
            [
                'titulo' => $id ? 'Editar inspección EIR' : 'Nueva inspección EIR',
                'id' => $id,
                'datos' => $datos,
                'error' => $error,
                'contenedores' => $contenedores,
                'tipos' => Modelo::tipos(),
            ]
        );
    }

    public function guardar(): void
    {
        $this->persistir(null);
    }

    public function actualizar(string $id): void
    {
        $this->persistir($this->id($id));
    }

    private function persistir(?int $id): void
    {
        Csrf::verificar();
        $d = array_intersect_key($_POST, array_flip(['contenedor_id', 'momento', 'descripcion', 'estado', 'sin_danos', 'danos']));
        try {
            $nuevo = Modelo::guardar($id, $d);
            header('Location: /m12/' . $nuevo, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->formulario($id, $d, $e->getMessage());
        }
    }

    public function detalle(string $id): void
    {
        $fila = Modelo::obtener($this->id($id));
        Vista::mostrar('m12/detalle', [
            'titulo' => 'Informe de inspección',
            'fila' => $fila,
            'historial' => Modelo::historial((int) $fila['id']),
        ]);
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Informe inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m12',[Controlador::class,'lista'],'m12.ver'],
         ['GET','/m12/nuevo',[Controlador::class,'nuevo'],'m12.crear'],
         ['POST','/m12/guardar',[Controlador::class,'guardar'],'m12.crear'],
         ['GET','/m12/{id}',[Controlador::class,'detalle'],'m12.ver'],
         ['GET','/m12/{id}/editar',[Controlador::class,'editar'],'m12.editar'],
         ['POST','/m12/{id}/guardar',[Controlador::class,'actualizar'],'m12.editar'],
        ];
    }
}
