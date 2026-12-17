<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Dashboard da Farmácia';
$menuActivo = 'farmacia/dashboard.php';

$totalMedicamentos = 0;
$stockBaixo = 0;
$prescricoesActivas = 0;
$dispensacoesConcluidas = 0;

$dispensacoesRecentes = [];
$mensagemErro = '';

try {

    // =========================================
    // ESTATÍSTICAS DOS MEDICAMENTOS E STOCK
    // =========================================

    $sqlMedicamentos = "
        SELECT
            COUNT(*) AS total,

            SUM(
                CASE
                    WHEN COALESCE(s.total_stock, 0) <= m.stock_minimo
                    THEN 1
                    ELSE 0
                END
            ) AS stock_baixo

        FROM medicamentos m

        LEFT JOIN (
            SELECT
                id_medicamento,
                SUM(quantidade) AS total_stock
            FROM stock_medicamentos
            WHERE data_validade >= CURDATE()
            GROUP BY id_medicamento
        ) s ON s.id_medicamento = m.id_medicamento

        WHERE m.estado = 'Activo'
          AND m.deleted_at IS NULL
    ";

    $stmtMedicamentos = $pdo->query($sqlMedicamentos);
    $estatisticasMedicamentos = $stmtMedicamentos->fetch(PDO::FETCH_ASSOC);

    if ($estatisticasMedicamentos) {
        $totalMedicamentos = (int) $estatisticasMedicamentos['total'];
        $stockBaixo = (int) $estatisticasMedicamentos['stock_baixo'];
    }

    // =========================================
    // PRESCRIÇÕES ACTIVAS
    // =========================================

    $sqlPrescricoes = "
        SELECT COUNT(*)
        FROM prescricoes
        WHERE estado = 'Activa'
    ";

    $prescricoesActivas = (int) $pdo->query($sqlPrescricoes)->fetchColumn();

    // =========================================
    // DISPENSAÇÕES CONCLUÍDAS
    // =========================================

    $sqlDispensacoes = "
        SELECT COUNT(*)
        FROM dispensacoes
        WHERE estado = 'Concluida'
    ";

    $dispensacoesConcluidas = (int) $pdo->query($sqlDispensacoes)->fetchColumn();

    // =========================================
    // DISPENSAÇÕES RECENTES
    // =========================================

    $sqlRecentes = "
        SELECT
            d.id_dispensacao,
            d.data_dispensacao,
            d.estado,

            p.id_prescricao,

            pu.nome AS nome_paciente,
            fu.nome AS nome_farmaceutico

        FROM dispensacoes d

        INNER JOIN prescricoes p
            ON p.id_prescricao = d.id_prescricao

        INNER JOIN consultas c
            ON c.id_consulta = p.id_consulta

        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente

        INNER JOIN utilizadores pu
            ON pu.id_utilizador = pa.id_utilizador

        INNER JOIN farmaceuticos f
            ON f.id_farmaceutico = d.id_farmaceutico

        INNER JOIN utilizadores fu
            ON fu.id_utilizador = f.id_utilizador

        ORDER BY d.data_dispensacao DESC, d.id_dispensacao DESC

        LIMIT 8
    ";

    $stmtRecentes = $pdo->query($sqlRecentes);
    $dispensacoesRecentes = $stmtRecentes->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('Erro no dashboard da farmácia: ' . $e->getMessage());

    $mensagemErro = 'Não foi possível carregar os dados da farmácia. Tenta novamente.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.farm-dashboard {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

.farm-dashboard .farm-intro {
    color: #64748b;
    margin-top: -12px;
}

.farm-dashboard .farm-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
}

.farm-dashboard .farm-stat {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.farm-dashboard .stat-label {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 12px;
}

.farm-dashboard .stat-number {
    font-size: 30px;
    font-weight: 700;
    color: #1e293b;
}

.farm-dashboard .stat-description {
    color: #64748b;
    font-size: 12px;
    margin-top: 8px;
}

.farm-dashboard .farm-stat.total {
    border-left: 4px solid #2563eb;
}

.farm-dashboard .farm-stat.warning {
    border-left: 4px solid #eab308;
}

.farm-dashboard .farm-stat.prescriptions {
    border-left: 4px solid #7c3aed;
}

.farm-dashboard .farm-stat.completed {
    border-left: 4px solid #16a34a;
}

.farm-dashboard .farm-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.farm-dashboard .farm-status.completed {
    background: #dcfce7;
    color: #166534;
}

.farm-dashboard .farm-status.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.farm-dashboard .farm-empty {
    text-align: center;
    color: #64748b;
    padding: 30px 15px;
}

.farm-dashboard .farm-error {
    background: #fee2e2;
    color: #991b1b;
    padding: 14px;
    border-radius: 8px;
}

.farm-dashboard .table-wrapper {
    overflow-x: auto;
}

.farm-dashboard table {
    width: 100%;
    border-collapse: collapse;
}

.farm-dashboard th,
.farm-dashboard td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.farm-dashboard th {
    color: #475569;
    font-size: 13px;
    background: #f8fafc;
}

@media (max-width: 900px) {
    .farm-dashboard .farm-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 520px) {
    .farm-dashboard .farm-stats {
        grid-template-columns: 1fr;
    }
}
</style>

<main class="dashboard-content farm-dashboard">

    <div>
        <h1>Dashboard da Farmácia</h1>

        <p class="farm-intro">
            Acompanha os medicamentos, o stock, as prescrições
            e as dispensações da farmácia.
        </p>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="farm-error">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="farm-stats">

        <div class="farm-stat total">
            <div class="stat-label">Medicamentos cadastrados</div>

            <div class="stat-number">
                <?= e($totalMedicamentos) ?>
            </div>

            <div class="stat-description">
                Medicamentos activos no catálogo
            </div>
        </div>

        <div class="farm-stat warning">
            <div class="stat-label">Stock baixo</div>

            <div class="stat-number">
                <?= e($stockBaixo) ?>
            </div>

            <div class="stat-description">
                Medicamentos no mínimo ou abaixo dele
            </div>
        </div>

        <div class="farm-stat prescriptions">
            <div class="stat-label">Prescrições activas</div>

            <div class="stat-number">
                <?= e($prescricoesActivas) ?>
            </div>

            <div class="stat-description">
                Prescrições disponíveis para consulta
            </div>
        </div>

        <div class="farm-stat completed">
            <div class="stat-label">Dispensações concluídas</div>

            <div class="stat-number">
                <?= e($dispensacoesConcluidas) ?>
            </div>

            <div class="stat-description">
                Total de dispensações concluídas
            </div>
        </div>

    </section>

    <!-- DISPENSAÇÕES RECENTES -->

    <section class="recent-section">

        <h2>Dispensações Recentes</h2>

        <p>
            Últimas dispensações registadas na farmácia.
        </p>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Prescrição</th>
                        <th>Paciente</th>
                        <th>Farmacêutico</th>
                        <th>Data</th>
                        <th>Estado</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($dispensacoesRecentes)): ?>

                        <tr>
                            <td colspan="6" class="farm-empty">
                                Ainda não existem dispensações registadas.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($dispensacoesRecentes as $dispensacao): ?>

                            <?php
                            $estado = $dispensacao['estado'];

                            $classeEstado = match ($estado) {
                                'Concluida' => 'completed',
                                'Cancelada' => 'cancelled',
                                default => ''
                            };
                            ?>

                            <tr>

                                <td>
                                    #<?= e($dispensacao['id_dispensacao']) ?>
                                </td>

                                <td>
                                    #<?= e($dispensacao['id_prescricao']) ?>
                                </td>

                                <td>
                                    <?= e($dispensacao['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($dispensacao['nome_farmaceutico']) ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($dispensacao['data_dispensacao'])
                                    )) ?>
                                </td>

                                <td>
                                    <span class="farm-status <?= e($classeEstado) ?>">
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
