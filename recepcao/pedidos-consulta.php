<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

date_default_timezone_set('Africa/Maputo');

$pageTitle = 'Pedidos de Consulta';
$menuActivo = 'recepcao/pedidos-consulta.php';

$erro = '';
$mensagem = '';

$duracaoPadrao = max(
    10,
    min(240, (int) config('duracao_consulta', '30'))
);

function pedido_data_valida(string $data): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return false;
    }

    [$ano, $mes, $dia] = array_map('intval', explode('-', $data));

    return checkdate($mes, $dia, $ano);
}

/*
|--------------------------------------------------------------------------
| PROCESSAMENTO DOS PEDIDOS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    try {
        csrf_validate();

        $idPedido = (int)($_POST['id_pedido'] ?? 0);

        if ($idPedido <= 0) {
            throw new Exception('Pedido inválido.');
        }

        /*
        |--------------------------------------------------------------------------
        | APROVAR PEDIDO E CRIAR CONSULTA
        |--------------------------------------------------------------------------
        */

        if ($acao === 'aprovar') {
            $idMedico = (int)($_POST['id_medico'] ?? 0);
            $dataConsulta = trim($_POST['data_consulta'] ?? '');
            $hora = trim($_POST['hora'] ?? '');
            $duracao = (int)($_POST['duracao_minutos'] ?? $duracaoPadrao);
            $motivo = trim($_POST['motivo'] ?? '');
            $observacoes = trim($_POST['observacoes_recepcao'] ?? '');

            if (
                $idMedico <= 0 ||
                $dataConsulta === '' ||
                $hora === ''
            ) {
                throw new Exception(
                    'Selecciona o médico, a data e a hora da consulta.'
                );
            }

            if (!pedido_data_valida($dataConsulta)) {
                throw new Exception('A data da consulta é inválida.');
            }

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora)) {
                throw new Exception('A hora da consulta é inválida.');
            }

            if ($duracao < 10 || $duracao > 240) {
                throw new Exception(
                    'A duração deve estar entre 10 e 240 minutos.'
                );
            }

            if (
                $dataConsulta < date('Y-m-d') ||
                (
                    $dataConsulta === date('Y-m-d') &&
                    $hora <= date('H:i')
                )
            ) {
                throw new Exception(
                    'Não é possível agendar uma consulta para uma data ou hora que já passou.'
                );
            }

            $pdo->beginTransaction();

            // Bloquear o pedido durante o processamento.
            $stmt = $pdo->prepare("
                SELECT
                    id_pedido,
                    id_paciente,
                    id_especialidade,
                    motivo,
                    estado
                FROM pedidos_consulta
                WHERE id_pedido = ?
                FOR UPDATE
            ");

            $stmt->execute([$idPedido]);
            $pedido = $stmt->fetch();

            if (!$pedido) {
                throw new Exception('Pedido não encontrado.');
            }

            if ($pedido['estado'] !== 'Pendente') {
                throw new Exception(
                    'Este pedido já foi analisado e não pode ser aprovado novamente.'
                );
            }

            // Confirmar se o paciente continua activo.
            $stmt = $pdo->prepare("
                SELECT p.id_paciente
                FROM pacientes p
                INNER JOIN utilizadores u
                    ON u.id_utilizador = p.id_utilizador
                WHERE p.id_paciente = ?
                  AND p.deleted_at IS NULL
                  AND u.deleted_at IS NULL
            ");

            $stmt->execute([(int)$pedido['id_paciente']]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    'O paciente deste pedido já não está activo.'
                );
            }

            // Confirmar se o médico está activo e pertence à especialidade pedida.
            $stmt = $pdo->prepare("
                SELECT m.id_medico
                FROM medicos m
                INNER JOIN utilizadores u
                    ON u.id_utilizador = m.id_utilizador
                WHERE m.id_medico = ?
                  AND m.id_especialidade = ?
                  AND m.deleted_at IS NULL
                  AND u.deleted_at IS NULL
            ");

            $stmt->execute([
                $idMedico,
                (int)$pedido['id_especialidade']
            ]);

            if (!$stmt->fetch()) {
                throw new Exception(
                    'O médico seleccionado não está activo ou não pertence à especialidade solicitada.'
                );
            }

            // Definir o utilizador responsável pela operação para a auditoria.
            $stmt = $pdo->prepare(
                "SET @id_utilizador_actual = ?"
            );

            $stmt->execute([utilizador_actual_id()]);

            // Utilizar o motivo apresentado pelo paciente.
            if ($motivo === '') {
                $motivo = trim((string)($pedido['motivo'] ?? ''));
            }

            if ($motivo === '') {
                $motivo = 'Consulta solicitada pelo paciente.';
            }

            // Criar a consulta.
            // Os triggers existentes validam a disponibilidade e os conflitos.
            $stmt = $pdo->prepare("
                INSERT INTO consultas (
                    id_paciente,
                    id_medico,
                    data_consulta,
                    hora,
                    duracao_minutos,
                    estado,
                    motivo
                )
                VALUES (?, ?, ?, ?, ?, 'Marcada', ?)
            ");

            $stmt->execute([
                (int)$pedido['id_paciente'],
                $idMedico,
                $dataConsulta,
                $hora,
                $duracao,
                $motivo
            ]);

            $idConsulta = (int)$pdo->lastInsertId();

            // Associar o pedido à consulta criada.
            $stmt = $pdo->prepare("
                UPDATE pedidos_consulta
                SET estado = 'Aprovado',
                    id_consulta = ?,
                    observacoes_recepcao = ?
                WHERE id_pedido = ?
                  AND estado = 'Pendente'
            ");

            $stmt->execute([
                $idConsulta,
                $observacoes !== '' ? $observacoes : null,
                $idPedido
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception(
                    'Não foi possível actualizar o estado do pedido.'
                );
            }

            $pdo->commit();

            (new NotificacaoService($pdo))->pedidoConsultaAprovado($idPedido);

            flash_set(
                'sucesso',
                'Pedido aprovado e consulta agendada com sucesso. Consulta #' . $idConsulta
            );

            redirect('recepcao/pedidos-consulta.php');
        }

        /*
        |--------------------------------------------------------------------------
        | REJEITAR PEDIDO
        |--------------------------------------------------------------------------
        */

        if ($acao === 'rejeitar') {
            $observacoes = trim(
                $_POST['observacoes_recepcao'] ?? ''
            );

            if ($observacoes === '') {
                throw new Exception(
                    'Indica o motivo da rejeição do pedido.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE pedidos_consulta
                SET estado = 'Rejeitado',
                    observacoes_recepcao = ?
                WHERE id_pedido = ?
                  AND estado = 'Pendente'
            ");

            $stmt->execute([
                $observacoes,
                $idPedido
            ]);

            if ($stmt->rowCount() === 0) {
                throw new Exception(
                    'Pedido não encontrado ou já foi analisado.'
                );
            }

            (new NotificacaoService($pdo))->pedidoConsultaRejeitado($idPedido);

            flash_set(
                'sucesso',
                'Pedido rejeitado com sucesso.'
            );

            redirect('recepcao/pedidos-consulta.php');
        }

        throw new Exception('Operação não reconhecida.');

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Erro nos pedidos de consulta: ' . $e->getMessage()
        );

        $mensagemErro = $e->getMessage();

        if (
            $e instanceof PDOException &&
            (string)($e->errorInfo[0] ?? '') === '45000'
        ) {
            $mensagemErro = (string)($e->errorInfo[2] ?? '');
        }

        if (str_contains($mensagemErro, 'fora da disponibilidade')) {
            $erro = 'O médico não está disponível no horário seleccionado. Verifica os horários de atendimento.';

        } elseif (str_contains($mensagemErro, 'Já existe uma consulta marcada')) {
            $erro = 'Este médico já possui outra consulta nesse horário.';

        } elseif (str_contains($mensagemErro, 'O paciente já tem uma consulta marcada')) {
            $erro = 'Este paciente já possui outra consulta nesse horário.';

        } else {
            $erro = $mensagemErro !== ''
                ? $mensagemErro
                : 'Não foi possível concluir a operação.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| MENSAGENS
|--------------------------------------------------------------------------
*/

if ($flash = flash_get()) {
    if ($flash['tipo'] === 'sucesso') {
        $mensagem = $flash['mensagem'];
    } else {
        $erro = $flash['mensagem'];
    }
}

/*
|--------------------------------------------------------------------------
| FILTROS
|--------------------------------------------------------------------------
*/

$filtroEstado = trim($_GET['estado'] ?? '');
$pesquisa = trim($_GET['pesquisa'] ?? '');

$estadosValidos = [
    'Pendente',
    'Aprovado',
    'Rejeitado',
    'Cancelado'
];

if (!in_array($filtroEstado, $estadosValidos, true)) {
    $filtroEstado = '';
}

/*
|--------------------------------------------------------------------------
| CARREGAR MÉDICOS ACTIVOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        m.id_medico,
        m.id_especialidade,
        u.nome AS medico,
        e.nome AS especialidade
    FROM medicos m
    INNER JOIN utilizadores u
        ON u.id_utilizador = m.id_utilizador
    INNER JOIN especialidades e
        ON e.id_especialidade = m.id_especialidade
    WHERE m.deleted_at IS NULL
      AND u.deleted_at IS NULL
    ORDER BY u.nome ASC
");

$medicos = $stmt->fetchAll();

$medicosPorEspecialidade = [];

foreach ($medicos as $medico) {
    $idEspecialidade = (int)$medico['id_especialidade'];

    $medicosPorEspecialidade[$idEspecialidade][] = $medico;
}

/*
|--------------------------------------------------------------------------
| CARREGAR PEDIDOS
|--------------------------------------------------------------------------
*/

$where = [];
$parametros = [];

if ($filtroEstado !== '') {
    $where[] = 'pc.estado = :estado';
    $parametros[':estado'] = $filtroEstado;
}

if ($pesquisa !== '') {
    $where[] = '(
        u.nome LIKE :pesquisa_paciente
        OR e.nome LIKE :pesquisa_especialidade
        OR pc.motivo LIKE :pesquisa_motivo
    )';

    $termo = '%' . $pesquisa . '%';

    $parametros[':pesquisa_paciente'] = $termo;
    $parametros[':pesquisa_especialidade'] = $termo;
    $parametros[':pesquisa_motivo'] = $termo;
}

$sqlWhere = $where
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

$pedidos = [];
$totalPendente = 0;
$totalAprovado = 0;
$totalRejeitado = 0;

try {
    $stmt = $pdo->prepare("
        SELECT
            pc.id_pedido,
            pc.id_paciente,
            pc.id_especialidade,
            pc.data_preferida,
            pc.hora_preferida,
            pc.motivo,
            pc.estado,
            pc.observacoes_recepcao,
            pc.id_consulta,
            pc.data_pedido,
            u.nome AS paciente,
            e.nome AS especialidade
        FROM pedidos_consulta pc
        INNER JOIN pacientes p
            ON p.id_paciente = pc.id_paciente
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        INNER JOIN especialidades e
            ON e.id_especialidade = pc.id_especialidade
        $sqlWhere
        ORDER BY
            CASE pc.estado
                WHEN 'Pendente' THEN 1
                WHEN 'Aprovado' THEN 2
                WHEN 'Rejeitado' THEN 3
                ELSE 4
            END,
            pc.data_pedido DESC
    ");

    $stmt->execute($parametros);
    $pedidos = $stmt->fetchAll();

    $stmtResumo = $pdo->query("
        SELECT
            COALESCE(SUM(estado = 'Pendente'), 0) AS pendentes,
            COALESCE(SUM(estado = 'Aprovado'), 0) AS aprovados,
            COALESCE(SUM(estado = 'Rejeitado'), 0) AS rejeitados
        FROM pedidos_consulta
    ");

    $resumo = $stmtResumo->fetch() ?: [];

    $totalPendente = (int)($resumo['pendentes'] ?? 0);
    $totalAprovado = (int)($resumo['aprovados'] ?? 0);
    $totalRejeitado = (int)($resumo['rejeitados'] ?? 0);

} catch (Throwable $e) {
    error_log(
        'Erro ao carregar pedidos de consulta: ' . $e->getMessage()
    );

    $erro = 'Ocorreu um erro ao carregar os pedidos de consulta.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Pedidos de Consulta</h1>

    <p>
        Análise dos pedidos enviados pelos pacientes e agendamento
        das consultas aprovadas.
    </p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert success">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <?php if ($erro !== ''): ?>
        <div class="alert error">
            <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMO -->

    <section class="recent-section">

        <h3>Resumo dos Pedidos</h3>

        <div class="form-grid">

            <div class="form-group">
                <label>Pedidos pendentes</label>
                <h2><?= e($totalPendente) ?></h2>
            </div>

            <div class="form-group">
                <label>Pedidos aprovados</label>
                <h2><?= e($totalAprovado) ?></h2>
            </div>

            <div class="form-group">
                <label>Pedidos rejeitados</label>
                <h2><?= e($totalRejeitado) ?></h2>
            </div>

        </div>

    </section>

    <!-- FILTROS -->

    <section class="recent-section">

        <h3>Consultar Pedidos</h3>

        <form method="GET" action="pedidos-consulta.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="pesquisa">Pesquisa</label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        placeholder="Paciente, especialidade ou motivo..."
                        value="<?= e($pesquisa) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="estado">Estado</label>

                    <select name="estado" id="estado">

                        <option value="">Todos os estados</option>

                        <?php foreach ($estadosValidos as $estado): ?>
                            <option
                                value="<?= e($estado) ?>"
                                <?= $filtroEstado === $estado ? 'selected' : '' ?>
                            >
                                <?= e($estado) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    Aplicar filtros
                </button>

                <a
                    href="pedidos-consulta.php"
                    class="btn-secondary"
                >
                    Limpar filtros
                </a>

            </div>

        </form>

    </section>

    <!-- LISTAGEM -->

    <section class="recent-section">

        <h3>Pedidos Registados</h3>

        <?php if (empty($pedidos)): ?>

            <div class="alert">
                Não existem pedidos de consulta para apresentar.
            </div>

        <?php else: ?>

            <?php foreach ($pedidos as $pedido): ?>

                <?php
                $idEspecialidade = (int)$pedido['id_especialidade'];

                $medicosDisponiveis =
                    $medicosPorEspecialidade[$idEspecialidade] ?? [];

                $podeAnalisar = $pedido['estado'] === 'Pendente';

                $classeEstado = match ($pedido['estado']) {
                    'Pendente' => 'status-pending',
                    'Aprovado' => 'status-active',
                    'Rejeitado' => 'status-inactive',
                    'Cancelado' => 'status-inactive',
                    default => ''
                };
                ?>

                <div class="recent-section">

                    <div class="form-grid">

                        <div class="form-group">
                            <label>Número do pedido</label>
                            <strong>
                                #<?= (int)$pedido['id_pedido'] ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Paciente</label>
                            <strong>
                                <?= e($pedido['paciente']) ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Especialidade solicitada</label>
                            <strong>
                                <?= e($pedido['especialidade']) ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Data preferida</label>
                            <strong>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($pedido['data_preferida'])
                                )) ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Hora preferida</label>
                            <strong>
                                <?= $pedido['hora_preferida']
                                    ? e(substr($pedido['hora_preferida'], 0, 5))
                                    : 'Não indicada' ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Data do pedido</label>
                            <strong>
                                <?= e(date(
                                    'd/m/Y H:i',
                                    strtotime($pedido['data_pedido'])
                                )) ?>
                            </strong>
                        </div>

                        <div class="form-group">
                            <label>Estado</label>
                            <span class="<?= e($classeEstado) ?>">
                                <?= e($pedido['estado']) ?>
                            </span>
                        </div>

                        <div class="form-group">
                            <label>Motivo apresentado</label>
                            <p>
                                <?= nl2br(e(
                                    $pedido['motivo'] ?: 'Não indicado.'
                                )) ?>
                            </p>
                        </div>

                    </div>

                    <?php if ($pedido['estado'] === 'Aprovado' && $pedido['id_consulta']): ?>

                        <div class="alert success">
                            Este pedido originou a consulta
                            <strong>
                                #<?= (int)$pedido['id_consulta'] ?>
                            </strong>.

                            <a href="detalhes_consulta.php?id=<?= (int)$pedido['id_consulta'] ?>">
                                Ver consulta
                            </a>
                        </div>

                    <?php endif; ?>

                    <?php if ($pedido['observacoes_recepcao']): ?>

                        <div class="form-group">
                            <label>Observações da recepção</label>
                            <p>
                                <?= nl2br(e($pedido['observacoes_recepcao'])) ?>
                            </p>
                        </div>

                    <?php endif; ?>

                    <?php if ($podeAnalisar): ?>

                        <hr>

                        <?php if (empty($medicosDisponiveis)): ?>

                            <div class="alert error">
                                Não existem médicos activos nesta especialidade.
                                Não é possível aprovar este pedido neste momento.
                            </div>

                        <?php else: ?>

                            <!-- FORMULÁRIO DE APROVAÇÃO -->

                            <h4>Aprovar e Agendar Consulta</h4>

                            <form
                                method="POST"
                                action="pedidos-consulta.php"
                            >

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="acao"
                                    value="aprovar"
                                >

                                <input
                                    type="hidden"
                                    name="id_pedido"
                                    value="<?= (int)$pedido['id_pedido'] ?>"
                                >

                                <div class="form-grid">

                                    <div class="form-group">

                                        <label>Médico *</label>

                                        <select
                                            name="id_medico"
                                            required
                                        >

                                            <option value="">
                                                Seleccionar médico
                                            </option>

                                            <?php foreach ($medicosDisponiveis as $medico): ?>

                                                <option
                                                    value="<?= (int)$medico['id_medico'] ?>"
                                                >
                                                    <?= e($medico['medico']) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                    </div>

                                    <div class="form-group">

                                        <label>Data da consulta *</label>

                                        <input
                                            type="date"
                                            name="data_consulta"
                                            min="<?= e(date('Y-m-d')) ?>"
                                            value="<?= e($pedido['data_preferida']) ?>"
                                            required
                                        >

                                    </div>

                                    <div class="form-group">

                                        <label>Hora da consulta *</label>

                                        <input
                                            type="time"
                                            name="hora"
                                            value="<?= $pedido['hora_preferida']
                                                ? e(substr($pedido['hora_preferida'], 0, 5))
                                                : '' ?>"
                                            required
                                        >

                                    </div>

                                    <div class="form-group">

                                        <label>Duração (minutos) *</label>

                                        <input
                                            type="number"
                                            name="duracao_minutos"
                                            min="10"
                                            max="240"
                                            value="<?= e($duracaoPadrao) ?>"
                                            required
                                        >

                                    </div>

                                    <div class="form-group">

                                        <label>Motivo da consulta *</label>

                                        <textarea
                                            name="motivo"
                                            rows="3"
                                            required
                                        ><?= e($pedido['motivo'] ?? '') ?></textarea>

                                    </div>

                                    <div class="form-group">

                                        <label>Observações da recepção</label>

                                        <textarea
                                            name="observacoes_recepcao"
                                            rows="3"
                                        ></textarea>

                                    </div>

                                </div>

                                <div class="form-actions">

                                    <button
                                        type="submit"
                                        class="btn-primary"
                                        onclick="return confirm('Confirmas a aprovação e o agendamento desta consulta?');"
                                    >
                                        Aprovar e Agendar
                                    </button>

                                </div>

                            </form>

                            <hr>

                        <?php endif; ?>

                        <!-- FORMULÁRIO DE REJEIÇÃO -->

                        <h4>Rejeitar Pedido</h4>

                        <form
                            method="POST"
                            action="pedidos-consulta.php"
                            onsubmit="return confirm('Tens a certeza de que desejas rejeitar este pedido?');"
                        >

                            <?= csrf_field() ?>

                            <input
                                type="hidden"
                                name="acao"
                                value="rejeitar"
                            >

                            <input
                                type="hidden"
                                name="id_pedido"
                                value="<?= (int)$pedido['id_pedido'] ?>"
                            >

                            <div class="form-group">

                                <label>Motivo da rejeição *</label>

                                <textarea
                                    name="observacoes_recepcao"
                                    rows="2"
                                    required
                                    placeholder="Indica o motivo da rejeição..."
                                ></textarea>

                            </div>

                            <div class="form-actions">

                                <button
                                    type="submit"
                                    class="btn-delete"
                                >
                                    Rejeitar Pedido
                                </button>

                            </div>

                        </form>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
