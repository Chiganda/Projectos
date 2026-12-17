<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Apenas administrador e recepcionista podem gerir consultas.
require_role([PERFIL_ADMIN, PERFIL_RECEPCIONISTA]);

$ehAdmin = perfil_actual() === PERFIL_ADMIN;

// Duração padrão vinda das configurações (entre 10 e 240 minutos).
$duracaoPadrao = max(10, min(240, (int) config('duracao_consulta', '30')));

$mensagem = '';
$erro = '';
$consultaEditar = null;
$formulario = [];

/*
|--------------------------------------------------------------------------
| PROCESSAMENTO DOS FORMULÁRIOS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_validate();

        $acao = $_POST['acao'] ?? '';

        // AGENDAR OU REMARCAR CONSULTA
        if ($acao === 'guardar') {
            $idConsulta = (int)($_POST['id_consulta'] ?? 0);
            $idPaciente = (int)($_POST['id_paciente'] ?? 0);
            $idMedico = (int)($_POST['id_medico'] ?? 0);
            $dataConsulta = trim($_POST['data_consulta'] ?? '');
            $hora = trim($_POST['hora'] ?? '');
            $duracao = (int)($_POST['duracao_minutos'] ?? $duracaoPadrao);
            $motivo = trim($_POST['motivo'] ?? '');

            if (
                $idPaciente <= 0 ||
                $idMedico <= 0 ||
                $dataConsulta === '' ||
                $hora === '' ||
                $motivo === ''
            ) {
                throw new Exception('Preenche todos os campos obrigatórios.');
            }

            if ($duracao < 10 || $duracao > 240) {
                throw new Exception('A duração deve estar entre 10 e 240 minutos.');
            }

            if (!validar_data($dataConsulta)) {
    throw new Exception('A data da consulta é inválida.');
}

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora)) {
    throw new Exception('A hora da consulta é inválida.');
}

// Não permitir marcar ou remarcar para uma data/hora que já passou.
$hojeData = date('Y-m-d');

if (
    $dataConsulta < $hojeData
    || ($dataConsulta === $hojeData && $hora <= date('H:i'))
) {
    throw new Exception('Não é possível agendar uma consulta para uma data ou hora que já passou.');
}

            // Confirmar se o paciente está activo.
            $stmt = $pdo->prepare(
                "SELECT p.id_paciente
                 FROM pacientes p
                 INNER JOIN utilizadores u
                    ON u.id_utilizador = p.id_utilizador
                 WHERE p.id_paciente = ?
                   AND p.deleted_at IS NULL
                   AND u.deleted_at IS NULL"
            );

            $stmt->execute([$idPaciente]);

            if (!$stmt->fetch()) {
                throw new Exception('O paciente seleccionado não está activo.');
            }

            // Confirmar se o médico está activo.
            $stmt = $pdo->prepare(
                "SELECT id_medico
                 FROM medicos
                 WHERE id_medico = ?
                   AND deleted_at IS NULL"
            );

            $stmt->execute([$idMedico]);

            if (!$stmt->fetch()) {
                throw new Exception('O médico seleccionado não está activo.');
            }

            if ($idConsulta === 0) {
                // NOVA CONSULTA.
                $stmt = $pdo->prepare(
                    "INSERT INTO consultas
                    (
                        id_paciente,
                        id_medico,
                        data_consulta,
                        hora,
                        duracao_minutos,
                        estado,
                        motivo
                    )
                    VALUES (?, ?, ?, ?, ?, 'Marcada', ?)"
                );

                $stmt->execute([
                    $idPaciente,
                    $idMedico,
                    $dataConsulta,
                    $hora,
                    $duracao,
                    $motivo
                ]);

                (new NotificacaoService($pdo))->consultaMarcada((int) $pdo->lastInsertId());

                $mensagem = 'Consulta agendada com sucesso.';

            } else {
                // CONFIRMAR SE A CONSULTA PODE SER REMARCADA.
                $stmt = $pdo->prepare(
                    "SELECT id_consulta, estado
                     FROM consultas
                     WHERE id_consulta = ?"
                );

                $stmt->execute([$idConsulta]);
                $existente = $stmt->fetch();

                if (!$existente) {
                    throw new Exception('Consulta não encontrada.');
                }

                if (!in_array($existente['estado'], ['Marcada', 'Remarcada'], true)) {
                    throw new Exception('Esta consulta não pode ser remarcada.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE consultas
                     SET id_paciente = ?,
                         id_medico = ?,
                         data_consulta = ?,
                         hora = ?,
                         duracao_minutos = ?,
                         estado = 'Remarcada',
                         motivo = ?
                     WHERE id_consulta = ?"
                );

                $stmt->execute([
    $idPaciente,
    $idMedico,
    $dataConsulta,
    $hora,
    $duracao,
    $motivo,
    $idConsulta
]);

                (new NotificacaoService($pdo))->consultaRemarcada($idConsulta);

                $mensagem = 'Consulta remarcada com sucesso.';
            }

            flash_set('sucesso', $mensagem);
redirect('admin/consultas.php');
        }

        // CANCELAR OU CONCLUIR CONSULTA.
        if (in_array($acao, ['cancelar', 'concluir'], true)) {
            $idConsulta = (int)($_POST['id_consulta'] ?? 0);

            if ($idConsulta <= 0) {
    throw new Exception('Consulta inválida.');
}

// A conclusão é um acto clínico: não fica disponível à recepção.
if ($acao === 'concluir' && !$ehAdmin) {
    throw new Exception('Apenas o administrador ou o médico responsável pode concluir uma consulta.');
}

            $novoEstado = $acao === 'cancelar'
                ? 'Cancelada'
                : 'Concluída';

            $sqlEstado = "UPDATE consultas
              SET estado = ?
              WHERE id_consulta = ?
                AND estado IN ('Marcada', 'Remarcada')";
$paramsEstado = [$novoEstado, $idConsulta];

// Só se conclui uma consulta que já ocorreu.
if ($acao === 'concluir') {
    $sqlEstado .= ' AND data_consulta <= ?';
    $paramsEstado[] = date('Y-m-d');
}

$stmt = $pdo->prepare($sqlEstado);
$stmt->execute($paramsEstado);

if ($stmt->rowCount() === 0) {
    throw new Exception(
        $acao === 'concluir'
            ? 'Consulta não encontrada, já encerrada ou ainda não realizada.'
            : 'Consulta não encontrada ou já não permite esta operação.'
    );
}

            $mensagem = $acao === 'cancelar'
                ? 'Consulta cancelada com sucesso.'
                : 'Consulta marcada como concluída com sucesso.';

            if ($acao === 'cancelar') {
                (new NotificacaoService($pdo))->consultaCancelada($idConsulta);
            }

            flash_set('sucesso', $mensagem);
redirect('admin/consultas.php');
        }

    } catch (Throwable $e) {
        error_log('Erro na gestão de consultas: ' . $e->getMessage());

        // Preservar os dados preenchidos em caso de erro.
        $formulario = $_POST;

        if ($e instanceof PDOException) {
    $sqlState = (string) ($e->errorInfo[0] ?? '');
    // 45000 = regra de negócio lançada por trigger (mensagem escrita por nós).
    $mensagemErro = $sqlState === '45000'
        ? (string) ($e->errorInfo[2] ?? '')
        : '';
} else {
    $mensagemErro = $e->getMessage();
}

        if (str_contains($mensagemErro, 'fora da disponibilidade')) {
            $erro = 'O médico não está disponível no horário seleccionado.';

        } elseif (str_contains($mensagemErro, 'Já existe uma consulta marcada para este médico')) {
            $erro = 'Este médico já possui uma consulta agendada nesse horário.';

        } elseif (str_contains($mensagemErro, 'O paciente já tem uma consulta marcada')) {
            $erro = 'Este paciente já possui outra consulta nesse horário.';

        } elseif ($mensagemErro !== '') {
    $erro = $mensagemErro;
} else {
    $erro = 'Não foi possível concluir a operação. Tente novamente.';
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
| CARREGAR PACIENTES ACTIVOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query(
    "SELECT
        p.id_paciente,
        u.nome,
        p.bi
     FROM pacientes p
     INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
     WHERE p.deleted_at IS NULL
       AND u.deleted_at IS NULL
     ORDER BY u.nome ASC"
);

$pacientes = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| CARREGAR MÉDICOS ACTIVOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query(
    "SELECT
        m.id_medico,
        u.nome,
        COALESCE(e.nome, 'Sem especialidade') AS especialidade
     FROM medicos m
     INNER JOIN utilizadores u
        ON u.id_utilizador = m.id_utilizador
     LEFT JOIN especialidades e
    ON e.id_especialidade = m.id_especialidade
     WHERE m.deleted_at IS NULL
       AND u.deleted_at IS NULL
     ORDER BY u.nome ASC"
);

$medicos = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| CARREGAR CONSULTA PARA EDIÇÃO
|--------------------------------------------------------------------------
*/

if (isset($_GET['editar'])) {
    $idEditar = (int)$_GET['editar'];

    $stmt = $pdo->prepare(
        "SELECT *
         FROM consultas
         WHERE id_consulta = ?
           AND estado IN ('Marcada', 'Remarcada')"
    );

    $stmt->execute([$idEditar]);
    $consultaEditar = $stmt->fetch();

    if (!$consultaEditar) {
        $erro = 'Consulta não encontrada ou não pode ser editada.';
    }
}

/*
|--------------------------------------------------------------------------
| FILTROS DA LISTAGEM
|--------------------------------------------------------------------------
*/

$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroPaciente = (int)($_GET['paciente'] ?? 0);
$filtroMedico = (int)($_GET['medico'] ?? 0);
$filtroEstado = trim($_GET['estado'] ?? '');

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$estadosValidos = ['Marcada', 'Remarcada', 'Concluída', 'Cancelada'];

if (!in_array($filtroEstado, $estadosValidos, true)) {
    $filtroEstado = '';
}

// Validar datas dos filtros.
if (!validar_data($dataInicio)) {
    $erro = 'Uma das datas utilizadas nos filtros é inválida.';
    $dataInicio = '';
}

if (!validar_data($dataFim)) {
    $erro = 'Uma das datas utilizadas nos filtros é inválida.';
    $dataFim = '';
}

if ($dataInicio !== '' && $dataFim !== '' && $dataInicio > $dataFim) {
    $erro = 'A data inicial não pode ser posterior à data final.';
    $dataInicio = '';
    $dataFim = '';
}

/*
|--------------------------------------------------------------------------
| CONSTRUIR CONSULTA SQL COM FILTROS
|--------------------------------------------------------------------------
*/

$sql = "SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.hora_fim,
            c.duracao_minutos,
            c.estado,
            c.motivo,
            c.id_paciente,
            c.id_medico,
            up.nome AS paciente,
            um.nome AS medico,
            COALESCE(e.nome, 'Sem especialidade') AS especialidade
        FROM consultas c
        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador
        INNER JOIN medicos m
            ON m.id_medico = c.id_medico
        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador
        LEFT JOIN especialidades e
    ON e.id_especialidade = m.id_especialidade
        WHERE 1 = 1";

$parametros = [];

// Pesquisa geral.
if ($pesquisa !== '') {
    $sql .= " AND (
        up.nome LIKE :pesquisa_paciente
        OR um.nome LIKE :pesquisa_medico
        OR e.nome LIKE :pesquisa_especialidade
        OR c.motivo LIKE :pesquisa_motivo
        OR c.estado LIKE :pesquisa_estado
    )";

    $termo = '%' . $pesquisa . '%';

    $parametros['pesquisa_paciente'] = $termo;
    $parametros['pesquisa_medico'] = $termo;
    $parametros['pesquisa_especialidade'] = $termo;
    $parametros['pesquisa_motivo'] = $termo;
    $parametros['pesquisa_estado'] = $termo;
}

// Filtro por paciente.
if ($filtroPaciente > 0) {
    $sql .= " AND c.id_paciente = :filtro_paciente";
    $parametros['filtro_paciente'] = $filtroPaciente;
}

// Filtro por médico.
if ($filtroMedico > 0) {
    $sql .= " AND c.id_medico = :filtro_medico";
    $parametros['filtro_medico'] = $filtroMedico;
}

// Filtro por estado.
if ($filtroEstado !== '') {
    $sql .= " AND c.estado = :filtro_estado";
    $parametros['filtro_estado'] = $filtroEstado;
}

// Data inicial.
if ($dataInicio !== '') {
    $sql .= " AND c.data_consulta >= :data_inicio";
    $parametros['data_inicio'] = $dataInicio;
}

// Data final.
if ($dataFim !== '') {
    $sql .= " AND c.data_consulta <= :data_fim";
    $parametros['data_fim'] = $dataFim;
}

$sql .= " ORDER BY c.data_consulta DESC, c.hora DESC LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$consultas = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| TOTALIZADORES DA LISTAGEM
|--------------------------------------------------------------------------
*/

$totalConsultas = count($consultas);
$totalMarcadas = 0;
$totalConcluidas = 0;
$totalCanceladas = 0;

foreach ($consultas as $consulta) {
    if (in_array($consulta['estado'], ['Marcada', 'Remarcada'], true)) {
        $totalMarcadas++;
    } elseif ($consulta['estado'] === 'Concluída') {
        $totalConcluidas++;
    } elseif ($consulta['estado'] === 'Cancelada') {
        $totalCanceladas++;
    }
}

$pageTitle = 'Gestão de Consultas';

require_once __DIR__ . '/../includes/header.php';

// Valores do formulário: dados submetidos têm prioridade sobre os dados da edição.
$valorPaciente = $formulario['id_paciente']
    ?? $consultaEditar['id_paciente']
    ?? '';

$valorMedico = $formulario['id_medico']
    ?? $consultaEditar['id_medico']
    ?? '';

$valorData = $formulario['data_consulta']
    ?? $consultaEditar['data_consulta']
    ?? '';

$valorHora = $formulario['hora']
    ?? (isset($consultaEditar['hora']) ? substr($consultaEditar['hora'], 0, 5) : '');

$valorDuracao = $formulario['duracao_minutos']
    ?? $consultaEditar['duracao_minutos']
    ?? $duracaoPadrao;

$valorMotivo = $formulario['motivo']
    ?? $consultaEditar['motivo']
    ?? '';

?>

<main class="dashboard-content">

    <h1>Gestão de Consultas</h1>

    <p>Agendamento e acompanhamento das consultas médicas.</p>

    <?php if ($mensagem): ?>
        <div class="alert success"><?= e($mensagem) ?></div>
    <?php endif; ?>

    <?php if ($erro): ?>
        <div class="alert error"><?= e($erro) ?></div>
    <?php endif; ?>

    <?php if (empty($pacientes) || empty($medicos)): ?>
        <div class="alert error">
            Para agendar consultas, é necessário ter pelo menos um paciente
            e um médico activos no sistema.
        </div>
    <?php endif; ?>

    <!-- FORMULÁRIO DE AGENDAMENTO -->

    <section class="recent-section">

        <h3>
            <?= $consultaEditar ? 'Remarcar Consulta' : 'Agendar Nova Consulta' ?>
        </h3>

        <form method="POST" action="consultas.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id_consulta"
                value="<?= e($formulario['id_consulta'] ?? $consultaEditar['id_consulta'] ?? 0) ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label>Paciente *</label>

                    <select name="id_paciente" required>
                        <option value="">Seleccionar paciente</option>

                        <?php foreach ($pacientes as $paciente): ?>
                            <option
                                value="<?= e($paciente['id_paciente']) ?>"
                                <?= (string)$valorPaciente === (string)$paciente['id_paciente'] ? 'selected' : '' ?>
                            >
                                <?= e($paciente['nome']) ?>
                                <?= $paciente['bi'] ? ' - ' . e($paciente['bi']) : '' ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Médico *</label>

                    <select name="id_medico" required>
                        <option value="">Seleccionar médico</option>

                        <?php foreach ($medicos as $medico): ?>
                            <option
                                value="<?= e($medico['id_medico']) ?>"
                                <?= (string)$valorMedico === (string)$medico['id_medico'] ? 'selected' : '' ?>
                            >
                                <?= e($medico['nome']) ?>
                                - <?= e($medico['especialidade']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Data da consulta *</label>

                    <input
                        type="date"
                        name="data_consulta"
                        required
                        value="<?= e($valorData) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Hora da consulta *</label>

                    <input
                        type="time"
                        name="hora"
                        required
                        value="<?= e($valorHora) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Duração (minutos) *</label>

                    <input
                        type="number"
                        name="duracao_minutos"
                        min="10"
                        max="240"
                        required
                        value="<?= e($valorDuracao) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Motivo da consulta *</label>

                    <textarea
                        name="motivo"
                        rows="3"
                        required
                    ><?= e($valorMotivo) ?></textarea>
                </div>

            </div>

            <div class="form-actions">

                <button
                    type="submit"
                    class="btn-primary"
                    <?= (empty($pacientes) || empty($medicos)) ? 'disabled' : '' ?>
                >
                    <?= $consultaEditar ? 'Guardar Remarcação' : 'Agendar Consulta' ?>
                </button>

                <?php if ($consultaEditar): ?>
                    <a href="consultas.php" class="btn-secondary">
                        Cancelar edição
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- RESUMO DAS CONSULTAS -->

    <section class="recent-section">

        <h3>Resumo das Consultas</h3>

        <div class="form-grid">

            <div class="form-group">
                <label>Total encontrado</label>
                <h2><?= e($totalConsultas) ?></h2>
            </div>

            <div class="form-group">
                <label>Marcadas / Remarcadas</label>
                <h2><?= e($totalMarcadas) ?></h2>
            </div>

            <div class="form-group">
                <label>Concluídas</label>
                <h2><?= e($totalConcluidas) ?></h2>
            </div>

            <div class="form-group">
                <label>Canceladas</label>
                <h2><?= e($totalCanceladas) ?></h2>
            </div>

        </div>

    </section>

    <!-- LISTA DE CONSULTAS E FILTROS -->

    <section class="recent-section">

        <h3>Consultas Registadas</h3>

        <form method="GET" action="consultas.php">

            <div class="form-grid">

                <div class="form-group">
                    <label>Pesquisa geral</label>

                    <input
                        type="text"
                        name="pesquisa"
                        placeholder="Paciente, médico, especialidade ou motivo..."
                        value="<?= e($pesquisa) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Paciente</label>

                    <select name="paciente">
                        <option value="0">Todos os pacientes</option>

                        <?php foreach ($pacientes as $paciente): ?>
                            <option
                                value="<?= e($paciente['id_paciente']) ?>"
                                <?= $filtroPaciente === (int)$paciente['id_paciente'] ? 'selected' : '' ?>
                            >
                                <?= e($paciente['nome']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Médico</label>

                    <select name="medico">
                        <option value="0">Todos os médicos</option>

                        <?php foreach ($medicos as $medico): ?>
                            <option
                                value="<?= e($medico['id_medico']) ?>"
                                <?= $filtroMedico === (int)$medico['id_medico'] ? 'selected' : '' ?>
                            >
                                <?= e($medico['nome']) ?>
                                - <?= e($medico['especialidade']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Estado</label>

                    <select name="estado">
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

                <div class="form-group">
                    <label>Data inicial</label>

                    <input
                        type="date"
                        name="data_inicio"
                        value="<?= e($dataInicio) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Data final</label>

                    <input
                        type="date"
                        name="data_fim"
                        value="<?= e($dataFim) ?>"
                    >
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    Aplicar filtros
                </button>

                <a href="consultas.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Paciente</th>
                        <th>Médico</th>
                        <th>Especialidade</th>
                        <th>Data</th>
                        <th>Hora</th>
                        <th>Duração</th>
                        <th>Estado</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($consultas)): ?>

                        <tr>
                            <td colspan="9">
                                Nenhuma consulta encontrada com os critérios seleccionados.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($consultas as $consulta): ?>

                            <tr>

                                <td><?= e($consulta['id_consulta']) ?></td>

                                <td><?= e($consulta['paciente']) ?></td>

                                <td><?= e($consulta['medico']) ?></td>

                                <td><?= e($consulta['especialidade']) ?></td>

                                <td>
                                    <?= e(date('d/m/Y', strtotime($consulta['data_consulta']))) ?>
                                </td>

                                <td><?= e(substr($consulta['hora'], 0, 5)) ?></td>

                                <td><?= e($consulta['duracao_minutos']) ?> min</td>

                                <td>
                                    <?php
                                    $classeEstado = match ($consulta['estado']) {
                                        'Marcada' => 'status-active',
                                        'Remarcada' => 'status-pending',
                                        'Concluída' => 'status-completed',
                                        'Cancelada' => 'status-inactive',
                                        default => ''
                                    };
                                    ?>

                                    <span class="<?= e($classeEstado) ?>">
                                        <?= e($consulta['estado']) ?>
                                    </span>
                                </td>

                                <td class="actions-cell">

                                    <?php if (in_array($consulta['estado'], ['Marcada', 'Remarcada'], true)): ?>

                                        <a
                                            href="consultas.php?editar=<?= e($consulta['id_consulta']) ?>"
                                            class="btn-edit"
                                        >
                                            Remarcar
                                        </a>

                                        <form
                                            method="POST"
                                            action="consultas.php"
                                            onsubmit="return confirm('Desejas cancelar esta consulta?');"
                                        >

                                            <?= csrf_field() ?>

                                            <input type="hidden" name="acao" value="cancelar">

                                            <input
                                                type="hidden"
                                                name="id_consulta"
                                                value="<?= e($consulta['id_consulta']) ?>"
                                            >

                                            <button type="submit" class="btn-delete">
                                                Cancelar
                                            </button>

                                        </form>

                                        <?php if ($ehAdmin): ?>
<form
                                            method="POST"
                                            action="consultas.php"
                                            onsubmit="return confirm('Confirmas que esta consulta foi concluída?');"
                                        >

                                            <?= csrf_field() ?>

                                            <input type="hidden" name="acao" value="concluir">

                                            <input
                                                type="hidden"
                                                name="id_consulta"
                                                value="<?= e($consulta['id_consulta']) ?>"
                                            >

                                            <button type="submit" class="btn-primary">
                                                Concluir
                                            </button>

                                        </form>
<?php endif; ?>

                                    <?php else: ?>

                                        <span>Sem acções</span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

        <?php if ($totalConsultas >= 500): ?>
            <p><small>São apresentadas as 500 consultas mais recentes. Utilize os filtros para refinar.</small></p>
        <?php endif; ?>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
