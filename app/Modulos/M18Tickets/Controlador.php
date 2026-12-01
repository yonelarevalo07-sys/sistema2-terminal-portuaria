<?php

namespace App\Modulos\M18Tickets;

use App\Nucleo\{Csrf, Permisos, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Ticket inexistente.');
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
            'm18/lista',
            [
                'titulo' => 'Tickets Gate y VGM',
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'pasos' => Permisos::puede('m18', 'crear') ? Modelo::pasos() : [],
                'contenedores' => Permisos::puede('m18', 'crear') ? Modelo::contenedores() : [],
                'error' => $error,
            ]
        );
    }

    public function emitirGate(): void
    {
        Csrf::verificar();
        $paso = $_POST['paso_gate_id'] ?? null;
        if (!is_string($paso) || !ctype_digit($paso)) {
            http_response_code(422);
            $this->lista('Seleccione un paso Gate.');
            return;
        }
        try {
            $id = Modelo::emitirGate((int) $paso);
            header('Location: /m18/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function emitirVgm(): void
    {
        Csrf::verificar();
        $contenedor = $_POST['contenedor_id'] ?? null;
        $peso = $_POST['peso_vgm_kg'] ?? null;
        if (!is_string($contenedor) || !ctype_digit($contenedor) || !is_string($peso)) {
            http_response_code(422);
            $this->lista('Revise contenedor y peso VGM.');
            return;
        }
        try {
            $id = Modelo::emitirVgm((int) $contenedor, $peso);
            header('Location: /m18/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id, ?string $error = null): void
    {
        Vista::mostrar('m18/detalle', ['titulo' => 'Ticket', 'fila' => Modelo::obtener($this->id($id)), 'error' => $error]);
    }

    public function archivo(string $id, string $copia): void
    {
        $f = Modelo::obtener($this->id($id));
        if (!ctype_digit($copia) || filter_var($copia, FILTER_VALIDATE_INT) === false || (int) $copia < 1 || !isset($f['datos']['archivos'][(int) $copia - 1])) {
            throw new RutaNoEncontrada('Copia inexistente.');
        }
        $nombre = $f['datos']['archivos'][(int) $copia - 1];
        if (!is_string($nombre) || !preg_match('/^TCK-[A-F0-9]{10}-[0-9]{2}\.bin$/D', $nombre)) {
            throw new RutaNoEncontrada('Archivo inválido.');
        }
        $ruta = (string) \App\Nucleo\Config::get('tickets.ruta', __DIR__ . '/../../../storage/tickets') . DIRECTORY_SEPARATOR . $nombre;
        if (!is_file($ruta)) {
            throw new RutaNoEncontrada('Archivo no disponible.');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        readfile($ruta);
    }

    public function reimprimir(string $id): void
    {
        Csrf::verificar();
        try {
            Modelo::reimprimir($this->id($id));
            header('Location: /m18/' . $id, true, 303);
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
            header('Location: /m18/' . $id, true, 303);
        } catch (\InvalidArgumentException|\DomainException $e) {
            http_response_code($e instanceof \DomainException ? 409 : 422);
            $this->detalle($id, $e->getMessage());
        }
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m18',[Controlador::class,'lista'],'m18.ver'],
         ['POST','/m18/gate',[Controlador::class,'emitirGate'],'m18.crear'],
         ['POST','/m18/vgm',[Controlador::class,'emitirVgm'],'m18.crear'],
         ['GET','/m18/{id}',[Controlador::class,'detalle'],'m18.ver'],
         ['GET','/m18/{id}/archivo/{copia}',[Controlador::class,'archivo'],'m18.ver'],
         ['POST','/m18/{id}/reimprimir',[Controlador::class,'reimprimir'],'m18.editar'],
         ['POST','/m18/{id}/anular',[Controlador::class,'anular'],'m18.borrar'],
        ];
    }
}
