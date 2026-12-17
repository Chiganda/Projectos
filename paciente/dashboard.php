<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Painel do Paciente';
$menuActivo = 'paciente/dashboard.php';

$mensagemErro = '';

$paciente = null;
$consultasProximas = [];
$pedidosRecentes = [];

$totalConsultas = 0;
$totalProximas = 0;
$totalPedidos = 0;
$totalPendentes = 0;

$idUtilizador = utilizador_actual_id();

try {
    /*
    |--------------------------------------------------------------------------
    | IDENTIFICAR O PACIENTE AUTENTICADO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            p.id_paciente,
            p.sexo,
            p.data_nascimento,
            p.tipo_sanguineo,
            p.telefone_emergencia,
            u.nome,
            u.email,
            u.telefone

        FROM pacientes p

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        WHERE p.id_utilizador = ?
          AND p.deleted_at IS NULL
          AND u.deleted_at IS NULL

        LIMIT 1
    ");

    $stmt->execute([$idUtilizador]);

    $paciente = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paciente) {
        throw new RuntimeException(
            'Não foi encontrado um registo de paciente associado à tua conta.'
        );
    }

    $idPaciente = (int) $paciente['id_paciente'];

    /*
    |--------------------------------------------------------------------------
    | TOTAL DE CONSULTAS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM consultas
        WHERE id_paciente = ?
    ");

    $stmt->execute([$idPaciente]);

    $totalConsultas = (int) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | CONSULTAS PRÓXIMAS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM consultas
        WHERE id_paciente = ?
          AND data_consulta >= CURDATE()
          AND estado IN ('Marcada', 'Remarcada')
    ");

    $stmt->execute([$idPaciente]);

    $totalProximas = (int) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | PEDIDOS DE CONSULTA
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pedidos_consulta
        WHERE id_paciente = ?
    ");

    $stmt->execute([$idPaciente]);

    $totalPedidos = (int) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | PEDIDOS PENDENTES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pedidos_consulta
        WHERE id_paciente = ?
          AND estado = 'Pendente'
    ");

    $stmt->execute([$idPaciente]);

    $totalPendentes = (int) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | LISTAR PRÓXIMAS CONSULTAS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.estado,

            um.nome AS nome_medico,
            e.nome AS nome_especialidade

        FROM consultas c

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador

        INNER JOIN especialidades e
            ON e.id_especialidade = m.id_especialidade

        WHERE c.id_paciente = ?
          AND c.data_consulta >= CURDATE()
          AND c.estado IN ('Marcada', 'Remarcada')

        ORDER BY c.data_consulta ASC, c.hora ASC

        LIMIT 5
    ");

    $stmt->execute([$idPaciente]);

    $consultasProximas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | LISTAR PEDIDOS RECENTES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            pc.id_pedido,
            pc.data_preferida,
            pc.hora_preferida,
            pc.estado,
            pc.data_pedido,
            pc.observacoes_recepcao,

            e.nome AS nome_especialidade

        FROM pedidos_consulta pc

        INNER JOIN especialidades e
            ON e.id_especialidade = pc.id_especialidade

        WHERE pc.id_paciente = ?

        ORDER BY pc.data_pedido DESC, pc.id_pedido DESC

        LIMIT 5
    ");

    $stmt->execute([$idPaciente]);

    $pedidosRecentes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $erro) {

    error_log(
        'Erro no dashboard do paciente: '
        . $erro->getMessage()
    );

    $mensagemErro = $erro instanceof RuntimeException
        ? $erro->getMessage()
        : 'Não foi possível carregar o painel do paciente.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>
                Bem-vindo(a),
                <?= e($paciente['nome'] ?? 'Paciente') ?>!
            </h2>

            <p>
                Consulta aqui o resumo da tua actividade no Centro de Saúde VMC.
            </p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php else: ?>

        <!-- RESUMO -->

        <div class="stats-grid">

            <div class="stat-card">
                <h4>Total de Consultas</h4>
                <h2><?= $totalConsultas ?></h2>
            </div>

            <div class="stat-card">
                <h4>Próximas Consultas</h4>
                <h2><?= $totalProximas ?></h2>
            </div>

            <div class="stat-card">
                <h4>Pedidos de Consulta</h4>
                <h2><?= $totalPedidos ?></h2>
            </div>

            <div class="stat-card">
                <h4>Pedidos Pendentes</h4>
                <h2><?= $totalPendentes ?></h2>
            </div>

        </div>

        <!-- ACESSOS RÁPIDOS -->

        <section class="recent-section">

            <h3>Acessos rápidos</h3>

            <div class="form-actions">

                <a
                    href="<?= e(url('paciente/solicitar-consulta.php')) ?>"
                    class="btn-primary"
                >
                    Solicitar Consulta
                </a>

                <a
                    href="<?= e(url('paciente/minhas-consulta.php')) ?>"
                    class="btn-secondary"
                >
                    Minhas Consultas
                </a>

                <a
                    href="<?= e(url('paciente/historico.php')) ?>"
                    class="btn-secondary"
                >
                    Histórico Clínico
                </a>

                <a
                    href="<?= e(url('paciente/notificacoes.php')) ?>"
                    class="btn-secondary"
                >
                    Notificações
                </a>

            </div>

        </section>

        <!-- PRÓXIMAS CONSULTAS -->

        <section class="recent-section">

            <h3>Próximas Consultas</h3>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Hora</th>
                            <th>Médico</th>
                            <th>Especialidade</th>
                            <th>Estado</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($consultasProximas)): ?>

                            <tr>
                                <td colspan="5">
                                    Não tens consultas próximas agendadas.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($consultasProximas as $consulta): ?>

                                <tr>

                                    <td>
                                        <?= date(
                                            'd/m/Y',
                                            strtotime($consulta['data_consulta'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'H:i',
                                            strtotime($consulta['hora'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e($consulta['nome_medico']) ?>
                                    </td>

                                    <td>
                                        <?= e($consulta['nome_especialidade']) ?>
                                    </td>

                                    <td>
                                        <?= e($consulta['estado']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- PEDIDOS RECENTES -->

        <section class="recent-section">

            <h3>Os Meus Pedidos de Consulta</h3>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Especialidade</th>
                            <th>Data pretendida</th>
                            <th>Hora pretendida</th>
                            <th>Data do pedido</th>
                            <th>Estado</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($pedidosRecentes)): ?>

                            <tr>
                                <td colspan="5">
                                    Ainda não efectuaste pedidos de consulta.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($pedidosRecentes as $pedido): ?>

                                <tr>

                                    <td>
                                        <?= e($pedido['nome_especialidade']) ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd/m/Y',
                                            strtotime($pedido['data_preferida'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= !empty($pedido['hora_preferida'])
                                            ? date(
                                                'H:i',
                                                strtotime($pedido['hora_preferida'])
                                            )
                                            : 'Sem preferência' ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd/m/Y H:i',
                                            strtotime($pedido['data_pedido'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e($pedido['estado']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="form-actions">

                <a
                    href="<?= e(url('paciente/minhas-consulta.php')) ?>"
                    class="btn-secondary"
                >
                    Ver todas as consultas e pedidos
                </a>

            </div>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
