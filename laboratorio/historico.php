<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Histórico do Laboratório';
$menuActivo = 'laboratorio/historico.php';

function lab_historico_e(mixed $valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$pesquisa = trim((string)($_GET['pesquisa'] ?? ''));
$estado = trim((string)($_GET['estado'] ?? ''));

$estadosValidos = [
    'Pendente',
    'Em processamento',
    'Aguardando validação',
    'Validado',
    'Rejeitado',
    'Cancelado'
];

if (!in_array($estado, $estadosValidos, true)) {
    $estado = '';
}

$historico = [];
$estatisticas = [
    'total' => 0,
    'validado' => 0,
    'rejeitado' => 0,
    'cancelado' => 0
];

$mensagemErro = '';

try {

    /*
     * Histórico dos pedidos de exames.
     */
    $sql = "
        SELECT
            pe.id_pedido,
            pe.tipo_exame,
            pe.descricao,
            pe.data_pedido,
            pe.estado,
            pe.updated_at,

            up.nome AS nome_paciente,
            um.nome AS nome_medico

        FROM pedidos_exames pe

        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador

        WHERE 1 = 1
    ";

    $parametros = [];

    if ($estado !== '') {
        $sql .= " AND pe.estado = ?";
        $parametros[] = $estado;
    }

    if ($pesquisa !== '') {

        $sql .= "
            AND (
                up.nome LIKE ?
                OR um.nome LIKE ?
                OR pe.tipo_exame LIKE ?
                OR CAST(pe.id_pedido AS CHAR) LIKE ?
            )
        ";

        $termo = '%' . $pesquisa . '%';

        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $termo;
    }

    $sql .= "
        ORDER BY
            COALESCE(pe.updated_at, pe.data_pedido) DESC,
            pe.id_pedido DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $historico = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
     * Estatísticas gerais do histórico.
     */
    $stmtEstatisticas = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(estado = 'Validado') AS validado,

            SUM(estado = 'Rejeitado') AS rejeitado,

            SUM(estado = 'Cancelado') AS cancelado

        FROM pedidos_exames
    ");

    $dados = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);

    if ($dados) {
        foreach ($estatisticas as $chave => $valor) {
            $estatisticas[$chave] = (int)($dados[$chave] ?? 0);
        }
    }

    /*
     * Decisões administrativas registadas.
     */
    $stmtDecisoes = $pdo->query("
        SELECT
            hv.id_historico,
            hv.id_pedido,
            hv.decisao,
            hv.observacao,
            hv.data_decisao,
            u.nome AS nome_responsavel

        FROM historico_validacao_exames hv

        LEFT JOIN utilizadores u
            ON u.id_utilizador = hv.id_utilizador

        ORDER BY hv.data_decisao DESC, hv.id_historico DESC
        LIMIT 10
    ");

    $decisoes = $stmtDecisoes->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log(
        'Erro em laboratorio/historico.php: ' . $e->getMessage()
    );

    $historico = [];
    $decisoes = [];

    $mensagemErro = 'Não foi possível carregar o histórico do laboratório.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h2 class="mb-1">Histórico do Laboratório</h2>

            <p class="text-muted mb-0">
                Acompanhamento dos pedidos e decisões administrativas dos exames.
            </p>
        </div>

        <a
            href="<?= $baseUrl ?>/laboratorio/dashboard.php"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-arrow-left"></i>
            Voltar ao dashboard
        </a>

    </div>


    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= lab_historico_e($mensagemErro) ?>
        </div>

    <?php endif; ?>


    <!-- Estatísticas -->

    <div class="row g-3 mb-4">

        <div class="col-md-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Total de pedidos
                    </div>

                    <h3 class="mb-0">
                        <?= $estatisticas['total'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-success h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Validados
                    </div>

                    <h3 class="mb-0 text-success">
                        <?= $estatisticas['validado'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-danger h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Rejeitados
                    </div>

                    <h3 class="mb-0 text-danger">
                        <?= $estatisticas['rejeitado'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-secondary h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Cancelados
                    </div>

                    <h3 class="mb-0 text-secondary">
                        <?= $estatisticas['cancelado'] ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>


    <!-- Filtros -->

    <div class="card shadow-sm mb-4">

        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-7">

                    <label for="pesquisa" class="form-label">
                        Pesquisar
                    </label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        class="form-control"
                        placeholder="Paciente, médico, exame ou número do pedido"
                        value="<?= lab_historico_e($pesquisa) ?>"
                    >

                </div>


                <div class="col-md-3">

                    <label for="estado" class="form-label">
                        Estado
                    </label>

                    <select
                        name="estado"
                        id="estado"
                        class="form-select"
                    >

                        <option value="">
                            Todos os estados
                        </option>

                        <?php foreach ($estadosValidos as $opcao): ?>

                            <option
                                value="<?= lab_historico_e($opcao) ?>"
                                <?= $estado === $opcao ? 'selected' : '' ?>
                            >
                                <?= lab_historico_e($opcao) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="col-md-2 d-flex align-items-end">

                    <button
                        type="submit"
                        class="btn btn-primary w-100"
                    >
                        <i class="bi bi-search"></i>
                        Filtrar
                    </button>

                </div>


                <div class="col-12">

                    <a
                        href="<?= $baseUrl ?>/laboratorio/historico.php"
                        class="btn btn-sm btn-outline-secondary"
                    >
                        Limpar filtros
                    </a>

                </div>

            </form>

        </div>

    </div>


    <!-- Histórico dos pedidos -->

    <div class="card shadow-sm mb-4">

        <div class="card-header bg-white">
            <h5 class="mb-0">Histórico dos pedidos de exames</h5>
        </div>

        <div class="card-body">

            <?php if (empty($historico)): ?>

                <div class="alert alert-info mb-0">
                    Não existem pedidos para os critérios seleccionados.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>
                            <tr>
                                <th>N.º</th>
                                <th>Paciente</th>
                                <th>Exame</th>
                                <th>Médico</th>
                                <th>Data do pedido</th>
                                <th>Última actualização</th>
                                <th>Estado</th>
                                <th>Detalhes</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($historico as $item): ?>

                                <?php

                                $classeEstado = match ($item['estado']) {

                                    'Validado' => 'bg-success',

                                    'Rejeitado' => 'bg-danger',

                                    'Aguardando validação' => 'bg-warning text-dark',

                                    'Em processamento' => 'bg-info text-dark',

                                    'Pendente' => 'bg-secondary',

                                    'Cancelado' => 'bg-dark',

                                    default => 'bg-secondary'

                                };

                                ?>

                                <tr class="<?= $item['estado'] === 'Rejeitado' ? 'table-danger' : '' ?>">

                                    <td>
                                        #<?= (int)$item['id_pedido'] ?>
                                    </td>

                                    <td>
                                        <?= lab_historico_e($item['nome_paciente']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= lab_historico_e($item['tipo_exame']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= lab_historico_e($item['nome_medico']) ?>
                                    </td>

                                    <td>
                                        <?= !empty($item['data_pedido'])
                                            ? date('d/m/Y H:i', strtotime($item['data_pedido']))
                                            : '—' ?>
                                    </td>

                                    <td>
                                        <?= !empty($item['updated_at'])
                                            ? date('d/m/Y H:i', strtotime($item['updated_at']))
                                            : '—' ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= $classeEstado ?>">
                                            <?= lab_historico_e($item['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="<?= $baseUrl ?>/laboratorio/detalhes_pedido.php?id=<?= (int)$item['id_pedido'] ?>"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            <i class="bi bi-eye"></i>
                                            Consultar
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="text-muted small">
                    <?= count($historico) ?> pedido(s) encontrado(s).
                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- Decisões administrativas -->

    <div class="card shadow-sm">

        <div class="card-header bg-white">

            <h5 class="mb-0">
                Últimas decisões administrativas
            </h5>

        </div>


        <div class="card-body">

            <?php if (empty($decisoes)): ?>

                <div class="alert alert-info mb-0">
                    Ainda não existem decisões administrativas registadas.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Decisão</th>
                                <th>Responsável</th>
                                <th>Data da decisão</th>
                                <th>Observação</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($decisoes as $decisao): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$decisao['id_pedido'] ?>
                                    </td>

                                    <td>

                                        <?php if ($decisao['decisao'] === 'Validado'): ?>

                                            <span class="badge bg-success">
                                                Validado
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-danger">
                                                Rejeitado
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>
                                        <?= lab_historico_e(
                                            $decisao['nome_responsavel'] ?? 'Utilizador indisponível'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= !empty($decisao['data_decisao'])
                                            ? date('d/m/Y H:i', strtotime($decisao['data_decisao']))
                                            : '—' ?>
                                    </td>

                                    <td>
                                        <?= !empty($decisao['observacao'])
                                            ? lab_historico_e($decisao['observacao'])
                                            : 'Sem observação' ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
