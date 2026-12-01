<?php
namespace App\Nucleo;

/** Control del código distribuible. Las rutas privadas autorizadas se excluyen. */
class Secretos
{
    public static function detectar(string $raiz): array
    {
        $raiz = rtrim($raiz, '/\\');
        $iterador = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS),
            function ($archivo) use ($raiz): bool {
                if ($archivo->isLink()) return false;
                $relativo = str_replace('\\', '/', substr($archivo->getPathname(), strlen($raiz) + 1));
                return !in_array($relativo, ['vendor','.git','storage','claves','config/config.php'], true);
            }
        ));
        $hallazgos = [];
        foreach ($iterador as $archivo) {
            if (!$archivo->isFile()) continue;
            $relativo = str_replace('\\', '/', substr($archivo->getPathname(), strlen($raiz) + 1));
            $extension = strtolower($archivo->getExtension());
            if (in_array($extension, ['pem','key','p12','pfx'], true)) {
                $hallazgos[] = $relativo;
                continue;
            }
            if (!in_array($extension, ['php','json','js','mjs','sql','md','txt','env','ini','yml','yaml'], true)) continue;
            $texto = file_get_contents($archivo->getPathname());
            if ($texto === false) throw new \RuntimeException('No se pudo revisar ' . $relativo);
            if (preg_match('/-----BEGIN (?:RSA |EC |OPENSSH |ENCRYPTED )?PRIVATE KEY-----/', $texto)
                || preg_match('/\beyJ[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{30,}\b/', $texto)
                || preg_match('/\bsk-(?:proj-)?[A-Za-z0-9_-]{30,}\b/', $texto)) $hallazgos[] = $relativo;
        }
        sort($hallazgos);
        return array_values(array_unique($hallazgos));
    }
}
