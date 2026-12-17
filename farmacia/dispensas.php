<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Dispensa de Medicamentos';
$menuActivo = 'farmacia/dispensas.php';

$mensagem = '';
$tipoMensagem = 'success';

/* =====================================================
   IDENTIFICAR O FARMACÊUTICO AUTENTICADO
===================================================== */

$stmtFarmaceutico = $pdo->prepare("
    SELECT id_farmaceutico
    FROM farmaceuticos
    WHERE id_utilizador = ?
      AND deleted_at IS NULL
    LIMIT 1
");

$stmtFarmaceutico->execute([utilizador_actual_id()]);
$idFarmaceutico = (int) $stmtFarmaceutico->fetchColumn();

if ($idFarmaceutico <= 0) {
    http_response_code(403);
    exit('A conta autenticada não está associada a um farmacêutico activo.');
}

/* =====================================================
   FUNÇÕES AUXILIARES
===================================================== */

if (!function_exists('farmacia_normalizar_texto')) {
    function farmacia_normalizar_texto(string $valor): string
    {
        return mb_strtolower(
            trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor),
            'UTF-8'
        );
    }
}

if (!function_exists('farmacia_quantidade_prescrita')) {
    /** @return array{quantidade: float, unidade: string}|null */
    function farmacia_quantidade_prescrita(?string $valor): ?array
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        if (!preg_match(
            '/^\s*(\d+(?:[.,]\d{1,2})?)\s+(.+?)\s*$/u',
            trim($valor),
            $matches
        )) {
            return null;
        }

        $quantidade = (float) str_replace(',', '.', $matches[1]);
        $unidade = trim($matches[2]);

        if ($quantidade <= 0 || $unidade === '') {
            return null;
        }

        return [
            'quantidade' => round($quantidade, 2),
            'unidade' => $unidade
        ];
    }
}

/* =====================================================
   PROCESSAR NOVA DISPENSA
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();

    $idPrescricao = (int) ($_POST['id_prescricao'] ?? 0);
    $stocksEscolhidos = $_POST['id_stock'] ?? [];
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));

    if ($idPrescricao <= 0 || !is_array($stocksEscolhidos)) {
        $mensagem = 'Pedido de dispensa inválido.';
        $tipoMensagem = 'error';
    } elseif (mb_strlen($observacoes) > 65535) {
        $mensagem = 'As observações ultrapassam o limite permitido.';
        $tipoMensagem = 'error';
    } else {
        try {
            $pdo->beginTransaction();

            $stmtPrescricao = $pdo->prepare("
                SELECT id_prescricao, estado
                FROM prescricoes
                WHERE id_prescricao = ?
                FOR UPDATE
            ");

            $stmtPrescricao->execute([$idPrescricao]);
            $prescricao = $stmtPrescricao->fetch(PDO::FETCH_ASSOC);

            if (!$prescricao || $prescricao['estado'] !== 'Activa') {
                throw new RuntimeException(
                    'A prescrição não existe ou não está activa.'
                );
            }

            /*
             * Não permitir uma segunda dispensa para uma prescrição
             * que já tenha um registo, mesmo que esteja cancelado.
             */
            $stmtDispensacaoExistente = $pdo->prepare("
                SELECT id_dispensacao
                FROM dispensacoes
                WHERE id_prescricao = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmtDispensacaoExistente->execute([$idPrescricao]);

            if ($stmtDispensacaoExistente->fetchColumn()) {
                throw new RuntimeException(
                    'Esta prescrição já possui um registo de dispensa. '
                    . 'É necessária uma verificação antes de efectuar outra entrega.'
                );
            }

            $stmtItens = $pdo->prepare("
                SELECT
                    id_item_prescricao,
                    nome_medicamento,
                    dosagem,
                    quantidade
                FROM itens_prescricao
                WHERE id_prescricao = ?
                ORDER BY id_item_prescricao ASC
                FOR UPDATE
            ");

            $stmtItens->execute([$idPrescricao]);
            $itensPrescritos = $stmtItens->fetchAll(PDO::FETCH_ASSOC);

            if (!$itensPrescritos) {
                throw new RuntimeException(
                    'Esta prescrição não contém medicamentos para dispensar.'
                );
            }

            $catalogo = $pdo->query("
                SELECT
                    id_medicamento,
                    nome,
                    dosagem,
                    unidade_medida
                FROM medicamentos
                WHERE estado = 'Activo'
                  AND deleted_at IS NULL
            ")->fetchAll(PDO::FETCH_ASSOC);

            $itensValidados = [];

            foreach ($itensPrescritos as $item) {
                $quantidadeInfo = farmacia_quantidade_prescrita(
                    $item['quantidade'] ?? null
                );

                if ($quantidadeInfo === null) {
                    throw new RuntimeException(
                        'A quantidade/unidade do medicamento "'
                        . $item['nome_medicamento']
                        . '" não está no formato esperado. '
                        . 'Actualize a prescrição antes de dispensar.'
                    );
                }

                $medicamentosCorrespondentes = [];

                foreach ($catalogo as $medicamento) {
                    $nomeIgual =
                        farmacia_normalizar_texto((string) $medicamento['nome'])
                        === farmacia_normalizar_texto((string) $item['nome_medicamento']);

                    $dosagemIgual =
                        farmacia_normalizar_texto((string) ($medicamento['dosagem'] ?? ''))
                        === farmacia_normalizar_texto((string) ($item['dosagem'] ?? ''));

                    $unidadeIgual =
                        farmacia_normalizar_texto((string) $medicamento['unidade_medida'])
                        === farmacia_normalizar_texto($quantidadeInfo['unidade']);

                    if ($nomeIgual && $dosagemIgual && $unidadeIgual) {
                        $medicamentosCorrespondentes[] = $medicamento;
                    }
                }

                if (count($medicamentosCorrespondentes) !== 1) {
                    throw new RuntimeException(
                        'Não foi possível confirmar uma correspondência única '
                        . 'de medicamento, dosagem e unidade para "'
                        . $item['nome_medicamento']
                        . '". A dispensa foi bloqueada.'
                    );
                }

                $idItem = (int) $item['id_item_prescricao'];
                $idStock = (int) ($stocksEscolhidos[$idItem] ?? 0);

                if ($idStock <= 0) {
                    throw new RuntimeException(
                        'Seleccione um lote para cada medicamento da prescrição.'
                    );
                }

                $itensValidados[] = [
                    'id_item_prescricao' => $idItem,
                    'id_medicamento' => (int) $medicamentosCorrespondentes[0]['id_medicamento'],
                    'id_stock' => $idStock,
                    'quantidade' => $quantidadeInfo['quantidade'],
                    'nome' => (string) $item['nome_medicamento']
                ];
            }

            $stmtInserirDispensacao = $pdo->prepare("
                INSERT INTO dispensacoes (
                    id_prescricao,
                    id_farmaceutico,
                    data_dispensacao,
                    estado,
                    observacoes
                ) VALUES (?, ?, NOW(), 'Concluida', ?)
            ");

            $stmtInserirDispensacao->execute([
                $idPrescricao,
                $idFarmaceutico,
                $observacoes !== '' ? $observacoes : null
            ]);

            $idDispensacao = (int) $pdo->lastInsertId();

            foreach ($itensValidados as $itemValidado) {
                $stmtStock = $pdo->prepare("
                    SELECT
                        s.id_stock,
                        s.id_medicamento,
                        s.quantidade,
                        s.lote,
                        s.data_validade,
                        m.unidade_medida
                    FROM stock_medicamentos s
                    INNER JOIN medicamentos m
                        ON m.id_medicamento = s.id_medicamento
                    WHERE s.id_stock = ?
                    FOR UPDATE
                ");

                $stmtStock->execute([$itemValidado['id_stock']]);
                $stock = $stmtStock->fetch(PDO::FETCH_ASSOC);

                if (
                    !$stock
                    || (int) $stock['id_medicamento'] !== $itemValidado['id_medicamento']
                ) {
                    throw new RuntimeException(
                        'O lote seleccionado não corresponde ao medicamento prescrito.'
                    );
                }

                if ($stock['data_validade'] < date('Y-m-d')) {
                    throw new RuntimeException(
                        'O lote seleccionado está expirado. Seleccione um lote válido.'
                    );
                }

                $stockAnterior = round((float) $stock['quantidade'], 2);
                $quantidadeDispensar = $itemValidado['quantidade'];

                if ($stockAnterior < $quantidadeDispensar) {
                    throw new RuntimeException(
                        'Stock insuficiente para "'
                        . $itemValidado['nome']
                        . '" no lote '
                        . $stock['lote']
                        . '.'
                    );
                }

                $stockPosterior = round(
                    $stockAnterior - $quantidadeDispensar,
                    2
                );

                $stmtActualizarStock = $pdo->prepare("
                    UPDATE stock_medicamentos
                    SET quantidade = ?
                    WHERE id_stock = ?
                ");

                $stmtActualizarStock->execute([
                    $stockPosterior,
                    $itemValidado['id_stock']
                ]);

                $stmtInserirItem = $pdo->prepare("
                    INSERT INTO itens_dispensacao (
                        id_dispensacao,
                        id_item_prescricao,
                        id_stock,
                        quantidade
                    ) VALUES (?, ?, ?, ?)
                ");

                $stmtInserirItem->execute([
                    $idDispensacao,
                    $itemValidado['id_item_prescricao'],
                    $itemValidado['id_stock'],
                    $quantidadeDispensar
                ]);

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
                    ) VALUES (?, ?, 'Saida', ?, ?, ?, ?, ?)
                ");

                $stmtMovimento->execute([
                    $itemValidado['id_stock'],
                    $idFarmaceutico,
                    $quantidadeDispensar,
                    $stockAnterior,
                    $stockPosterior,
                    'Dispensa da prescrição #' . $idPrescricao,
                    'Dispensação #' . $idDispensacao
                ]);
            }

            $pdo->commit();

            flash_set(
                'sucesso',
                'Dispensa registada com sucesso. O stock e os movimentos foram actualizados.'
            );

            redirect('farmacia/dispensas.php');

        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Erro ao registar dispensa: ' . $erro->getMessage());

            $mensagem = $erro instanceof RuntimeException
                ? $erro->getMessage()
                : 'Não foi possível registar a dispensa. Verifique os dados e tente novamente.';

            $tipoMensagem = 'error';
        }
    }
}

/* =====================================================
   MENSAGENS FLASH
===================================================== */

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

/* =====================================================
   CARREGAR PRESCRIÇÕES ACTIVAS AINDA NÃO DISPENSADAS
===================================================== */

$stmtPrescricoes = $pdo->query("
    SELECT
        p.id_prescricao,
        p.data_prescricao,
        p.observacoes,
        c.id_consulta,
        c.data_consulta,
        pa.id_paciente,
        u.nome AS nome_paciente
    FROM prescricoes p
    INNER JOIN consultas c
        ON c.id_consulta = p.id_consulta
    INNER JOIN pacientes pa
        ON pa.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = pa.id_utilizador
    WHERE p.estado = 'Activa'
      AND pa.deleted_at IS NULL
      AND NOT EXISTS (
          SELECT 1
          FROM dispensacoes d
          WHERE d.id_prescricao = p.id_prescricao
      )
    ORDER BY p.data_prescricao ASC, p.id_prescricao ASC
");

$prescricoes = $stmtPrescricoes->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   PREPARAR ITENS, CORRESPONDÊNCIAS E LOTES
===================================================== */

$catalogo = $pdo->query("
    SELECT
        id_medicamento,
        nome,
        dosagem,
        unidade_medida
    FROM medicamentos
    WHERE estado = 'Activo'
      AND deleted_at IS NULL
    ORDER BY nome ASC
")->fetchAll(PDO::FETCH_ASSOC);

$dadosPrescricoes = [];

$stmtItensListagem = $pdo->prepare("
    SELECT
        id_item_prescricao,
        nome_medicamento,
        dosagem,
        frequencia,
        duracao,
        quantidade,
        instrucoes
    FROM itens_prescricao
    WHERE id_prescricao = ?
    ORDER BY id_item_prescricao ASC
");

$stmtLotes = $pdo->prepare("
    SELECT
        id_stock,
        lote,
        quantidade,
        data_validade
    FROM stock_medicamentos
    WHERE id_medicamento = ?
      AND quantidade > 0
      AND data_validade >= CURDATE()
    ORDER BY data_validade ASC, data_entrada ASC
");

foreach ($prescricoes as $prescricao) {
    $stmtItensListagem->execute([
        (int) $prescricao['id_prescricao']
    ]);

    $itens = $stmtItensListagem->fetchAll(PDO::FETCH_ASSOC);

    foreach ($itens as &$item) {
        $item['quantidade_info'] = farmacia_quantidade_prescrita(
            $item['quantidade'] ?? null
        );

        $item['medicamento_catalogo'] = null;
        $item['lotes'] = [];
        $item['problema'] = '';

        if ($item['quantidade_info'] === null) {
            $item['problema'] =
                'Quantidade/unidade antiga ou inválida. '
                . 'É necessário actualizar a prescrição.';
            continue;
        }

        $correspondencias = [];

        foreach ($catalogo as $medicamento) {
            if (
                farmacia_normalizar_texto((string) $medicamento['nome'])
                    === farmacia_normalizar_texto((string) $item['nome_medicamento'])
                &&
                farmacia_normalizar_texto((string) ($medicamento['dosagem'] ?? ''))
                    === farmacia_normalizar_texto((string) ($item['dosagem'] ?? ''))
                &&
                farmacia_normalizar_texto((string) $medicamento['unidade_medida'])
                    === farmacia_normalizar_texto($item['quantidade_info']['unidade'])
            ) {
                $correspondencias[] = $medicamento;
            }
        }

        if (count($correspondencias) !== 1) {
            $item['problema'] =
                'Medicamento, dosagem ou unidade sem correspondência única no catálogo. '
                . 'Dispensa bloqueada.';
            continue;
        }

        $item['medicamento_catalogo'] = $correspondencias[0];

        $stmtLotes->execute([
            (int) $correspondencias[0]['id_medicamento']
        ]);

        $item['lotes'] = $stmtLotes->fetchAll(PDO::FETCH_ASSOC);

        if (!$item['lotes']) {
            $item['problema'] =
                'Não existe lote válido com stock disponível para este medicamento.';
        } else {
            $quantidadeNecessaria =
                $item['quantidade_info']['quantidade'];

            $temLoteSuficiente = false;

            foreach ($item['lotes'] as $lote) {
                if ((float) $lote['quantidade'] >= $quantidadeNecessaria) {
                    $temLoteSuficiente = true;
                    break;
                }
            }

            if (!$temLoteSuficiente) {
                $item['problema'] =
                    'Nenhum lote individual tem quantidade suficiente '
                    . 'para a dispensa completa deste medicamento.';
            }
        }
    }

    unset($item);

    $dadosPrescricoes[] = [
        'prescricao' => $prescricao,
        'itens' => $itens
    ];
}

/* =====================================================
   HISTÓRICO DE DISPENSAS
===================================================== */

$stmtHistorico = $pdo->query("
    SELECT
        d.id_dispensacao,
        d.id_prescricao,
        d.data_dispensacao,
        d.estado,
        d.observacoes,
        p.id_consulta,
        u.nome AS nome_paciente,
        f.id_farmaceutico,
        uf.nome AS nome_farmaceutico,
        idp.id_item_dispensacao,
        ip.nome_medicamento,
        ip.dosagem,
        idp.quantidade,
        m.unidade_medida,
        s.lote
    FROM dispensacoes d
    INNER JOIN prescricoes p
        ON p.id_prescricao = d.id_prescricao
    INNER JOIN consultas c
        ON c.id_consulta = p.id_consulta
    INNER JOIN pacientes pa
        ON pa.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = pa.id_utilizador
    INNER JOIN farmaceuticos f
        ON f.id_farmaceutico = d.id_farmaceutico
    INNER JOIN utilizadores uf
        ON uf.id_utilizador = f.id_utilizador
    INNER JOIN itens_dispensacao idp
        ON idp.id_dispensacao = d.id_dispensacao
    INNER JOIN itens_prescricao ip
        ON ip.id_item_prescricao = idp.id_item_prescricao
    INNER JOIN stock_medicamentos s
        ON s.id_stock = idp.id_stock
    INNER JOIN medicamentos m
        ON m.id_medicamento = s.id_medicamento
    ORDER BY d.data_dispensacao DESC, d.id_dispensacao DESC,
             idp.id_item_dispensacao ASC
");

$historicoLinhas = $stmtHistorico->fetchAll(PDO::FETCH_ASSOC);

$historicoDispensas = [];

foreach ($historicoLinhas as $linha) {
    $id = (int) $linha['id_dispensacao'];

    if (!isset($historicoDispensas[$id])) {
        $historicoDispensas[$id] = [
            'id_dispensacao' => $id,
            'id_prescricao' => (int) $linha['id_prescricao'],
            'id_consulta' => (int) $linha['id_consulta'],
            'data_dispensacao' => $linha['data_dispensacao'],
            'estado' => $linha['estado'],
            'observacoes' => $linha['observacoes'],
            'nome_paciente' => $linha['nome_paciente'],
            'nome_farmaceutico' => $linha['nome_farmaceutico'],
            'itens' => []
        ];
    }

    $historicoDispensas[$id]['itens'][] = [
        'nome' => $linha['nome_medicamento'],
        'dosagem' => $linha['dosagem'],
        'quantidade' => $linha['quantidade'],
        'unidade' => $linha['unidade_medida'],
        'lote' => $linha['lote']
    ];
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Dispensa de Medicamentos</h1>

    <p>
        Consulta de prescrições activas, verificação dos lotes,
        registo das entregas e histórico de dispensas.
    </p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- =================================================
         INDICADORES
    ================================================== -->

    <section class="stats-grid">
        <div class="stat-card">
            <h3>Prescrições por dispensar</h3>
            <p><?= count($dadosPrescricoes) ?></p>
        </div>

        <div class="stat-card">
            <h3>Itens para verificação</h3>
            <p>
                <?= array_sum(array_map(
                    static fn(array $d): int => count($d['itens']),
                    $dadosPrescricoes
                )) ?>
            </p>
        </div>

        <div class="stat-card">
            <h3>Dispensas registadas</h3>
            <p><?= count($historicoDispensas) ?></p>
        </div>
    </section>

    <!-- =================================================
         PRESCRIÇÕES PENDENTES
    ================================================== -->

    <section class="recent-section">
        <h2>Prescrições pendentes</h2>

        <?php if (!$dadosPrescricoes): ?>
            <p>Não existem prescrições activas por dispensar neste momento.</p>
        <?php else: ?>

            <?php foreach ($dadosPrescricoes as $dados): ?>

                <?php
                $prescricao = $dados['prescricao'];
                $itens = $dados['itens'];

                $podeDispensar = !empty($itens);

                foreach ($itens as $itemVerificar) {
                    if ($itemVerificar['problema'] !== '') {
                        $podeDispensar = false;
                    }
                }
                ?>

                <section class="recent-section" style="margin-bottom: 24px;">

                    <h2>Prescrição #<?= (int) $prescricao['id_prescricao'] ?></h2>

                    <p>
                        <strong>Paciente:</strong>
                        <?= e($prescricao['nome_paciente']) ?>
                    </p>

                    <p>
                        <strong>Data da prescrição:</strong>
                        <?= e(date('d/m/Y H:i', strtotime($prescricao['data_prescricao']))) ?>
                    </p>

                    <p>
                        <strong>Consulta:</strong>
                        #<?= (int) $prescricao['id_consulta'] ?>
                        —
                        <?= e(date('d/m/Y', strtotime($prescricao['data_consulta']))) ?>
                    </p>

                    <?php if (!empty($prescricao['observacoes'])): ?>
                        <p>
                            <strong>Observações:</strong>
                            <?= e($prescricao['observacoes']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!$itens): ?>

                        <div class="alert alert-danger">
                            Esta prescrição não contém medicamentos.
                        </div>

                    <?php else: ?>

                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Medicamento</th>
                                        <th>Dosagem</th>
                                        <th>Frequência</th>
                                        <th>Duração</th>
                                        <th>Quantidade</th>
                                        <th>Lote para dispensa</th>
                                        <th>Verificação</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($itens as $item): ?>

                                        <tr>
                                            <td><?= e($item['nome_medicamento']) ?></td>
                                            <td><?= e($item['dosagem']) ?></td>
                                            <td><?= e($item['frequencia']) ?></td>
                                            <td><?= e($item['duracao']) ?></td>

                                            <td>
                                                <?php if ($item['quantidade_info'] !== null): ?>
                                                    <?= number_format(
                                                        $item['quantidade_info']['quantidade'],
                                                        2,
                                                        ',',
                                                        '.'
                                                    ) ?>
                                                    <?= e($item['quantidade_info']['unidade']) ?>
                                                <?php else: ?>
                                                    <?= e((string) $item['quantidade']) ?>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?php if ($item['problema'] === '' && $item['lotes']): ?>

                                                    <select
                                                        name="id_stock[<?= (int) $item['id_item_prescricao'] ?>]"
                                                        form="form-dispensa-<?= (int) $prescricao['id_prescricao'] ?>"
                                                        required
                                                    >
                                                        <option value="">Seleccione um lote</option>

                                                        <?php foreach ($item['lotes'] as $lote): ?>

                                                            <?php if (
                                                                (float) $lote['quantidade']
                                                                >= $item['quantidade_info']['quantidade']
                                                            ): ?>
                                                                <option value="<?= (int) $lote['id_stock'] ?>">
                                                                    <?= e($lote['lote']) ?>
                                                                    — Stock:
                                                                    <?= number_format(
                                                                        (float) $lote['quantidade'],
                                                                        2,
                                                                        ',',
                                                                        '.'
                                                                    ) ?>
                                                                    <?= e($item['quantidade_info']['unidade']) ?>
                                                                    — Validade:
                                                                    <?= e(date(
                                                                        'd/m/Y',
                                                                        strtotime($lote['data_validade'])
                                                                    )) ?>
                                                                </option>
                                                            <?php endif; ?>

                                                        <?php endforeach; ?>
                                                    </select>

                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?php if ($item['problema'] === ''): ?>
                                                    <span class="status-active">Compatível</span>
                                                <?php else: ?>
                                                    <span class="status-inactive">Bloqueado</span>
                                                    <p><?= e($item['problema']) ?></p>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <?php if (!empty($item['instrucoes'])): ?>
                                            <tr>
                                                <td colspan="7">
                                                    <strong>Instruções:</strong>
                                                    <?= e($item['instrucoes']) ?>
                                                </td>
                                            </tr>
                                        <?php endif; ?>

                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <form
                            method="POST"
                            action="dispensas.php"
                            id="form-dispensa-<?= (int) $prescricao['id_prescricao'] ?>"
                            style="margin-top: 18px;"
                        >
                            <?= csrf_field() ?>

                            <input
                                type="hidden"
                                name="id_prescricao"
                                value="<?= (int) $prescricao['id_prescricao'] ?>"
                            >

                            <div style="margin-bottom: 15px;">
                                <label for="observacoes-<?= (int) $prescricao['id_prescricao'] ?>">
                                    Observações da dispensa
                                </label>

                                <textarea
                                    id="observacoes-<?= (int) $prescricao['id_prescricao'] ?>"
                                    name="observacoes"
                                    rows="2"
                                    placeholder="Observações adicionais (opcional)..."
                                ></textarea>
                            </div>

                            <button
                                type="submit"
                                <?= !$podeDispensar ? 'disabled' : '' ?>
                                onclick="return confirm('Confirma que os medicamentos desta prescrição foram entregues ao paciente?');"
                            >
                                Registar Dispensa
                            </button>

                            <?php if (!$podeDispensar): ?>
                                <p class="status-inactive" style="margin-top: 10px;">
                                    A dispensa está bloqueada até resolver as incompatibilidades
                                    ou a falta de stock indicadas.
                                </p>
                            <?php endif; ?>

                        </form>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        <?php endif; ?>
    </section>

    <!-- =================================================
         HISTÓRICO DE DISPENSAS
    ================================================== -->

    <section class="recent-section" style="margin-top: 30px;">

        <h2>Histórico de Dispensas</h2>

        <p>
            Consulte as dispensas efectuadas e, quando necessário,
            solicite o seu cancelamento.
        </p>

        <?php if (!$historicoDispensas): ?>

            <p>Ainda não existem dispensas registadas.</p>

        <?php else: ?>

            <?php foreach ($historicoDispensas as $dispensa): ?>

                <section
                    class="recent-section"
                    style="margin-bottom: 24px;"
                >

                    <h3>
                        Dispensa #<?= (int) $dispensa['id_dispensacao'] ?>
                    </h3>

                    <p>
                        <strong>Prescrição:</strong>
                        #<?= (int) $dispensa['id_prescricao'] ?>
                    </p>

                    <p>
                        <strong>Consulta:</strong>
                        #<?= (int) $dispensa['id_consulta'] ?>
                    </p>

                    <p>
                        <strong>Paciente:</strong>
                        <?= e($dispensa['nome_paciente']) ?>
                    </p>

                    <p>
                        <strong>Farmacêutico:</strong>
                        <?= e($dispensa['nome_farmaceutico']) ?>
                    </p>

                    <p>
                        <strong>Data:</strong>
                        <?= e(date(
                            'd/m/Y H:i',
                            strtotime($dispensa['data_dispensacao'])
                        )) ?>
                    </p>

                    <p>
                        <strong>Estado:</strong>

                        <?php if ($dispensa['estado'] === 'Concluida'): ?>
                            <span class="status-active">Concluída</span>
                        <?php else: ?>
                            <span class="status-inactive">Cancelada</span>
                        <?php endif; ?>
                    </p>

                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Medicamento</th>
                                    <th>Dosagem</th>
                                    <th>Quantidade dispensada</th>
                                    <th>Lote</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($dispensa['itens'] as $item): ?>
                                    <tr>
                                        <td><?= e($item['nome']) ?></td>
                                        <td><?= e($item['dosagem']) ?></td>
                                        <td>
                                            <?= number_format(
                                                (float) $item['quantidade'],
                                                2,
                                                ',',
                                                '.'
                                            ) ?>
                                            <?= e($item['unidade']) ?>
                                        </td>
                                        <td><?= e($item['lote']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($dispensa['observacoes'])): ?>
                        <p>
                            <strong>Observações:</strong><br>
                            <?= nl2br(e($dispensa['observacoes'])) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($dispensa['estado'] === 'Concluida'): ?>

                        <div class="alert alert-danger" style="margin-top: 15px;">
                            <strong>Atenção:</strong>
                            O cancelamento não significa automaticamente que
                            os medicamentos podem regressar ao stock.
                            Confirme a devolução física e as condições dos medicamentos.
                        </div>

                        <form
                            method="POST"
                            action="cancelar-dispensacao.php"
                            onsubmit="return confirm('Confirma o cancelamento desta dispensa? Verifique cuidadosamente a opção de devolução ao stock.');"
                        >

                            <?= csrf_field() ?>

                            <input
                                type="hidden"
                                name="id_dispensacao"
                                value="<?= (int) $dispensa['id_dispensacao'] ?>"
                            >

                            <div style="margin-bottom: 12px;">
                                <label>
                                    <strong>Tratamento dos medicamentos</strong>
                                </label>

                                <div style="margin-top: 8px;">
                                    <label>
                                        <input
                                            type="radio"
                                            name="tipo_devolucao"
                                            value="devolver"
                                            required
                                        >
                                        Todos foram devolvidos integralmente,
                                        intactos e em condições adequadas
                                        para regressar ao stock.
                                    </label>
                                </div>

                                <div style="margin-top: 8px;">
                                    <label>
                                        <input
                                            type="radio"
                                            name="tipo_devolucao"
                                            value="nao_devolver"
                                            required
                                        >
                                        Não devem regressar ao stock.
                                    </label>
                                </div>
                            </div>

                            <div style="margin-bottom: 15px;">
                                <label for="motivo-<?= (int) $dispensa['id_dispensacao'] ?>">
                                    Motivo do cancelamento
                                </label>

                                <textarea
                                    id="motivo-<?= (int) $dispensa['id_dispensacao'] ?>"
                                    name="motivo"
                                    rows="3"
                                    maxlength="2000"
                                    required
                                    placeholder="Descreva o motivo do cancelamento e a situação dos medicamentos..."
                                ></textarea>
                            </div>

                            <button type="submit">
                                Cancelar Dispensa
                            </button>

                        </form>

                    <?php else: ?>

                        <p class="status-inactive">
                            Esta dispensa já foi cancelada. Não é possível
                            efectuar outro cancelamento.
                        </p>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
