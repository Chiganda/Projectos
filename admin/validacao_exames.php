<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Validação de Exames';
$menuActivo = 'admin/validacao_exames.php';

$mensagem = '';
$tipoMensagem = 'success';

if (isset($_SESSION['mensagem_validacao_exames'])) {
    $mensagem = (string) $_SESSION['mensagem_validacao_exames'];
    $tipoMensagem = (string) ($_SESSION['tipo_validacao_exames'] ?? 'success');

    unset(
        $_SESSION['mensagem_validacao_exames'],
        $_SESSION['tipo_validacao_exames']
    );
}

$estadosValidos = ['Aguardando validação', 'Validado', 'Rejeitado'];

$estadoFiltro = trim((string) ($_GET['estado'] ?? 'Aguardando validação'));

if (!in_array($estadoFiltro, $estadosValidos, true)) {
    $estadoFiltro = 'Aguardando validação';
}

$pesquisa = trim((string) ($_GET['pesquisa'] ?? ''));

$idAdministrador = utilizador_actual_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_validate();

        $idPedido = filter_input(
            INPUT_POST,
            'id_pedido',
            FILTER_VALIDATE_INT
        );

        $decisao = trim((string) ($_POST['decisao'] ?? ''));
        $observacao = trim((string) ($_POST['observacao'] ?? ''));

        if (!$idPedido || $idPedido <= 0) {
            throw new RuntimeException('Pedido de exame inválido.');
        }

        if (!in_array($decisao, ['Validado', 'Rejeitado'], true)) {
            throw new RuntimeException('Decisão inválida.');
        }

        if ($decisao === 'Rejeitado' && $observacao === '') {
            throw new RuntimeException(
                'Indique a justificação da rejeição.'
            );
        }

        if (mb_strlen($observacao) > 5000) {
            throw new RuntimeException(
                'A observação não pode ultrapassar 5000 caracteres.'
            );
        }

        $pdo->beginTransaction();

        /*
         * Bloquear o pedido durante a decisão para impedir
         * decisões simultâneas sobre o mesmo resultado.
         */
        $stmt = $pdo->prepare("
            SELECT
                id_pedido,
                estado,
                resultado
            FROM pedidos_exames
            WHERE id_pedido = ?
            FOR UPDATE
        ");

        $stmt->execute([$idPedido]);
        $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$pedido) {
            throw new RuntimeException(
                'O pedido de exame não foi encontrado.'
            );
        }

        if ($pedido['estado'] !== 'Aguardando validação') {
            throw new RuntimeException(
                'Este pedido já não aguarda validação.'
            );
        }

        $resultado = trim((string) $pedido['resultado']);

        if ($resultado === '') {
            throw new RuntimeException(
                'Não é possível decidir sobre um exame sem resultado registado.'
            );
        }

        /*
         * Registar a decisão no histórico antes de actualizar
         * o estado actual do pedido.
         */
        $stmtHistorico = $pdo->prepare("
            INSERT INTO historico_validacao_exames (
                id_pedido,
                id_utilizador,
                decisao,
                resultado_analisado,
                observacao,
                data_decisao
            ) VALUES (
                ?, ?, ?, ?, ?, NOW()
            )
        ");

        $stmtHistorico->execute([
            $idPedido,
            $idAdministrador,
            $decisao,
            $resultado,
            $observacao !== '' ? $observacao : null
        ]);

        /*
         * Actualizar o estado actual do pedido.
         */
        $stmtActualizar = $pdo->prepare("
            UPDATE pedidos_exames
            SET
                estado = ?,
                id_utilizador_validacao = ?,
                data_validacao = NOW(),
                observacao_validacao = ?
            WHERE id_pedido = ?
              AND estado = 'Aguardando validação'
        ");

        $stmtActualizar->execute([
            $decisao,
            $idAdministrador,
            $observacao !== '' ? $observacao : null,
            $idPedido
        ]);

        if ($stmtActualizar->rowCount() !== 1) {
            throw new RuntimeException(
                'Não foi possível actualizar o pedido. Tente novamente.'
            );
        }

        /*
         * Confirmar as duas operações em conjunto.
         */
        $pdo->commit();

        if ($decisao === 'Validado') {
            (new NotificacaoService($pdo))->exameValidado((int) $idPedido);
        }

        $_SESSION['mensagem_validacao_exames'] =
            $decisao === 'Validado'
                ? 'Resultado validado com sucesso.'
                : 'Resultado rejeitado e devolvido ao laboratório.';

        $_SESSION['tipo_validacao_exames'] =
            $decisao === 'Validado' ? 'success' : 'warning';

        header(
            'Location: /TCC-VMC/sisclinic-vmc/admin/validacao_exames.php?estado=' .
            urlencode(
                $decisao === 'Validado'
                    ? 'Validado'
                    : 'Aguardando validação'
            )
        );
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Erro na validação de exames: ' . $e->getMessage()
        );

        $_SESSION['mensagem_validacao_exames'] =
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Ocorreu um erro ao processar a decisão.';

        $_SESSION['tipo_validacao_exames'] = 'danger';

        header(
            'Location: /TCC-VMC/sisclinic-vmc/admin/validacao_exames.php?estado=' .
            urlencode($estadoFiltro)
        );
        exit;
    }
}

/*
 * Carregar os pedidos para apresentação.
 */
$pedidos = [];
$total = 0;

try {
    $condicoes = [];
    $parametros = [];

    if ($estadoFiltro !== '') {
        $condicoes[] = 'pe.estado = ?';
        $parametros[] = $estadoFiltro;
    }

    if ($pesquisa !== '') {
        $condicoes[] = "(
            p.nome LIKE ?
            OR m.nome LIKE ?
            OR pe.tipo_exame LIKE ?
            OR CAST(pe.id_pedido AS CHAR) = ?
        )";

        $termo = '%' . $pesquisa . '%';

        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $pesquisa;
    }

    $where = $condicoes
        ? 'WHERE ' . implode(' AND ', $condicoes)
        : '';

    $sql = "
        SELECT
            pe.id_pedido,
            pe.id_consulta,
            pe.tipo_exame,
            pe.descricao,
            pe.data_pedido,
            pe.estado,
            pe.resultado,
            pe.data_validacao,
            pe.observacao_validacao,
            p.nome AS nome_paciente,
            m.nome AS nome_medico,
            ua.nome AS nome_administrador
        FROM pedidos_exames pe
        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores p
            ON p.id_utilizador = pa.id_utilizador
        INNER JOIN medicos md
            ON md.id_medico = c.id_medico
        INNER JOIN utilizadores m
            ON m.id_utilizador = md.id_utilizador
        LEFT JOIN utilizadores ua
            ON ua.id_utilizador = pe.id_utilizador_validacao
        $where
        ORDER BY
            CASE pe.estado
                WHEN 'Aguardando validação' THEN 1
                WHEN 'Rejeitado' THEN 2
                WHEN 'Validado' THEN 3
                ELSE 4
            END,
            pe.data_pedido DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total = count($pedidos);

} catch (Throwable $e) {
    error_log(
        'Erro ao listar exames para validação: ' . $e->getMessage()
    );

    $mensagem = 'Não foi possível carregar os pedidos de exames.';
    $tipoMensagem = 'danger';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">

    <div class="page-header">
        <div>
            <h1>Validação de Exames</h1>
            <p>Analise e decida sobre os resultados enviados pelo laboratório.</p>
        </div>
    </div>

    <?php if ($mensagem !== ''): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-body">

            <form method="GET" action="">

                <div class="row g-3">

                    <div class="col-md-5">
                        <label for="estado" class="form-label">
                            Estado
                        </label>

                        <select name="estado" id="estado" class="form-select">
                            <?php foreach ($estadosValidos as $estado): ?>
                                <option
                                    value="<?= e($estado) ?>"
                                    <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                                >
                                    <?= e($estado) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label for="pesquisa" class="form-label">
                            Pesquisar
                        </label>

                        <input
                            type="text"
                            name="pesquisa"
                            id="pesquisa"
                            class="form-control"
                            value="<?= e($pesquisa) ?>"
                            placeholder="Paciente, médico, exame ou número..."
                        >
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            Filtrar
                        </button>
                    </div>

                </div>

            </form>

        </div>
    </div>

    <div class="card">

        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Pedidos de exames</h5>

            <span class="badge bg-secondary">
                <?= $total ?> registo(s)
            </span>
        </div>

        <div class="card-body">

            <?php if (!$pedidos): ?>

                <div class="text-center py-4">
                    <p class="text-muted mb-0">
                        Não existem pedidos para apresentar neste filtro.
                    </p>
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Paciente</th>
                                <th>Exame</th>
                                <th>Médico</th>
                                <th>Data do pedido</th>
                                <th>Estado</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($pedidos as $pedido): ?>

                                <?php
                                $classes = [
                                    'Aguardando validação' => 'bg-warning text-dark',
                                    'Validado' => 'bg-success',
                                    'Rejeitado' => 'bg-danger'
                                ];

                                $classe = $classes[$pedido['estado']]
                                    ?? 'bg-secondary';
                                ?>

                                <tr>
                                    <td>
                                        #<?= (int) $pedido['id_pedido'] ?>
                                    </td>

                                    <td>
                                        <?= e($pedido['nome_paciente']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= e($pedido['tipo_exame']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($pedido['nome_medico']) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd/m/Y H:i',
                                            strtotime($pedido['data_pedido'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= e($classe) ?>">
                                            <?= e($pedido['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            onclick="document.getElementById('pedido-<?= (int) $pedido['id_pedido'] ?>').scrollIntoView({behavior:'smooth'});"
                                        >
                                            Analisar
                                        </button>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <hr>

                <?php foreach ($pedidos as $pedido): ?>

                    <section
                        class="border rounded p-3 mb-4"
                        id="pedido-<?= (int) $pedido['id_pedido'] ?>"
                    >

                        <h5>
                            Pedido #<?= (int) $pedido['id_pedido'] ?> —
                            <?= e($pedido['tipo_exame']) ?>
                        </h5>

                        <div class="row g-3 mb-3">

                            <div class="col-md-6">
                                <strong>Paciente:</strong>
                                <?= e($pedido['nome_paciente']) ?>
                            </div>

                            <div class="col-md-6">
                                <strong>Médico:</strong>
                                <?= e($pedido['nome_medico']) ?>
                            </div>

                            <div class="col-md-6">
                                <strong>Descrição:</strong>
                                <?= e($pedido['descricao'] ?: 'Sem descrição') ?>
                            </div>

                            <div class="col-md-6">
                                <strong>Estado:</strong>
                                <?= e($pedido['estado']) ?>
                            </div>

                        </div>

                        <div class="mb-3">
                            <strong>Resultado registado pelo laboratório:</strong>

                            <div
                                class="border rounded p-3 mt-2 bg-light"
                                style="white-space: pre-wrap;"
                            ><?= e(
                                $pedido['resultado'] ?: 'Sem resultado registado.'
                            ) ?></div>
                        </div>

                        <?php if ($pedido['estado'] === 'Aguardando validação'): ?>

                            <form method="POST" action="">

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="id_pedido"
                                    value="<?= (int) $pedido['id_pedido'] ?>"
                                >

                                <div class="mb-3">
                                    <label class="form-label">
                                        Observação administrativa
                                    </label>

                                    <textarea
                                        name="observacao"
                                        class="form-control"
                                        rows="3"
                                        maxlength="5000"
                                        placeholder="Observações ou justificação de rejeição..."
                                    ></textarea>
                                </div>

                                <div class="d-flex gap-2 flex-wrap">

                                    <button
                                        type="submit"
                                        name="decisao"
                                        value="Validado"
                                        class="btn btn-success"
                                        onclick="return confirm('Confirma a validação deste resultado?');"
                                    >
                                        Validar resultado
                                    </button>

                                    <button
                                        type="submit"
                                        name="decisao"
                                        value="Rejeitado"
                                        class="btn btn-danger"
                                        onclick="return confirm('Confirma a rejeição deste resultado?');"
                                    >
                                        Rejeitar resultado
                                    </button>

                                </div>

                            </form>

                        <?php else: ?>

                            <div class="alert alert-<?= $pedido['estado'] === 'Validado' ? 'success' : 'danger' ?> mb-0">

                                <strong>
                                    <?= $pedido['estado'] === 'Validado'
                                        ? 'Resultado validado'
                                        : 'Resultado rejeitado' ?>
                                </strong>

                                <p class="mb-1">
                                    <strong>Responsável:</strong>
                                    <?= e($pedido['nome_administrador'] ?? 'Não identificado') ?>
                                </p>

                                <p class="mb-1">
                                    <strong>Data:</strong>
                                    <?= $pedido['data_validacao']
                                        ? e(date('d/m/Y H:i', strtotime($pedido['data_validacao'])))
                                        : 'Não registada' ?>
                                </p>

                                <p class="mb-0">
                                    <strong>Observação:</strong>
                                    <?= e($pedido['observacao_validacao'] ?: 'Sem observações.') ?>
                                </p>

                            </div>

                        <?php endif; ?>

                    </section>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
