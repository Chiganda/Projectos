
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão de Pagamentos';

$mensagem = '';
$pagamentos = [];

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');
$pesquisa = trim($_GET['pesquisa'] ?? '');
$formaPagamento = trim($_GET['forma_pagamento'] ?? '');

$formasPermitidas = [
    'Dinheiro',
    'POS',
    'Transferência',
    'M-Pesa',
    'e-Mola'
];

// Validar datas.
function dataValida($data)
{
    if ($data === '') {
        return true;
    }

    $partes = explode('-', $data);

    return count($partes) === 3
        && checkdate(
            (int) $partes[1],
            (int) $partes[2],
            (int) $partes[0]
        );
}

if (!dataValida($dataInicio) || !dataValida($dataFim)) {
    $mensagem = 'Introduza um período de datas válido.';
    $dataInicio = '';
    $dataFim = '';
}

if ($dataInicio !== '' && $dataFim !== '' && $dataInicio > $dataFim) {
    $mensagem = 'A data inicial não pode ser posterior à data final.';
    $dataInicio = '';
    $dataFim = '';
}

if (
    $formaPagamento !== ''
    && !in_array($formaPagamento, $formasPermitidas, true)
) {
    $formaPagamento = '';
}

// Construir filtros.
$where = [];
$params = [];

if ($dataInicio !== '') {
    $where[] = 'pg.data_pagamento >= ?';
    $params[] = $dataInicio . ' 00:00:00';
}

if ($dataFim !== '') {
    $where[] = 'pg.data_pagamento <= ?';
    $params[] = $dataFim . ' 23:59:59';
}

if ($pesquisa !== '') {
    $where[] = "(
        f.numero_factura LIKE ?
        OR u.nome LIKE ?
        OR responsavel.nome LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($formaPagamento !== '') {
    $where[] = 'pg.forma_pagamento = ?';
    $params[] = $formaPagamento;
}

$whereSQL = $where
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

try {

    // Total de pagamentos e valor recebido.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS quantidade_pagamentos,
            COALESCE(SUM(pg.valor_pago), 0) AS total_recebido
        FROM pagamentos pg
        INNER JOIN facturas f
            ON f.id_factura = pg.id_factura
        INNER JOIN pacientes p
            ON p.id_paciente = f.id_paciente
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        LEFT JOIN utilizadores responsavel
            ON responsavel.id_utilizador = pg.id_utilizador
        $whereSQL
    ");

    $stmt->execute($params);
    $resumo = $stmt->fetch(PDO::FETCH_ASSOC);

    $quantidadePagamentos = (int) $resumo['quantidade_pagamentos'];
    $totalRecebido = (float) $resumo['total_recebido'];

    // Listagem dos pagamentos.
    $stmt = $pdo->prepare("
        SELECT
            pg.id_pagamento,
            pg.valor_pago,
            pg.forma_pagamento,
            pg.data_pagamento,
            pg.observacoes,

            f.id_factura,
            f.numero_factura,
            f.estado AS estado_factura,

            u.nome AS nome_paciente,

            responsavel.nome AS nome_responsavel

        FROM pagamentos pg

        INNER JOIN facturas f
            ON f.id_factura = pg.id_factura

        INNER JOIN pacientes p
            ON p.id_paciente = f.id_paciente

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        LEFT JOIN utilizadores responsavel
            ON responsavel.id_utilizador = pg.id_utilizador

        $whereSQL

        ORDER BY pg.data_pagamento DESC, pg.id_pagamento DESC
    ");

    $stmt->execute($params);
    $pagamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $erro) {

    $mensagem = 'Não foi possível carregar os pagamentos. Verifique a base de dados.';
    $tipoMensagem = 'danger';
}

$tipoMensagem = $tipoMensagem ?? 'danger';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Gestão de Pagamentos</h2>
            <p>Consulta e acompanhamento dos pagamentos das facturas.</p>
        </div>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMO -->
    <div class="stats-grid">

        <div class="stat-card">
            <h4>Pagamentos encontrados</h4>
            <h2><?= $quantidadePagamentos ?? 0 ?></h2>
        </div>

        <div class="stat-card">
            <h4>Total recebido</h4>
            <h2>
                <?= number_format($totalRecebido ?? 0, 2, ',', '.') ?> MT
            </h2>
        </div>

    </div>

    <!-- FILTROS -->
    <section class="recent-section">

        <h3>Pesquisar pagamentos</h3>

        <form method="GET" action="pagamentos.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="pesquisa">Pesquisa</label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        value="<?= e($pesquisa) ?>"
                        placeholder="Factura, paciente ou responsável"
                    >
                </div>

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

                <div class="form-group">
                    <label for="forma_pagamento">Forma de pagamento</label>

                    <select name="forma_pagamento" id="forma_pagamento">
                        <option value="">Todas</option>

                        <?php foreach ($formasPermitidas as $forma): ?>
                            <option
                                value="<?= e($forma) ?>"
                                <?= $formaPagamento === $forma ? 'selected' : '' ?>
                            >
                                <?= e($forma) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    Pesquisar
                </button>

                <a href="pagamentos.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

    </section>

    <!-- TABELA DE PAGAMENTOS -->
    <section class="recent-section">

        <h3>Histórico de pagamentos</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Factura</th>
                        <th>Paciente</th>
                        <th>Valor recebido</th>
                        <th>Forma de pagamento</th>
                        <th>Data e hora</th>
                        <th>Registado por</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($pagamentos)): ?>

                        <tr>
                            <td colspan="7">
                                Não foram encontrados pagamentos.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($pagamentos as $pagamento): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e($pagamento['numero_factura']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($pagamento['nome_paciente']) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= number_format(
                                            (float) $pagamento['valor_pago'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?> MT
                                    </strong>
                                </td>

                                <td>
                                    <?= e($pagamento['forma_pagamento']) ?>
                                </td>

                                <td>
                                    <?= date(
                                        'd/m/Y H:i',
                                        strtotime($pagamento['data_pagamento'])
                                    ) ?>
                                </td>

                                <td>
                                    <?= e(
                                        $pagamento['nome_responsavel']
                                        ?: 'Utilizador indisponível'
                                    ) ?>
                                </td>

                                <td>
                                    <a
                                        href="detalhes_fatura.php?id=<?= (int) $pagamento['id_factura'] ?>"
                                        class="btn-secondary"
                                    >
                                        Ver factura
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
