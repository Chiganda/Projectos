<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Relatórios do Laboratório';
$menuActivo = 'laboratorio/relatorios.php';

function lab_relatorios_e(mixed $valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Valida uma data no formato AAAA-MM-DD.
 */
function lab_relatorios_data_valida(string $data): bool
{
    $dataObjecto = DateTime::createFromFormat('!Y-m-d', $data);

    return $dataObjecto !== false
        && $dataObjecto->format('Y-m-d') === $data;
}

$hoje = date('Y-m-d');
$primeiroDiaMes = date('Y-m-01');

$dataInicio = trim((string)($_GET['data_inicio'] ?? $primeiroDiaMes));
$dataFim = trim((string)($_GET['data_fim'] ?? $hoje));
$estado = trim((string)($_GET['estado'] ?? ''));

$estadosValidos = [
    'Pendente',
    'Em processamento',
    'Aguardando validação',
    'Validado',
    'Rejeitado',
    'Cancelado'
];

$mensagemErro = '';
$relatorio = [];
$distribuicao = [];
$estatisticas = [
    'total' => 0,
    'pendentes' => 0,
    'processamento' => 0,
    'aguardando' => 0,
    'validados' => 0,
    'rejeitados' => 0,
    'cancelados' => 0
];

if (!lab_relatorios_data_valida($dataInicio)) {
    $dataInicio = $primeiroDiaMes;
}

if (!lab_relatorios_data_valida($dataFim)) {
    $dataFim = $hoje;
}

if ($dataInicio > $dataFim) {
    $mensagemErro = 'A data inicial não pode ser posterior à data final.';
}

if (!in_array($estado, $estadosValidos, true)) {
    $estado = '';
}

if ($mensagemErro === '') {

    try {

        /*
         * Condições comuns aos relatórios.
         * O limite superior é exclusivo para incluir todo o último dia.
         */
        $condicoes = "
            WHERE pe.data_pedido >= ?
              AND pe.data_pedido < DATE_ADD(?, INTERVAL 1 DAY)
        ";

        $parametros = [
            $dataInicio,
            $dataFim
        ];

        if ($estado !== '') {
            $condicoes .= " AND pe.estado = ?";
            $parametros[] = $estado;
        }

        /*
         * Indicadores gerais do período.
         */
        $sqlEstatisticas = "
            SELECT
                COUNT(*) AS total,

                SUM(pe.estado = 'Pendente') AS pendentes,

                SUM(pe.estado = 'Em processamento') AS processamento,

                SUM(pe.estado = 'Aguardando validação') AS aguardando,

                SUM(pe.estado = 'Validado') AS validados,

                SUM(pe.estado = 'Rejeitado') AS rejeitados,

                SUM(pe.estado = 'Cancelado') AS cancelados

            FROM pedidos_exames pe

            $condicoes
        ";

        $stmt = $pdo->prepare($sqlEstatisticas);
        $stmt->execute($parametros);

        $dadosEstatisticas = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($dadosEstatisticas) {
            foreach ($estatisticas as $chave => $valor) {
                $estatisticas[$chave] =
                    (int)($dadosEstatisticas[$chave] ?? 0);
            }
        }

        /*
         * Distribuição dos exames por tipo.
         */
        $sqlDistribuicao = "
            SELECT
                pe.tipo_exame,
                COUNT(*) AS quantidade

            FROM pedidos_exames pe

            $condicoes

            GROUP BY pe.tipo_exame

            ORDER BY quantidade DESC, pe.tipo_exame ASC
        ";

        $stmtDistribuicao = $pdo->prepare($sqlDistribuicao);
        $stmtDistribuicao->execute($parametros);

        $distribuicao = $stmtDistribuicao->fetchAll(PDO::FETCH_ASSOC);

        /*
         * Lista detalhada dos pedidos do período.
         */
        $sqlRelatorio = "
            SELECT
                pe.id_pedido,
                pe.tipo_exame,
                pe.data_pedido,
                pe.estado,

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

            $condicoes

            ORDER BY pe.data_pedido DESC, pe.id_pedido DESC
        ";

        $stmtRelatorio = $pdo->prepare($sqlRelatorio);
        $stmtRelatorio->execute($parametros);

        $relatorio = $stmtRelatorio->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {

        error_log(
            'Erro em laboratorio/relatorios.php: ' . $e->getMessage()
        );

        $mensagemErro = 'Não foi possível gerar os relatórios do laboratório.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid py-4">

    <!-- Cabeçalho -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h2 class="mb-1">Relatórios do Laboratório</h2>

            <p class="text-muted mb-0">
                Indicadores e acompanhamento da actividade laboratorial.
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
            <?= lab_relatorios_e($mensagemErro) ?>
        </div>

    <?php endif; ?>

    <!-- Filtros -->

    <div class="card shadow-sm mb-4">

        <div class="card-header bg-white">
            <h5 class="mb-0">Filtros do relatório</h5>
        </div>

        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-4">

                    <label for="data_inicio" class="form-label">
                        Data inicial
                    </label>

                    <input
                        type="date"
                        name="data_inicio"
                        id="data_inicio"
                        class="form-control"
                        value="<?= lab_relatorios_e($dataInicio) ?>"
                        required
                    >

                </div>

                <div class="col-md-4">

                    <label for="data_fim" class="form-label">
                        Data final
                    </label>

                    <input
                        type="date"
                        name="data_fim"
                        id="data_fim"
                        class="form-control"
                        value="<?= lab_relatorios_e($dataFim) ?>"
                        required
                    >

                </div>

                <div class="col-md-4">

                    <label for="estado" class="form-label">
                        Estado do exame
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
                                value="<?= lab_relatorios_e($opcao) ?>"
                                <?= $estado === $opcao ? 'selected' : '' ?>
                            >
                                <?= lab_relatorios_e($opcao) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-12 d-flex gap-2 flex-wrap">

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        <i class="bi bi-funnel"></i>
                        Gerar relatório
                    </button>

                    <a
                        href="<?= $baseUrl ?>/laboratorio/relatorios.php"
                        class="btn btn-outline-secondary"
                    >
                        Limpar filtros
                    </a>

                </div>

            </form>

        </div>

    </div>

    <?php if ($mensagemErro === ''): ?>

        <!-- Período seleccionado -->

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <h5 class="mb-1">Resumo da actividade</h5>

                <p class="text-muted small mb-0">
                    Período:
                    <?= date('d/m/Y', strtotime($dataInicio)) ?>
                    até
                    <?= date('d/m/Y', strtotime($dataFim)) ?>

                    <?php if ($estado !== ''): ?>
                        | Estado: <?= lab_relatorios_e($estado) ?>
                    <?php endif; ?>
                </p>
            </div>

        </div>

        <!-- Indicadores -->

        <div class="row g-3 mb-4">

            <div class="col-md-4 col-lg-3">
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

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-secondary h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Pendentes
                        </div>

                        <h3 class="mb-0 text-secondary">
                            <?= $estatisticas['pendentes'] ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-info h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Em processamento
                        </div>

                        <h3 class="mb-0 text-info">
                            <?= $estatisticas['processamento'] ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-warning h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Aguardando validação
                        </div>

                        <h3 class="mb-0 text-warning">
                            <?= $estatisticas['aguardando'] ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-success h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Validados
                        </div>

                        <h3 class="mb-0 text-success">
                            <?= $estatisticas['validados'] ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-danger h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Rejeitados
                        </div>

                        <h3 class="mb-0 text-danger">
                            <?= $estatisticas['rejeitados'] ?>
                        </h3>
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-lg-3">
                <div class="card shadow-sm border-dark h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Cancelados
                        </div>

                        <h3 class="mb-0 text-dark">
                            <?= $estatisticas['cancelados'] ?>
                        </h3>
                    </div>
                </div>
            </div>

        </div>

        <!-- Distribuição por tipo de exame -->

        <div class="card shadow-sm mb-4">

            <div class="card-header bg-white">
                <h5 class="mb-0">Distribuição por tipo de exame</h5>
            </div>

            <div class="card-body">

                <?php if (empty($distribuicao)): ?>

                    <div class="alert alert-info mb-0">
                        Não existem exames registados neste período.
                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead>
                                <tr>
                                    <th>Tipo de exame</th>
                                    <th>Quantidade</th>
                                    <th>Percentagem</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($distribuicao as $item): ?>

                                    <?php
                                    $quantidade = (int)$item['quantidade'];

                                    $percentagem = $estatisticas['total'] > 0
                                        ? ($quantidade / $estatisticas['total']) * 100
                                        : 0;
                                    ?>

                                    <tr>

                                        <td>
                                            <?= lab_relatorios_e($item['tipo_exame']) ?>
                                        </td>

                                        <td>
                                            <strong><?= $quantidade ?></strong>
                                        </td>

                                        <td>
                                            <?= number_format($percentagem, 1, ',', '.') ?>%
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

        </div>

        <!-- Lista detalhada -->

        <div class="card shadow-sm">

            <div class="card-header bg-white">
                <h5 class="mb-0">Pedidos incluídos no relatório</h5>
            </div>

            <div class="card-body">

                <?php if (empty($relatorio)): ?>

                    <div class="alert alert-info mb-0">
                        Não existem pedidos para os filtros seleccionados.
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
                                    <th>Estado</th>
                                    <th>Detalhes</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($relatorio as $item): ?>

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

                                    <tr>

                                        <td>
                                            #<?= (int)$item['id_pedido'] ?>
                                        </td>

                                        <td>
                                            <?= lab_relatorios_e($item['nome_paciente']) ?>
                                        </td>

                                        <td>
                                            <?= lab_relatorios_e($item['tipo_exame']) ?>
                                        </td>

                                        <td>
                                            <?= lab_relatorios_e($item['nome_medico']) ?>
                                        </td>

                                        <td>
                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($item['data_pedido'])
                                            ) ?>
                                        </td>

                                        <td>
                                            <span class="badge <?= $classeEstado ?>">
                                                <?= lab_relatorios_e($item['estado']) ?>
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
                        <?= count($relatorio) ?> pedido(s) incluído(s) no relatório.
                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>