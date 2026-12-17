<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();

$pageTitle = 'Em construção';

require_once __DIR__ . '/includes/header.php';
?>

<main class="dashboard-content">

    <h1>Área em construção</h1>

    <p>
        O módulo do teu perfil ainda não está disponível.
        Volta mais tarde ou contacta o administrador.
    </p>

    <p>
        Sessão iniciada como
        <strong><?= e($_SESSION['nome'] ?? 'Utilizador') ?></strong>.
    </p>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
