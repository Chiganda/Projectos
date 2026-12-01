
<?php
$baseUrl = '/TCC-VMC/sisclinic-vmc';

// Carregar identidade do sistema.
$stmtConfigHeader = $pdo->query("
    SELECT chave, valor
    FROM configuracoes
    WHERE chave IN (
        'nome_instituicao',
        'nome_sistema',
        'logotipo'
    )
");

$configHeader = [];

foreach ($stmtConfigHeader->fetchAll() as $item) {
    $configHeader[$item['chave']] = $item['valor'];
}

$nomeInstituicao = $configHeader['nome_instituicao']
    ?? 'Centro de Saúde VMC';

$nomeSistema = $configHeader['nome_sistema']
    ?? 'SisClinic VMC';

$logotipo = trim((string)($configHeader['logotipo'] ?? ''));

$pageTitle = $pageTitle ?? $nomeSistema;

$caminhoLogotipo = $logotipo !== ''
    ? $baseUrl . '/' . ltrim($logotipo, '/')
    : '';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e($nomeSistema) ?></title>    <link rel="stylesheet"
          href="<?= $baseUrl ?>/public/css/admin.css?v=<?= filemtime(__DIR__ . '/../public/css/admin.css') ?>">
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
        <nav>
            <?php require __DIR__ . '/sidebar.php'; ?>
        </nav>
    </aside>

    <div class="main-area">
       <header class="topbar">
    <?php require_once __DIR__ . '/navbar.php'; ?>
       </header>