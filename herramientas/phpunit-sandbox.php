<?php
// Adaptador opcional para el sandbox Windows de Codex; no usar en producción.
if (!function_exists('is_readable')) {
 function is_readable(string $filename): bool {
  if (is_dir($filename)) return true;
  $h = @fopen($filename, 'rb'); if ($h === false) return false;
  fclose($h); return true;
 }
}
require dirname(__DIR__).'/vendor/phpunit/phpunit/phpunit';
