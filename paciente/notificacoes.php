<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Notificações';
$menuActivo = 'paciente/notificacoes.php';

$idUtilizador = utilizador_actual_id();

$notificacoes = [];
$totalNotificacoes = 0;
$totalNaoLidas = 0;
$mensagemErro = '';
$mensagemSucesso = '';

try {

    // Processar acções.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        csrf_validate();

        $acao = trim($_POST['acao'] ?? '');

        if ($acao === 'marcar_lida') {

            $idNotificacao = filter_input(
                INPUT_POST,
                'id_notificacao',
                FILTER_VALIDATE_INT
            );

            if (!$idNotificacao || $idNotificacao <= 0) {
                throw new RuntimeException('Notificação inválida.');
            }

            $stmt = $pdo->prepare("
                UPDATE notificacoes
                SET lida = 1
                WHERE id_notificacao = :id_notificacao
                  AND id_utilizador = :id_utilizador
            ");

            $stmt->execute([
                'id_notificacao' => $idNotificacao,
                'id_utilizador' => $idUtilizador
            ]);

            $mensagemSucesso = 'Notificação marcada como lida.';

        } elseif ($acao === 'marcar_todas') {

            $stmt = $pdo->prepare("
                UPDATE notificacoes
                SET lida = 1
                WHERE id_utilizador = :id_utilizador
                  AND lida = 0
            ");

            $stmt->execute([
                'id_utilizador' => $idUtilizador
            ]);

            $mensagemSucesso = 'Todas as notificações foram marcadas como lidas.';

        } else {
            throw new RuntimeException('Acção inválida.');
        }
    }

    // Total de notificações.
    $stmtTotal = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN lida = 0 THEN 1 ELSE 0 END) AS nao_lidas
        FROM notificacoes
        WHERE id_utilizador = :id_utilizador
    ");

    $stmtTotal->execute([
        'id_utilizador' => $idUtilizador
    ]);

    $resumo = $stmtTotal->fetch(PDO::FETCH_ASSOC);

    $totalNotificacoes = (int)($resumo['total'] ?? 0);
    $totalNaoLidas = (int)($resumo['nao_lidas'] ?? 0);

    // Listar apenas as notificações do paciente autenticado.
    $stmtNotificacoes = $pdo->prepare("
        SELECT
            id_notificacao,
            mensagem,
            lida,
            data_envio
        FROM notificacoes
        WHERE id_utilizador = :id_utilizador
        ORDER BY data_envio DESC, id_notificacao DESC
    ");

    $stmtNotificacoes->execute([
        'id_utilizador' => $idUtilizador
    ]);

    $notificacoes = $stmtNotificacoes->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $mensagemErro = $e->getMessage();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">

    <div class="page-header">
        <div>
            <h1>Notificações</h1>
            <p>Acompanha as mensagens e actualizações da clínica.</p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <?php if ($mensagemSucesso !== ''): ?>
        <div class="alert alert-success">
            <?= e($mensagemSucesso) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMO -->
    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-card-content">
                <span>Total de notificações</span>
                <h2><?= $totalNotificacoes ?></h2>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-card-content">
                <span>Não lidas</span>
                <h2><?= $totalNaoLidas ?></h2>
            </div>
        </div>

    </div>

    <!-- LISTA DE NOTIFICAÇÕES -->
    <section class="content-section">

        <div class="section-header">
            <div>
                <h2>As minhas notificações</h2>
                <p>
                    <?= $totalNaoLidas ?>
                    notificação(ões) por ler.
                </p>
            </div>

            <?php if ($totalNaoLidas > 0): ?>
                <form method="POST">
                    <?= csrf_field() ?>

                    <input type="hidden"
                           name="acao"
                           value="marcar_todas">

                    <button type="submit"
                            class="btn btn-primary">
                        Marcar todas como lidas
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($notificacoes)): ?>

            <div class="empty-state">
                <h3>Sem notificações</h3>
                <p>
                    Ainda não recebeste nenhuma notificação da clínica.
                </p>
            </div>

        <?php else: ?>

            <div class="notification-list">

                <?php foreach ($notificacoes as $notificacao): ?>

                    <div class="notification-item <?= (int)$notificacao['lida'] === 0 ? 'unread' : 'read' ?>">

                        <div class="notification-content">

                            <div class="notification-header">

                                <strong>
                                    <?= (int)$notificacao['lida'] === 0
                                        ? 'Nova notificação'
                                        : 'Notificação' ?>
                                </strong>

                                <?php if ((int)$notificacao['lida'] === 0): ?>
                                    <span class="badge badge-warning">
                                        Não lida
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-success">
                                        Lida
                                    </span>
                                <?php endif; ?>

                            </div>

                            <p>
                                <?= nl2br(e($notificacao['mensagem'])) ?>
                            </p>

                            <small>
                                Enviada em:
                                <?= e(date(
                                    'd/m/Y H:i',
                                    strtotime($notificacao['data_envio'])
                                )) ?>
                            </small>

                        </div>

                        <?php if ((int)$notificacao['lida'] === 0): ?>

                            <form method="POST">
                                <?= csrf_field() ?>

                                <input type="hidden"
                                       name="acao"
                                       value="marcar_lida">

                                <input type="hidden"
                                       name="id_notificacao"
                                       value="<?= (int)$notificacao['id_notificacao'] ?>">

                                <button type="submit"
                                        class="btn btn-secondary">
                                    Marcar como lida
                                </button>
                            </form>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
