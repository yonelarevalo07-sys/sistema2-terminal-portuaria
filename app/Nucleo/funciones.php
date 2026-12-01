<?php

/** Escapa texto para imprimirlo en HTML. */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Los tipos auxiliares de cada modelo comparten su archivo y conservan sus nombres.
spl_autoload_register(static function (string $clase): void {
    static $modulos = [
        'App\\Modulos\\M01Estiba\\Reglas' => 'M01Estiba',
        'App\\Modulos\\M02Patio\\Reglas' => 'M02Patio',
        'App\\Modulos\\M03Maquinas\\Gemelo' => 'M03Maquinas',
        'App\\Modulos\\M04OperacionesBuque\\Manifiesto' => 'M04OperacionesBuque',
        'App\\Modulos\\M04OperacionesBuque\\Secuencia' => 'M04OperacionesBuque',
        'App\\Modulos\\M05Gate\\VerificadorSalida' => 'M05Gate',
        'App\\Modulos\\M05Gate\\ControlesSalida' => 'M05Gate',
        'App\\Modulos\\M05Gate\\Reglas' => 'M05Gate',
        'App\\Modulos\\M06Reefer\\Reglas' => 'M06Reefer',
        'App\\Modulos\\M09Tasas\\CargosCarga' => 'M09Tasas',
        'App\\Modulos\\M09Tasas\\Reglas' => 'M09Tasas',
        'App\\Modulos\\M10Demoras\\Reglas' => 'M10Demoras',
        'App\\Modulos\\M12Eir\\Reglas' => 'M12Eir',
        'App\\Modulos\\M13Pbip\\Reglas' => 'M13Pbip',
        'App\\Modulos\\M14Batimetria\\Reglas' => 'M14Batimetria',
        'App\\Modulos\\M15Practicaje\\Reglas' => 'M15Practicaje',
        'App\\Modulos\\M17Reportes\\Catalogo' => 'M17Reportes',
        'App\\Modulos\\M17Reportes\\Csv' => 'M17Reportes',
        'App\\Modulos\\M17Reportes\\Filtro' => 'M17Reportes',
        'App\\Modulos\\M17Reportes\\Fuentes' => 'M17Reportes',
        'App\\Modulos\\M17Reportes\\Pdf' => 'M17Reportes',
        'App\\Modulos\\M18Tickets\\Reglas' => 'M18Tickets',
        'App\\Modulos\\M19Precintos\\Firma' => 'M19Precintos',
        'App\\Modulos\\M19Precintos\\Reglas' => 'M19Precintos',
        'App\\Modulos\\M20Tiempos\\Reglas' => 'M20Tiempos',
    ];

    if (isset($modulos[$clase])) {
        require_once __DIR__ . '/../Modulos/' . $modulos[$clase] . '/Modelo.php';
    }
});
