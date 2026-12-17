<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Histórico Clínico';
$menuActivo = 'paciente/historico.php';

$idUtilizador = utilizador_actual_id();

$historicos = [];
$mensagemErro = '';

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

    // Consultar apenas o histórico clínico do paciente autenticado.
    $stmtHistorico = $pdo->prepare("
        SELECT
            hc.id_historico,
            hc.peso,
            hc.altura,
            hc.temperatura,
            hc.pressao,
            hc.diagnostico,
            hc.tratamento,
            hc.observacoes,
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.estado,
            u.nome AS medico,
            e.nome AS especialidade
        FROM historico_clinico hc
        INNER JOIN consultas c
            ON c.id_consulta = hc.id_consulta
        INNER JOIN medicos m
            ON m.id_medico = c.id_medico
        INNER JOIN utilizadores u
            ON u.id_utilizador = m.id_utilizador
        INNER JOIN especialidades e
            ON e.id_especialidade = m.id_especialidade
        WHERE c.id_paciente = :id_paciente
        ORDER BY c.data_consulta DESC, c.hora DESC
    ");

    $stmtHistorico->execute([
        'id_paciente' => $idPaciente
    ]);

    $historicos = $stmtHistorico->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $mensagemErro = $e->getMessage();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">

    <div class="page-header">
        <div>
            <h1>Histórico Clínico</h1>
            <p>
                Consulta os registos clínicos das tuas consultas anteriores.
            </p>
        </div>

        <a href="<?= e(url('paciente/dashboard.php')) ?>"
           class="btn btn-secondary">
            Voltar ao Dashboard
        </a>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php elseif (empty($historicos)): ?>

        <div class="empty-state">
            <h3>Sem histórico clínico disponível</h3>
            <p>
                Ainda não existem registos clínicos associados às tuas consultas.
                Quando o médico registar informações clínicas, elas aparecerão aqui.
            </p>
        </div>

    <?php else: ?>

        <div class="section-header">
            <h2>Registos clínicos</h2>
            <span class="badge">
                <?= count($historicos) ?> registo(s)
            </span>
        </div>

        <?php foreach ($historicos as $historico): ?>

            <section class="content-section">

                <div class="section-header">
                    <div>
                        <h2>
                            Consulta de
                            <?= e(date(
                                'd/m/Y',
                                strtotime($historico['data_consulta'])
                            )) ?>
                        </h2>

                        <p>
                            <?= e(substr($historico['hora'], 0, 5)) ?>
                            |
                            <?= e($historico['especialidade']) ?>
                        </p>
                    </div>

                    <span class="badge badge-success">
                        <?= e($historico['estado']) ?>
                    </span>
                </div>

                <div class="detail-grid">

                    <div class="detail-item">
                        <strong>Médico responsável</strong>
                        <p><?= e($historico['medico']) ?></p>
                    </div>

                    <div class="detail-item">
                        <strong>Peso</strong>
                        <p>
                            <?= $historico['peso'] !== null
                                ? e((string)$historico['peso']) . ' kg'
                                : 'Não registado' ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Altura</strong>
                        <p>
                            <?= $historico['altura'] !== null
                                ? e((string)$historico['altura']) . ' m'
                                : 'Não registada' ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Temperatura</strong>
                        <p>
                            <?= $historico['temperatura'] !== null
                                ? e((string)$historico['temperatura']) . ' °C'
                                : 'Não registada' ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Pressão arterial</strong>
                        <p>
                            <?= !empty($historico['pressao'])
                                ? e($historico['pressao'])
                                : 'Não registada' ?>
                        </p>
                    </div>

                </div>

                <div class="detail-item">
                    <strong>Diagnóstico</strong>
                    <p>
                        <?= !empty($historico['diagnostico'])
                            ? nl2br(e($historico['diagnostico']))
                            : 'Sem diagnóstico registado.' ?>
                    </p>
                </div>

                <div class="detail-item">
                    <strong>Tratamento</strong>
                    <p>
                        <?= !empty($historico['tratamento'])
                            ? nl2br(e($historico['tratamento']))
                            : 'Sem tratamento registado.' ?>
                    </p>
                </div>

                <div class="detail-item">
                    <strong>Observações</strong>
                    <p>
                        <?= !empty($historico['observacoes'])
                            ? nl2br(e($historico['observacoes']))
                            : 'Sem observações.' ?>
                    </p>
                </div>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
