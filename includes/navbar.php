
<?php
$nomeNavbar = $_SESSION['nome'] ?? 'Utilizador';
$perfilNavbar = $_SESSION['perfil'] ?? 'Utilizador';
?>

<div class="navbar-user">
    <div class="navbar-user-info">
        <span class="navbar-user-name">
            <?= e($nomeNavbar) ?>
        </span>
        <small class="navbar-user-role">
            <?= e(ucfirst($perfilNavbar)) ?>
        </small>
    </div>
</div>
