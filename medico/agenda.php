<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Minha Agenda';

$mensagemErro = '';
$medico = null;
$consultas = [];

$idUtilizador = utilizador_actual_id();
$dataHoje = date('Y-m-d');

// O filtro é opcional
$dataSelecionada = trim($_GET['data'] ?? '');
$filtrarPorData = false;

if ($dataSelecionada !== '') {
    $dataValida = DateTime::createFromFormat('!Y-m-d', $dataSelecionada);

    if (
        !$dataValida ||
        $dataValida->format('Y-m-d') !== $dataSelecionada
    ) {
        $dataSelecionada = '';
        $mensagemErro = 'A data seleccionada é inválida. A apresentar toda a agenda.';
    } else {
        $filtrarPorData = true;
    }
}

try {
    // Identificar o médico autenticado
    $stmt = $pdo->prepare("
        SELECT
            m.id_medico,
            u.nome
        FROM medicos m
        INNER JOIN utilizadores u
            ON u.id_utilizador = m.id_utilizador
        WHERE m.id_utilizador = ?
          AND m.deleted_at IS NULL
          AND u.deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([$idUtilizador]);
    $medico = $stmt->fetch();

    if (!$medico) {
        throw new RuntimeException(
            'Não foi possível identificar o médico autenticado.'
        );
    }

    // Carregar todas as consultas ou apenas a data seleccionada
    $sql = "
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.hora_fim,
            c.duracao_minutos,
            c.estado,
            c.motivo,
            p.id_paciente,
            up.nome AS nome_paciente
        FROM consultas c
        LEFT JOIN pacientes p
            ON p.id_paciente = c.id_paciente
        LEFT JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador
        WHERE c.id_medico = ?
    ";

    $parametros = [$medico['id_medico']];

    if ($filtrarPorData) {
        $sql .= " AND c.data_consulta = ?";
        $parametros[] = $dataSelecionada;
    }

    $sql .= "
        ORDER BY
            c.data_consulta ASC,
            c.hora ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $consultas = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $mensagemErro = 'Ocorreu um erro ao carregar a agenda.';

} catch (RuntimeException $e) {
    $mensagemErro = $e->getMessage();
}

// Organizar consultas por período
$consultasHoje = [];
$consultasFuturas = [];
$consultasAnteriores = [];

foreach ($consultas as $consulta) {
    if ($consulta['data_consulta'] === $dataHoje) {
        $consultasHoje[] = $consulta;
    } elseif ($consulta['data_consulta'] > $dataHoje) {
        $consultasFuturas[] = $consulta;
    } else {
        $consultasAnteriores[] = $consulta;
    }
}

// Estatísticas da agenda
$totalConsultas = count($consultas);
$marcadas = 0;
$concluidas = 0;
$canceladas = 0;

foreach ($consultas as $consulta) {
    if (in_array($consulta['estado'], ['Marcada', 'Remarcada'], true)) {
        $marcadas++;
    }

    if ($consulta['estado'] === 'Concluída') {
        $concluidas++;
    }

    if ($consulta['estado'] === 'Cancelada') {
        $canceladas++;
    }
}

// Função para apresentar uma tabela de consultas
$mostrarTabela = function (array $lista) {
    ?>
    <div class="agenda-tabela-container">
        <table class="agenda-tabela">
            <thead>
                <tr>
                    <th>Data</th>
                    <th>Hora</th>
                    <th>Paciente</th>
                    <th>Duração</th>
                    <th>Motivo</th>
                    <th>Estado</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($lista)): ?>
                    <tr>
                        <td colspan="6" class="agenda-vazia">
                            Não existem consultas nesta secção.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($lista as $consulta): ?>

                        <?php
                        $classesEstado = [
                            'Marcada' => 'estado-marcada',
                            'Remarcada' => 'estado-remarcada',
                            'Concluída' => 'estado-concluida',
                            'Cancelada' => 'estado-cancelada'
                        ];

                        $classeEstado = $classesEstado[$consulta['estado']] ?? '';
                        ?>

                        <tr>
                            <td>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($consulta['data_consulta'])
                                )) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e(substr($consulta['hora'], 0, 5)) ?>
                                    -
                                    <?= e(substr($consulta['hora_fim'], 0, 5)) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(
                                    $consulta['nome_paciente']
                                    ?? 'Paciente indisponível'
                                ) ?>
                            </td>

                            <td>
                                <?= (int)$consulta['duracao_minutos'] ?> min
                            </td>

                            <td>
                                <?= e($consulta['motivo'] ?: 'Não indicado') ?>
                            </td>

                            <td>
                                <span class="estado <?= $classeEstado ?>">
                                    <?= e($consulta['estado']) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
};

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.agenda-conteudo {
    padding: 24px;
}

.agenda-resumo {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin: 22px 0;
}

.agenda-card {
    background: #fff;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

.agenda-card h3 {
    margin: 0 0 8px;
    font-size: 14px;
    color: #64748b;
}

.agenda-card strong {
    font-size: 25px;
    color: #1e293b;
}

.agenda-painel {
    background: #fff;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

.agenda-filtro {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
}

.agenda-filtro label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-weight: 600;
}

.agenda-filtro input {
    padding: 10px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
}

.agenda-botao {
    padding: 10px 16px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    background: #2563eb;
    color: white;
}

.agenda-tabela-container {
    overflow-x: auto;
}

.agenda-tabela {
    width: 100%;
    border-collapse: collapse;
}

.agenda-tabela th,
.agenda-tabela td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.agenda-tabela th {
    background: #f8fafc;
    color: #475569;
}

.estado {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.estado-marcada {
    background: #dbeafe;
    color: #1d4ed8;
}

.estado-remarcada {
    background: #fef3c7;
    color: #92400e;
}

.estado-concluida {
    background: #dcfce7;
    color: #166534;
}

.estado-cancelada {
    background: #fee2e2;
    color: #991b1b;
}

.agenda-alerta {
    padding: 12px;
    border-radius: 7px;
    margin: 15px 0;
    background: #fee2e2;
    color: #991b1b;
}

.agenda-vazia {
    padding: 25px !important;
    text-align: center !important;
    color: #64748b;
}

.agenda-subtitulo {
    margin-bottom: 18px;
    color: #475569;
}

@media(max-width:700px) {
    .agenda-conteudo {
        padding: 14px;
    }

    .agenda-resumo {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="agenda-conteudo">

    <h2>Minha Agenda</h2>

    <?php if ($medico): ?>
        <p>
            Bem-vindo(a),
            <strong><?= e($medico['nome']) ?></strong>.
            Aqui pode consultar todas as suas consultas.
        </p>
    <?php endif; ?>

    <?php if ($mensagemErro): ?>
        <div class="agenda-alerta">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <div class="agenda-resumo">

        <div class="agenda-card">
            <h3>Total de consultas</h3>
            <strong><?= $totalConsultas ?></strong>
        </div>

        <div class="agenda-card">
            <h3>Consultas agendadas</h3>
            <strong><?= $marcadas ?></strong>
        </div>

        <div class="agenda-card">
            <h3>Consultas concluídas</h3>
            <strong><?= $concluidas ?></strong>
        </div>

    </div>

    <section class="agenda-painel">

        <h3>Filtrar agenda por data</h3>

        <form method="GET" class="agenda-filtro">

            <label>
                Seleccionar data
                <input
                    type="date"
                    name="data"
                    value="<?= e($dataSelecionada) ?>"
                >
            </label>

            <button type="submit" class="agenda-botao">
                Filtrar
            </button>

            <a href="agenda.php" class="agenda-botao">
                Ver toda a agenda
            </a>

        </form>

    </section>

    <?php if ($filtrarPorData): ?>

        <section class="agenda-painel">

            <h3>
                Consultas de
                <?= e(date('d/m/Y', strtotime($dataSelecionada))) ?>
            </h3>

            <?php $mostrarTabela($consultas); ?>

        </section>

    <?php else: ?>

        <section class="agenda-painel">

            <h3>Consultas de hoje</h3>

            <p class="agenda-subtitulo">
                Consultas previstas para <?= e(date('d/m/Y')) ?>.
            </p>

            <?php $mostrarTabela($consultasHoje); ?>

        </section>

        <section class="agenda-painel">

            <h3>Próximas consultas</h3>

            <p class="agenda-subtitulo">
                Consultas agendadas para os próximos dias.
            </p>

            <?php $mostrarTabela($consultasFuturas); ?>

        </section>

        <section class="agenda-painel">

            <h3>Consultas anteriores</h3>

            <p class="agenda-subtitulo">
                Histórico das consultas anteriores.
            </p>

            <?php $mostrarTabela($consultasAnteriores); ?>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
