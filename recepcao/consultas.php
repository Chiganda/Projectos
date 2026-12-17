<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

// Garante que as comparações de data/hora usam o fuso de Maputo.
date_default_timezone_set('Africa/Maputo');

$pageTitle = 'Gestão de Consultas';
$menuActivo = 'recepcao/consultas.php';

$mensagem = '';
$erro = '';
$consultaEditar = null;
$formulario = [];

$estados = ['Marcada', 'Remarcada', 'Cancelada', 'Concluída'];

$duracaoPadrao = max(
    10,
    min(240, (int) config('duracao_consulta', '30'))
);

function recepcao_data_valida(string $data): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return false;
    }

    [$ano, $mes, $dia] = array_map('intval', explode('-', $data));

    return checkdate($mes, $dia, $ano);
}

/**
 * Escapa os caracteres especiais do LIKE (% e _) introduzidos pelo utilizador.
 */
function recepcao_escapar_like(string $texto): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
}

/*
|--------------------------------------------------------------------------
| PROCESSAMENTO DOS FORMULÁRIOS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = '';

    try {
        csrf_validate();

        $acao = $_POST['acao'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | AGENDAR OU REMARCAR
        |--------------------------------------------------------------------------
        */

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

            if (!recepcao_data_valida($dataConsulta)) {
                throw new Exception('A data da consulta é inválida.');
            }

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hora)) {
                throw new Exception('A hora da consulta é inválida.');
            }

            if ($duracao < 10 || $duracao > 240) {
                throw new Exception('A duração deve estar entre 10 e 240 minutos.');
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

            // Confirmar se o paciente está activo.
            $stmt = $pdo->prepare("
                SELECT p.id_paciente
                FROM pacientes p
                INNER JOIN utilizadores u
                    ON u.id_utilizador = p.id_utilizador
                WHERE p.id_paciente = ?
                  AND p.deleted_at IS NULL
                  AND u.deleted_at IS NULL
            ");

            $stmt->execute([$idPaciente]);

            if (!$stmt->fetch()) {
                throw new Exception('O paciente seleccionado não está activo.');
            }

            // Confirmar se o médico está activo.
            $stmt = $pdo->prepare("
                SELECT m.id_medico
                FROM medicos m
                INNER JOIN utilizadores u
                    ON u.id_utilizador = m.id_utilizador
                WHERE m.id_medico = ?
                  AND m.deleted_at IS NULL
                  AND u.deleted_at IS NULL
            ");

            $stmt->execute([$idMedico]);

            if (!$stmt->fetch()) {
                throw new Exception('O médico seleccionado não está activo.');
            }

            // Definir o utilizador responsável pela operação para a auditoria.
            $stmt = $pdo->prepare(
                "SET @id_utilizador_actual = ?"
            );
            $stmt->execute([utilizador_actual_id()]);

            if ($idConsulta === 0) {

                // Nova consulta.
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
                    $idPaciente,
                    $idMedico,
                    $dataConsulta,
                    $hora,
                    $duracao,
                    $motivo
                ]);

                (new NotificacaoService($pdo))->consultaMarcada((int) $pdo->lastInsertId());

                flash_set('sucesso', 'Consulta agendada com sucesso.');

            } else {

                // Confirmar se a consulta existe e pode ser remarcada.
                $stmt = $pdo->prepare("
                    SELECT id_consulta, estado
                    FROM consultas
                    WHERE id_consulta = ?
                ");

                $stmt->execute([$idConsulta]);
                $existente = $stmt->fetch();

                if (!$existente) {
                    throw new Exception('Consulta não encontrada.');
                }

                if (!in_array(
                    $existente['estado'],
                    ['Marcada', 'Remarcada'],
                    true
                )) {
                    throw new Exception('Esta consulta não pode ser remarcada.');
                }

                $stmt = $pdo->prepare("
                    UPDATE consultas
                    SET id_paciente = ?,
                        id_medico = ?,
                        data_consulta = ?,
                        hora = ?,
                        duracao_minutos = ?,
                        estado = 'Remarcada',
                        motivo = ?
                    WHERE id_consulta = ?
                ");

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

                flash_set('sucesso', 'Consulta remarcada com sucesso.');
            }

            redirect('recepcao/consultas.php');
        }

        /*
        |--------------------------------------------------------------------------
        | CANCELAR CONSULTA
        |--------------------------------------------------------------------------
        */

        if ($acao === 'cancelar') {
            $idConsulta = (int)($_POST['id_consulta'] ?? 0);

            if ($idConsulta <= 0) {
                throw new Exception('Consulta inválida.');
            }

            $stmt = $pdo->prepare(
                "SET @id_utilizador_actual = ?"
            );
            $stmt->execute([utilizador_actual_id()]);

            $stmt = $pdo->prepare("
                UPDATE consultas
                SET estado = 'Cancelada'
                WHERE id_consulta = ?
                  AND estado IN ('Marcada', 'Remarcada')
            ");

            $stmt->execute([$idConsulta]);

            if ($stmt->rowCount() === 0) {
                throw new Exception(
                    'Consulta não encontrada ou já não permite cancelamento.'
                );
            }

            (new NotificacaoService($pdo))->consultaCancelada($idConsulta);

            flash_set('sucesso', 'Consulta cancelada com sucesso.');
            redirect('recepcao/consultas.php');
        }

        throw new Exception('Operação não reconhecida.');

    } catch (Throwable $e) {
        error_log(
            'Erro na gestão de consultas da recepção: ' .
            $e->getMessage()
        );

        // Só preservar os dados do formulário quando a falha foi ao guardar.
        if ($acao === 'guardar') {
            $formulario = $_POST;
        }

        if ($e instanceof PDOException) {
            $sqlState = (string)($e->errorInfo[0] ?? '');

            if ($sqlState === '45000') {
                $mensagemErro = (string)($e->errorInfo[2] ?? '');
            } else {
                $mensagemErro = '';
            }
        } else {
            $mensagemErro = $e->getMessage();
        }

        if (str_contains($mensagemErro, 'fora da disponibilidade')) {
            $erro = 'O médico não está disponível no horário seleccionado. Verifica os horários de atendimento.';

        } elseif (str_contains($mensagemErro, 'Já existe uma consulta marcada')) {
            $erro = 'Este médico já possui outra consulta nesse horário.';

        } elseif (str_contains($mensagemErro, 'O paciente já tem uma consulta marcada')) {
            $erro = 'Este paciente já possui outra consulta nesse horário.';

        } elseif ($mensagemErro !== '') {
            $erro = $mensagemErro;

        } else {
            $erro = 'Não foi possível concluir a operação. Verifica os dados e tenta novamente.';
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

$stmt = $pdo->query("
    SELECT
        p.id_paciente,
        u.nome,
        p.bi
    FROM pacientes p
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE p.deleted_at IS NULL
      AND u.deleted_at IS NULL
    ORDER BY u.nome ASC
");

$pacientes = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| CARREGAR MÉDICOS ACTIVOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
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
    ORDER BY u.nome ASC
");

$medicos = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| CARREGAR CONSULTA PARA REMARCAÇÃO
|--------------------------------------------------------------------------
*/

if (isset($_GET['editar'])) {
    $idEditar = (int)$_GET['editar'];

    $stmt = $pdo->prepare("
        SELECT *
        FROM consultas
        WHERE id_consulta = ?
          AND estado IN ('Marcada', 'Remarcada')
    ");

    $stmt->execute([$idEditar]);
    $consultaEditar = $stmt->fetch();

    if (!$consultaEditar) {
        $erro = 'Consulta não encontrada ou não pode ser remarcada.';
    } else {
        // Avisar se o paciente ou o médico entretanto deixaram de estar activos.
        $idsPacientesActivos = array_map('intval', array_column($pacientes, 'id_paciente'));
        $idsMedicosActivos = array_map('intval', array_column($medicos, 'id_medico'));

        if (!in_array((int)$consultaEditar['id_paciente'], $idsPacientesActivos, true)) {
            $erro = 'O paciente desta consulta já não está activo. Selecciona outro paciente para remarcar.';
        } elseif (!in_array((int)$consultaEditar['id_medico'], $idsMedicosActivos, true)) {
            $erro = 'O médico desta consulta já não está activo. Selecciona outro médico para remarcar.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| FILTROS
|--------------------------------------------------------------------------
*/

$pesquisa = trim($_GET['pesquisa'] ?? '');
$filtroPaciente = (int)($_GET['paciente'] ?? 0);
$filtroMedico = (int)($_GET['medico'] ?? 0);
$filtroEstado = trim($_GET['estado'] ?? '');

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$estadosValidos = [
    'Marcada',
    'Remarcada',
    'Concluída',
    'Cancelada'
];

if (!in_array($filtroEstado, $estadosValidos, true)) {
    $filtroEstado = '';
}

if ($dataInicio !== '' && !recepcao_data_valida($dataInicio)) {
    $erro = 'A data inicial dos filtros é inválida.';
    $dataInicio = '';
}

if ($dataFim !== '' && !recepcao_data_valida($dataFim)) {
    $erro = 'A data final dos filtros é inválida.';
    $dataFim = '';
}

if (
    $dataInicio !== '' &&
    $dataFim !== '' &&
    $dataInicio > $dataFim
) {
    $erro = 'A data inicial não pode ser posterior à data final.';
    $dataInicio = '';
    $dataFim = '';
}

/*
|--------------------------------------------------------------------------
| CONSTRUIR CONSULTA SQL
|--------------------------------------------------------------------------
*/

$where = [];
$parametros = [];

if ($pesquisa !== '') {
    $where[] = "(
        up.nome LIKE :pesquisa_paciente
        OR um.nome LIKE :pesquisa_medico
        OR e.nome LIKE :pesquisa_especialidade
        OR c.motivo LIKE :pesquisa_motivo
    )";

    $termo = '%' . recepcao_escapar_like($pesquisa) . '%';

    $parametros[':pesquisa_paciente'] = $termo;
    $parametros[':pesquisa_medico'] = $termo;
    $parametros[':pesquisa_especialidade'] = $termo;
    $parametros[':pesquisa_motivo'] = $termo;
}

if ($filtroPaciente > 0) {
    $where[] = 'c.id_paciente = :paciente';
    $parametros[':paciente'] = $filtroPaciente;
}

if ($filtroMedico > 0) {
    $where[] = 'c.id_medico = :medico';
    $parametros[':medico'] = $filtroMedico;
}

if ($filtroEstado !== '') {
    $where[] = 'c.estado = :estado';
    $parametros[':estado'] = $filtroEstado;
}

if ($dataInicio !== '') {
    $where[] = 'c.data_consulta >= :data_inicio';
    $parametros[':data_inicio'] = $dataInicio;
}

if ($dataFim !== '') {
    $where[] = 'c.data_consulta <= :data_fim';
    $parametros[':data_fim'] = $dataFim;
}

$sqlWhere = '';

if ($where) {
    $sqlWhere = ' WHERE ' . implode(' AND ', $where);
}

/*
|--------------------------------------------------------------------------
| PAGINAÇÃO E CONSULTA DOS REGISTOS
|--------------------------------------------------------------------------
*/

$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$limite = 10;
$offset = ($pagina - 1) * $limite;

$consultas = [];
$totalRegistos = 0;
$totalPaginas = 1;

$totalMarcadas = 0;
$totalConcluidas = 0;
$totalCanceladas = 0;

$sqlJoins = "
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
";

try {
    // Total de registos (para a paginação).
    $stmtTotal = $pdo->prepare("SELECT COUNT(*) $sqlJoins $sqlWhere");

    foreach ($parametros as $chave => $valor) {
        $stmtTotal->bindValue($chave, $valor);
    }

    $stmtTotal->execute();
    $totalRegistos = (int)$stmtTotal->fetchColumn();

    $totalPaginas = max(
        1,
        (int)ceil($totalRegistos / $limite)
    );

    if ($pagina > $totalPaginas) {
        $pagina = $totalPaginas;
        $offset = ($pagina - 1) * $limite;
    }

    // Resumo por estado, calculado sobre TODOS os registos filtrados.
    $stmtResumo = $pdo->prepare("
        SELECT
            COALESCE(SUM(c.estado IN ('Marcada', 'Remarcada')), 0) AS marcadas,
            COALESCE(SUM(c.estado = 'Concluída'), 0)               AS concluidas,
            COALESCE(SUM(c.estado = 'Cancelada'), 0)               AS canceladas
        $sqlJoins
        $sqlWhere
    ");

    foreach ($parametros as $chave => $valor) {
        $stmtResumo->bindValue($chave, $valor);
    }

    $stmtResumo->execute();
    $resumo = $stmtResumo->fetch() ?: [];

    $totalMarcadas = (int)($resumo['marcadas'] ?? 0);
    $totalConcluidas = (int)($resumo['concluidas'] ?? 0);
    $totalCanceladas = (int)($resumo['canceladas'] ?? 0);

    // Registos da página actual.
    $sql = "
        SELECT
            c.id_consulta,
            c.id_paciente,
            c.id_medico,
            c.data_consulta,
            c.hora,
            c.hora_fim,
            c.duracao_minutos,
            c.estado,
            c.motivo,
            up.nome AS paciente,
            um.nome AS medico,
            COALESCE(e.nome, 'Sem especialidade') AS especialidade
        $sqlJoins
        $sqlWhere
        ORDER BY c.data_consulta DESC, c.hora DESC
        LIMIT :limite OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($parametros as $chave => $valor) {
        $stmt->bindValue($chave, $valor);
    }

    $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $consultas = $stmt->fetchAll();

} catch (Throwable $e) {
    error_log('Erro ao listar consultas da recepção: ' . $e->getMessage());
    $erro = 'Ocorreu um erro ao carregar a lista de consultas.';
}

/*
|--------------------------------------------------------------------------
| VALORES DO FORMULÁRIO
|--------------------------------------------------------------------------
*/

$idConsultaForm = (int)(
    $formulario['id_consulta']
    ?? $consultaEditar['id_consulta']
    ?? 0
);

$emEdicao = $idConsultaForm > 0;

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
    ?? (
        isset($consultaEditar['hora'])
            ? substr($consultaEditar['hora'], 0, 5)
            : ''
    );

$valorDuracao = $formulario['duracao_minutos']
    ?? $consultaEditar['duracao_minutos']
    ?? $duracaoPadrao;

$valorMotivo = $formulario['motivo']
    ?? $consultaEditar['motivo']
    ?? '';

$parametrosPaginacao = [
    'pesquisa' => $pesquisa,
    'paciente' => $filtroPaciente,
    'medico' => $filtroMedico,
    'estado' => $filtroEstado,
    'data_inicio' => $dataInicio,
    'data_fim' => $dataFim
];

$parametrosPaginacao = array_filter(
    $parametrosPaginacao,
    static fn($valor) => $valor !== '' && $valor !== 0
);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão de Consultas</h1>

    <p>Agendamento e acompanhamento das consultas dos pacientes.</p>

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

    <?php if (empty($pacientes) || empty($medicos)): ?>
        <div class="alert error">
            Para agendar consultas, é necessário ter pelo menos um paciente
            e um médico activos no sistema.
        </div>
    <?php endif; ?>

    <!-- FORMULÁRIO DE AGENDAMENTO -->

    <section class="recent-section">

        <h3>
            <?= $emEdicao ? 'Remarcar Consulta' : 'Agendar Nova Consulta' ?>
        </h3>

        <form method="POST" action="consultas.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id_consulta"
                value="<?= e($idConsultaForm) ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="id_paciente">Paciente *</label>

                    <select name="id_paciente" id="id_paciente" required>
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
                    <label for="id_medico">Médico *</label>

                    <select name="id_medico" id="id_medico" required>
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
                    <label for="data_consulta">Data da consulta *</label>

                    <input
                        type="date"
                        name="data_consulta"
                        id="data_consulta"
                        min="<?= e(date('Y-m-d')) ?>"
                        value="<?= e($valorData) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="hora">Hora da consulta *</label>

                    <input
                        type="time"
                        name="hora"
                        id="hora"
                        value="<?= e($valorHora) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="duracao_minutos">Duração (minutos) *</label>

                    <input
                        type="number"
                        name="duracao_minutos"
                        id="duracao_minutos"
                        min="10"
                        max="240"
                        value="<?= e($valorDuracao) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="motivo">Motivo da consulta *</label>

                    <textarea
                        name="motivo"
                        id="motivo"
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
                    <?= $emEdicao ? 'Guardar Remarcação' : 'Agendar Consulta' ?>
                </button>

                <?php if ($emEdicao): ?>
                    <a href="consultas.php" class="btn-secondary">
                        Cancelar edição
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- RESUMO -->

    <section class="recent-section">

        <h3>Resumo das Consultas</h3>

        <div class="form-grid">

            <div class="form-group">
                <label>Total encontrado</label>
                <h2><?= e($totalRegistos) ?></h2>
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

    <!-- FILTROS -->

    <section class="recent-section">

        <h3>Consultas Registadas</h3>

        <form method="GET" action="consultas.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="pesquisa">Pesquisa geral</label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        placeholder="Paciente, médico, especialidade ou motivo..."
                        value="<?= e($pesquisa) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="filtro_paciente">Paciente</label>

                    <select name="paciente" id="filtro_paciente">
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
                    <label for="filtro_medico">Médico</label>

                    <select name="medico" id="filtro_medico">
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
                    <label for="filtro_estado">Estado</label>

                    <select name="estado" id="filtro_estado">
                        <option value="">Todos os estados</option>

                        <?php foreach ($estados as $itemEstado): ?>
                            <option
                                value="<?= e($itemEstado) ?>"
                                <?= $filtroEstado === $itemEstado ? 'selected' : '' ?>
                            >
                                <?= e($itemEstado) ?>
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
                    Aplicar filtros
                </button>

                <a href="consultas.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

        <!-- TABELA -->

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
                                Nenhuma consulta encontrada.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($consultas as $consulta): ?>

                            <?php
                            $classeEstado = match ($consulta['estado']) {
                                'Marcada' => 'status-active',
                                'Remarcada' => 'status-pending',
                                'Concluída' => 'status-completed',
                                'Cancelada' => 'status-inactive',
                                default => ''
                            };
                            ?>

                            <tr>

                                <td>
                                    #<?= (int)$consulta['id_consulta'] ?>
                                </td>

                                <td>
                                    <?= e($consulta['paciente']) ?>
                                </td>

                                <td>
                                    <?= e($consulta['medico']) ?>
                                </td>

                                <td>
                                    <?= e($consulta['especialidade']) ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y',
                                        strtotime($consulta['data_consulta'])
                                    )) ?>
                                </td>

                                <td>
                                    <?= e(substr($consulta['hora'], 0, 5)) ?>
                                </td>

                                <td>
                                    <?= (int)$consulta['duracao_minutos'] ?> min
                                </td>

                                <td>
                                    <span class="<?= e($classeEstado) ?>">
                                        <?= e($consulta['estado']) ?>
                                    </span>
                                </td>

                                <td class="actions-cell">

                                    <!-- VER DETALHES -->
                                    <a
                                        href="detalhes_consulta.php?id=<?= (int)$consulta['id_consulta'] ?>"
                                        class="btn-secondary"
                                    >
                                        Ver detalhes
                                    </a>

                                    <?php if (in_array(
                                        $consulta['estado'],
                                        ['Marcada', 'Remarcada'],
                                        true
                                    )): ?>

                                        <!-- REMARCAR -->
                                        <a
                                            href="consultas.php?editar=<?= (int)$consulta['id_consulta'] ?>"
                                            class="btn-edit"
                                        >
                                            Remarcar
                                        </a>

                                        <!-- CANCELAR -->
                                        <form
                                            method="POST"
                                            action="consultas.php"
                                            onsubmit="return confirm('Desejas cancelar esta consulta?');"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="acao"
                                                value="cancelar"
                                            >

                                            <input
                                                type="hidden"
                                                name="id_consulta"
                                                value="<?= (int)$consulta['id_consulta'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn-delete"
                                            >
                                                Cancelar
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span>Sem outras acções disponíveis</span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAGINAÇÃO -->

        <?php if ($totalRegistos > 0): ?>

            <p>
                Página <?= $pagina ?> de <?= $totalPaginas ?>
                — <?= $totalRegistos ?> consulta(s)
            </p>

            <div class="form-actions">

                <?php if ($pagina > 1): ?>
                    <?php
                    $anterior = $parametrosPaginacao;
                    $anterior['pagina'] = $pagina - 1;
                    ?>

                    <a
                        href="consultas.php?<?= e(http_build_query($anterior)) ?>"
                        class="btn-secondary"
                    >
                        Anterior
                    </a>
                <?php endif; ?>

                <?php if ($pagina < $totalPaginas): ?>
                    <?php
                    $seguinte = $parametrosPaginacao;
                    $seguinte['pagina'] = $pagina + 1;
                    ?>

                    <a
                        href="consultas.php?<?= e(http_build_query($seguinte)) ?>"
                        class="btn-secondary"
                    >
                        Próxima
                    </a>
                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>