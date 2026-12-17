<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Cancelar Dispensa';

function farmacia_cancelar_e(mixed $valor): string
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| Identificar o farmacêutico autenticado
|--------------------------------------------------------------------------
*/

$stmtFarmaceutico = $pdo->prepare("
    SELECT id_farmaceutico
    FROM farmaceuticos
    WHERE id_utilizador = :id_utilizador
      AND deleted_at IS NULL
    LIMIT 1
");

$stmtFarmaceutico->execute([
    'id_utilizador' => utilizador_actual_id()
]);

$idFarmaceutico = (int) $stmtFarmaceutico->fetchColumn();

if ($idFarmaceutico <= 0) {
    http_response_code(403);
    exit('Perfil de farmacêutico não encontrado.');
}

/*
|--------------------------------------------------------------------------
| Processar cancelamento
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

csrf_validate();

$idDispensacao = filter_input(
    INPUT_POST,
    'id_dispensacao',
    FILTER_VALIDATE_INT
);

$tipoDevolucao = $_POST['tipo_devolucao'] ?? '';
$motivo = trim((string) ($_POST['motivo'] ?? ''));

/*
|--------------------------------------------------------------------------
| Registo temporário para diagnóstico
|--------------------------------------------------------------------------
*/

error_log(
    '[CANCELAMENTO FARMACIA] ' . json_encode([
        'id_dispensacao' => $_POST['id_dispensacao'] ?? null,
        'tipo_devolucao' => $_POST['tipo_devolucao'] ?? null,
        'metodo' => $_SERVER['REQUEST_METHOD'] ?? null
    ], JSON_UNESCAPED_UNICODE)
);

/*
|--------------------------------------------------------------------------
| Validar dados recebidos
|--------------------------------------------------------------------------
*/

if (!$idDispensacao || $idDispensacao <= 0) {
    flash_set('erro', 'Identificador da dispensa inválido.');
    redirect('farmacia/dispensas.php');
}

if (!in_array($tipoDevolucao, ['devolver', 'nao_devolver'], true)) {
    flash_set('erro', 'Seleccione uma opção válida para a devolução.');
    redirect('farmacia/dispensas.php');
}

if ($motivo === '') {
    flash_set('erro', 'Indique o motivo do cancelamento.');
    redirect('farmacia/dispensas.php');
}

if (mb_strlen($motivo) > 2000) {
    flash_set('erro', 'O motivo não pode ultrapassar 2000 caracteres.');
    redirect('farmacia/dispensas.php');
}

try {
    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | Bloquear e verificar a dispensa
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            id_dispensacao,
            id_prescricao,
            estado,
            observacoes
        FROM dispensacoes
        WHERE id_dispensacao = :id
        FOR UPDATE
    ");

    $stmt->execute([
        'id' => $idDispensacao
    ]);

    $dispensacao = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$dispensacao) {
        throw new RuntimeException('Dispensa não encontrada.');
    }

    if ($dispensacao['estado'] !== 'Concluida') {
        throw new RuntimeException(
            'Esta dispensa já foi cancelada ou não está concluída.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Consultar e bloquear os itens dispensados
    |--------------------------------------------------------------------------
    */

    $stmtItens = $pdo->prepare("
        SELECT
            id_item_dispensacao,
            id_stock,
            quantidade
        FROM itens_dispensacao
        WHERE id_dispensacao = :id
        ORDER BY id_item_dispensacao
        FOR UPDATE
    ");

    $stmtItens->execute([
        'id' => $idDispensacao
    ]);

    $itens = $stmtItens->fetchAll(PDO::FETCH_ASSOC);

    if (!$itens) {
        throw new RuntimeException(
            'Não existem itens associados a esta dispensa.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar devolução, caso tenha sido seleccionada
    |--------------------------------------------------------------------------
    */

    if ($tipoDevolucao === 'devolver') {

        /*
         * A opção significa que o farmacêutico confirma que TODOS
         * os medicamentos foram devolvidos integralmente, intactos
         * e em condições adequadas para reutilização.
         */

        foreach ($itens as $item) {

            $stmtStock = $pdo->prepare("
                SELECT
                    id_stock,
                    quantidade,
                    data_validade
                FROM stock_medicamentos
                WHERE id_stock = :id_stock
                FOR UPDATE
            ");

            $stmtStock->execute([
                'id_stock' => $item['id_stock']
            ]);

            $stock = $stmtStock->fetch(PDO::FETCH_ASSOC);

            if (!$stock) {
                throw new RuntimeException(
                    'Um dos lotes associados à dispensa não foi encontrado.'
                );
            }

            if (
                empty($stock['data_validade']) ||
                $stock['data_validade'] < date('Y-m-d')
            ) {
                throw new RuntimeException(
                    'Não é possível devolver ao stock um lote fora da validade.'
                );
            }

            $quantidade = (float) $item['quantidade'];

            if ($quantidade <= 0) {
                throw new RuntimeException(
                    'Foi encontrada uma quantidade inválida num item dispensado.'
                );
            }

            $stockAnterior = (float) $stock['quantidade'];
            $stockPosterior = $stockAnterior + $quantidade;

            /*
            | Actualizar stock
            */

            $stmtActualizar = $pdo->prepare("
                UPDATE stock_medicamentos
                SET quantidade = :quantidade
                WHERE id_stock = :id_stock
            ");

            $stmtActualizar->execute([
                'quantidade' => $stockPosterior,
                'id_stock' => $item['id_stock']
            ]);

            /*
            | Registar movimento de devolução
            */

            $stmtMovimento = $pdo->prepare("
                INSERT INTO movimentos_stock (
                    id_stock,
                    id_farmaceutico,
                    tipo_movimento,
                    quantidade,
                    stock_anterior,
                    stock_posterior,
                    motivo,
                    observacoes,
                    data_movimento
                ) VALUES (
                    :id_stock,
                    :id_farmaceutico,
                    'Devolucao',
                    :quantidade,
                    :stock_anterior,
                    :stock_posterior,
                    :motivo,
                    :observacoes,
                    NOW()
                )
            ");

            $stmtMovimento->execute([
                'id_stock' => $item['id_stock'],
                'id_farmaceutico' => $idFarmaceutico,
                'quantidade' => $quantidade,
                'stock_anterior' => $stockAnterior,
                'stock_posterior' => $stockPosterior,
                'motivo' => 'Devolução da dispensa #' . $idDispensacao,
                'observacoes' => $motivo
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar dispensa
    |--------------------------------------------------------------------------
    */

    $observacoesAnteriores = trim(
        (string) ($dispensacao['observacoes'] ?? '')
    );

    $tipoRegisto = $tipoDevolucao === 'devolver'
        ? 'Devolução integral ao stock'
        : 'Sem reposição ao stock';

    $novoRegisto = sprintf(
        '[%s] Cancelamento pelo farmacêutico #%d. %s. Motivo: %s',
        date('Y-m-d H:i:s'),
        $idFarmaceutico,
        $tipoRegisto,
        $motivo
    );

    $observacoesFinais = $observacoesAnteriores !== ''
        ? $observacoesAnteriores . "\n\n" . $novoRegisto
        : $novoRegisto;

    $stmtCancelar = $pdo->prepare("
        UPDATE dispensacoes
        SET
            estado = 'Cancelada',
            observacoes = :observacoes
        WHERE id_dispensacao = :id
          AND estado = 'Concluida'
    ");

    $stmtCancelar->execute([
        'observacoes' => $observacoesFinais,
        'id' => $idDispensacao
    ]);

    if ($stmtCancelar->rowCount() !== 1) {
        throw new RuntimeException(
            'Não foi possível confirmar o cancelamento da dispensa.'
        );
    }

    $pdo->commit();

    $mensagemSucesso = $tipoDevolucao === 'devolver'
        ? 'Dispensa cancelada e devolução integral registada no stock.'
        : 'Dispensa cancelada sem reposição dos medicamentos ao stock.';

    flash_set('sucesso', $mensagemSucesso);

    redirect('farmacia/dispensas.php');

} catch (Throwable $erro) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    flash_set(
        'erro',
        $erro instanceof RuntimeException
            ? $erro->getMessage()
            : 'Ocorreu um erro ao cancelar a dispensa. Nenhuma alteração foi confirmada.'
    );

    redirect('farmacia/dispensas.php');
}
