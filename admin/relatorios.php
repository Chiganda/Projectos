<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Relatórios Financeiros';

$mensagem = '';
$tipoMensagem = 'danger';

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$anoAtual = (int) date('Y');
$ano = filter_input(INPUT_GET, 'ano', FILTER_VALIDATE_INT);

if (!$ano || $ano < 2000 || $ano > 2100) {
    $ano = $anoAtual;
}

// Validar datas (validar_data() está em includes/functions.php).
if (!validar_data($dataInicio) || !validar_data($dataFim)) {
    $mensagem = 'Introduza datas válidas.';
    $dataInicio = '';
    $dataFim = '';
}

if (
    $dataInicio !== ''
    && $dataFim !== ''
    && $dataInicio > $dataFim
) {
    $mensagem = 'A data inicial não pode ser posterior à data final.';
    $dataInicio = '';
    $dataFim = '';
}

$quantidadePagamentos = 0;
$totalRecebido = 0;
$totalEmDivida = 0;
$quantidadePendentes = 0;
$quantidadeParciais = 0;

$receitasPorForma = [];
$receitasMensais = [];
$facturasPendentes = [];
$facturasParciais = [];

try {

    /*
     * FILTRO DOS PAGAMENTOS
     */
    $where = [];
    $params = [];

    if ($dataInicio !== '') {
        $where[] = 'data_pagamento >= ?';
        $params[] = $dataInicio . ' 00:00:00';
    }

    if ($dataFim !== '') {
        $where[] = 'data_pagamento <= ?';
        $params[] = $dataFim . ' 23:59:59';
    }

    $whereSQL = $where
        ? 'WHERE ' . implode(' AND ', $where)
        : '';

    /*
     * 1. RESUMO GERAL DOS PAGAMENTOS
     */
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS quantidade,
            COALESCE(SUM(valor_pago), 0) AS total
        FROM pagamentos
        $whereSQL
    ");

    $stmt->execute($params);

    $resumo = $stmt->fetch(PDO::FETCH_ASSOC);

    $quantidadePagamentos = (int) $resumo['quantidade'];
    $totalRecebido = (float) $resumo['total'];

    /*
     * 2. RECEITAS POR FORMA DE PAGAMENTO
     */
    $stmt = $pdo->prepare("
        SELECT
            forma_pagamento,
            COUNT(*) AS quantidade,
            SUM(valor_pago) AS total
        FROM pagamentos
        $whereSQL
        GROUP BY forma_pagamento
        ORDER BY total DESC
    ");

    $stmt->execute($params);

    $receitasPorForma = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
     * 3. EVOLUÇÃO MENSAL DAS RECEITAS
     */
    $stmt = $pdo->prepare("
        SELECT
            MONTH(data_pagamento) AS mes,
            COUNT(*) AS quantidade,
            SUM(valor_pago) AS total
        FROM pagamentos
        WHERE YEAR(data_pagamento) = ?
        GROUP BY MONTH(data_pagamento)
        ORDER BY mes ASC
    ");

    $stmt->execute([$ano]);

    $receitasMensais = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
     * 4. SITUAÇÃO ACTUAL DAS FACTURAS
     * Os pagamentos são calculados independentemente
     * do período seleccionado nos filtros.
     */
    $stmt = $pdo->query("
        SELECT
            f.id_factura,
            f.numero_factura,
            f.data_factura,
            f.total,
            f.estado,
            u.nome AS nome_paciente,
            COALESCE(pg.total_pago, 0) AS total_pago,
            GREATEST(
                f.total - COALESCE(pg.total_pago, 0),
                0
            ) AS saldo
        FROM facturas f

        INNER JOIN pacientes p
            ON p.id_paciente = f.id_paciente

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        LEFT JOIN (
            SELECT
                id_factura,
                SUM(valor_pago) AS total_pago
            FROM pagamentos
            GROUP BY id_factura
        ) pg
            ON pg.id_factura = f.id_factura

        WHERE f.estado IN ('Pendente', 'Parcialmente paga')

        ORDER BY f.data_factura DESC
    ");

    $facturasEmAberto = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($facturasEmAberto as $factura) {

        $totalEmDivida += (float) $factura['saldo'];

        if ($factura['estado'] === 'Pendente') {
            $facturasPendentes[] = $factura;
        } elseif ($factura['estado'] === 'Parcialmente paga') {
            $facturasParciais[] = $factura;
        }
    }

    $quantidadePendentes = count($facturasPendentes);
    $quantidadeParciais = count($facturasParciais);

} catch (PDOException $erro) {

    $mensagem = 'Não foi possível gerar os relatórios financeiros. Verifique a base de dados.';
}

$nomesMeses = [
    1 => 'Janeiro',
    2 => 'Fevereiro',
    3 => 'Março',
    4 => 'Abril',
    5 => 'Maio',
    6 => 'Junho',
    7 => 'Julho',
    8 => 'Agosto',
    9 => 'Setembro',
    10 => 'Outubro',
    11 => 'Novembro',
    12 => 'Dezembro'
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Relatórios Financeiros</h2>
            <p>Acompanhamento das receitas e situação financeira do centro de saúde.</p>
        </div>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <div class="form-actions">
        <a class="btn-primary" href="<?= e(url('reports/relatorio-financeiro.php')) ?>">Relatório financeiro (PDF/Excel)</a>
        <a class="btn-secondary" href="<?= e(url('reports/receitas-mensais.php')) ?>">Receitas mensais</a>
        <a class="btn-secondary" href="<?= e(url('reports/relatorio-clinico.php')) ?>">Relatório clínico</a>
    </div>

    <!-- FILTRO POR PERÍODO -->
    <section class="recent-section">

        <h3>Filtrar receitas por período</h3>

        <form method="GET" action="relatorios.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="data_inicio">Data inicial</label>

                    <input
                        type="date"
                        name="data_inicio"
                        id="data_inicio"
                        value="<?= e($dataInicio) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="data_fim">Data final</label>

                    <input
                        type="date"
                        name="data_fim"
                        id="data_fim"
                        value="<?= e($dataFim) ?>"
                    >
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    Gerar relatório
                </button>

                <a href="relatorios.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

    </section>

    <!-- RESUMO FINANCEIRO -->
    <section class="recent-section">

        <h3>Resumo das receitas</h3>

        <div class="stats-grid">

            <div class="stat-card">
                <h4>Total recebido</h4>

                <h2>
                    <?= number_format($totalRecebido, 2, ',', '.') ?> MT
                </h2>
            </div>

            <div class="stat-card">
                <h4>Quantidade de pagamentos</h4>

                <h2>
                    <?= $quantidadePagamentos ?>
                </h2>
            </div>

            <div class="stat-card">
                <h4>Facturas pendentes</h4>

                <h2>
                    <?= $quantidadePendentes ?>
                </h2>
            </div>

            <div class="stat-card">
                <h4>Facturas parcialmente pagas</h4>

                <h2>
                    <?= $quantidadeParciais ?>
                </h2>
            </div>

            <div class="stat-card">
                <h4>Total em dívida</h4>

                <h2>
                    <?= number_format($totalEmDivida, 2, ',', '.') ?> MT
                </h2>
            </div>

        </div>

        <small>
            O total recebido respeita o período seleccionado.
            O total em dívida representa a situação actual das facturas em aberto.
        </small>

    </section>

    <!-- RECEITAS POR FORMA DE PAGAMENTO -->
    <section class="recent-section">

        <h3>Receitas por forma de pagamento</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Forma de pagamento</th>
                        <th>Quantidade</th>
                        <th>Total recebido</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($receitasPorForma)): ?>

                        <tr>
                            <td colspan="3">
                                Não existem pagamentos no período seleccionado.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($receitasPorForma as $receita): ?>

                            <tr>
                                <td>
                                    <?= e($receita['forma_pagamento']) ?>
                                </td>

                                <td>
                                    <?= (int) $receita['quantidade'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= number_format(
                                            (float) $receita['total'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?> MT
                                    </strong>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- EVOLUÇÃO MENSAL -->
    <section class="recent-section">

        <h3>Evolução mensal das receitas</h3>

        <form method="GET" action="relatorios.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="ano">Seleccionar ano</label>

                    <select name="ano" id="ano">

                        <?php for ($i = $anoAtual - 5; $i <= $anoAtual + 1; $i++): ?>

                            <option
                                value="<?= $i ?>"
                                <?= $ano === $i ? 'selected' : '' ?>
                            >
                                <?= $i ?>
                            </option>

                        <?php endfor; ?>

                    </select>
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    Consultar ano
                </button>

            </div>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Mês</th>
                        <th>Quantidade de pagamentos</th>
                        <th>Total recebido</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($receitasMensais)): ?>

                        <tr>
                            <td colspan="3">
                                Não existem receitas registadas em <?= $ano ?>.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($receitasMensais as $receita): ?>

                            <tr>

                                <td>
                                    <?= e($nomesMeses[(int) $receita['mes']]) ?>
                                </td>

                                <td>
                                    <?= (int) $receita['quantidade'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= number_format(
                                            (float) $receita['total'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?> MT
                                    </strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- FACTURAS PENDENTES -->
    <section class="recent-section">

        <h3>Facturas pendentes</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Paciente</th>
                        <th>Data</th>
                        <th>Total</th>
                        <th>Saldo em dívida</th>
                        <th>Acção</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($facturasPendentes)): ?>

                        <tr>
                            <td colspan="6">
                                Não existem facturas pendentes.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($facturasPendentes as $factura): ?>

                            <tr>

                                <td><?= e($factura['numero_factura']) ?></td>

                                <td><?= e($factura['nome_paciente']) ?></td>

                                <td>
                                    <?= date('d/m/Y', strtotime($factura['data_factura'])) ?>
                                </td>

                                <td>
                                    <?= number_format((float) $factura['total'], 2, ',', '.') ?> MT
                                </td>

                                <td>
                                    <?= number_format((float) $factura['saldo'], 2, ',', '.') ?> MT
                                </td>

                                <td>
                                    <a
                                        href="detalhes_fatura.php?id=<?= (int) $factura['id_factura'] ?>"
                                        class="btn-secondary"
                                    >
                                        Ver detalhes
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- FACTURAS PARCIALMENTE PAGAS -->
    <section class="recent-section">

        <h3>Facturas parcialmente pagas</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Paciente</th>
                        <th>Total da factura</th>
                        <th>Total recebido</th>
                        <th>Saldo em dívida</th>
                        <th>Acção</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($facturasParciais)): ?>

                        <tr>
                            <td colspan="6">
                                Não existem facturas parcialmente pagas.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($facturasParciais as $factura): ?>

                            <tr>

                                <td><?= e($factura['numero_factura']) ?></td>

                                <td><?= e($factura['nome_paciente']) ?></td>

                                <td>
                                    <?= number_format((float) $factura['total'], 2, ',', '.') ?> MT
                                </td>

                                <td>
                                    <?= number_format((float) $factura['total_pago'], 2, ',', '.') ?> MT
                                </td>

                                <td>
                                    <?= number_format((float) $factura['saldo'], 2, ',', '.') ?> MT
                                </td>

                                <td>
                                    <a
                                        href="detalhes_fatura.php?id=<?= (int) $factura['id_factura'] ?>"
                                        class="btn-secondary"
                                    >
                                        Ver detalhes
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
