<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Minhas Consultas';

$mensagemErro = '';
$consultas = [];

$nomePaciente = trim($_GET['paciente'] ?? '');
$dataConsulta = trim($_GET['data'] ?? '');
$estadoConsulta = trim($_GET['estado'] ?? '');

try {

    // Identificar o médico autenticado
    $stmtMedico = $pdo->prepare("
        SELECT id_medico
        FROM medicos
        WHERE id_utilizador = :id_utilizador
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmtMedico->execute([
        ':id_utilizador' => utilizador_actual_id()
    ]);

    $medico = $stmtMedico->fetch();

    if (!$medico) {
        throw new RuntimeException(
            'Não foi possível identificar o médico autenticado.'
        );
    }

    $idMedico = (int) $medico['id_medico'];

    // Consultas do médico
    $sql = "
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.duracao_minutos,
            c.estado,
            c.motivo,
            u.nome AS nome_paciente,
            u.telefone AS telefone_paciente
        FROM consultas c
        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        WHERE c.id_medico = :id_medico
          AND p.deleted_at IS NULL
          AND u.deleted_at IS NULL
    ";

    $parametros = [
        ':id_medico' => $idMedico
    ];

    // Filtro pelo nome do paciente
    if ($nomePaciente !== '') {
        $sql .= " AND u.nome LIKE :nome_paciente";
        $parametros[':nome_paciente'] = '%' . $nomePaciente . '%';
    }

    // Filtro pela data
    if ($dataConsulta !== '') {

        $dataValida = DateTime::createFromFormat(
            '!Y-m-d',
            $dataConsulta
        );

        if (
            $dataValida &&
            $dataValida->format('Y-m-d') === $dataConsulta
        ) {
            $sql .= " AND c.data_consulta = :data_consulta";
            $parametros[':data_consulta'] = $dataConsulta;
        } else {
            $dataConsulta = '';
        }
    }

    // Filtro pelo estado
    $estadosPermitidos = [
        'Marcada',
        'Remarcada',
        'Cancelada',
        'Concluída'
    ];

    if (in_array($estadoConsulta, $estadosPermitidos, true)) {
        $sql .= " AND c.estado = :estado";
        $parametros[':estado'] = $estadoConsulta;
    } else {
        $estadoConsulta = '';
    }

    $sql .= "
        ORDER BY
            c.data_consulta DESC,
            c.hora DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $consultas = $stmt->fetchAll();

} catch (RuntimeException $e) {

    $mensagemErro = $e->getMessage();

} catch (PDOException $e) {

    error_log(
        'Erro ao carregar consultas do médico: ' .
        $e->getMessage()
    );

    $mensagemErro = 'Ocorreu um erro ao carregar as consultas.';
}

// Estatísticas
$totalConsultas = count($consultas);
$totalMarcadas = 0;
$totalConcluidas = 0;
$totalCanceladas = 0;

foreach ($consultas as $consulta) {

    if (
        $consulta['estado'] === 'Marcada' ||
        $consulta['estado'] === 'Remarcada'
    ) {
        $totalMarcadas++;
    }

    if ($consulta['estado'] === 'Concluída') {
        $totalConcluidas++;
    }

    if ($consulta['estado'] === 'Cancelada') {
        $totalCanceladas++;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.accoes-consulta {
    display: flex !important;
    flex-direction: column;
    gap: 8px;
    min-width: 150px;
    width: 150px;
}

.accoes-consulta a {
    display: block !important;
    visibility: visible !important;
    opacity: 1 !important;
    padding: 10px 12px;
    border-radius: 7px;
    text-align: center;
    text-decoration: none !important;
    font-weight: 600;
    font-size: 13px;
    color: #ffffff !important;
    position: relative;
    z-index: 5;
}

.botao-detalhes-consulta {
    background: #2563eb !important;
}

.botao-historico-consulta {
    background: #15803d !important;
}

.accoes-consulta a:hover {
    filter: brightness(0.90);
}

.coluna-accoes {
    min-width: 170px;
    width: 170px;
}

</style>

<div class="pagina-conteudo">

    <div class="pagina-cabecalho">
        <div>
            <h1>Minhas Consultas</h1>
            <p>Consulte e acompanhe as consultas dos seus pacientes.</p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php else: ?>

        <!-- Estatísticas -->
        <div class="dashboard-cards">

            <div class="dashboard-card">
                <h3>Total de consultas</h3>
                <p><?= $totalConsultas ?></p>
            </div>

            <div class="dashboard-card">
                <h3>Marcadas / Remarcadas</h3>
                <p><?= $totalMarcadas ?></p>
            </div>

            <div class="dashboard-card">
                <h3>Concluídas</h3>
                <p><?= $totalConcluidas ?></p>
            </div>

            <div class="dashboard-card">
                <h3>Canceladas</h3>
                <p><?= $totalCanceladas ?></p>
            </div>

        </div>

        <!-- Filtros -->
        <div class="card">

            <h2>Filtrar consultas</h2>

            <form method="GET" action="consultas.php">

                <div class="form-group">
                    <label for="paciente">Nome do paciente</label>

                    <input
                        type="text"
                        name="paciente"
                        id="paciente"
                        value="<?= e($nomePaciente) ?>"
                        placeholder="Pesquisar paciente..."
                    >
                </div>

                <div class="form-group">
                    <label for="data">Data da consulta</label>

                    <input
                        type="date"
                        name="data"
                        id="data"
                        value="<?= e($dataConsulta) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="estado">Estado</label>

                    <select name="estado" id="estado">

                        <option value="">Todos os estados</option>

                        <?php foreach ($estadosPermitidos as $estado): ?>

                            <option
                                value="<?= e($estado) ?>"
                                <?= $estadoConsulta === $estado
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e($estado) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <button type="submit" class="btn btn-primary">
                    Filtrar
                </button>

                <a
                    href="consultas.php"
                    class="btn btn-secondary"
                >
                    Limpar filtros
                </a>

            </form>

        </div>

        <!-- Tabela de consultas -->
        <div class="card">

            <h2>Lista de consultas</h2>

            <div class="table-responsive">

                <table class="table">

                    <thead>
                        <tr>
                            <th>Paciente</th>
                            <th>Telefone</th>
                            <th>Data</th>
                            <th>Hora</th>
                            <th>Duração</th>
                            <th>Estado</th>
                            <th class="coluna-accoes">Acções</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($consultas)): ?>

                            <tr>
                                <td colspan="7">
                                    Não foram encontradas consultas.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($consultas as $consulta): ?>

                                <tr>

                                    <td>
                                        <?= e($consulta['nome_paciente']) ?>
                                    </td>

                                    <td>
                                        <?= e(
                                            $consulta['telefone_paciente']
                                            ?? 'Não informado'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd/m/Y',
                                            strtotime(
                                                $consulta['data_consulta']
                                            )
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= e(substr(
                                            $consulta['hora'],
                                            0,
                                            5
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= (int) $consulta[
                                            'duracao_minutos'
                                        ] ?> minutos
                                    </td>

                                    <td>
                                        <span class="estado-consulta">
                                            <?= e($consulta['estado']) ?>
                                        </span>
                                    </td>

                                    <!-- Acções -->
                                    <td class="coluna-accoes">

                                        <div class="accoes-consulta">

                                            <a
                                                href="detalhes_consulta.php?id=<?= (int) $consulta['id_consulta'] ?>"
                                                class="botao-detalhes-consulta"
                                            >
                                                Ver detalhes
                                            </a>

                                            <a
                                                href="historico-clinico.php"
                                                class="botao-historico-consulta"
                                            >
                                                Histórico clínico
                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>


