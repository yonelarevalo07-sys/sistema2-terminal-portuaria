<?php
namespace App\Nucleo;

class Movimientos
{
    public static function registrar(int $contenedorId, string $evento, array $datos = []): void
    {
        if ($contenedorId < 1 || !preg_match('/^[a-z][a-z0-9_]{0,79}$/D', $evento)) {
            throw new \InvalidArgumentException('Contenedor o evento inválido.');
        }
        $modulo = Contexto::modulo();
        if (!preg_match('/^m(0[1-9]|1[0-9]|20)$/D', $modulo)) {
            throw new \LogicException('Los movimientos requieren un módulo portuario.');
        }
        $st = Db::conexion()->prepare(
            'INSERT INTO tbl_2_movimientos (contenedor_id,modulo,tipo_evento,detalle_json,usuario_id) VALUES (?,?,?,?,?)'
        );
        $st->execute([
            $contenedorId, $modulo, $evento,
            json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), Auth::usuario()['id'] ?? null,
        ]);
    }
}
