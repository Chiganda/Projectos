<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

// Apenas médicos autenticados (e associados a um registo em `medicos`).
require_medico();

$pageTitle = 'Minhas Consultas';

// O id_medico vem sempre da sessão (nunca de GET/POST).
$idMedico = medico_actual_id();

$erro = '';
$estadosValidos = ['Marcada', 'Remarcada', 'Concluída', 'Cancelada'];

/*
|--------------------------------------------------------------------------
| ACÇÃO: CONCLUIR CONSULTA (só as do próprio médico)
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_validate();

        $acao = $_POST['acao'] ?? '';

        if ($acao === 'concluir') {
            $idConsulta = (int) ($_POST['id_consulta'] ?? 0);

            if ($idConsulta <= 0) {
                throw new Exception('Consulta inválida.');
            }

            $stmt = $pdo->prepare(
                "UPDATE consultas
                 SET estado = 'Concluída'
                 WHERE id_consulta = ?
                   AND id_medico = ?
                   AND estado IN ('Marcada', 'Remarcada')
                   AND data_consulta <= CURDATE()
                   AND EXISTS (
                       SELECT 1
                       FROM historico_clinico h
                       WHERE h.id_consulta = consultas.id_consulta
                   )"
            );
            $stmt->execute([$idConsulta, $idMedico]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Não foi possível concluir: a consulta tem de já se ter realizado, estar activa e ter registo clínico (abre a consulta para o preencher).');
            }

            flash_set('sucesso', 'Consulta marcada como concluída com sucesso.');
            redirect('medico/consultas.php');
        }
    } catch (PDOException $e) {
        error_log('Erro de base de dados em medico/consultas: ' . $e->getMessage());
        $erro = 'Não foi possível actualizar a consulta. Tenta novamente.';
    } catch (Exception $e) {
        $erro = $e->getMessage();
    }
}

/*
|--------------------------------------------------------------------------
| FILTROS (GET)
|--------------------------------------------------------------------------
*/

$filtroEstado = trim($_GET['estado'] ?? '');
$dataInicio   = trim($_GET['data_inicio'] ?? '');
$dataFim      = trim($_GET['data_fim'] ?? '');

if (!in_array($filtroEstado, $estadosValidos, true)) {
    $filtroEstado = '';
}
if (!validar_data($dataInicio)) {
    $dataInicio = '';
}
if (!validar_data($dataFim)) {
    $dataFim = '';
}

$condicoes = ['c.id_medico = :id_medico'];
$params    = [':id_medico' => $idMedico];

if ($filtroEstado !== '') {
    $condicoes[] = 'c.estado = :estado';
    $params[':estado'] = $filtroEstado;
}
if ($dataInicio !== '') {
    $condicoes[] = 'c.data_consulta >= :data_inicio';
    $params[':data_inicio'] = $dataInicio;
}
if ($dataFim !== '') {
    $condicoes[] = 'c.data_consulta <= :data_fim';
    $params[':data_fim'] = $dataFim;
}

$stmt = $pdo->prepare(
    "SELECT
        c.id_consulta,
        c.data_consulta,
        c.hora,
        c.duracao_minutos,
        c.estado,
        c.motivo,
        u.nome AS paciente
     FROM consultas c
     INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
     INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
     WHERE " . implode(' AND ', $condicoes) . "
     ORDER BY c.data_consulta DESC, c.hora DESC
     LIMIT 200"
);
$stmt->execute($params);
$consultas = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Minhas consultas</h1>

    <?php flash_render(); ?>

    <?php if ($erro !== ''): ?>
        <div class="alert alert-danger"><?= e($erro) ?></div>
    <?php endif; ?>

    <section class="recent-section">

        <h2>Filtros</h2>

        <form method="GET" action="consultas.php">

            <div class="form-grid">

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
                    <input type="date" name="data_inicio" value="<?= e($dataInicio) ?>">
                </div>

                <div class="form-group">
                    <label>Data final</label>
                    <input type="date" name="data_fim" value="<?= e($dataFim) ?>">
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary">Aplicar filtros</button>
                <a href="consultas.php" class="btn-secondary">Limpar filtros</a>
            </div>

        </form>

    </section>

    <section class="recent-section">

        <h2>Consultas</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>N.º</th>
                        <th>Paciente</th>
                        <th>Data</th>
                        <th>Hora</th>
                        <th>Duração</th>
                        <th>Motivo</th>
                        <th>Estado</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($consultas)): ?>

                        <tr>
                            <td colspan="8">Nenhuma consulta encontrada com os critérios seleccionados.</td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($consultas as $consulta): ?>

                            <?php
                            $classeEstado = match ($consulta['estado']) {
                                'Marcada'   => 'status-active',
                                'Remarcada' => 'status-pending',
                                'Concluída' => 'status-completed',
                                'Cancelada' => 'status-inactive',
                                default     => ''
                            };
                            ?>

                            <tr>
                                <td><?= (int) $consulta['id_consulta'] ?></td>
                                <td><?= e($consulta['paciente']) ?></td>
                                <td><?= e(date('d/m/Y', strtotime($consulta['data_consulta']))) ?></td>
                                <td><?= e(substr((string) $consulta['hora'], 0, 5)) ?></td>
                                <td><?= (int) $consulta['duracao_minutos'] ?> min</td>
                                <td><?= e($consulta['motivo'] ?: 'Não indicado') ?></td>
                                <td>
                                    <span class="<?= e($classeEstado) ?>">
                                        <?= e($consulta['estado']) ?>
                                    </span>
                                </td>

                                <td class="actions-cell">
                                    <a
                                        href="detalhes_consulta.php?id=<?= (int) $consulta['id_consulta'] ?>"
                                        class="btn-edit"
                                    >
                                        Abrir consulta
                                    </a>

                                    <?php if (in_array($consulta['estado'], ['Marcada', 'Remarcada'], true)): ?>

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
                                                value="<?= (int) $consulta['id_consulta'] ?>"
                                            >
                                            <button type="submit" class="btn-primary">Concluir</button>
                                        </form>

                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>