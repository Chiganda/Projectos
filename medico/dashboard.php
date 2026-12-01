<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

// Apenas médicos autenticados podem aceder.
require_medico();

$pageTitle = 'Dashboard Médico';

// Identificar o médico autenticado.
$idUtilizador = (int) $_SESSION['id_utilizador'];

$stmtMedico = $pdo->prepare("
    SELECT id_medico
    FROM medicos
    WHERE id_utilizador = :id_utilizador
      AND deleted_at IS NULL
    LIMIT 1
");
$stmtMedico->execute([':id_utilizador' => $idUtilizador]);

$medico = $stmtMedico->fetch();

if (!$medico) {
    http_response_code(403);
    exit('Não foi encontrado um registo médico associado a esta conta.');
}

$idMedico = (int) $medico['id_medico'];

// Estatísticas das consultas.
$stmtEstatisticas = $pdo->prepare("
    SELECT
        SUM(
            CASE
                WHEN data_consulta = CURDATE()
                AND estado IN ('Marcada', 'Remarcada', 'Concluída')
                THEN 1 ELSE 0
            END
        ) AS consultas_hoje,

        SUM(
            CASE
                WHEN data_consulta >= CURDATE()
                AND estado IN ('Marcada', 'Remarcada')
                THEN 1 ELSE 0
            END
        ) AS consultas_pendentes,

        SUM(
            CASE
                WHEN data_consulta = CURDATE()
                AND estado = 'Concluída'
                THEN 1 ELSE 0
            END
        ) AS consultas_concluidas

    FROM consultas
    WHERE id_medico = :id_medico
");
$stmtEstatisticas->execute([':id_medico' => $idMedico]);

$estatisticas = $stmtEstatisticas->fetch();

$consultasHoje = (int) ($estatisticas['consultas_hoje'] ?? 0);
$consultasPendentes = (int) ($estatisticas['consultas_pendentes'] ?? 0);
$consultasConcluidas = (int) ($estatisticas['consultas_concluidas'] ?? 0);

// Próximas consultas do médico.
$stmtConsultas = $pdo->prepare("
    SELECT
        c.id_consulta,
        c.data_consulta,
        c.hora,
        c.estado,
        c.motivo,
        p.id_paciente,
        u.nome AS nome_paciente
    FROM consultas c
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE c.id_medico = :id_medico
      AND c.data_consulta >= CURDATE()
      AND c.estado IN ('Marcada', 'Remarcada')
      AND p.deleted_at IS NULL
      AND u.deleted_at IS NULL
    ORDER BY c.data_consulta ASC, c.hora ASC
    LIMIT 8
");
$stmtConsultas->execute([':id_medico' => $idMedico]);

$proximasConsultas = $stmtConsultas->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.medico-dashboard {
    padding: 24px;
}

.medico-welcome {
    margin-bottom: 24px;
}

.medico-welcome h2 {
    margin: 0 0 8px;
}

.medico-welcome p {
    color: #64748b;
    margin: 0;
}

.medico-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 28px;
}

.medico-stat {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 22px;
}

.medico-stat span {
    display: block;
    color: #64748b;
    margin-bottom: 12px;
}

.medico-stat strong {
    font-size: 30px;
    color: #1e293b;
}

.medico-section {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 22px;
}

.medico-section h3 {
    margin-top: 0;
    margin-bottom: 18px;
}

.medico-table-wrapper {
    overflow-x: auto;
}

.medico-table {
    width: 100%;
    border-collapse: collapse;
}

.medico-table th,
.medico-table td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
}

.medico-table th {
    color: #64748b;
    font-size: 13px;
}

.estado-consulta {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 12px;
}

.medico-vazio {
    padding: 25px 10px;
    text-align: center;
    color: #64748b;
}

@media (max-width: 768px) {
    .medico-stats {
        grid-template-columns: 1fr;
    }

    .medico-dashboard {
        padding: 15px;
    }
}
</style>

<main class="medico-dashboard">

    <section class="medico-welcome">
        <h2>Bem-vindo, Dr. <?= e($_SESSION['nome'] ?? 'Médico') ?></h2>
        <p>Acompanhe as suas consultas e actividades clínicas.</p>
    </section>

    <section class="medico-stats">

        <article class="medico-stat">
            <span>Consultas de hoje</span>
            <strong><?= $consultasHoje ?></strong>
        </article>

        <article class="medico-stat">
            <span>Consultas pendentes</span>
            <strong><?= $consultasPendentes ?></strong>
        </article>

        <article class="medico-stat">
            <span>Consultas concluídas hoje</span>
            <strong><?= $consultasConcluidas ?></strong>
        </article>

    </section>

    <section class="medico-section">

        <h3>Próximas consultas</h3>

        <?php if (empty($proximasConsultas)): ?>

            <div class="medico-vazio">
                Não existem consultas pendentes agendadas.
            </div>

        <?php else: ?>

            <div class="medico-table-wrapper">
                <table class="medico-table">
                    <thead>
                        <tr>
                            <th>Paciente</th>
                            <th>Data</th>
                            <th>Hora</th>
                            <th>Motivo</th>
                            <th>Estado</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($proximasConsultas as $consulta): ?>
                            <tr>
                                <td><?= e($consulta['nome_paciente']) ?></td>

                                <td>
                                    <?= date(
                                        'd/m/Y',
                                        strtotime($consulta['data_consulta'])
                                    ) ?>
                                </td>

                                <td>
                                    <?= e(substr($consulta['hora'], 0, 5)) ?>
                                </td>

                                <td>
                                    <?= e($consulta['motivo'] ?: 'Não indicado') ?>
                                </td>

                                <td>
                                    <span class="estado-consulta">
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

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
