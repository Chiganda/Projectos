<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Dashboard da Recepcionista';
$menuActivo = 'recepcao/dashboard.php';

$totalPacientes = 0;
$totalConsultas = 0;
$consultasHoje = 0;
$consultasConcluidas = 0;

$proximasConsultas = [];
$mensagemErro = '';

try {
    /*
     * 1. Total de pacientes activos
     */
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM pacientes p
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        WHERE p.deleted_at IS NULL
          AND u.deleted_at IS NULL
    ");

    $totalPacientes = (int) $stmt->fetchColumn();

    /*
     * 2. Total de consultas marcadas ou remarcadas
     */
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM consultas
        WHERE estado IN ('Marcada', 'Remarcada')
    ");

    $totalConsultas = (int) $stmt->fetchColumn();

    /*
     * 3. Consultas do dia
     */
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM consultas
        WHERE data_consulta = CURDATE()
          AND estado IN ('Marcada', 'Remarcada')
    ");

    $consultasHoje = (int) $stmt->fetchColumn();

    /*
     * 4. Consultas concluídas
     */
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM consultas
        WHERE estado = 'Concluída'
    ");

    $consultasConcluidas = (int) $stmt->fetchColumn();

    /*
     * 5. Próximas consultas
     */
    $stmt = $pdo->prepare("
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.estado,

            up.nome AS nome_paciente,
            um.nome AS nome_medico

        FROM consultas c

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador

        WHERE c.estado IN ('Marcada', 'Remarcada')
          AND p.deleted_at IS NULL
          AND up.deleted_at IS NULL
          AND m.deleted_at IS NULL
          AND um.deleted_at IS NULL
          AND (
                c.data_consulta > CURDATE()
                OR (
                    c.data_consulta = CURDATE()
                    AND c.hora >= CURTIME()
                )
          )

        ORDER BY c.data_consulta ASC, c.hora ASC

        LIMIT 8
    ");

    $stmt->execute();
    $proximasConsultas = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Erro no dashboard da recepção: ' . $e->getMessage());
    $mensagemErro = 'Não foi possível carregar todos os dados do painel.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.dashboard-recepcao {
    padding: 20px;
}

.dashboard-recepcao .welcome-section {
    margin-bottom: 25px;
}

.dashboard-recepcao .welcome-section h2 {
    margin-bottom: 8px;
}

.dashboard-recepcao .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(180px, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.dashboard-recepcao .stat-card {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    border: 1px solid #eee;
}

.dashboard-recepcao .stat-card h3 {
    font-size: 14px;
    font-weight: 500;
    color: #666;
    margin: 0 0 12px;
}

.dashboard-recepcao .stat-card .stat-number {
    font-size: 28px;
    font-weight: 700;
    color: #243b53;
}

.dashboard-recepcao .stat-icon {
    font-size: 24px;
    margin-bottom: 12px;
}

.dashboard-recepcao .recent-section {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    border: 1px solid #eee;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
    margin-bottom: 25px;
}

.dashboard-recepcao .section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
}

.dashboard-recepcao .section-heading h3 {
    margin: 0;
}

.dashboard-recepcao .table-responsive {
    width: 100%;
    overflow-x: auto;
}

.dashboard-recepcao table {
    width: 100%;
    border-collapse: collapse;
}

.dashboard-recepcao th,
.dashboard-recepcao td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

.dashboard-recepcao th {
    color: #555;
    background: #f8fafc;
}

.dashboard-recepcao .status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    background: #e8f1ff;
    color: #2459a6;
}

.dashboard-recepcao .quick-links {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.dashboard-recepcao .quick-link {
    display: inline-block;
    padding: 12px 18px;
    border-radius: 8px;
    text-decoration: none;
    background: #2459a6;
    color: #fff;
    font-weight: 600;
}

.dashboard-recepcao .quick-link:hover {
    background: #193f78;
}

.dashboard-recepcao .empty-message {
    padding: 20px;
    text-align: center;
    color: #777;
}

.dashboard-recepcao .error-message {
    padding: 14px;
    background: #fff0f0;
    color: #a12626;
    border-radius: 8px;
    margin-bottom: 20px;
}

@media (max-width: 1000px) {
    .dashboard-recepcao .stats-grid {
        grid-template-columns: repeat(2, minmax(160px, 1fr));
    }
}

@media (max-width: 550px) {
    .dashboard-recepcao {
        padding: 12px;
    }

    .dashboard-recepcao .stats-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-recepcao .section-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<main class="dashboard-content dashboard-recepcao">

    <section class="welcome-section">
        <h2>Bem-vinda à área de recepção</h2>

        <p>
            Aqui podes acompanhar os pacientes, as consultas
            e os atendimentos do Centro de Saúde VMC.
        </p>

        <p>
            <strong>Data:</strong>
            <?= e(date('d/m/Y')) ?>
        </p>
    </section>

    <?php if ($mensagemErro !== ''): ?>
        <div class="error-message">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- Indicadores -->
    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon">♡</div>
            <h3>Total de Pacientes</h3>
            <div class="stat-number">
                <?= number_format($totalPacientes, 0, ',', '.') ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">▣</div>
            <h3>Consultas Marcadas</h3>
            <div class="stat-number">
                <?= number_format($totalConsultas, 0, ',', '.') ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">◷</div>
            <h3>Consultas de Hoje</h3>
            <div class="stat-number">
                <?= number_format($consultasHoje, 0, ',', '.') ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">✓</div>
            <h3>Consultas Concluídas</h3>
            <div class="stat-number">
                <?= number_format($consultasConcluidas, 0, ',', '.') ?>
            </div>
        </div>

    </section>

    <!-- Próximas consultas -->
    <section class="recent-section">

        <div class="section-heading">
            <h3>Próximas Consultas</h3>

            <a href="<?= e($baseUrl . '/recepcao/consultas.php') ?>">
                Ver todas
            </a>
        </div>

        <div class="table-responsive">

            <table>
                <thead>
                    <tr>
                        <th>Paciente</th>
                        <th>Médico</th>
                        <th>Data</th>
                        <th>Hora</th>
                        <th>Estado</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($proximasConsultas)): ?>

                        <tr>
                            <td colspan="5" class="empty-message">
                                Não existem próximas consultas agendadas.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($proximasConsultas as $consulta): ?>

                            <tr>
                                <td>
                                    <?= e($consulta['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($consulta['nome_medico']) ?>
                                </td>

                                <td>
                                    <?= e(
                                        date(
                                            'd/m/Y',
                                            strtotime($consulta['data_consulta'])
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <?= e(substr((string) $consulta['hora'], 0, 5)) ?>
                                </td>

                                <td>
                                    <span class="status">
                                        <?= e($consulta['estado']) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <!-- Atalhos -->
    <section class="recent-section">

        <div class="section-heading">
            <h3>Acessos Rápidos</h3>
        </div>

        <div class="quick-links">

            <a
                href="<?= e($baseUrl . '/recepcao/pacientes.php') ?>"
                class="quick-link"
            >
                + Gerir Pacientes
            </a>

            <a
                href="<?= e($baseUrl . '/recepcao/consultas.php') ?>"
                class="quick-link"
            >
                + Gerir Consultas
            </a>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
