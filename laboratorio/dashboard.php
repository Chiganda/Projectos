<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Dashboard do Laboratório';
$menuActivo = 'laboratorio/dashboard.php';

$totalPedidos = 0;
$pedidosPendentes = 0;
$examesRealizados = 0;
$pedidosCancelados = 0;

$pedidosRecentes = [];
$mensagemErro = '';

try {

    // =========================================
    // ESTATÍSTICAS DOS PEDIDOS DE EXAMES
    // =========================================

    $sqlEstatisticas = "
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN estado = 'Pendente' THEN 1 ELSE 0 END) AS pendentes,
            SUM(CASE WHEN estado = 'Realizado' THEN 1 ELSE 0 END) AS realizados,
            SUM(CASE WHEN estado = 'Cancelado' THEN 1 ELSE 0 END) AS cancelados
        FROM pedidos_exames
    ";

    $stmtEstatisticas = $pdo->query($sqlEstatisticas);
    $estatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);

    if ($estatisticas) {
        $totalPedidos = (int) $estatisticas['total'];
        $pedidosPendentes = (int) $estatisticas['pendentes'];
        $examesRealizados = (int) $estatisticas['realizados'];
        $pedidosCancelados = (int) $estatisticas['cancelados'];
    }

    // =========================================
    // PEDIDOS RECENTES
    // =========================================

    $sqlRecentes = "
        SELECT
            pe.id_pedido,
            pe.tipo_exame,
            pe.data_pedido,
            pe.estado,

            pu.nome AS nome_paciente,
            mu.nome AS nome_medico

        FROM pedidos_exames pe

        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores pu
            ON pu.id_utilizador = p.id_utilizador

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores mu
            ON mu.id_utilizador = m.id_utilizador

        ORDER BY pe.data_pedido DESC, pe.id_pedido DESC

        LIMIT 8
    ";

    $stmtRecentes = $pdo->query($sqlRecentes);
    $pedidosRecentes = $stmtRecentes->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('Erro no dashboard do laboratório: ' . $e->getMessage());

    $mensagemErro = 'Não foi possível carregar os dados do laboratório. Tenta novamente.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.lab-dashboard {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

.lab-dashboard .lab-intro {
    color: #64748b;
    margin-top: -12px;
}

.lab-dashboard .lab-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
}

.lab-dashboard .lab-stat {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.lab-dashboard .lab-stat .stat-label {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 12px;
}

.lab-dashboard .lab-stat .stat-number {
    font-size: 30px;
    font-weight: 700;
    color: #1e293b;
}

.lab-dashboard .lab-stat .stat-description {
    color: #64748b;
    font-size: 12px;
    margin-top: 8px;
}

.lab-dashboard .lab-stat.pending {
    border-left: 4px solid #eab308;
}

.lab-dashboard .lab-stat.completed {
    border-left: 4px solid #16a34a;
}

.lab-dashboard .lab-stat.cancelled {
    border-left: 4px solid #dc2626;
}

.lab-dashboard .lab-stat.total {
    border-left: 4px solid #2563eb;
}

.lab-dashboard .lab-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.lab-dashboard .lab-status.pending {
    background: #fef3c7;
    color: #92400e;
}

.lab-dashboard .lab-status.completed {
    background: #dcfce7;
    color: #166534;
}

.lab-dashboard .lab-status.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.lab-dashboard .lab-empty {
    text-align: center;
    color: #64748b;
    padding: 30px 15px;
}

.lab-dashboard .lab-error {
    background: #fee2e2;
    color: #991b1b;
    padding: 14px;
    border-radius: 8px;
}

.lab-dashboard .table-wrapper {
    overflow-x: auto;
}

.lab-dashboard table {
    width: 100%;
    border-collapse: collapse;
}

.lab-dashboard th,
.lab-dashboard td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.lab-dashboard th {
    color: #475569;
    font-size: 13px;
    background: #f8fafc;
}

@media (max-width: 900px) {
    .lab-dashboard .lab-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .lab-dashboard .lab-stats {
        grid-template-columns: 1fr;
    }
}
</style>

<main class="dashboard-content lab-dashboard">

    <div>
        <h1>Dashboard do Laboratório</h1>

        <p class="lab-intro">
            Acompanha os pedidos de exames e a actividade do laboratório.
        </p>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="lab-error">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="lab-stats">

        <div class="lab-stat total">
            <div class="stat-label">Total de pedidos</div>

            <div class="stat-number">
                <?= e($totalPedidos) ?>
            </div>

            <div class="stat-description">
                Todos os pedidos registados
            </div>
        </div>

        <div class="lab-stat pending">
            <div class="stat-label">Pedidos pendentes</div>

            <div class="stat-number">
                <?= e($pedidosPendentes) ?>
            </div>

            <div class="stat-description">
                Aguardam processamento
            </div>
        </div>

        <div class="lab-stat completed">
            <div class="stat-label">Exames realizados</div>

            <div class="stat-number">
                <?= e($examesRealizados) ?>
            </div>

            <div class="stat-description">
                Marcados como realizados
            </div>
        </div>

        <div class="lab-stat cancelled">
            <div class="stat-label">Pedidos cancelados</div>

            <div class="stat-number">
                <?= e($pedidosCancelados) ?>
            </div>

            <div class="stat-description">
                Pedidos que foram cancelados
            </div>
        </div>

    </section>

    <!-- PEDIDOS RECENTES -->

    <section class="recent-section">

        <h2>Pedidos de Exames Recentes</h2>

        <p>
            Últimos pedidos registados pelos médicos.
        </p>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Paciente</th>
                        <th>Médico</th>
                        <th>Tipo de Exame</th>
                        <th>Data do Pedido</th>
                        <th>Estado</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($pedidosRecentes)): ?>

                        <tr>
                            <td colspan="6" class="lab-empty">
                                Ainda não existem pedidos de exames registados.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($pedidosRecentes as $pedido): ?>

                            <?php
                            $estado = $pedido['estado'];

                            $classeEstado = match ($estado) {
                                'Pendente' => 'pending',
                                'Realizado' => 'completed',
                                'Cancelado' => 'cancelled',
                                default => ''
                            };
                            ?>

                            <tr>

                                <td>
                                    #<?= e($pedido['id_pedido']) ?>
                                </td>

                                <td>
                                    <?= e($pedido['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($pedido['nome_medico']) ?>
                                </td>

                                <td>
                                    <?= e($pedido['tipo_exame']) ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($pedido['data_pedido'])
                                    )) ?>
                                </td>

                                <td>
                                    <span class="lab-status <?= e($classeEstado) ?>">
                                        <?= e($estado) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
