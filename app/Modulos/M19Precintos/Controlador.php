<?php

namespace App\Modulos\M19Precintos;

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
            'm19/lista',
            [
                'titulo' => 'Precintos QR',
                'filas' => array_slice($filas, 0, 20),
                'q' => $q,
                'pagina' => (int) $pagina,
                'siguiente' => $siguiente,
            ]
        );
    }

    public function nuevo(?string $error = null): void
    {
        Permisos::exigir('m19', 'crear');
        Vista::mostrar(
            'm19/formulario',
            [
                'titulo' => 'Emitir precinto QR',
                'error' => $error,
                'contenedores' => Modelo::contenedores(),
            ]
        );
    }

    public function guardar(): void
    {
        Csrf::verificar();
        if (Validador::validar($_POST, ['contenedor_id' => 'requerido|entero|min:1', 'numero_precinto' => 'requerido|max:50'])) {
            http_response_code(422);
            $this->nuevo('Revise el contenedor y el número del precinto.');
            return;
        }
        try {
            $id = Modelo::emitir((int) $_POST['contenedor_id'], $_POST['numero_precinto']);
            header('Location: /m19/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->nuevo($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        $id = $this->id($id);
        Vista::mostrar(
            'm19/detalle',
            ['titulo' => 'Precinto firmado', 'fila' => Modelo::obtener($id), 'texto' => Modelo::textoQr($id), 'error' => $error,
                'historial' => Modelo::historial($id)]
        );
    }

    public function qr(string $id): void
    {
        header('Content-Type: image/svg+xml; charset=utf-8');
        echo Modelo::svg($this->id($id));
    }

    public function estado(string $id): void
    {
        Csrf::verificar();
        if (!is_string($_POST['estado'] ?? null) || !is_string($_POST['motivo'] ?? null)) {
            http_response_code(422);
            $this->detalle($id, 'Revise el estado y el motivo.');
            return;
        }
        try {
            Modelo::cambiarEstado($this->id($id), $_POST['estado'], $_POST['motivo']);
            header('Location: /m19/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public function verificar(): void
    {
        Permisos::exigir('m19', 'ver');
        $texto = '';
        $resultado = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::verificar();
            $texto = $_POST['texto'] ?? '';
            if (!is_string($texto) || strlen($texto) > 4096) {
                $texto = '';
                $resultado = 'falso';
                http_response_code(422);
            } else {
                $resultado = Reglas::verificarTexto($texto);
            }
        }
        Vista::mostrar('m19/verificar', ['titulo' => 'Verificar precinto', 'texto' => $texto, 'resultado' => $resultado]);
    }

    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Precinto inexistente.');
        }
        return (int) $id;
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m19',[Controlador::class,'lista'],'m19.ver'],
         ['GET','/m19/nuevo',[Controlador::class,'nuevo'],'m19.crear'],
         ['POST','/m19/guardar',[Controlador::class,'guardar'],'m19.crear'],
         ['GET','/m19/verificar',[Controlador::class,'verificar'],'m19.ver'],
         ['POST','/m19/verificar',[Controlador::class,'verificar'],'m19.ver'],
         ['GET','/m19/{id}',[Controlador::class,'detalle'],'m19.ver'],
         ['GET','/m19/{id}/qr',[Controlador::class,'qr'],'m19.ver'],
         ['POST','/m19/{id}/estado',[Controlador::class,'estado'],'m19.editar'],
        ];
    }
}
