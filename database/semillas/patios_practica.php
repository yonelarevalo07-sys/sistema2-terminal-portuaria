<?php

use App\Modulos\M00Admin\Modelo as Catalogo;
use App\Modulos\M02Patio\Modelo as Patio;
use App\Modulos\M05Gate\Modelo as Gate;
use App\Nucleo\{Contexto, Db};

return static function (DateTimeImmutable $ahora): array {
    $pdo = Db::conexion();
    $altura = Patio::alturaMaxima();
    if ($altura !== 5) {
        throw new DomainException('La configuración actual no habilita los cinco niveles del patio.');
    }

    $estado = $pdo->prepare("SELECT e.nombre AS estado, count(*) AS cantidad
        FROM tbl_2_m2_base p JOIN tbl_2_estatus e ON e.id=p.estatus_id AND e.modulo='m02'
        WHERE json_extract(p.datos_json,'$.bloque')=:bloque GROUP BY e.nombre");
    $grupos = [];
    foreach (range('A', 'G') as $bloque) {
        $estado->execute(['bloque' => $bloque]);
        $porEstado = $estado->fetchAll(PDO::FETCH_KEY_PAIR);
        $libres = (int) ($porEstado['Libre'] ?? 0);
        $ocupadas = (int) ($porEstado['Ocupada'] ?? 0);
        if ($libres + $ocupadas === 1000) {
            $grupos[$bloque] = $libres;
        }

    }
    if (count($grupos) !== 7) {
        throw new DomainException('Los bloques A a G requieren sus mil posiciones habilitadas.');
    }

    Contexto::establecerModulo('admin');
    $naviera = Catalogo::crearEnCatalogo('naviera', [
        'codigo' => 'PTM-PACIFICO',
        'nombre' => 'Pacífico Intermodal · Práctica',
    ]);

    $valoresIso = [];
    $valor = 10;
    foreach (range('A', 'Z') as $letra) {
        if ($valor % 11 === 0) {
            $valor++;
        }
        $valoresIso[$letra] = $valor++;
    }
    $numeroIso = static function (string $prefijo, int $serie) use ($valoresIso): string {
        $base = $prefijo . sprintf('%06d', $serie);
        $suma = 0;
        for ($i = 0; $i < strlen($base); $i++) {
            $suma += ($valoresIso[$base[$i]] ?? (int) $base[$i]) * (1 << $i);
        }
        return $base . ($suma % 11 % 10);
    };

    Contexto::establecerModulo('m05');
    $horario = (new Gate())->horario();
    if (!preg_match('/^(\d{2}):(\d{2})$/D', $horario['hora_apertura'], $apertura)) {
        throw new DomainException('El horario de Gate requiere una hora de apertura válida.');
    }
    $agregados = [];
    foreach ($grupos as $bloque => $cantidad) {
        $fecha = $ahora->modify($bloque === array_key_first($grupos) ? '-4 days' : '-3 days')
            ->setTime((int) $apertura[1], (int) $apertura[2]);
        $gate = new Gate(reloj: static fn(): DateTimeImmutable => $fecha);
        $unidad = 1;
        while ($unidad <= $cantidad) {
            $identificadores = [];
            $ultima = min($unidad + 199, $cantidad);
            for (; $unidad <= $ultima; $unidad++) {
                $numero = $numeroIso('PT' . $bloque . 'U', $unidad);
                Contexto::establecerModulo('admin');
                $id = Catalogo::crearEnCatalogo('contenedor', [
                    'numero' => $numero,
                    'tamano' => '20',
                    'naviera_id' => (string) $naviera,
                ]);
                Contexto::establecerModulo('m05');
                $gate->registrar([
                    'contenedor_id' => (string) $id,
                    'tipo' => 'entrada',
                    'placa' => 'PRA-' . $bloque . sprintf('%02d', $unidad % 20 + 1),
                    'carril' => (string) ($unidad % 6 + 1),
                    'chofer' => 'Conductor de práctica · Lote ' . $bloque,
                ]);
                $identificadores[] = $id;
            }
            Contexto::establecerModulo('m02');
            Patio::asignarVarios($identificadores, $bloque);
        }
        $estado->execute(['bloque' => $bloque]);
        if ((int) ($estado->fetchAll(PDO::FETCH_KEY_PAIR)['Ocupada'] ?? 0) !== 1000) {
            throw new LogicException('El bloque ' . $bloque . ' no quedó completo.');
        }
        $agregados[$bloque] = ['ocupadas' => 1000, 'nuevas' => $cantidad];
    }
    Contexto::establecerModulo('admin');
    return $agregados;
};
