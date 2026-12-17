<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Relatórios da Recepção';
$menuActivo = 'recepcao/relatorios.php';

$mensagemErro = '';

$totalConsultas = 0;
$consultasMarcadas = 0;
$consultasRemarcadas = 0;
$consultasConcluidas = 0;
$consultasCanceladas = 0;
$totalPacientesAtendidos = 0;

$relatorioEstados = [];
$relatorioMedicos = [];
$relatorioEspecialidades = [];

// Período predefinido: mês actual
$dataInicio = trim($_GET['data_inicio'] ?? date('Y-m-01'));
$dataFim = trim($_GET['data_fim'] ?? date('Y-m-d'));

/**
 * Validar formato da data.
 */
function validar_data_relatorio(string $data): bool
{
    $dataObjecto = DateTime::createFromFormat('!Y-m-d', $data);

    return $dataObjecto !== false
        && $dataObjecto->format('Y-m-d') === $data;
}

try {

    if (
        !validar_data_relatorio($dataInicio)
        || !validar_data_relatorio($dataFim)
    ) {
        throw new InvalidArgumentException(
            'Indica datas válidas para gerar o relatório.'
        );
    }

    if ($dataInicio > $dataFim) {
        throw new InvalidArgumentException(
            'A data inicial não pode ser posterior à data final.'
        );
    }

    $parametros = [$dataInicio, $dataFim];

    /*
     * 1. Indicadores gerais
     */
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,

            COALESCE(SUM(
                CASE WHEN estado = 'Marcada'
                THEN 1 ELSE 0 END
            ), 0) AS marcadas,

            COALESCE(SUM(
                CASE WHEN estado = 'Remarcada'
                THEN 1 ELSE 0 END
            ), 0) AS remarcadas,

            COALESCE(SUM(
                CASE WHEN estado = 'Concluída'
                THEN 1 ELSE 0 END
            ), 0) AS concluidas,

            COALESCE(SUM(
                CASE WHEN estado = 'Cancelada'
                THEN 1 ELSE 0 END
            ), 0) AS canceladas,

            COUNT(DISTINCT id_paciente) AS pacientes_atendidos

        FROM consultas

        WHERE data_consulta BETWEEN ? AND ?
    ");

    $stmt->execute($parametros);
    $indicadores = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($indicadores) {
        $totalConsultas = (int) $indicadores['total'];
        $consultasMarcadas = (int) $indicadores['marcadas'];
        $consultasRemarcadas = (int) $indicadores['remarcadas'];
        $consultasConcluidas = (int) $indicadores['concluidas'];
        $consultasCanceladas = (int) $indicadores['canceladas'];
        $totalPacientesAtendidos = (int) $indicadores['pacientes_atendidos'];
    }

    /*
     * 2. Consultas por estado
     */
    $stmt = $pdo->prepare("
        SELECT
            estado,
            COUNT(*) AS total

        FROM consultas

        WHERE data_consulta BETWEEN ? AND ?

        GROUP BY estado

        ORDER BY total DESC
    ");

    $stmt->execute($parametros);
    $relatorioEstados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
     * 3. Consultas por médico
     */
    $stmt = $pdo->prepare("
        SELECT
            um.nome AS nome_medico,
            e.nome AS especialidade,

            COUNT(c.id_consulta) AS total,

            SUM(
                CASE WHEN c.estado = 'Concluída'
                THEN 1 ELSE 0 END
            ) AS concluidas,

            SUM(
                CASE WHEN c.estado = 'Cancelada'
                THEN 1 ELSE 0 END
            ) AS canceladas

        FROM consultas c

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador

        LEFT JOIN especialidades e
            ON e.id_especialidade = m.id_especialidade

        WHERE c.data_consulta BETWEEN ? AND ?
          AND m.deleted_at IS NULL
          AND um.deleted_at IS NULL

        GROUP BY
            m.id_medico,
            um.nome,
            e.nome

        ORDER BY total DESC, um.nome ASC
    ");

    $stmt->execute($parametros);
    $relatorioMedicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
     * 4. Consultas por especialidade
     */
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(e.nome, 'Sem especialidade') AS especialidade,
            COUNT(c.id_consulta) AS total,

            SUM(
                CASE WHEN c.estado = 'Concluída'
                THEN 1 ELSE 0 END
            ) AS concluidas,

            SUM(
                CASE WHEN c.estado = 'Cancelada'
                THEN 1 ELSE 0 END
            ) AS canceladas

        FROM consultas c

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        LEFT JOIN especialidades e
            ON e.id_especialidade = m.id_especialidade

        WHERE c.data_consulta BETWEEN ? AND ?
          AND m.deleted_at IS NULL

        GROUP BY e.id_especialidade, e.nome

        ORDER BY total DESC, especialidade ASC
    ");

    $stmt->execute($parametros);
    $relatorioEspecialidades = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (InvalidArgumentException $e) {

    $mensagemErro = $e->getMessage();

} catch (PDOException $e) {

    error_log('Erro nos relatórios da recepção: ' . $e->getMessage());

    $mensagemErro = 'Não foi possível gerar os relatórios. Verifica a ligação à base de dados.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.relatorios-recepcao {
    padding: 20px;
}

.relatorios-recepcao .welcome-section {
    margin-bottom: 25px;
}

.relatorios-recepcao .welcome-section h2 {
    margin-bottom: 8px;
}

.relatorios-recepcao .filter-section,
.relatorios-recepcao .report-section {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    border: 1px solid #eee;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
    margin-bottom: 25px;
}

.relatorios-recepcao .filter-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(180px, 1fr));
    gap: 18px;
    margin-bottom: 18px;
}

.relatorios-recepcao .form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.relatorios-recepcao .form-group label {
    font-weight: 600;
    color: #444;
    font-size: 14px;
}

.relatorios-recepcao input[type="date"] {
    padding: 11px;
    border: 1px solid #ccc;
    border-radius: 7px;
    width: 100%;
}

.relatorios-recepcao .filter-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.relatorios-recepcao .btn-primary,
.relatorios-recepcao .btn-secondary {
    display: inline-block;
    padding: 11px 18px;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    cursor: pointer;
    font-size: 14px;
}

.relatorios-recepcao .btn-primary {
    background: #2459a6;
    color: #fff;
}

.relatorios-recepcao .btn-primary:hover {
    background: #193f78;
}

.relatorios-recepcao .btn-secondary {
    background: #e9eef5;
    color: #243b53;
}

.relatorios-recepcao .btn-secondary:hover {
    background: #dce5ef;
}

.relatorios-recepcao .stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(160px, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.relatorios-recepcao .stat-card {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    border: 1px solid #eee;
}

.relatorios-recepcao .stat-card h3 {
    font-size: 14px;
    font-weight: 500;
    color: #666;
    margin: 0 0 12px;
}

.relatorios-recepcao .stat-number {
    font-size: 27px;
    font-weight: 700;
    color: #243b53;
}

.relatorios-recepcao .section-heading {
    margin-bottom: 18px;
}

.relatorios-recepcao .section-heading h3 {
    margin: 0;
}

.relatorios-recepcao .table-responsive {
    width: 100%;
    overflow-x: auto;
}

.relatorios-recepcao table {
    width: 100%;
    border-collapse: collapse;
}

.relatorios-recepcao th,
.relatorios-recepcao td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

.relatorios-recepcao th {
    color: #555;
    background: #f8fafc;
}

.relatorios-recepcao .empty-message {
    padding: 20px;
    text-align: center;
    color: #777;
}

.relatorios-recepcao .error-message {
    padding: 14px;
    background: #fff0f0;
    color: #a12626;
    border-radius: 8px;
    margin-bottom: 20px;
}

.relatorios-recepcao .period-info {
    color: #666;
    font-size: 14px;
    margin-top: 8px;
}

@media print {
    .sidebar,
    .navbar,
    .filter-section,
    .no-print {
        display: none !important;
    }

    .relatorios-recepcao {
        padding: 0;
    }

    .relatorios-recepcao .report-section,
    .relatorios-recepcao .stat-card {
        box-shadow: none;
        break-inside: avoid;
    }

    body {
        background: #fff;
    }
}

@media (max-width: 800px) {
    .relatorios-recepcao .stats-grid {
        grid-template-columns: repeat(2, minmax(150px, 1fr));
    }
}

@media (max-width: 550px) {
    .relatorios-recepcao {
        padding: 12px;
    }

    .relatorios-recepcao .stats-grid,
    .relatorios-recepcao .filter-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<main class="dashboard-content relatorios-recepcao">

    <section class="welcome-section">
        <h2>Relatórios da Recepção</h2>

        <p>
            Consulta os indicadores administrativos das consultas
            realizadas no Centro de Saúde VMC.
        </p>
    </section>

    <?php if ($mensagemErro !== ''): ?>

        <div class="error-message">
            <?= e($mensagemErro) ?>
        </div>

    <?php endif; ?>

    <!-- Filtros do relatório -->
    <section class="filter-section">

        <div class="section-heading">
            <h3>Filtrar por período</h3>
        </div>

        <form method="GET" action="relatorios.php">

            <div class="filter-grid">

                <div class="form-group">
                    <label for="data_inicio">Data inicial</label>

                    <input
                        type="date"
                        id="data_inicio"
                        name="data_inicio"
                        value="<?= e($dataInicio) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="data_fim">Data final</label>

                    <input
                        type="date"
                        id="data_fim"
                        name="data_fim"
                        value="<?= e($dataFim) ?>"
                        required
                    >
                </div>

            </div>

            <div class="filter-actions">

                <button type="submit" class="btn-primary">
                    Gerar relatório
                </button>

                <a
                    href="relatorios.php"
                    class="btn-secondary"
                >
                    Limpar filtros
                </a>

                <button
                    type="button"
                    class="btn-secondary"
                    onclick="window.print()"
                >
                    Imprimir relatório
                </button>

            </div>

        </form>

    </section>

    <?php if ($mensagemErro === ''): ?>

        <p class="period-info">
            <strong>Período do relatório:</strong>
            <?= e(date('d/m/Y', strtotime($dataInicio))) ?>
            até
            <?= e(date('d/m/Y', strtotime($dataFim))) ?>
        </p>

        <!-- Indicadores gerais -->
        <section class="stats-grid">

            <div class="stat-card">
                <h3>Total de Consultas</h3>

                <div class="stat-number">
                    <?= number_format($totalConsultas, 0, ',', '.') ?>
                </div>
            </div>

            <div class="stat-card">
                <h3>Consultas Marcadas</h3>

                <div class="stat-number">
                    <?= number_format($consultasMarcadas, 0, ',', '.') ?>
                </div>
            </div>

            <div class="stat-card">
                <h3>Consultas Remarcadas</h3>

                <div class="stat-number">
                    <?= number_format($consultasRemarcadas, 0, ',', '.') ?>
                </div>
            </div>

            <div class="stat-card">
                <h3>Consultas Concluídas</h3>

                <div class="stat-number">
                    <?= number_format($consultasConcluidas, 0, ',', '.') ?>
                </div>
            </div>

            <div class="stat-card">
                <h3>Consultas Canceladas</h3>

                <div class="stat-number">
                    <?= number_format($consultasCanceladas, 0, ',', '.') ?>
                </div>
            </div>

            <div class="stat-card">
                <h3>Pacientes com Consultas</h3>

                <div class="stat-number">
                    <?= number_format($totalPacientesAtendidos, 0, ',', '.') ?>
                </div>
            </div>

        </section>

        <!-- Consultas por estado -->
        <section class="report-section">

            <div class="section-heading">
                <h3>Consultas por Estado</h3>
            </div>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>Estado</th>
                            <th>Total de Consultas</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($relatorioEstados)): ?>

                            <tr>
                                <td colspan="2" class="empty-message">
                                    Não existem consultas neste período.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($relatorioEstados as $linha): ?>

                                <tr>
                                    <td><?= e($linha['estado']) ?></td>

                                    <td>
                                        <?= number_format(
                                            (int) $linha['total'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <!-- Consultas por médico -->
        <section class="report-section">

            <div class="section-heading">
                <h3>Consultas por Médico</h3>
            </div>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>Médico</th>
                            <th>Especialidade</th>
                            <th>Total</th>
                            <th>Concluídas</th>
                            <th>Canceladas</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($relatorioMedicos)): ?>

                            <tr>
                                <td colspan="5" class="empty-message">
                                    Não existem dados de médicos neste período.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($relatorioMedicos as $linha): ?>

                                <tr>
                                    <td><?= e($linha['nome_medico']) ?></td>

                                    <td>
                                        <?= e($linha['especialidade'] ?? 'Não definida') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $linha['total'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $linha['concluidas'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $linha['canceladas'], 0, ',', '.') ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <!-- Consultas por especialidade -->
        <section class="report-section">

            <div class="section-heading">
                <h3>Consultas por Especialidade</h3>
            </div>

            <div class="table-responsive">

                <table>
                    <thead>
                        <tr>
                            <th>Especialidade</th>
                            <th>Total</th>
                            <th>Concluídas</th>
                            <th>Canceladas</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($relatorioEspecialidades)): ?>

                            <tr>
                                <td colspan="4" class="empty-message">
                                    Não existem dados de especialidades neste período.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($relatorioEspecialidades as $linha): ?>

                                <tr>
                                    <td><?= e($linha['especialidade']) ?></td>

                                    <td>
                                        <?= number_format((int) $linha['total'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $linha['concluidas'], 0, ',', '.') ?>
                                    </td>

                                    <td>
                                        <?= number_format((int) $linha['canceladas'], 0, ',', '.') ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

    <?php endif; ?>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
