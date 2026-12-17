<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Detalhes da Factura';
$menuActivo = 'recepcao/facturas.php';

// O controlador trata do pedido e devolve as variáveis usadas na vista.
extract((new FacturaController($pdo, 'recepcao'))->ver());

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Detalhes da Factura</h2>
            <p>Consulta da factura e gestão dos pagamentos.</p>
        </div>

        <?php if (!empty($factura)): ?>
            <a href="<?= htmlspecialchars(url('pdf.php?tipo=factura&id=' . (int) $factura['id_factura']), ENT_QUOTES) ?>" class="btn-primary" target="_blank">
                Gerar PDF
            </a>

        <?php endif; ?>

        <a href="facturas.php" class="btn-secondary">
            Voltar às facturas
        </a>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <?php if (!$factura): ?>

        <div class="alert alert-danger">
            Factura não encontrada. Verifique o número da factura.
        </div>

    <?php else: ?>

        <!-- DADOS DA FACTURA -->
        <section class="recent-section">

            <h3>Informações da factura</h3>

            <div class="form-grid">

                <div>
                    <strong>Número da factura</strong>
                    <p><?= e($factura['numero_factura']) ?></p>
                </div>

                <div>
                    <strong>Data</strong>
                    <p>
                        <?= date(
                            'd/m/Y',
                            strtotime($factura['data_factura'])
                        ) ?>
                    </p>
                </div>

                <div>
                    <strong>Paciente</strong>
                    <p><?= e($factura['nome_paciente']) ?></p>
                </div>

                <div>
                    <strong>BI</strong>
                    <p><?= e($factura['bi'] ?: 'Não indicado') ?></p>
                </div>

                <div>
                    <strong>Telefone</strong>
                    <p><?= e($factura['telefone'] ?: 'Não indicado') ?></p>
                </div>

                <div>
                    <strong>Estado</strong>
                    <p>
                        <?php if ($factura['estado'] === 'Paga'): ?>
                            <span class="status-active">Paga</span>

                        <?php elseif ($factura['estado'] === 'Cancelada'): ?>
                            <span class="status-inactive">Cancelada</span>

                        <?php elseif ($factura['estado'] === 'Parcialmente paga'): ?>
                            <span class="status-pending">Parcialmente paga</span>

                        <?php else: ?>
                            <span class="status-pending">Pendente</span>
                        <?php endif; ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- SERVIÇOS -->
        <section class="recent-section">

            <h3>Serviços facturados</h3>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Descrição</th>
                            <th>Quantidade</th>
                            <th>Preço unitário</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($itens)): ?>

                            <tr>
                                <td colspan="4">
                                    Não existem itens registados nesta factura.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($itens as $item): ?>
                                <tr>
                                    <td><?= e($item['descricao']) ?></td>

                                    <td>
                                        <?= (int) $item['quantidade'] ?>
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (float) $item['preco'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?> MT
                                    </td>

                                    <td>
                                        <?= number_format(
                                            (float) $item['subtotal'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?> MT
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>

            <div style="text-align:right; margin-top:20px;">

                <p>
                    Subtotal:
                    <strong>
                        <?= number_format(
                            (float) $factura['subtotal'],
                            2,
                            ',',
                            '.'
                        ) ?> MT
                    </strong>
                </p>

                <p>
                    IVA (
                    <?= number_format(
                        (float) $factura['percentagem_iva'],
                        2,
                        ',',
                        '.'
                    ) ?>%):
                    <strong>
                        <?= number_format(
                            (float) $factura['valor_iva'],
                            2,
                            ',',
                            '.'
                        ) ?> MT
                    </strong>
                </p>

                <h3>
                    Total:
                    <?= number_format(
                        (float) $factura['total'],
                        2,
                        ',',
                        '.'
                    ) ?> MT
                </h3>

            </div>

        </section>

        <!-- RESUMO FINANCEIRO -->
        <section class="recent-section">

            <h3>Resumo dos pagamentos</h3>

            <div class="stats-grid">

                <div class="stat-card">
                    <h4>Total da factura</h4>
                    <h2>
                        <?= number_format(
                            (float) $factura['total'],
                            2,
                            ',',
                            '.'
                        ) ?> MT
                    </h2>
                </div>

                <div class="stat-card">
                    <h4>Total recebido</h4>
                    <h2>
                        <?= number_format(
                            $totalPago,
                            2,
                            ',',
                            '.'
                        ) ?> MT
                    </h2>
                </div>

                <div class="stat-card">
                    <h4>Saldo em dívida</h4>
                    <h2>
                        <?= number_format(
                            max(0, $saldo),
                            2,
                            ',',
                            '.'
                        ) ?> MT
                    </h2>
                </div>

            </div>

        </section>

        <!-- REGISTAR PAGAMENTO -->
        <?php if ($factura['estado'] !== 'Cancelada' && $saldo > 0): ?>

            <section class="recent-section">

                <h3>Registar pagamento</h3>

                <form
                    method="POST"
                    action="<?= e(url(
                        'recepcao/detalhes_fatura.php?id=' .
                        (int) $factura['id_factura']
                    )) ?>"
                >

                    <?= csrf_field() ?>

                    <input
                        type="hidden"
                        name="id_factura"
                        value="<?= (int) $factura['id_factura'] ?>"
                    >

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="valor_pago">
                                Valor recebido (MT) *
                            </label>

                            <input
                                type="text"
                                name="valor_pago"
                                id="valor_pago"
                                inputmode="decimal"
                                placeholder="Ex.: 10.499,86"
                                required
                            >

                            <small>
                                Saldo disponível:
                                <?= number_format(
                                    $saldo,
                                    2,
                                    ',',
                                    '.'
                                ) ?> MT.
                                Use a vírgula para os cêntimos.
                            </small>
                        </div>

                        <div class="form-group">
                            <label for="forma_pagamento">
                                Forma de pagamento *
                            </label>

                            <select
                                name="forma_pagamento"
                                id="forma_pagamento"
                                required
                            >
                                <option value="">Seleccione</option>
                                <option value="Dinheiro">Dinheiro</option>
                                <option value="POS">POS</option>
                                <option value="Transferência">Transferência</option>
                                <option value="M-Pesa">M-Pesa</option>
                                <option value="e-Mola">e-Mola</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="observacoes">Observações</label>

                            <textarea
                                name="observacoes"
                                id="observacoes"
                                rows="3"
                                placeholder="Observações opcionais"
                            ></textarea>
                        </div>

                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            Registar pagamento
                        </button>
                    </div>

                </form>

            </section>

        <?php elseif ($factura['estado'] === 'Cancelada'): ?>

            <div class="alert alert-danger">
                Esta factura está cancelada e não pode receber pagamentos.
            </div>

        <?php else: ?>

            <div class="alert alert-success">
                Esta factura encontra-se totalmente paga.
            </div>

        <?php endif; ?>

        <!-- HISTÓRICO DE PAGAMENTOS -->
        <section class="recent-section">

            <h3>Histórico de pagamentos</h3>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Data e hora</th>
                            <th>Valor</th>
                            <th>Forma de pagamento</th>
                            <th>Registado por</th>
                            <th>Observações</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($pagamentos)): ?>

                            <tr>
                                <td colspan="5">
                                    Ainda não existem pagamentos registados.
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
                                            $pagamento['nome_utilizador']
                                            ?: 'Utilizador indisponível'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e($pagamento['observacoes'] ?: '—') ?>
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
