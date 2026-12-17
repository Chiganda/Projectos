<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$dados = (new PagamentoController($pdo, 'recepcao'))->recibos();

$visualizarRecibo = $dados['visualizarRecibo'];
$mensagemErro = $dados['erro'];
$recibo = $dados['recibo'];
$recibos = $dados['recibos'];
$formasPermitidas = $dados['formasPermitidas'];
$pesquisa = $dados['pesquisa'];
$formaPagamento = $dados['formaPagamento'];
$dataInicio = $dados['dataInicio'];
$dataFim = $dados['dataFim'];

$pageTitle = $visualizarRecibo ? 'Recibo de Pagamento' : 'Gestão de Recibos';
$menuActivo = 'recepcao/recibos.php';

function moeda_recibo(float $valor): string
{
    return number_format($valor, 2, ',', '.') . ' MT';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .recibo-documento {
        max-width: 850px;
        margin: 20px auto;
        padding: 35px;
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 8px;
        color: #222;
    }

    .recibo-topo {
        text-align: center;
        border-bottom: 2px solid #ddd;
        padding-bottom: 20px;
        margin-bottom: 25px;
    }

    .recibo-topo h2 {
        margin-bottom: 8px;
    }

    .recibo-numero {
        text-align: right;
        margin-bottom: 25px;
    }

    .recibo-dados {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 25px;
    }

    .recibo-dados div {
        padding: 12px;
        background: #f7f7f7;
        border-radius: 5px;
    }

    .recibo-dados strong {
        display: block;
        margin-bottom: 5px;
    }

    .recibo-valor {
        margin-top: 25px;
        padding: 20px;
        background: #f5f5f5;
        border-left: 4px solid #287a50;
    }

    .recibo-valor h2 {
        margin: 8px 0;
    }

    .recibo-rodape {
        margin-top: 35px;
        padding-top: 20px;
        border-top: 1px solid #ddd;
        text-align: center;
        font-size: 13px;
    }

    .recibo-accoes {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-bottom: 20px;
    }

    @media (max-width: 600px) {
        .recibo-documento {
            padding: 18px;
        }

        .recibo-dados {
            grid-template-columns: 1fr;
        }
    }

    @media print {
        body {
            background: #fff !important;
        }

        .sidebar,
        .navbar,
        header,
        footer,
        .page-header,
        .recibo-accoes,
        .no-print {
            display: none !important;
        }

        .dashboard-content {
            margin: 0 !important;
            padding: 0 !important;
        }

        .recibo-documento {
            max-width: 100%;
            margin: 0;
            padding: 15px;
            border: none;
            box-shadow: none;
        }
    }
</style>

<div class="dashboard-content">

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php endif; ?>

    <?php if ($visualizarRecibo && $recibo): ?>

        <!-- RECIBO INDIVIDUAL -->

        <div class="page-header no-print">
            <div>
                <h2>Recibo de Pagamento</h2>
                <p>Comprovativo de pagamento efectuado pelo paciente.</p>
            </div>
        </div>

        <div class="recibo-accoes">
            <a
                href="<?= e(url('recepcao/recibos.php')) ?>"
                class="btn-secondary"
            >
                Voltar aos recibos
            </a>

            <a href="<?= htmlspecialchars(url('pdf.php?tipo=recibo&id=' . (int) $recibo['id_pagamento']), ENT_QUOTES) ?>" class="btn-primary" target="_blank">
                Gerar PDF
            </a>

            <button
                type="button"
                class="btn-primary"
                onclick="window.print()"
            >
                Imprimir recibo
            </button>
        </div>

        <div class="recibo-documento">

            <div class="recibo-topo">
                <h2>Centro de Saúde VMC</h2>
                <p>Comprovativo de Recebimento</p>
                <strong>RECIBO DE PAGAMENTO</strong>
            </div>

            <div class="recibo-numero">
                <strong>
                    N.º <?= e($recibo['numero_recibo']) ?>
                </strong>

                <p>
                    Data:
                    <?= date(
                        'd/m/Y H:i',
                        strtotime($recibo['data_pagamento'])
                    ) ?>
                </p>
            </div>

            <div class="recibo-dados">

                <div>
                    <strong>Paciente</strong>
                    <?= e($recibo['nome_paciente']) ?>

                    <?php if (!empty($recibo['telefone_paciente'])): ?>
                        <p>
                            Telefone:
                            <?= e($recibo['telefone_paciente']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($recibo['email_paciente'])): ?>
                        <p>
                            Email:
                            <?= e($recibo['email_paciente']) ?>
                        </p>
                    <?php endif; ?>
                </div>

                <div>
                    <strong>Dados da Factura</strong>

                    Número:
                    <?= e($recibo['numero_factura']) ?>

                    <p>
                        Data:
                        <?= date(
                            'd/m/Y',
                            strtotime($recibo['data_factura'])
                        ) ?>
                    </p>
                </div>

            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Descrição</th>
                            <th>Valor</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td>Valor recebido</td>
                            <td>
                                <strong>
                                    <?= moeda_recibo(
                                        (float) $recibo['valor_pago']
                                    ) ?>
                                </strong>
                            </td>
                        </tr>

                        <tr>
                            <td>Forma de pagamento</td>
                            <td>
                                <?= e($recibo['forma_pagamento']) ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="recibo-valor">

                <p>Valor recebido neste pagamento:</p>

                <h2>
                    <?= moeda_recibo(
                        (float) $recibo['valor_pago']
                    ) ?>
                </h2>

                <p>
                    Total da factura:
                    <strong>
                        <?= moeda_recibo((float) $recibo['total']) ?>
                    </strong>
                </p>

                <p>
                    Total pago na factura:
                    <strong>
                        <?= moeda_recibo((float) $recibo['total_pago']) ?>
                    </strong>
                </p>

                <p>
                    Saldo restante:
                    <strong>
                        <?= moeda_recibo((float) $recibo['saldo']) ?>
                    </strong>
                </p>

            </div>

            <?php if (!empty($recibo['observacoes'])): ?>
                <div style="margin-top: 20px;">
                    <strong>Observações:</strong>
                    <p><?= nl2br(e($recibo['observacoes'])) ?></p>
                </div>
            <?php endif; ?>

            <div style="margin-top: 25px;">
                <p>
                    Recebido por:
                    <strong>
                        <?= e(
                            $recibo['nome_responsavel']
                            ?: 'Utilizador indisponível'
                        ) ?>
                    </strong>
                </p>
            </div>

            <div class="recibo-rodape">
                <p>Obrigado pela sua preferência.</p>
                <p>Centro de Saúde VMC</p>
                <p>Documento emitido pelo sistema SisClinic VMC.</p>
            </div>

        </div>

    <?php else: ?>

        <!-- LISTAGEM DE RECIBOS -->

        <div class="page-header">
            <div>
                <h2>Gestão de Recibos</h2>
                <p>
                    Consulta e impressão dos comprovativos
                    dos pagamentos recebidos.
                </p>
            </div>
        </div>

        <section class="recent-section">

            <h3>Pesquisar recibos</h3>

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
                                    <?= $formaPagamento === $forma
                                        ? 'selected'
                                        : '' ?>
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

                    <a
                        href="<?= e(url('recepcao/recibos.php')) ?>"
                        class="btn-secondary"
                    >
                        Limpar filtros
                    </a>

                </div>

            </form>

        </section>

        <section class="recent-section">

            <h3>Recibos emitidos</h3>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>N.º Recibo</th>
                            <th>Data</th>
                            <th>Paciente</th>
                            <th>N.º Factura</th>
                            <th>Valor recebido</th>
                            <th>Forma de pagamento</th>
                            <th>Registado por</th>
                            <th>Acção</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($recibos)): ?>

                            <tr>
                                <td colspan="8">
                                    Não foram encontrados recibos.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($recibos as $item): ?>

                                <?php
                                $numeroRecibo = 'REC-'
                                    . date(
                                        'Y',
                                        strtotime($item['data_pagamento'])
                                    )
                                    . '-'
                                    . str_pad(
                                        (string) $item['id_pagamento'],
                                        6,
                                        '0',
                                        STR_PAD_LEFT
                                    );
                                ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= e($numeroRecibo) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd/m/Y H:i',
                                            strtotime($item['data_pagamento'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e($item['nome_paciente']) ?>
                                    </td>

                                    <td>
                                        <?= e($item['numero_factura']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= moeda_recibo(
                                                (float) $item['valor_pago']
                                            ) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($item['forma_pagamento']) ?>
                                    </td>

                                    <td>
                                        <?= e(
                                            $item['nome_responsavel']
                                            ?: 'Utilizador indisponível'
                                        ) ?>
                                    </td>

                                    <td>
                                        <a
                                            href="<?= e(
                                                url(
                                                    'recepcao/recibos.php?id='
                                                    . (int) $item['id_pagamento']
                                                )
                                            ) ?>"
                                            class="btn-primary"
                                        >
                                            Ver recibo
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
