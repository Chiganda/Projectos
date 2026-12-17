<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Gestão de Pagamentos';
$menuActivo = 'recepcao/pagamentos.php';

$dados = (new PagamentoController($pdo, 'recepcao'))->index();

$mensagemErro = $dados['erro'];
$pagamentos = $dados['pagamentos'];
$totalRegistos = $dados['quantidade'];
$totalRecebido = $dados['totalRecebido'];
$formasPermitidas = $dados['formasPermitidas'];
$pesquisa = $dados['pesquisa'];
$formaPagamento = $dados['formaPagamento'];
$dataInicio = $dados['dataInicio'];
$dataFim = $dados['dataFim'];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Gestão de Pagamentos</h2>
            <p>Consulta e acompanhamento dos pagamentos das facturas.</p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMO -->
    <div class="stats-grid">

        <div class="stat-card">
            <h4>Total recebido</h4>
            <h2>
                <?= number_format(
                    $totalRecebido,
                    2,
                    ',',
                    '.'
                ) ?> MT
            </h2>
        </div>

        <div class="stat-card">
            <h4>Pagamentos encontrados</h4>
            <h2><?= $totalRegistos ?></h2>
        </div>

    </div>

    <!-- FILTROS -->
    <section class="recent-section">

        <h3>Pesquisar pagamentos</h3>

        <form method="GET" action="">

            <div class="form-grid">

                <div class="form-group">
                    <label for="pesquisa">
                        Paciente ou número da factura
                    </label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        value="<?= e($pesquisa) ?>"
                        placeholder="Nome ou número da factura"
                    >
                </div>

                <div class="form-group">
                    <label for="forma_pagamento">
                        Forma de pagamento
                    </label>

                    <select
                        name="forma_pagamento"
                        id="forma_pagamento"
                    >
                        <option value="">Todas as formas</option>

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
                    Pesquisar
                </button>

                <a href="pagamentos.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

    </section>

    <!-- LISTAGEM -->
    <section class="recent-section">

        <h3>Histórico de pagamentos</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Data e hora</th>
                        <th>Paciente</th>
                        <th>N.º Factura</th>
                        <th>Valor recebido</th>
                        <th>Forma de pagamento</th>
                        <th>Registado por</th>
                        <th>Acção</th>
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
                                    <?= date(
                                        'd/m/Y H:i',
                                        strtotime($pagamento['data_pagamento'])
                                    ) ?>
                                </td>

                                <td>
                                    <?= e($pagamento['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($pagamento['numero_factura']) ?>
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
                                    <?= e(
                                        $pagamento['nome_responsavel']
                                        ?: 'Utilizador indisponível'
                                    ) ?>
                                </td>

                                <td>
                                    <a
                                        href="<?= e(
                                            url(
                                                'recepcao/detalhes_fatura.php?id='
                                                . (int) $pagamento['id_factura']
                                            )
                                        ) ?>"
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
