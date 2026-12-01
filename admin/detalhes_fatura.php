
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Detalhes da Factura';

$mensagem = '';
$tipoMensagem = 'success';

$idFactura = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$idFacturaPost = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_validate();

        $idFacturaPost = filter_input(INPUT_POST, 'id_factura', FILTER_VALIDATE_INT);

        // Normalizar valores monetários:
        // 10.499,86 -> 10499.86
        // 10499,86  -> 10499.86
        // 10499.86  -> 10499.86
        $valorOriginal = trim((string) ($_POST['valor_pago'] ?? ''));
        $valorOriginal = str_replace(' ', '', $valorOriginal);

        if (strpos($valorOriginal, ',') !== false) {
            $valorOriginal = str_replace('.', '', $valorOriginal);
            $valorOriginal = str_replace(',', '.', $valorOriginal);
        }

        $valorPago = filter_var($valorOriginal, FILTER_VALIDATE_FLOAT);

        $formaPagamento = trim($_POST['forma_pagamento'] ?? '');
        $observacoes = trim($_POST['observacoes'] ?? '');

        $formasPermitidas = [
            'Dinheiro',
            'POS',
            'Transferência',
            'M-Pesa',
            'e-Mola'
        ];

        if (!$idFacturaPost) {
            throw new Exception('Factura inválida.');
        }

        if ($valorPago === false || $valorPago <= 0) {
            throw new Exception('Introduza um valor de pagamento válido. Exemplo: 10.499,86.');
        }

        if (!in_array($formaPagamento, $formasPermitidas, true)) {
            throw new Exception('Seleccione uma forma de pagamento válida.');
        }

        $idUtilizador = (int) ($_SESSION['id_utilizador'] ?? 0);

        if ($idUtilizador <= 0) {
            throw new Exception('Não foi possível identificar o utilizador responsável pelo pagamento.');
        }

        $pdo->beginTransaction();

        // Bloquear a factura durante o registo.
        $stmt = $pdo->prepare("
            SELECT id_factura, total, estado
            FROM facturas
            WHERE id_factura = ?
            FOR UPDATE
        ");
        $stmt->execute([$idFacturaPost]);

        $facturaBloqueada = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$facturaBloqueada) {
            throw new Exception('Factura não encontrada.');
        }

        if ($facturaBloqueada['estado'] === 'Cancelada') {
            throw new Exception('Não é permitido efectuar pagamentos numa factura cancelada.');
        }

        $totalFactura = round((float) $facturaBloqueada['total'], 2);

        // Calcular o total já recebido.
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(valor_pago), 0)
            FROM pagamentos
            WHERE id_factura = ?
        ");
        $stmt->execute([$idFacturaPost]);

        $totalPagoAnterior = round((float) $stmt->fetchColumn(), 2);
        $saldoAnterior = round($totalFactura - $totalPagoAnterior, 2);

        if ($saldoAnterior <= 0) {
            throw new Exception('Esta factura já se encontra totalmente paga.');
        }

        $valorPago = round((float) $valorPago, 2);

        if ($valorPago > $saldoAnterior) {
            throw new Exception(
                'O valor introduzido ultrapassa o saldo em dívida de ' .
                number_format($saldoAnterior, 2, ',', '.') . ' MT.'
            );
        }

        // Registar pagamento.
        $stmt = $pdo->prepare("
            INSERT INTO pagamentos (
                id_factura,
                valor_pago,
                forma_pagamento,
                data_pagamento,
                id_utilizador,
                observacoes
            ) VALUES (?, ?, ?, NOW(), ?, ?)
        ");

        $stmt->execute([
            $idFacturaPost,
            $valorPago,
            $formaPagamento,
            $idUtilizador,
            $observacoes !== '' ? $observacoes : null
        ]);

        // Recalcular o total recebido.
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(valor_pago), 0)
            FROM pagamentos
            WHERE id_factura = ?
        ");
        $stmt->execute([$idFacturaPost]);

        $totalPago = round((float) $stmt->fetchColumn(), 2);

        if ($totalPago >= $totalFactura) {
            $novoEstado = 'Paga';
        } elseif ($totalPago > 0) {
            $novoEstado = 'Parcialmente paga';
        } else {
            $novoEstado = 'Pendente';
        }

        // Actualizar o estado da factura.
        $stmt = $pdo->prepare("
            UPDATE facturas
            SET estado = ?
            WHERE id_factura = ?
        ");

        definir_utilizador_auditoria();

    try {
        $stmt->execute([
            $novoEstado,
            $idFacturaPost
        ]);
    } finally {
        limpar_utilizador_auditoria();
    }

        $pdo->commit();

        $_SESSION['flash_factura'] =
            'Pagamento de ' .
            number_format($valorPago, 2, ',', '.') .
            ' MT registado com sucesso.';

        // Redireccionamento com caminho absoluto do projecto.
        header(
            'Location: /TCC-VMC/sisclinic-vmc/admin/detalhes_fatura.php?id=' .
            $idFacturaPost
        );
        exit;

    } catch (Throwable $erro) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $mensagem = $erro instanceof PDOException
            ? 'Não foi possível registar o pagamento. Verifique os dados e tente novamente.'
            : $erro->getMessage();

        $tipoMensagem = 'danger';

        $idFactura = $idFacturaPost ?? $idFactura;
    }
}

// Recuperar mensagem após registo.
if (!empty($_SESSION['flash_factura'])) {
    $mensagem = $_SESSION['flash_factura'];
    $tipoMensagem = 'success';
    unset($_SESSION['flash_factura']);
}

// Carregar dados da factura.
$factura = null;
$itens = [];
$pagamentos = [];
$totalPago = 0;
$saldo = 0;

if ($idFactura) {

    $stmt = $pdo->prepare("
        SELECT
            f.id_factura,
            f.numero_factura,
            f.id_paciente,
            f.id_consulta,
            f.data_factura,
            f.subtotal,
            f.percentagem_iva,
            f.valor_iva,
            f.total,
            f.estado,
            u.nome AS nome_paciente,
            u.email,
            u.telefone,
            p.bi
        FROM facturas f
        INNER JOIN pacientes p
            ON p.id_paciente = f.id_paciente
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        WHERE f.id_factura = ?
        LIMIT 1
    ");

    $stmt->execute([$idFactura]);
    $factura = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($factura) {

        // Itens da factura.
        $stmt = $pdo->prepare("
            SELECT descricao, quantidade, preco, subtotal
            FROM itens_factura
            WHERE id_factura = ?
            ORDER BY id_item ASC
        ");

        $stmt->execute([$idFactura]);
        $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Histórico de pagamentos.
        $stmt = $pdo->prepare("
            SELECT
                pg.id_pagamento,
                pg.valor_pago,
                pg.forma_pagamento,
                pg.data_pagamento,
                pg.observacoes,
                u.nome AS nome_utilizador
            FROM pagamentos pg
            LEFT JOIN utilizadores u
                ON u.id_utilizador = pg.id_utilizador
            WHERE pg.id_factura = ?
            ORDER BY pg.data_pagamento DESC, pg.id_pagamento DESC
        ");

        $stmt->execute([$idFactura]);
        $pagamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(valor_pago), 0)
            FROM pagamentos
            WHERE id_factura = ?
        ");

        $stmt->execute([$idFactura]);
        $totalPago = round((float) $stmt->fetchColumn(), 2);

        $saldo = round((float) $factura['total'] - $totalPago, 2);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Detalhes da Factura</h2>
            <p>Consulta da factura e gestão dos pagamentos.</p>
        </div>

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
                    <p><?= date('d/m/Y', strtotime($factura['data_factura'])) ?></p>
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

                        <?php foreach ($itens as $item): ?>
                            <tr>
                                <td><?= e($item['descricao']) ?></td>
                                <td><?= (int) $item['quantidade'] ?></td>
                                <td>
                                    <?= number_format((float) $item['preco'], 2, ',', '.') ?> MT
                                </td>
                                <td>
                                    <?= number_format((float) $item['subtotal'], 2, ',', '.') ?> MT
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

            <div style="text-align:right; margin-top:20px;">

                <p>
                    Subtotal:
                    <strong>
                        <?= number_format((float) $factura['subtotal'], 2, ',', '.') ?> MT
                    </strong>
                </p>

                <p>
                    IVA (<?= number_format((float) $factura['percentagem_iva'], 2, ',', '.') ?>%):
                    <strong>
                        <?= number_format((float) $factura['valor_iva'], 2, ',', '.') ?> MT
                    </strong>
                </p>

                <h3>
                    Total:
                    <?= number_format((float) $factura['total'], 2, ',', '.') ?> MT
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
                        <?= number_format((float) $factura['total'], 2, ',', '.') ?> MT
                    </h2>
                </div>

                <div class="stat-card">
                    <h4>Total recebido</h4>
                    <h2>
                        <?= number_format($totalPago, 2, ',', '.') ?> MT
                    </h2>
                </div>

                <div class="stat-card">
                    <h4>Saldo em dívida</h4>
                    <h2>
                        <?= number_format(max(0, $saldo), 2, ',', '.') ?> MT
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
                    action="/TCC-VMC/sisclinic-vmc/admin/detalhes_fatura.php?id=<?= (int) $factura['id_factura'] ?>"
                >

                    <?= csrf_field() ?>

                    <input
                        type="hidden"
                        name="id_factura"
                        value="<?= (int) $factura['id_factura'] ?>"
                    >

                    <div class="form-grid">

                        <div class="form-group">
                            <label for="valor_pago">Valor recebido (MT) *</label>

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
                                <?= number_format($saldo, 2, ',', '.') ?> MT
                            </small>
                        </div>

                        <div class="form-group">
                            <label for="forma_pagamento">Forma de pagamento *</label>

                            <select name="forma_pagamento" id="forma_pagamento" required>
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
                                        <?= date('d/m/Y H:i', strtotime($pagamento['data_pagamento'])) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= number_format((float) $pagamento['valor_pago'], 2, ',', '.') ?> MT
                                        </strong>
                                    </td>

                                    <td><?= e($pagamento['forma_pagamento']) ?></td>

                                    <td><?= e($pagamento['nome_utilizador'] ?: 'Utilizador indisponível') ?></td>

                                    <td><?= e($pagamento['observacoes'] ?: '—') ?></td>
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
