<?php

$itensMenu = menu_do_perfil();

?>

<nav class="sidebar-menu">

    <?php foreach ($itensMenu as $item): ?>

        <a href="<?= e($baseUrl . '/' . $item[1]) ?>">
            <span class="menu-icon"><?= e($item[2]) ?></span>
            <span><?= e($item[0]) ?></span>
        </a>

    <?php endforeach; ?>

    <a href="<?= e($baseUrl . '/logout.php') ?>">
        <span class="menu-icon">↪</span>
        <span>Terminar sessão</span>
    </a>

</nav>
