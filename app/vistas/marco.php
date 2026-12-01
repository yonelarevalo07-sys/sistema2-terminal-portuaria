<?php
use App\Nucleo\{Csrf, Permisos};
$rutaActual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$esModulo = preg_match('#^/m(?:0[1-9]|1[0-9]|20)(?:/|$)#', $rutaActual) === 1;
$icono = static fn(string $nombre): string => '<svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#'.$nombre.'"></use></svg>';
$disponibles = array_values(array_filter($menu, fn($m) => $m['disponible'] ?? false));
$pendientes = array_values(array_filter($menu, fn($m) => !($m['disponible'] ?? false)));
$grupos = [
    'Operación portuaria' => ['m04', 'm01', 'm02', 'm03', 'm05', 'm16'],
    'Carga y seguridad' => ['m06', 'm07', 'm08', 'm12', 'm13', 'm19'],
    'Marina y equipos' => ['m14', 'm15', 'm11'],
    'Gestión y documentos' => ['m09', 'm10', 'm17', 'm18', 'm20'],
];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#0d2635">
    <title><?= e($titulo ?? 'Sistema 2') ?> · TPBS</title>
    <link rel="icon" href="/assets/img/marca.svg" type="image/svg+xml">
    <?php if (in_array($rutaActual, ['/', '/login', '/registro'], true)): ?><link rel="preload" as="image" href="/assets/img/terminal-blue-hour.png"><?php endif ?>
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="preload" href="/assets/fuentes/Manrope-variable.ttf" as="font" type="font/ttf" crossorigin>
    <link rel="stylesheet" href="/assets/css/profesional.css?v=20261115f">
    <?php if ($usuario): ?>
    <link rel="stylesheet" href="/assets/css/modulos.css?v=20261115f">
    <?php if ($rutaActual === '/'): ?><link rel="stylesheet" href="/assets/css/panel.css?v=20261115f"><?php endif ?>
    <?php else: ?>
    <link rel="stylesheet" href="/assets/css/acceso.css?v=20261115f">
    <?php endif ?>
    <script src="/assets/js/interfaz.js?v=20261115f" defer></script>
</head>
<body class="<?= $usuario ? 'app-layout' : 'auth-layout' ?>">
<a class="skip-link" href="#contenido">Ir al contenido</a>
<?= $avisoCifrado ?>
<div class="app-shell">
<?php if ($usuario): ?>
<button class="nav-backdrop" type="button" aria-label="Cerrar menú" tabindex="-1" hidden></button>
<aside class="sidebar" id="app-navigation" aria-label="Navegación principal">
    <button class="nav-close" id="nav-close" type="button" aria-label="Cerrar menú">×</button>
    <a class="brand" href="/"><span class="brand-symbol"><?= $icono('anchor') ?></span><span>BAHÍA SERENA<small>TERMINAL PORTUARIA</small></span></a>
    <div class="sidebar-divider"></div>
    <nav class="primary-nav" aria-label="Módulos de la terminal">
        <a href="/" class="nav-link <?= $rutaActual === '/' ? 'is-active' : '' ?>" <?= $rutaActual === '/' ? 'aria-current="page"' : '' ?>><?= $icono('grid') ?><span>Inicio</span></a>
        <?php foreach ($grupos as $nombreGrupo => $codigos): ?>
            <?php $items = array_values(array_filter($disponibles, fn($m) => in_array($m['codigo'], $codigos, true))); ?>
            <?php if (!$items) continue; ?>
            <div class="nav-group">
                <p class="nav-caption"><?= e($nombreGrupo) ?></p>
                <?php foreach ($codigos as $codigo): ?>
                    <?php foreach ($items as $m): if ($m['codigo'] !== $codigo) continue; $activo = $rutaActual === $m['ruta'] || str_starts_with($rutaActual, $m['ruta'].'/'); ?>
                    <a href="<?= e($m['ruta']) ?>" class="nav-link <?= $activo ? 'is-active' : '' ?>" <?= $activo ? 'aria-current="page"' : '' ?>>
                        <?= $icono($m['icono'] ?? 'shield') ?><span><?= e($m['nombre']) ?></span><small class="nav-code" aria-hidden="true"><?= e(substr($codigo, 1)) ?></small>
                    </a>
                    <?php endforeach ?>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
        <?php if (Permisos::puede('admin', 'ver')): ?>
        <div class="nav-group"><p class="nav-caption">Administración</p>
            <a href="/admin" class="nav-link <?= $rutaActual === '/admin' ? 'is-active' : '' ?>" <?= $rutaActual === '/admin' ? 'aria-current="page"' : '' ?>><?= $icono('users') ?><span>Usuarios y permisos</span></a>
            <a href="/admin/catalogo" class="nav-link <?= $rutaActual === '/admin/catalogo' ? 'is-active' : '' ?>" <?= $rutaActual === '/admin/catalogo' ? 'aria-current="page"' : '' ?>><?= $icono('layers') ?><span>Catálogo</span></a>
        </div>
        <?php endif ?>
    </nav>
    <?php if ($pendientes): ?>
    <details class="nav-roadmap"><summary><?= $icono('layers') ?><span>Módulos pendientes</span><b><?= count($pendientes) ?></b></summary><div class="nav-roadmap-list"><?php foreach ($pendientes as $m): ?><div class="menu-pendiente"><span><?= e(strtoupper($m['codigo'])) ?></span><?= e($m['nombre']) ?></div><?php endforeach ?></div></details>
    <?php endif ?>
    <div class="sidebar-bottom"><span class="environment-dot"></span><div><b>Bahía Serena · Sistema 2</b><small>Registros propios</small></div></div>
</aside>
<?php endif ?>
<div class="app-surface">
<header class="topbar">
    <?php if ($usuario): ?>
    <div class="topbar-start"><button class="menu-toggle" id="nav-toggle" type="button" aria-label="Abrir menú" aria-controls="app-navigation" aria-expanded="false"><?= $icono('menu') ?></button><div class="breadcrumb"><span>ESPACIO DE TRABAJO</span><b><?= e($titulo ?? 'Sistema 2') ?></b></div></div>
    <button class="module-search-trigger" id="module-search-open" type="button" aria-label="Buscar módulo" aria-controls="module-search" aria-haspopup="dialog" aria-keyshortcuts="Control+K Meta+K"><?= $icono('search') ?><span>Buscar módulo...</span><kbd>Ctrl K</kbd></button>
    <div class="account-area"><span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($usuario['nombre'], 0, 1))) ?></span><div class="account-label"><b><?= e($usuario['nombre']) ?></b><small><?= e($usuario['rol']) ?></small></div><form method="post" action="/salir"><?= Csrf::campo() ?><button class="logout-button" title="Cerrar sesión"><?= $icono('logout') ?><span>Salir</span></button></form></div>
    <?php else: ?>
    <a class="auth-brand" href="/"><span class="brand-symbol"><?= $icono('anchor') ?></span><span>BAHÍA SERENA<small>TERMINAL PORTUARIA</small></span></a><span class="header-label">Registros propios</span>
    <?php endif ?>
</header>
<main id="contenido" <?= $esModulo ? 'class="module-workspace"' : '' ?> tabindex="-1"><?= $contenido ?></main>
<footer class="app-footer"><span>Bahía Serena <span class="footer-dot">/</span> Terminal portuaria</span><span>SISTEMA 2 <span class="footer-dot">·</span> Gestión conectada</span></footer>
</div></div>
<?php if ($usuario): ?>
<dialog class="command-dialog" id="module-search" aria-labelledby="module-search-title">
<h2 class="visually-hidden" id="module-search-title">Navegación rápida</h2>
<div class="command-dialog-head"><?= $icono('search') ?><input id="module-search-input" type="search" placeholder="¿A qué módulo quieres ir?" aria-label="Buscar módulos" autocomplete="off" spellcheck="false"><button type="button" id="module-search-close" aria-label="Cerrar búsqueda">Esc</button></div>
<nav class="command-results" aria-label="Módulos disponibles">
<a class="command-result" href="/"><?= $icono('grid') ?><span>Inicio</span></a>
<?php foreach ($disponibles as $m): ?><a class="command-result" href="<?= e($m['ruta']) ?>"><?= $icono($m['icono'] ?? 'shield') ?><span><?= e($m['nombre']) ?></span><small><?= e(strtoupper($m['codigo'])) ?></small></a><?php endforeach ?>
<?php if (Permisos::puede('admin', 'ver')): ?>
<a class="command-result" href="/admin"><?= $icono('users') ?><span>Usuarios y permisos</span></a>
<a class="command-result" href="/admin/catalogo"><?= $icono('layers') ?><span>Catálogo</span><small>Navieras, buques y contenedores</small></a>
<?php endif ?>
</nav>
<p class="command-no-results" id="module-search-empty" role="status" hidden>No se encontraron módulos con ese nombre.</p>
<div class="command-dialog-footer"><b>↑ ↓</b> para recorrer · <b>Enter</b> para abrir · <b>Esc</b> para cerrar</div>
</dialog>
<?php endif ?>
</body>
</html>
