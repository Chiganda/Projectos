<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Solicitar Consulta';
$menuActivo = 'paciente/solicitar-consulta.php';

$mensagemErro = '';
$mensagemSucesso = '';

$especialidades = [];
$paciente = null;

$especialidadeSelecionada = '';
$dataPreferida = '';
$horaPreferida = '';
$motivo = '';

/*
|--------------------------------------------------------------------------
| IDENTIFICAR O PACIENTE AUTENTICADO
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->prepare("
        SELECT
            p.id_paciente,
            u.nome

        FROM pacientes p

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        WHERE p.id_utilizador = ?
          AND p.deleted_at IS NULL
          AND u.deleted_at IS NULL

        LIMIT 1
    ");

    $stmt->execute([utilizador_actual_id()]);

    $paciente = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paciente) {
        throw new RuntimeException(
            'Não foi encontrado um registo de paciente associado à tua conta.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CARREGAR ESPECIALIDADES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            id_especialidade,
            nome

        FROM especialidades

        ORDER BY nome ASC
    ");

    $especialidades = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $erro) {

    error_log(
        'Erro ao carregar formulário de consulta: '
        . $erro->getMessage()
    );

    $mensagemErro = $erro instanceof RuntimeException
        ? $erro->getMessage()
        : 'Não foi possível carregar o formulário de consulta.';
}

/*
|--------------------------------------------------------------------------
| PROCESSAR PEDIDO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paciente) {

    $especialidadeSelecionada = trim(
        $_POST['id_especialidade'] ?? ''
    );

    $dataPreferida = trim(
        $_POST['data_preferida'] ?? ''
    );

    $horaPreferida = trim(
        $_POST['hora_preferida'] ?? ''
    );

    $motivo = trim(
        $_POST['motivo'] ?? ''
    );

    try {

        csrf_validate();

        // Validar especialidade
        $idEspecialidade = filter_var(
            $especialidadeSelecionada,
            FILTER_VALIDATE_INT
        );

        if (!$idEspecialidade || $idEspecialidade <= 0) {
            throw new RuntimeException(
                'Selecciona uma especialidade válida.'
            );
        }

        // Confirmar existência da especialidade
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM especialidades
            WHERE id_especialidade = ?
        ");

        $stmt->execute([$idEspecialidade]);

        if ((int) $stmt->fetchColumn() === 0) {
            throw new RuntimeException(
                'A especialidade seleccionada não existe.'
            );
        }

        // Validar data
        $dataObjecto = DateTime::createFromFormat(
            '!Y-m-d',
            $dataPreferida
        );

        if (
            !$dataObjecto
            || $dataObjecto->format('Y-m-d') !== $dataPreferida
        ) {
            throw new RuntimeException(
                'Introduz uma data válida.'
            );
        }

        $hoje = new DateTime('today');

        if ($dataObjecto <= $hoje) {
            throw new RuntimeException(
                'A data pretendida deve ser posterior ao dia de hoje.'
            );
        }

        // Validar hora, caso tenha sido indicada
        if ($horaPreferida !== '') {

            $horaObjecto = DateTime::createFromFormat(
                '!H:i',
                $horaPreferida
            );

            if (
                !$horaObjecto
                || $horaObjecto->format('H:i') !== $horaPreferida
            ) {
                throw new RuntimeException(
                    'Introduz uma hora válida.'
                );
            }

            $horaPreferida .= ':00';
        } else {
            $horaPreferida = null;
        }

        // Validar motivo
        if ($motivo === '') {
            throw new RuntimeException(
                'Indica o motivo do pedido de consulta.'
            );
        }

        if (mb_strlen($motivo, 'UTF-8') > 2000) {
            throw new RuntimeException(
                'O motivo não pode ultrapassar 2000 caracteres.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | REGISTAR PEDIDO
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            INSERT INTO pedidos_consulta (
                id_paciente,
                id_especialidade,
                data_preferida,
                hora_preferida,
                motivo,
                estado
            ) VALUES (?, ?, ?, ?, ?, 'Pendente')
        ");

        $stmt->execute([
            (int) $paciente['id_paciente'],
            $idEspecialidade,
            $dataPreferida,
            $horaPreferida,
            $motivo
        ]);

        (new NotificacaoService($pdo))->pedidoConsultaCriado(
            (int) $paciente['id_paciente'],
            (int) $idEspecialidade,
            (string) $dataPreferida
        );

        $mensagemSucesso =
            'O teu pedido de consulta foi submetido com sucesso. '
            . 'A recepção irá analisar o pedido.';

        // Limpar formulário após submissão
        $especialidadeSelecionada = '';
        $dataPreferida = '';
        $horaPreferida = '';
        $motivo = '';

    } catch (Throwable $erro) {

        error_log(
            'Erro ao registar pedido de consulta: '
            . $erro->getMessage()
        );

        $mensagemErro = $erro instanceof RuntimeException
            ? $erro->getMessage()
            : 'Não foi possível submeter o pedido. Tenta novamente.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Solicitar Consulta</h2>
            <p>
                Preenche os dados abaixo para solicitar
                uma consulta no Centro de Saúde VMC.
            </p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php endif; ?>

    <?php if ($mensagemSucesso !== ''): ?>

        <div class="alert alert-success">
            <?= e($mensagemSucesso) ?>
        </div>

    <?php endif; ?>

    <?php if ($paciente): ?>

        <section class="recent-section">

            <h3>Dados do Pedido</h3>

            <form method="POST" action="">

                <?= csrf_field() ?>

                <div class="form-grid">

                    <div class="form-group">
                        <label>Paciente</label>

                        <input
                            type="text"
                            value="<?= e($paciente['nome']) ?>"
                            readonly
                        >
                    </div>

                    <div class="form-group">
                        <label for="id_especialidade">
                            Especialidade
                        </label>

                        <select
                            name="id_especialidade"
                            id="id_especialidade"
                            required
                        >
                            <option value="">
                                Selecciona uma especialidade
                            </option>

                            <?php foreach ($especialidades as $especialidade): ?>

                                <option
                                    value="<?= (int) $especialidade['id_especialidade'] ?>"
                                    <?= (string) $especialidadeSelecionada
                                        === (string) $especialidade['id_especialidade']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= e($especialidade['nome']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="data_preferida">
                            Data pretendida
                        </label>

                        <input
                            type="date"
                            name="data_preferida"
                            id="data_preferida"
                            min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                            value="<?= e($dataPreferida) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="hora_preferida">
                            Hora pretendida (opcional)
                        </label>

                        <input
                            type="time"
                            name="hora_preferida"
                            id="hora_preferida"
                            value="<?= e($horaPreferida) ?>"
                        >

                        <small>
                            Podes deixar este campo vazio se não tiveres
                            preferência de horário.
                        </small>
                    </div>

                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label for="motivo">
                            Motivo da consulta
                        </label>

                        <textarea
                            name="motivo"
                            id="motivo"
                            rows="5"
                            maxlength="2000"
                            placeholder="Descreve brevemente o motivo do pedido..."
                            required
                        ><?= e($motivo) ?></textarea>
                    </div>

                </div>

                <div class="form-actions">

                    <button
                        type="submit"
                        class="btn-primary"
                        <?= empty($especialidades) ? 'disabled' : '' ?>
                    >
                        Submeter Pedido
                    </button>

                    <a
                        href="<?= e(url('paciente/dashboard.php')) ?>"
                        class="btn-secondary"
                    >
                        Voltar
                    </a>

                </div>

            </form>

        </section>

        <section class="recent-section">

            <h3>Como funciona o pedido?</h3>

            <ol>
                <li>Submetes o pedido com a especialidade e data pretendidas.</li>
                <li>A recepção recebe e analisa o pedido.</li>
                <li>A recepção selecciona o médico e verifica a disponibilidade.</li>
                <li>Recebes a actualização do estado do teu pedido.</li>
            </ol>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
