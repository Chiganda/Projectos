<?php

$itensMenu  = menu_do_perfil();
$paginaAtual = $_SERVER['SCRIPT_NAME'] ?? '';

?>

<nav class="sidebar-menu" aria-label="Menu principal">

    <?php foreach ($itensMenu as $item): ?>
        <?php $activo = str_ends_with($paginaAtual, '/' . $item[1]); ?>

        <a href="<?= e(url($item[1])) ?>"
           class="<?= $activo ? 'active' : '' ?>"
           <?= $activo ? 'aria-current="page"' : '' ?>>
            <span class="menu-icon"><?= e($item[2]) ?></span>
            <span><?= e($item[0]) ?></span>
        </a>

    <?php endforeach; ?>

    <form method="POST" action="<?= e(url('logout.php')) ?>" class="logout-form">
        <?= csrf_field() ?>
        <button type="submit" class="logout-button">
            <span class="menu-icon">↪</span>
            <span>Terminar sessão</span>
        </button>
    </form>

</nav>
