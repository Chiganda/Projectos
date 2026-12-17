<?php
$baseUrl = BASE_URL;

// Identidade do sistema (lida uma só vez por pedido, em config()).
$nomeInstituicao = config('nome_instituicao', 'Centro de Saúde VMC');
$nomeSistema     = config('nome_sistema', 'SisClinic VMC');
$logotipo        = trim((string) config('logotipo', ''));

$pageTitle = $pageTitle ?? $nomeSistema;

$caminhoLogotipo = $logotipo !== ''
    ? $baseUrl . '/' . ltrim($logotipo, '/')
    : '';

$ficheiroCss = __DIR__ . '/../public/css/admin.css';
$versaoCss   = is_file($ficheiroCss) ? filemtime($ficheiroCss) : 1;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e($nomeSistema) ?></title>
    <link rel="stylesheet"
          href="<?= e($baseUrl) ?>/public/css/admin.css?v=<?= (int) $versaoCss ?>">
</head>
<body>

<div class="app-layout">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <?php if ($caminhoLogotipo !== ''): ?>
                <img
                    src="<?= e($caminhoLogotipo) ?>"
                    alt="Logótipo da instituição"
                    style="max-width: 130px; max-height: 70px; object-fit: contain;"
                >
            <?php endif; ?>

            <h2><?= e($nomeSistema) ?></h2>
            <small><?= e($nomeInstituicao) ?></small>
        </div>

        <?php require __DIR__ . '/sidebar.php'; ?>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <?php require_once __DIR__ . '/navbar.php'; ?>
        </header>
