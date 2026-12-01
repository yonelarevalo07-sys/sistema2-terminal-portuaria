<?php

use App\Nucleo\Permisos;

switch ($seccionVista) {
    case 'inicio': ?>
<?php


$visitas = $visitas ?? [];
$patio = $patio ?? null;
$ahora = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
$meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fecha = static function (?string $valor): string {
    if (!$valor) return 'Sin fecha';
    try {
        return (new DateTimeImmutable($valor))->setTimezone(new DateTimeZone('America/Lima'))->format('d/m · H:i');
    } catch (Exception) {
        return 'Sin fecha';
    }
};
$atajos = array_filter([
    ['m04', '/m04', 'Visitas de buques', 'Programación y maniobras', 'ship'],
    ['m05', '/m05', 'Control de Gate', 'Ingresos y salidas', 'gate'],
    ['m02', '/m02', 'Gestión de patio', 'Posiciones y movimientos', 'box'],
    ['m03', '/m03', 'Maquinaria', 'Inventario y disponibilidad', 'crane'],
    ['m09', '/m09', 'Facturación', 'Tasas y liquidaciones', 'layers'],
    ['m17', '/m17', 'Reportes', 'Consulta y exportación', 'chart'],
], fn ($a) => Permisos::puede($a[0], 'ver'));
$gemelos = array_filter([
    ['m02', '/m02/3d', 'Patio de contenedores', 'box'],
    ['m03', '/m03/3d', 'Grúas y vehículos', 'crane'],
    ['m01', '/m01', 'Estiba del buque', 'ship'],
], fn ($g) => Permisos::puede($g[0], 'ver'));
$clasesEstado = [
    'Programada' => 'scheduled', 'Atracada' => 'berthed', 'Operando' => 'working',
    'Zarpó' => 'departed', 'Cancelada' => 'cancelled',
];
$catalogos = [
    'navieras' => ['Navieras', 'Compañías registradas', 'layers'],
    'buques' => ['Buques', 'Flota del catálogo', 'ship'],
    'contenedores' => ['Contenedores', 'Unidades registradas', 'box'],
];
$mostrarVisitas = Permisos::puede('m04', 'ver');
?>
<div class="operations-page ops-dashboard">
    <header class="ops-heading">
        <div>
            <p class="ops-eyebrow">VISTA GENERAL DE LA TERMINAL</p>
            <h1>Centro de operaciones</h1>
            <p class="ops-heading-description">Consulta los registros y las herramientas de tu operación.</p>
        </div>
        <div class="ops-heading-tools">
            <div class="ops-date">
                <span><?= e($ahora->format('d') . ' ' . $meses[(int) $ahora->format('n') - 1] . ' ' . $ahora->format('Y')) ?></span>
                <small>Consulta · <?= e($ahora->format('H:i')) ?>, Lima</small>
            </div>
            <button id="actualizar-panel" type="button" class="ops-refresh" aria-label="Actualizar panel">
                <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#refresh"></use></svg>
                <span>Actualizar</span>
            </button>
        </div>
    </header>

    <?php if ($usuario): ?>
    <div class="ops-profile" aria-label="Perfil de empleado">
        <span class="ops-profile-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($usuario['nombre'], 0, 1))) ?></span>
        <div class="ops-profile-person"><strong><?= e($usuario['nombre']) ?></strong><span>Tu espacio de trabajo</span></div>
        <div class="ops-profile-role"><span>Tipo de empleado</span><b><?= e($usuario['rol']) ?></b></div>
        <span class="ops-profile-assigned"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg>Perfil asignado</span>
    </div>
    <?php endif ?>

    <?php if ($cifras): ?>
    <div class="ops-metrics ops-metrics--<?= count($cifras) ?>" aria-label="Registros de la terminal">
        <?php foreach ($cifras as $nombre => $cantidad): $catalogo = $catalogos[$nombre]; ?>
        <article class="ops-metric ops-metric--<?= e($nombre) ?>">
            <div class="ops-metric-heading"><span><?= e($catalogo[0]) ?></span><span class="ops-metric-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#<?= e($catalogo[2]) ?>"></use></svg></span></div>
            <strong><?= e(number_format($cantidad, 0, ',', ' ')) ?></strong>
            <div class="ops-metric-caption"><span><?= e($catalogo[1]) ?></span><span>CATÁLOGO</span></div>
        </article>
        <?php endforeach ?>
    </div>
    <?php endif ?>

    <div class="ops-workspace <?= !$mostrarVisitas ? 'ops-workspace--limited' : '' ?>">
        <?php if ($mostrarVisitas): ?>
        <section class="ops-card ops-visits <?= $patio === null ? 'ops-visits--wide' : '' ?>" aria-labelledby="ops-visits-title">
            <div class="ops-card-heading">
                <div><p class="ops-section-label">TRÁFICO MARÍTIMO</p><h2 id="ops-visits-title">Últimas visitas</h2></div>
                <a href="/m04" class="ops-text-link">Ver programación<svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
            </div>
            <?php if ($visitas): ?>
            <div class="scroll ops-table-scroll">
                <table class="ops-visits-table">
                    <thead><tr><th scope="col">Buque / visita</th><th scope="col">Muelle</th><th scope="col">ETA · Lima</th><th scope="col">Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($visitas as $v): ?>
                        <tr>
                            <td><a class="ops-vessel" href="/m04/<?= (int) $v['id'] ?>"><span class="ops-vessel-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#ship"></use></svg></span><span><b><?= e($v['buque']) ?></b><small><?= e($v['codigo']) ?></small></span></a></td>
                            <td><span class="ops-berth"><?= isset($v['datos']['muelle']) ? 'M' . (int) $v['datos']['muelle'] : '—' ?></span></td>
                            <td class="ops-eta"><?= e($fecha($v['datos']['eta'] ?? null)) ?></td>
                            <td><span class="ops-state ops-state--<?= e($clasesEstado[$v['estado']] ?? 'scheduled') ?>"><?= e($v['estado']) ?></span></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="ops-empty">
                <span class="ops-empty-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#ship"></use></svg></span>
                <h3>Aún no hay visitas registradas</h3>
                <p>Consulta la programación de buques para comenzar.</p>
                <a href="/m04" class="ops-text-link">Abrir programación<svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
            </div>
            <?php endif ?>
            <div class="ops-card-footer"><span>Últimos <?= count($visitas) ?> registros</span><span>Hora estimada de llegada · Lima</span></div>
        </section>
        <?php endif ?>

        <?php if ($patio !== null): $total = array_sum($patio); $ocupacion = $total > 0 ? $patio['Ocupada'] / $total * 100 : 0; ?>
        <section class="ops-card ops-yard" aria-labelledby="ops-yard-title">
            <div class="ops-card-heading"><div><p class="ops-section-label">PATIO DE CONTENEDORES</p><h2 id="ops-yard-title">Ocupación actual</h2></div><a href="/m02" class="ops-icon-link" aria-label="Ver patio"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a></div>
            <div class="ops-yard-chart">
                <svg viewBox="0 0 176 176" role="img" aria-label="<?= e(number_format($ocupacion, 2, ',', ' ')) ?> por ciento ocupado">
                    <circle class="ops-ring-track" cx="88" cy="88" r="68"/>
                    <circle class="ops-ring-fill" cx="88" cy="88" r="68" pathLength="100" stroke-dasharray="<?= e((string) round($ocupacion, 3)) ?> 100"/>
                    <text x="88" y="86" class="ops-ring-number"><?= e(number_format($ocupacion, 2, ',', ' ')) ?>%</text>
                    <text x="88" y="107" class="ops-ring-label">OCUPADO</text>
                </svg>
                <p><?= e(number_format($total, 0, ',', ' ')) ?> <span>posiciones en el patio</span></p>
            </div>
            <dl class="ops-yard-legend">
                <div><dt><i class="ops-key-occupied"></i>Ocupadas</dt><dd><?= e(number_format($patio['Ocupada'], 0, ',', ' ')) ?></dd></div>
                <div><dt><i class="ops-key-free"></i>Libres</dt><dd><?= e(number_format($patio['Libre'], 0, ',', ' ')) ?></dd></div>
                <div><dt><i class="ops-key-blocked"></i>Bloqueadas</dt><dd><?= e(number_format($patio['Bloqueada'], 0, ',', ' ')) ?></dd></div>
            </dl>
            <a class="ops-yard-action" href="/m02">Consultar posiciones<svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
        </section>
        <?php endif ?>

        <?php if ($gemelos): ?>
        <section class="ops-digital" aria-labelledby="ops-digital-title">
            <img src="/assets/img/terminal-blue-hour.png" alt="" class="ops-digital-image" aria-hidden="true">
            <div class="ops-digital-copy">
                <span class="ops-digital-badge"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#layers"></use></svg>GEMELO DIGITAL</span>
                <h2 id="ops-digital-title">La terminal en 3D.</h2>
                <p>Explora el patio, los equipos y la estiba desde sus vistas interactivas.</p>
                <nav class="ops-digital-links" aria-label="Vistas de la terminal en 3D">
                    <?php foreach ($gemelos as $g): ?>
                    <a href="<?= e($g[1]) ?>"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#<?= e($g[3]) ?>"></use></svg><span><?= e($g[2]) ?></span><svg class="ui-icon ops-digital-arrow" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
                    <?php endforeach ?>
                </nav>
            </div>
        </section>
        <?php endif ?>

        <section class="ops-card ops-shortcuts <?= !$gemelos ? 'ops-shortcuts--wide' : '' ?>" aria-labelledby="ops-shortcuts-title">
            <div class="ops-card-heading"><div><p class="ops-section-label">TU ESPACIO DE TRABAJO</p><h2 id="ops-shortcuts-title">Accesos de operación</h2></div><span class="ops-count-label">Según tu perfil</span></div>
            <?php if ($atajos): ?>
            <nav class="ops-shortcut-list" aria-label="Accesos operativos">
                <?php foreach ($atajos as $a): ?>
                <a class="ops-shortcut" href="<?= e($a[1]) ?>"><span class="ops-shortcut-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#<?= e($a[4]) ?>"></use></svg></span><span><b><?= e($a[2]) ?></b><small><?= e($a[3]) ?></small></span><svg class="ui-icon ops-shortcut-arrow" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
                <?php endforeach ?>
            </nav>
            <?php else: ?>
            <div class="ops-empty ops-empty--shortcuts"><span class="ops-empty-icon"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#grid"></use></svg></span><h3>Herramientas de tu perfil</h3><p>Encuentra los módulos habilitados para tu función en el menú de navegación.</p></div>
            <?php endif ?>
        </section>
    </div>
</div>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
