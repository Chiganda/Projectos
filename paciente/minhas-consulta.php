<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Minhas Consultas';
$menuActivo = 'paciente/minhas-consulta.php';

$idUtilizador = utilizador_actual_id();

$mensagemErro = '';
$pedidos = [];
$consultas = [];
$idPaciente = null;

try {
    // Identificar o paciente autenticado.
    $stmtPaciente = $pdo->prepare("
        SELECT id_paciente
        FROM pacientes
        WHERE id_utilizador = :id_utilizador
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmtPaciente->execute([
        'id_utilizador' => $idUtilizador
    ]);

    $idPaciente = $stmtPaciente->fetchColumn();

    if (!$idPaciente) {
        throw new RuntimeException(
            'Não foi encontrado um registo de paciente associado à tua conta.'
        );
    }

    // Pedidos de consulta enviados pelo paciente.
    $stmtPedidos = $pdo->prepare("
        SELECT
            pc.id_pedido,
            pc.data_preferida,
            pc.hora_preferida,
            pc.motivo,
            pc.estado,
            pc.observacoes_recepcao,
            pc.data_pedido,
            pc.id_consulta,
            e.nome AS especialidade
        FROM pedidos_consulta pc
        INNER JOIN especialidades e
            ON e.id_especialidade = pc.id_especialidade
        WHERE pc.id_paciente = :id_paciente
        ORDER BY pc.data_pedido DESC
    ");

    $stmtPedidos->execute([
        'id_paciente' => $idPaciente
    ]);

    $pedidos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

    // Consultas efectivamente marcadas para o paciente.
    $stmtConsultas = $pdo->prepare("
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.hora_fim,
            c.estado,
            c.motivo,
            u.nome AS medico,
            e.nome AS especialidade
        FROM consultas c
        INNER JOIN medicos m
            ON m.id_medico = c.id_medico
        INNER JOIN utilizadores u
            ON u.id_utilizador = m.id_utilizador
        INNER JOIN especialidades e
            ON e.id_especialidade = m.id_especialidade
        WHERE c.id_paciente = :id_paciente
        ORDER BY c.data_consulta DESC, c.hora DESC
    ");

    $stmtConsultas->execute([
        'id_paciente' => $idPaciente
    ]);

    $consultas = $stmtConsultas->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $mensagemErro = $e->getMessage();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">

    <div class="page-header">
        <div>
            <h1>Minhas Consultas</h1>
            <p>Acompanha os teus pedidos e as consultas marcadas.</p>
        </div>

        <a href="<?= e(url('paciente/solicitar-consulta.php')) ?>"
           class="btn btn-primary">
            + Solicitar Consulta
        </a>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php else: ?>

        <!-- PEDIDOS DE CONSULTA -->
        <section class="content-section">

            <div class="section-header">
                <h2>Os meus pedidos</h2>
                <span class="badge">
                    <?= count($pedidos) ?> pedido(s)
                </span>
            </div>

            <?php if (empty($pedidos)): ?>

                <div class="empty-state">
                    <h3>Nenhum pedido encontrado</h3>
                    <p>Ainda não enviaste nenhum pedido de consulta.</p>
                    <a href="<?= e(url('paciente/solicitar-consulta.php')) ?>"
                       class="btn btn-primary">
                        Solicitar consulta
                    </a>
                </div>

            <?php else: ?>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Especialidade</th>
                                <th>Data pretendida</th>
                                <th>Hora</th>
                                <th>Estado</th>
                                <th>Data do pedido</th>
                                <th>Observações</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($pedidos as $pedido): ?>
                                <?php
                                $estado = $pedido['estado'];

                                $classeEstado = match ($estado) {
                                    'Aprovado' => 'success',
                                    'Rejeitado' => 'danger',
                                    'Cancelado' => 'secondary',
                                    default => 'warning'
                                };
                                ?>

                                <tr>
                                    <td>
                                        <?= e($pedido['especialidade']) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd/m/Y',
                                            strtotime($pedido['data_preferida'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= $pedido['hora_preferida']
                                            ? e(substr($pedido['hora_preferida'], 0, 5))
                                            : 'Qualquer hora' ?>
                                    </td>

                                    <td>
                                        <span class="badge badge-<?= e($classeEstado) ?>">
                                            <?= e($estado) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd/m/Y H:i',
                                            strtotime($pedido['data_pedido'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= !empty($pedido['observacoes_recepcao'])
                                            ? e($pedido['observacoes_recepcao'])
                                            : 'Sem observações' ?>
                                    </td>
                                </tr>

                                <?php if (!empty($pedido['motivo'])): ?>
                                    <tr>
                                        <td colspan="6">
                                            <strong>Motivo informado:</strong>
                                            <?= e($pedido['motivo']) ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>

                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

        <!-- CONSULTAS MARCADAS -->
        <section class="content-section">

            <div class="section-header">
                <h2>Consultas marcadas</h2>
                <span class="badge">
                    <?= count($consultas) ?> consulta(s)
                </span>
            </div>

            <?php if (empty($consultas)): ?>

                <div class="empty-state">
                    <h3>Nenhuma consulta marcada</h3>
                    <p>
                        Quando um pedido for aprovado e uma consulta for
                        marcada pela recepção, os dados aparecerão aqui.
                    </p>
                </div>

            <?php else: ?>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Hora</th>
                                <th>Médico</th>
                                <th>Especialidade</th>
                                <th>Motivo</th>
                                <th>Estado</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($consultas as $consulta): ?>
                                <?php
                                $classeConsulta = match ($consulta['estado']) {
                                    'Concluída' => 'success',
                                    'Cancelada' => 'danger',
                                    'Remarcada' => 'info',
                                    default => 'warning'
                                };
                                ?>

                                <tr>
                                    <td>
                                        <?= e(date(
                                            'd/m/Y',
                                            strtotime($consulta['data_consulta'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= e(substr($consulta['hora'], 0, 5)) ?>
                                        <?php if (!empty($consulta['hora_fim'])): ?>
                                            - <?= e(substr($consulta['hora_fim'], 0, 5)) ?>
                                        <?php endif; ?>
                                    </td>

                                    <td><?= e($consulta['medico']) ?></td>

                                    <td><?= e($consulta['especialidade']) ?></td>

                                    <td>
                                        <?= !empty($consulta['motivo'])
                                            ? e($consulta['motivo'])
                                            : 'Não indicado' ?>
                                    </td>

                                    <td>
                                        <span class="badge badge-<?= e($classeConsulta) ?>">
                                            <?= e($consulta['estado']) ?>
                                        </span>
                                    </td>
                                </tr>

                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
