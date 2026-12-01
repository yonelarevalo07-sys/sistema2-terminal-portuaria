<?php
require dirname(__DIR__).'/vendor/autoload.php';
\App\Nucleo\Config::cargar(dirname(__DIR__).'/config/config.registros.php');
\App\Nucleo\Roles::sembrar(); echo "11 roles y permisos iniciales disponibles.\n";
