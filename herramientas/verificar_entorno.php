<?php
// Comprobación local, sin cambiar configuración ni descargar software.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$errores=[];
if(version_compare(PHP_VERSION,'8.3.0','<'))$errores[]='Se necesita PHP 8.3 o posterior.';
foreach(['pdo_sqlite','sqlite3','openssl','mbstring','dom','xml','xmlwriter','simplexml'] as $extension)if(!extension_loaded($extension))$errores[]='Falta la extensión PHP: '.$extension;
if(!defined('PASSWORD_ARGON2ID'))$errores[]='PHP debe tener soporte Argon2id.';
if(!is_file(dirname(__DIR__).'/vendor/autoload.php'))$errores[]='Falta vendor/. Ejecute composer install desde la raíz del proyecto.';
if($errores){fwrite(STDERR,implode(PHP_EOL,$errores).PHP_EOL.'Revise php --ini para localizar el php.ini activo.'.PHP_EOL);exit(1);}
echo 'Entorno correcto: PHP '.PHP_VERSION.', SQLite, OpenSSL, Argon2id y extensiones de pruebas/QR disponibles.'.PHP_EOL;
