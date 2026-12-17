<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Detalhes da Consulta';
$menuActivo = 'recepcao/consultas.php';

$erro = '';
$consulta = null;

$idConsulta = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idConsulta || $idConsulta <= 0) {
    $erro = 'O identificador da consulta é inválido.';
} else {
    try {
        $sql = "
            SELECT
                c.id_consulta,
                c.data_consulta,
                c.hora,
                c.hora_fim,
                c.duracao_minutos,
                c.estado,
                c.motivo,
                c.created_at,
                c.updated_at,

                p.id_paciente,
                p.bi,
                p.sexo,
                p.data_nascimento,
                p.endereco,

                up.nome AS paciente,
                up.email AS email_paciente,
                up.telefone AS telefone_paciente,

                m.id_medico,
                um.nome AS medico,
                um.email AS email_medico,
                um.telefone AS telefone_medico,

                e.nome AS especialidade,
                m.numero_ordem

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

            WHERE c.id_consulta = :id_consulta

            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':id_consulta' => $idConsulta
        ]);

        $consulta = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$consulta) {
            $erro = 'A consulta solicitada não foi encontrada.';
        }

    } catch (Throwable $e) {
        error_log(
            'Erro ao consultar detalhes da consulta: ' .
            $e->getMessage()
        );

        $erro = 'Ocorreu um erro ao carregar os detalhes da consulta.';
    }
}

/*
|--------------------------------------------------------------------------
| FORMATAR DATA
|--------------------------------------------------------------------------
*/

function formatar_data_consulta(?string $data): string
{
    if (!$data) {
        return 'Não disponível';
    }

    $timestamp = strtotime($data);

    return $timestamp
        ? date('d/m/Y', $timestamp)
        : 'Não disponível';
}

/*
|--------------------------------------------------------------------------
| FORMATAR DATA E HORA
|--------------------------------------------------------------------------
*/

function formatar_data_hora_consulta(?string $data): string
{
    if (!$data) {
        return 'Não disponível';
    }

    $timestamp = strtotime($data);

    return $timestamp
        ? date('d/m/Y H:i', $timestamp)
        : 'Não disponível';
}

/*
|--------------------------------------------------------------------------
| CALCULAR IDADE
|--------------------------------------------------------------------------
*/

$idadePaciente = null;

if ($consulta && !empty($consulta['data_nascimento'])) {
    try {
        $nascimento = new DateTime($consulta['data_nascimento']);
        $hoje = new DateTime();

        $idadePaciente = $nascimento->diff($hoje)->y;
    } catch (Throwable $e) {
        $idadePaciente = null;
    }
}

/*
|--------------------------------------------------------------------------
| ESTADO DA CONSULTA
|--------------------------------------------------------------------------
*/

$classeEstado = '';

if ($consulta) {
    $classeEstado = match ($consulta['estado']) {
        'Marcada' => 'status-active',
        'Remarcada' => 'status-pending',
        'Concluída' => 'status-completed',
        'Cancelada' => 'status-inactive',
        default => ''
    };
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <div class="page-header">
        <div>
            <h1>Detalhes da Consulta</h1>
            <p>Informações administrativas do agendamento.</p>
        </div>

        <a
            href="<?= e($baseUrl . '/recepcao/consultas.php') ?>"
            class="btn-secondary"
        >
            Voltar às Consultas
        </a>
    </div>

    <?php if ($erro !== ''): ?>

        <div class="alert error">
            <?= e($erro) ?>
        </div>

        <div class="form-actions">
            <a
                href="<?= e($baseUrl . '/recepcao/consultas.php') ?>"
                class="btn-primary"
            >
                Voltar à lista
            </a>
        </div>

    <?php elseif ($consulta): ?>

        <!-- IDENTIFICAÇÃO DA CONSULTA -->

        <section class="recent-section">

            <div class="section-header">
                <h3>
                    Consulta #<?= (int)$consulta['id_consulta'] ?>
                </h3>

                <span class="<?= e($classeEstado) ?>">
                    <?= e($consulta['estado']) ?>
                </span>
            </div>

            <div class="form-grid">

                <div class="form-group">
                    <label>Número da consulta</label>
                    <p>
                        #<?= (int)$consulta['id_consulta'] ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Data da consulta</label>
                    <p>
                        <?= e(formatar_data_consulta(
                            $consulta['data_consulta']
                        )) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Hora de início</label>
                    <p>
                        <?= e(substr($consulta['hora'], 0, 5)) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Hora de término</label>
                    <p>
                        <?= e(
                            $consulta['hora_fim']
                                ? substr($consulta['hora_fim'], 0, 5)
                                : 'Não disponível'
                        ) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Duração</label>
                    <p>
                        <?= (int)$consulta['duracao_minutos'] ?> minutos
                    </p>
                </div>

                <div class="form-group">
                    <label>Estado</label>
                    <p>
                        <?= e($consulta['estado']) ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- DADOS DO PACIENTE -->

        <section class="recent-section">

            <h3>Dados do Paciente</h3>

            <div class="form-grid">

                <div class="form-group">
                    <label>Nome completo</label>
                    <p><?= e($consulta['paciente']) ?></p>
                </div>

                <div class="form-group">
                    <label>Número de identificação (BI)</label>
                    <p>
                        <?= e($consulta['bi'] ?: 'Não informado') ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Telefone</label>
                    <p>
                        <?= e(
                            $consulta['telefone_paciente']
                                ?: 'Não informado'
                        ) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <p>
                        <?= e(
                            $consulta['email_paciente']
                                ?: 'Não informado'
                        ) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Sexo</label>
                    <p><?= e($consulta['sexo']) ?></p>
                </div>

                <div class="form-group">
                    <label>Data de nascimento</label>
                    <p>
                        <?= e(formatar_data_consulta(
                            $consulta['data_nascimento']
                        )) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Idade</label>
                    <p>
                        <?= $idadePaciente !== null
                            ? $idadePaciente . ' anos'
                            : 'Não disponível' ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Endereço</label>
                    <p>
                        <?= nl2br(e(
                            $consulta['endereco'] ?: 'Não informado'
                        )) ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- DADOS DO MÉDICO -->

        <section class="recent-section">

            <h3>Dados do Médico</h3>

            <div class="form-grid">

                <div class="form-group">
                    <label>Nome do médico</label>
                    <p><?= e($consulta['medico']) ?></p>
                </div>

                <div class="form-group">
                    <label>Especialidade</label>
                    <p>
                        <?= e(
                            $consulta['especialidade']
                                ?: 'Não informada'
                        ) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Número de ordem</label>
                    <p>
                        <?= e($consulta['numero_ordem']) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Contacto do médico</label>
                    <p>
                        <?= e(
                            $consulta['telefone_medico']
                                ?: 'Não informado'
                        ) ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- MOTIVO DO AGENDAMENTO -->

        <section class="recent-section">

            <h3>Motivo do Agendamento</h3>

            <div class="form-group">
                <p>
                    <?= nl2br(e(
                        $consulta['motivo'] ?: 'Não informado'
                    )) ?>
                </p>
            </div>

        </section>

        <!-- REGISTO ADMINISTRATIVO -->

        <section class="recent-section">

            <h3>Registo Administrativo</h3>

            <div class="form-grid">

                <div class="form-group">
                    <label>Data de criação</label>
                    <p>
                        <?= e(formatar_data_hora_consulta(
                            $consulta['created_at']
                        )) ?>
                    </p>
                </div>

                <div class="form-group">
                    <label>Última actualização</label>
                    <p>
                        <?= e(formatar_data_hora_consulta(
                            $consulta['updated_at']
                        )) ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- ACÇÕES -->

        <div class="form-actions">

            <a
                href="<?= e($baseUrl . '/recepcao/consultas.php') ?>"
                class="btn-secondary"
            >
                Voltar à lista
            </a>

            <?php if (in_array(
                $consulta['estado'],
                ['Marcada', 'Remarcada'],
                true
            )): ?>

                <a
                    href="<?= e(
                        $baseUrl .
                        '/recepcao/consultas.php?editar=' .
                        (int)$consulta['id_consulta']
                    ) ?>"
                    class="btn-primary"
                >
                    Remarcar Consulta
                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
