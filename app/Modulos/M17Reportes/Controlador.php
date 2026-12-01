<?php

namespace App\Modulos\M17Reportes;

use App\Nucleo\{Csrf, RutaNoEncontrada, Validador, Vista};
class Controlador
{
    private function id(string $id): int
    {
        if (!ctype_digit($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
            throw new RutaNoEncontrada('Reporte inexistente.');
        }
        return (int) $id;
    }

    public function lista(?string $error = null, ?string $resultado = null): void
    {
        $pagina = $_GET['pagina'] ?? '1';
        if (Validador::validar(['pagina' => $pagina], ['pagina' => 'requerido|entero|min:1|max:100000'])) {
            $pagina = '1';
            http_response_code(422);
        }
        $filas = Modelo::listar((int) $pagina);
        Vista::mostrar(
            'm17/lista',
            [
                'titulo' => 'Reportes PDF',
                'tipos' => Catalogo::TIPOS,
                'visibles' => Modelo::modulosVisibles(),
                'visitas' => Modelo::visitasFiltro(),
                'filas' => array_slice($filas, 0, 20),
                'pagina' => (int) $pagina,
                'siguiente' => count($filas) > 20,
                'error' => $error,
                'resultado' => $resultado,
            ]
        );
    }

    public function generar(): void
    {
        Csrf::verificar();
        $tipo = $_POST['tipo'] ?? null;
        if (!is_string($tipo) || !ctype_digit($tipo) || !isset(Catalogo::TIPOS[(int) $tipo])) {
            http_response_code(422);
            $this->lista('Seleccione un reporte válido.');
            return;
        }
        try {
            $id = Modelo::generar((int) $tipo, $_POST);
            header('Location: /m17/' . $id, true, 303);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
        } catch (\DomainException $e) {
            http_response_code(409);
            $this->lista($e->getMessage());
        }
    }

    public function detalle(string $id): void
    {
        Vista::mostrar('m17/detalle', ['titulo' => 'Reporte PDF', 'fila' => Modelo::obtener($this->id($id))]);
    }

    public function exportar(): void
    {
        Csrf::verificar();
        $tipo = $_POST['tipo'] ?? null;
        if (!is_string($tipo) || !ctype_digit($tipo) || !isset(Catalogo::TIPOS[(int) $tipo])) {
            http_response_code(422);
            $this->lista('Seleccione un reporte válido.');
            return;
        }
        try {
            $f = Modelo::exportar((int) $tipo, $_POST);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            $this->lista($e->getMessage());
            return;
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="SISTEMA2-reporte-' . (int) $tipo . '-' . gmdate('Ymd-His') . '.csv"');
        header('Cache-Control: no-store');
        try {
            fpassthru($f);
        } finally {
            fclose($f);
        }
    }

    public function descargar(string $id): void
    {
        $ruta = Modelo::archivo($this->id($id));
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . basename($ruta) . '"');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
    }

    public function verificar(): void
    {
        Csrf::verificar();
        $archivo = $_FILES['pdf'] ?? null;
        if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])) {
            http_response_code(422);
            $this->lista('Seleccione un PDF de hasta 10 MB.');
            return;
        }
        $resultado = Modelo::verificar($archivo['tmp_name']);
        $this->lista(null, $resultado);
    }

    public static function rutas(): array
    {
        return [
         ['GET','/m17',[Controlador::class,'lista'],'m17.ver'],
         ['POST','/m17/generar',[Controlador::class,'generar'],'m17.crear'],
         ['POST','/m17/exportar',[Controlador::class,'exportar'],'m17.ver'],
         ['POST','/m17/verificar',[Controlador::class,'verificar'],'m17.ver'],
         ['GET','/m17/{id}',[Controlador::class,'detalle'],'m17.ver'],
         ['GET','/m17/{id}/archivo',[Controlador::class,'descargar'],'m17.ver'],
        ];
    }
}
