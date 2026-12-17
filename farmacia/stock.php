<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Gestão de Stock';
$menuActivo = 'farmacia/stock.php';

$mensagem = '';
$tipoMensagem = 'success';

/* ==========================================
   IDENTIFICAR FARMACÊUTICO AUTENTICADO
========================================== */

$stmtFarmaceutico = $pdo->prepare("
    SELECT id_farmaceutico
    FROM farmaceuticos
    WHERE id_utilizador = ?
      AND deleted_at IS NULL
");

$stmtFarmaceutico->execute([utilizador_actual_id()]);
$idFarmaceutico = (int) $stmtFarmaceutico->fetchColumn();

if ($idFarmaceutico <= 0) {
    http_response_code(403);
    exit('A conta autenticada não está associada a um farmacêutico activo.');
}

/* ==========================================
   PROCESSAMENTO DO FORMULÁRIO
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    if ($acao === 'registar_entrada') {

        $idMedicamento = (int) ($_POST['id_medicamento'] ?? 0);
        $lote = trim($_POST['lote'] ?? '');
        $quantidadeTexto = str_replace(',', '.', trim($_POST['quantidade'] ?? ''));
        $dataFabrico = trim($_POST['data_fabrico'] ?? '');
        $dataValidade = trim($_POST['data_validade'] ?? '');
        $observacoes = trim($_POST['observacoes'] ?? '');

        if (
            $idMedicamento <= 0 ||
            $lote === '' ||
            $quantidadeTexto === '' ||
            $dataValidade === ''
        ) {

            $mensagem = 'Preencha todos os campos obrigatórios.';
            $tipoMensagem = 'error';

        } elseif (
            mb_strlen($lote) > 100 ||
            mb_strlen($observacoes) > 65535
        ) {

            $mensagem = 'O lote ou as observações ultrapassam o limite permitido.';
            $tipoMensagem = 'error';

        } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $quantidadeTexto)) {

            $mensagem = 'Introduza uma quantidade válida.';
            $tipoMensagem = 'error';

        } elseif (
            (float) $quantidadeTexto <= 0 ||
            (float) $quantidadeTexto > 9999999999.99
        ) {

            $mensagem = 'A quantidade deve ser superior a zero e válida para a base de dados.';
            $tipoMensagem = 'error';

        } else {

            $quantidade = round((float) $quantidadeTexto, 2);

            $dataValidadeObj = DateTime::createFromFormat('!Y-m-d', $dataValidade);
            $dataFabricoObj = $dataFabrico !== ''
                ? DateTime::createFromFormat('!Y-m-d', $dataFabrico)
                : null;

            $datasValidas = $dataValidadeObj !== false
                && $dataValidadeObj->format('Y-m-d') === $dataValidade;

            if ($dataFabrico !== '') {
                $datasValidas = $datasValidas
                    && $dataFabricoObj !== false
                    && $dataFabricoObj->format('Y-m-d') === $dataFabrico;
            }

            if (!$datasValidas) {

                $mensagem = 'Introduza datas válidas.';
                $tipoMensagem = 'error';

            } elseif ($dataValidade < date('Y-m-d')) {

                $mensagem = 'Não é permitido registar entradas de medicamentos com validade expirada.';
                $tipoMensagem = 'error';

            } elseif (
                $dataFabrico !== '' &&
                $dataFabrico > $dataValidade
            ) {

                $mensagem = 'A data de fabrico não pode ser posterior à data de validade.';
                $tipoMensagem = 'error';

            } else {

                try {

                    $pdo->beginTransaction();

                    // Confirmar que o medicamento está activo.
                    $stmtMedicamento = $pdo->prepare("
                        SELECT id_medicamento
                        FROM medicamentos
                        WHERE id_medicamento = ?
                          AND estado = 'Activo'
                          AND deleted_at IS NULL
                        FOR UPDATE
                    ");

                    $stmtMedicamento->execute([$idMedicamento]);

                    if (!$stmtMedicamento->fetchColumn()) {
                        throw new RuntimeException('Medicamento não encontrado ou inactivo.');
                    }

                    // Verificar se o lote já existe para este medicamento.
                    $stmtLote = $pdo->prepare("
                        SELECT
                            id_stock,
                            quantidade,
                            data_fabrico,
                            data_validade
                        FROM stock_medicamentos
                        WHERE id_medicamento = ?
                          AND lote = ?
                        FOR UPDATE
                    ");

                    $stmtLote->execute([$idMedicamento, $lote]);
                    $stockExistente = $stmtLote->fetch(PDO::FETCH_ASSOC);

                    if ($stockExistente) {

                        // Não permitir misturar datas diferentes no mesmo lote.
                        $fabricoExistente = $stockExistente['data_fabrico'] ?? '';

                        if (
                            $fabricoExistente !== $dataFabrico ||
                            $stockExistente['data_validade'] !== $dataValidade
                        ) {
                            throw new RuntimeException(
                                'Este lote já existe com datas de fabrico ou validade diferentes.'
                            );
                        }

                        $idStock = (int) $stockExistente['id_stock'];
                        $stockAnterior = (float) $stockExistente['quantidade'];
                        $stockPosterior = round($stockAnterior + $quantidade, 2);

                        if ($stockPosterior > 9999999999.99) {
                            throw new RuntimeException('A quantidade final ultrapassa o limite permitido.');
                        }

                        $stmtActualizar = $pdo->prepare("
                            UPDATE stock_medicamentos
                            SET quantidade = ?
                            WHERE id_stock = ?
                        ");

                        $stmtActualizar->execute([
                            $stockPosterior,
                            $idStock
                        ]);

                    } else {

                        $stockAnterior = 0.00;
                        $stockPosterior = $quantidade;

                        $stmtInserir = $pdo->prepare("
                            INSERT INTO stock_medicamentos (
                                id_medicamento,
                                lote,
                                quantidade,
                                data_fabrico,
                                data_validade
                            ) VALUES (?, ?, ?, ?, ?)
                        ");

                        $stmtInserir->execute([
                            $idMedicamento,
                            $lote,
                            $quantidade,
                            $dataFabrico !== '' ? $dataFabrico : null,
                            $dataValidade
                        ]);

                        $idStock = (int) $pdo->lastInsertId();
                    }

                    // Registar o movimento de entrada.
                    $stmtMovimento = $pdo->prepare("
                        INSERT INTO movimentos_stock (
                            id_stock,
                            id_farmaceutico,
                            tipo_movimento,
                            quantidade,
                            stock_anterior,
                            stock_posterior,
                            motivo,
                            observacoes
                        ) VALUES (?, ?, 'Entrada', ?, ?, ?, ?, ?)
                    ");

                    $stmtMovimento->execute([
                        $idStock,
                        $idFarmaceutico,
                        $quantidade,
                        $stockAnterior,
                        $stockPosterior,
                        'Entrada de medicamentos',
                        $observacoes !== '' ? $observacoes : null
                    ]);

                    $pdo->commit();

                    $mensagem = 'Entrada de stock registada com sucesso.';

                } catch (Throwable $erro) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log('Erro ao registar entrada de stock: ' . $erro->getMessage());

                    $mensagem = $erro instanceof RuntimeException
                        ? $erro->getMessage()
                        : 'Não foi possível registar a entrada de stock. Verifique os dados e tente novamente.';

                    $tipoMensagem = 'error';
                }
            }
        }
    }

    /* ======================================
       POST / REDIRECT / GET
    ====================================== */

    if ($mensagem !== '' && $tipoMensagem === 'success') {

        flash_set('sucesso', $mensagem);
        redirect('farmacia/stock.php');
    }
}

/* ==========================================
   MENSAGENS FLASH
========================================== */

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

/* ==========================================
   MEDICAMENTOS ACTIVOS
========================================== */

$stmtMedicamentos = $pdo->query("
    SELECT id_medicamento, nome, dosagem, unidade_medida
    FROM medicamentos
    WHERE estado = 'Activo'
      AND deleted_at IS NULL
    ORDER BY nome ASC
");

$medicamentosActivos = $stmtMedicamentos->fetchAll(PDO::FETCH_ASSOC);

/* ==========================================
   PESQUISA E LISTAGEM DE LOTES
========================================== */

$pesquisa = trim($_GET['pesquisa'] ?? '');

$sql = "
    SELECT
        s.id_stock,
        s.lote,
        s.quantidade,
        s.data_fabrico,
        s.data_validade,
        s.data_entrada,
        m.id_medicamento,
        m.nome,
        m.dosagem,
        m.unidade_medida
    FROM stock_medicamentos s
    INNER JOIN medicamentos m
        ON m.id_medicamento = s.id_medicamento
    WHERE m.deleted_at IS NULL
";

$parametros = [];

if ($pesquisa !== '') {

    $sql .= "
        AND (
            m.nome LIKE ?
            OR s.lote LIKE ?
        )
    ";

    $parametros[] = '%' . $pesquisa . '%';
    $parametros[] = '%' . $pesquisa . '%';
}

$sql .= "
    ORDER BY s.data_validade ASC, m.nome ASC
";

$stmtStock = $pdo->prepare($sql);
$stmtStock->execute($parametros);
$lotes = $stmtStock->fetchAll(PDO::FETCH_ASSOC);

/* ==========================================
   ESTATÍSTICAS
========================================== */

$totalLotes = (int) $pdo->query("
    SELECT COUNT(*)
    FROM stock_medicamentos
")->fetchColumn();

$stockDisponivel = (float) $pdo->query("
    SELECT COALESCE(SUM(quantidade), 0)
    FROM stock_medicamentos
    WHERE data_validade >= CURDATE()
")->fetchColumn();

$totalExpirados = (int) $pdo->query("
    SELECT COUNT(*)
    FROM stock_medicamentos
    WHERE data_validade < CURDATE()
")->fetchColumn();

$validadeProxima = (int) $pdo->query("
    SELECT COUNT(*)
    FROM stock_medicamentos
    WHERE data_validade >= CURDATE()
      AND data_validade <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
      AND quantidade > 0
")->fetchColumn();

/* ==========================================
   CABEÇALHO
========================================== */

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão de Stock</h1>

    <p>Registo de entradas, controlo de quantidades e acompanhamento da validade dos medicamentos.</p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="stats-grid">

        <div class="stat-card">
            <h3>Total de Lotes</h3>
            <p><?= $totalLotes ?></p>
        </div>

        <div class="stat-card">
            <h3>Stock Disponível</h3>
            <p><?= number_format($stockDisponivel, 2, ',', '.') ?></p>
        </div>

        <div class="stat-card">
            <h3>Lotes Expirados</h3>
            <p><?= $totalExpirados ?></p>
        </div>

        <div class="stat-card">
            <h3>Validade Próxima</h3>
            <p><?= $validadeProxima ?></p>
        </div>

    </section>

    <!-- REGISTAR ENTRADA -->

    <section class="recent-section">

        <h2>Registar Entrada de Stock</h2>

        <?php if (empty($medicamentosActivos)): ?>

            <p>Não existem medicamentos activos. Regista primeiro um medicamento no catálogo.</p>

        <?php else: ?>

            <form method="POST" action="stock.php">

                <?= csrf_field() ?>

                <input type="hidden" name="acao" value="registar_entrada">

                <div class="form-grid">

                    <div>
                        <label for="id_medicamento">Medicamento *</label>

                        <select id="id_medicamento" name="id_medicamento" required>
                            <option value="">Seleccione um medicamento</option>

                            <?php foreach ($medicamentosActivos as $medicamento): ?>
                                <option value="<?= (int) $medicamento['id_medicamento'] ?>">
                                    <?= e($medicamento['nome']) ?>
                                    <?= $medicamento['dosagem'] ? ' - ' . e($medicamento['dosagem']) : '' ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label for="lote">Número do Lote *</label>

                        <input
                            type="text"
                            id="lote"
                            name="lote"
                            maxlength="100"
                            required
                            placeholder="Ex.: LOT-2026-001"
                        >
                    </div>

                    <div>
                        <label for="quantidade">Quantidade Recebida *</label>

                        <input
                            type="number"
                            id="quantidade"
                            name="quantidade"
                            min="0.01"
                            max="9999999999.99"
                            step="0.01"
                            required
                            placeholder="Ex.: 100"
                        >
                    </div>

                    <div>
                        <label for="data_fabrico">Data de Fabrico</label>

                        <input
                            type="date"
                            id="data_fabrico"
                            name="data_fabrico"
                        >
                    </div>

                    <div>
                        <label for="data_validade">Data de Validade *</label>

                        <input
                            type="date"
                            id="data_validade"
                            name="data_validade"
                            min="<?= date('Y-m-d') ?>"
                            required
                        >
                    </div>

                </div>

                <div style="margin-top: 15px;">

                    <label for="observacoes">Observações</label>

                    <textarea
                        id="observacoes"
                        name="observacoes"
                        rows="3"
                        placeholder="Observações sobre a entrada de stock..."
                    ></textarea>

                </div>

                <div style="margin-top: 20px;">

                    <button type="submit">
                        Registar Entrada
                    </button>

                </div>

            </form>

        <?php endif; ?>

    </section>

    <!-- LISTAGEM DE LOTES -->

    <section class="recent-section">

        <h2>Lista de Lotes em Stock</h2>

        <form method="GET" action="stock.php" class="search-form">

            <input
                type="text"
                name="pesquisa"
                placeholder="Pesquisar por medicamento ou lote..."
                value="<?= e($pesquisa) ?>"
            >

            <button type="submit">Pesquisar</button>

            <a href="stock.php" class="btn-secondary">
                Limpar
            </a>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Medicamento</th>
                        <th>Lote</th>
                        <th>Quantidade</th>
                        <th>Fabrico</th>
                        <th>Validade</th>
                        <th>Entrada</th>
                        <th>Estado</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($lotes)): ?>

                        <?php foreach ($lotes as $lote): ?>

                            <?php
                            $expirado = $lote['data_validade'] < date('Y-m-d');

                            $diasValidade = (int) floor(
                                (strtotime($lote['data_validade']) - strtotime(date('Y-m-d'))) / 86400
                            );

                            $proximoVencimento = !$expirado && $diasValidade <= 30;
                            ?>

                            <tr>

                                <td><?= (int) $lote['id_stock'] ?></td>

                                <td>
                                    <?= e($lote['nome']) ?>
                                    <?= $lote['dosagem'] ? ' - ' . e($lote['dosagem']) : '' ?>
                                </td>

                                <td><?= e($lote['lote']) ?></td>

                                <td>
                                    <?= number_format((float) $lote['quantidade'], 2, ',', '.') ?>
                                    <?= e($lote['unidade_medida']) ?>
                                </td>

                                <td>
                                    <?= $lote['data_fabrico']
                                        ? e(date('d/m/Y', strtotime($lote['data_fabrico'])))
                                        : '—' ?>
                                </td>

                                <td>
                                    <?= e(date('d/m/Y', strtotime($lote['data_validade']))) ?>
                                </td>

                                <td>
                                    <?= e(date('d/m/Y H:i', strtotime($lote['data_entrada']))) ?>
                                </td>

                                <td>

                                    <?php if ($expirado): ?>

                                        <span class="status-inactive">Expirado</span>

                                    <?php elseif ($proximoVencimento): ?>

                                        <span class="status-inactive">Validade próxima</span>

                                    <?php elseif ((float) $lote['quantidade'] <= 0): ?>

                                        <span class="status-inactive">Sem stock</span>

                                    <?php else: ?>

                                        <span class="status-active">Disponível</span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8">
                                Nenhum lote encontrado.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
