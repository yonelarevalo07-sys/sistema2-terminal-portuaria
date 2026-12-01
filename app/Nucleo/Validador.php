<?php
namespace App\Nucleo;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

/** Validación sin transformar los datos. Devuelve [campo => [mensajes]]. */
class Validador
{
    public static function validar(array $datos, array $reglas): array
    {
        $errores = [];
        foreach ($reglas as $campo => $lista) {
            $lista = is_array($lista) ? $lista : explode('|', $lista);
            $normalizadas = [];
            foreach ($lista as $regla) {
                [$nombre, $parametro] = array_pad(explode(':', $regla, 2), 2, null);
                if (!in_array($nombre, ['requerido','entero','decimal','fecha','email','min','max','en','json'], true)
                    || (in_array($nombre, ['min','max'], true) && ($parametro === null || !is_numeric($parametro)))
                    || ($nombre === 'en' && ($parametro === null || $parametro === ''))) {
                    throw new InvalidArgumentException('Regla de validación inválida: ' . $regla);
                }
                $normalizadas[] = [$nombre, $parametro];
            }
            $valor = $datos[$campo] ?? null;
            $vacio = $valor === null || (is_string($valor) && trim($valor) === '') || $valor === [];
            if ($vacio) {
                if (in_array('requerido', $lista, true)) $errores[$campo][] = 'Este campo es obligatorio.';
                continue;
            }
            if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
                $errores[$campo][] = 'Debe enviar un valor simple.';
                continue;
            }
            $texto = (string) $valor;
            $numerico = in_array('entero', $lista, true) || in_array('decimal', $lista, true);
            foreach ($normalizadas as [$nombre, $parametro]) {
                $mensaje = match ($nombre) {
                    'requerido' => null,
                    'entero' => filter_var($valor, FILTER_VALIDATE_INT) !== false ? null : 'Debe ser un entero válido.',
                    'decimal' => preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $texto) && is_finite((float) $texto) ? null : 'Debe ser un decimal con punto.',
                    'fecha' => self::fechaValida($texto) ? null : 'Use una fecha válida con formato AAAA-MM-DD.',
                    'email' => filter_var($texto, FILTER_VALIDATE_EMAIL) ? null : 'Ingrese un correo válido.',
                    'json' => self::jsonValido($texto) ? null : 'Debe contener JSON válido.',
                    'en' => in_array($texto, explode(',', $parametro), true) ? null : 'Seleccione una de las opciones permitidas.',
                    'min' => ($numerico ? (is_numeric($texto) && (float) $texto >= (float) $parametro) : mb_strlen($texto) >= (float) $parametro)
                        ? null : ($numerico ? 'El valor mínimo es ' : 'La longitud mínima es ') . $parametro . '.',
                    'max' => ($numerico ? (is_numeric($texto) && (float) $texto <= (float) $parametro) : mb_strlen($texto) <= (float) $parametro)
                        ? null : ($numerico ? 'El valor máximo es ' : 'La longitud máxima es ') . $parametro . '.',
                };
                if ($mensaje !== null) $errores[$campo][] = $mensaje;
            }
        }
        return $errores;
    }

    private static function fechaValida(string $valor): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) return false;
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        return $fecha !== false && $fecha->format('Y-m-d') === $valor;
    }

    private static function jsonValido(string $valor): bool
    {
        try { json_decode($valor, true, 512, JSON_THROW_ON_ERROR); return true; }
        catch (JsonException) { return false; }
    }
}
