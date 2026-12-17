<?php

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Detalhes da Consulta';

$medico = null;
$consulta = null;
$historico = null;
$mensagemErro = '';
$mensagemSucesso = '';

$flash = flash_get();

if ($flash !== null) {
    $mensagemSucesso = $flash['mensagem'];
}

$idUtilizador = utilizador_actual_id();

$idConsulta = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idConsulta || $idConsulta <= 0) {
    $mensagemErro = 'Identificador da consulta inválido.';
}

try {

    if (!$mensagemErro) {

        // Identificar o médico autenticado
        $stmt = $pdo->prepare("
            SELECT
                m.id_medico,
                u.nome
            FROM medicos m
            INNER JOIN utilizadores u
                ON u.id_utilizador = m.id_utilizador
            WHERE m.id_utilizador = ?
              AND m.deleted_at IS NULL
              AND u.deleted_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([$idUtilizador]);
        $medico = $stmt->fetch();

        if (!$medico) {
            throw new RuntimeException(
                'Não foi possível identificar o médico autenticado.'
            );
        }

        // Identificar a consulta e confirmar que pertence ao médico
        $stmt = $pdo->prepare("
            SELECT
                c.id_consulta,
                c.id_paciente,
                c.data_consulta,
                c.hora,
                c.hora_fim,
                c.duracao_minutos,
                c.estado,
                c.motivo,

                p.bi,
                p.sexo,
                p.data_nascimento,
                p.endereco,
                p.tipo_sanguineo,
                p.alergias,

                up.nome AS nome_paciente,
                up.telefone AS telefone_paciente

            FROM consultas c

            INNER JOIN pacientes p
                ON p.id_paciente = c.id_paciente

            INNER JOIN utilizadores up
                ON up.id_utilizador = p.id_utilizador

            WHERE c.id_consulta = ?
              AND c.id_medico = ?
              AND p.deleted_at IS NULL
              AND up.deleted_at IS NULL

            LIMIT 1
        ");

        $stmt->execute([
            $idConsulta,
            $medico['id_medico']
        ]);

        $consulta = $stmt->fetch();

        if (!$consulta) {
            throw new RuntimeException(
                'Consulta não encontrada ou sem autorização de acesso.'
            );
        }

        // Procurar histórico clínico existente
        $stmt = $pdo->prepare("
            SELECT *
            FROM historico_clinico
            WHERE id_consulta = ?
            LIMIT 1
        ");

        $stmt->execute([$idConsulta]);
        $historico = $stmt->fetch() ?: null;
    }

    // Processar formulário
    if (
        !$mensagemErro &&
        $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {

        csrf_validate();

        if ($consulta['estado'] === 'Cancelada') {
            throw new RuntimeException(
                'Não é possível registar informações numa consulta cancelada.'
            );
        }

        // Registo clínico fechado: depois de concluída, já não se altera.
        if ($consulta['estado'] === 'Concluída') {
            throw new RuntimeException(
                'Esta consulta já foi concluída: o registo clínico não pode ser alterado.'
            );
        }

        $peso = trim($_POST['peso'] ?? '');
        $altura = trim($_POST['altura'] ?? '');
        $temperatura = trim($_POST['temperatura'] ?? '');
        $pressao = trim($_POST['pressao'] ?? '');

        $diagnostico = trim($_POST['diagnostico'] ?? '');
        $tratamento = trim($_POST['tratamento'] ?? '');
        $observacoes = trim($_POST['observacoes'] ?? '');

        $acao = $_POST['acao'] ?? 'guardar';

        if (!in_array($acao, ['guardar', 'concluir'], true)) {
            throw new RuntimeException('Operação inválida.');
        }

        // Validar campos numéricos
        $validarNumero = function (
            string $valor,
            float $minimo,
            float $maximo,
            string $campo
        ) {
            if ($valor === '') {
                return null;
            }

            $valor = str_replace(',', '.', $valor);

            if (!preg_match('/^\d+(\.\d{1,2})?$/', $valor)) {
                throw new RuntimeException(
                    "O campo {$campo} deve conter um número válido."
                );
            }

            $numero = (float) $valor;

            if (
                !is_finite($numero) ||
                $numero < $minimo ||
                $numero > $maximo
            ) {
                throw new RuntimeException(
                    "O valor indicado para {$campo} é inválido."
                );
            }

            return $numero;
        };

        $peso = $validarNumero(
            $peso,
            0.5,
            500,
            'peso'
        );

        $altura = $validarNumero(
            $altura,
            0.3,
            2.5,
            'altura'
        );

        $temperatura = $validarNumero(
            $temperatura,
            30,
            45,
            'temperatura'
        );

        if (strlen($pressao) > 20) {
            throw new RuntimeException(
                'O campo pressão arterial excede o limite permitido.'
            );
        }

        if (
            $diagnostico === '' &&
            $tratamento === '' &&
            $observacoes === ''
        ) {
            throw new RuntimeException(
                'Preencha pelo menos um campo clínico: diagnóstico, tratamento ou observações.'
            );
        }

        // Guardar o histórico clínico
        $pdo->beginTransaction();

        try {

            $stmt = $pdo->prepare("
                INSERT INTO historico_clinico (
                    id_consulta,
                    peso,
                    altura,
                    temperatura,
                    pressao,
                    diagnostico,
                    tratamento,
                    observacoes
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)

                ON DUPLICATE KEY UPDATE
                    peso = VALUES(peso),
                    altura = VALUES(altura),
                    temperatura = VALUES(temperatura),
                    pressao = VALUES(pressao),
                    diagnostico = VALUES(diagnostico),
                    tratamento = VALUES(tratamento),
                    observacoes = VALUES(observacoes)
            ");

            $stmt->execute([
                $idConsulta,
                $peso,
                $altura,
                $temperatura,
                $pressao !== '' ? $pressao : null,
                $diagnostico !== '' ? $diagnostico : null,
                $tratamento !== '' ? $tratamento : null,
                $observacoes !== '' ? $observacoes : null
            ]);

            // Concluir consulta apenas se o médico escolher essa operação
            if ($acao === 'concluir') {

                if ($consulta['data_consulta'] > date('Y-m-d')) {
                    throw new RuntimeException(
                        'Não é possível concluir uma consulta que ainda não se realizou.'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE consultas
                    SET estado = 'Concluída'
                    WHERE id_consulta = ?
                      AND id_medico = ?
                      AND estado <> 'Cancelada'
                ");

                $stmt->execute([
                    $idConsulta,
                    $medico['id_medico']
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Não foi possível concluir a consulta.'
                    );
                }
            }

            $pdo->commit();

            // Post/Redirect/Get: evita regravar ao recarregar a página.
            flash_set(
                'sucesso',
                $acao === 'concluir'
                    ? 'Registo clínico guardado e consulta concluída com sucesso.'
                    : 'Registo clínico guardado com sucesso.'
            );

            redirect('medico/detalhes_consulta.php?id=' . (int) $idConsulta);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

} catch (PDOException $e) {

    error_log($e->getMessage());
    $mensagemErro = 'Ocorreu um erro ao processar os dados da consulta.';

} catch (RuntimeException $e) {

    $mensagemErro = $e->getMessage();
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.detalhes-conteudo {
    padding: 24px;
}

.detalhes-painel {
    background: #fff;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

.detalhes-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.detalhes-item {
    padding: 12px;
    background: #f8fafc;
    border-radius: 8px;
}

.detalhes-item small {
    display: block;
    color: #64748b;
    margin-bottom: 5px;
}

.detalhes-item strong {
    color: #1e293b;
}

.detalhes-formulario {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.detalhes-formulario label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-weight: 600;
}

.detalhes-formulario input,
.detalhes-formulario textarea {
    padding: 11px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    width: 100%;
    box-sizing: border-box;
}

.detalhes-formulario textarea {
    min-height: 110px;
    resize: vertical;
}

.campo-completo {
    grid-column: 1 / -1;
}

.detalhes-botoes {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 22px;
}

.detalhes-botao {
    border: none;
    border-radius: 7px;
    padding: 11px 18px;
    background: #2563eb;
    color: #fff;
    cursor: pointer;
    text-decoration: none;
}

.detalhes-botao-concluir {
    background: #15803d;
}

.detalhes-botao-voltar {
    background: #64748b;
}

.detalhes-alerta {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.detalhes-erro {
    background: #fee2e2;
    color: #991b1b;
}

.detalhes-sucesso {
    background: #dcfce7;
    color: #166534;
}

.detalhes-estado {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1d4ed8;
    font-weight: 600;
    font-size: 12px;
}

@media(max-width:700px) {
    .detalhes-conteudo {
        padding: 14px;
    }

    .detalhes-grid,
    .detalhes-formulario {
        grid-template-columns: 1fr;
    }

    .campo-completo {
        grid-column: auto;
    }
}
</style>

<div class="detalhes-conteudo">

    <h2>Detalhes da Consulta</h2>

    <?php if ($mensagemErro): ?>
        <div class="detalhes-alerta detalhes-erro">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <?php if ($mensagemSucesso): ?>
        <div class="detalhes-alerta detalhes-sucesso">
            <?= e($mensagemSucesso) ?>
        </div>
    <?php endif; ?>

    <?php if ($consulta): ?>

        <section class="detalhes-painel">

            <h3>Informações da consulta</h3>

            <div class="detalhes-grid">

                <div class="detalhes-item">
                    <small>Número da consulta</small>
                    <strong>
                        <?= (int)$consulta['id_consulta'] ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Estado</small>
                    <strong>
                        <?= e($consulta['estado']) ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Data</small>
                    <strong>
                        <?= e(date(
                            'd/m/Y',
                            strtotime($consulta['data_consulta'])
                        )) ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Horário</small>
                    <strong>
                        <?= e(substr($consulta['hora'], 0, 5)) ?>
                        -
                        <?= e(substr($consulta['hora_fim'], 0, 5)) ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Duração</small>
                    <strong>
                        <?= (int)$consulta['duracao_minutos'] ?> minutos
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Motivo da consulta</small>
                    <strong>
                        <?= e($consulta['motivo'] ?: 'Não indicado') ?>
                    </strong>
                </div>

            </div>

        </section>

        <section class="detalhes-painel">

            <h3>Informações do paciente</h3>

            <div class="detalhes-grid">

                <div class="detalhes-item">
                    <small>Nome completo</small>
                    <strong><?= e($consulta['nome_paciente']) ?></strong>
                </div>

                <div class="detalhes-item">
                    <small>Telefone</small>
                    <strong>
                        <?= e($consulta['telefone_paciente'] ?? 'Não indicado') ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>BI</small>
                    <strong>
                        <?= e($consulta['bi'] ?? 'Não indicado') ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Sexo</small>
                    <strong>
                        <?= e($consulta['sexo'] ?? 'Não indicado') ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Data de nascimento</small>
                    <strong>
                        <?= !empty($consulta['data_nascimento'])
                            ? e(date(
                                'd/m/Y',
                                strtotime($consulta['data_nascimento'])
                            ))
                            : 'Não indicado' ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Tipo sanguíneo</small>
                    <strong>
                        <?= e($consulta['tipo_sanguineo'] ?? 'Não indicado') ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Endereço</small>
                    <strong>
                        <?= e($consulta['endereco'] ?? 'Não indicado') ?>
                    </strong>
                </div>

                <div class="detalhes-item">
                    <small>Alergias</small>
                    <strong>
                        <?= e($consulta['alergias'] ?: 'Não indicado') ?>
                    </strong>
                </div>

            </div>

        </section>

        <section class="detalhes-painel">

            <h3>Registo clínico</h3>

            <?php if ($consulta['estado'] === 'Cancelada'): ?>

                <div class="detalhes-alerta detalhes-erro">
                    Esta consulta está cancelada. Não é possível registar informações clínicas.
                </div>

            <?php else: ?>

                <form method="POST" class="detalhes-formulario">

                    <?= csrf_field() ?>

                    <label>
                        Peso (kg)
                        <input
                            type="number"
                            name="peso" min="0.5" max="500"
                            step="0.01"
                            value="<?= e($historico['peso'] ?? '') ?>"
                            placeholder="Ex.: 65.50"
                        >
                    </label>

                    <label>
                        Altura (m)
                        <input
                            type="number"
                            name="altura" min="0.3" max="2.5"
                            step="0.01"
                            value="<?= e($historico['altura'] ?? '') ?>"
                            placeholder="Ex.: 1.75"
                        >
                    </label>

                    <label>
                        Temperatura (°C)
                        <input
                            type="number"
                            name="temperatura" min="30" max="45"
                            step="0.1"
                            value="<?= e($historico['temperatura'] ?? '') ?>"
                            placeholder="Ex.: 36.5"
                        >
                    </label>

                    <label>
                        Pressão arterial
                        <input
                            type="text"
                            name="pressao"
                            maxlength="20"
                            value="<?= e($historico['pressao'] ?? '') ?>"
                            placeholder="Ex.: 120/80"
                        >
                    </label>

                    <label class="campo-completo">
                        Diagnóstico
                        <textarea
                            name="diagnostico"
                            placeholder="Registar diagnóstico clínico..."
                        ><?= e($historico['diagnostico'] ?? '') ?></textarea>
                    </label>

                    <label class="campo-completo">
                        Tratamento
                        <textarea
                            name="tratamento"
                            placeholder="Registar tratamento..."
                        ><?= e($historico['tratamento'] ?? '') ?></textarea>
                    </label>

                    <label class="campo-completo">
                        Observações clínicas
                        <textarea
                            name="observacoes"
                            placeholder="Registar observações adicionais..."
                        ><?= e($historico['observacoes'] ?? '') ?></textarea>
                    </label>

                    <div class="campo-completo">

                        <div class="detalhes-botoes">

                            <button
                                type="submit"
                                name="acao"
                                value="guardar"
                                class="detalhes-botao"
                            >
                                Guardar registo clínico
                            </button>

                            <button
                                type="submit"
                                name="acao"
                                value="concluir"
                                class="detalhes-botao detalhes-botao-concluir"
                                onclick="return confirm('Tem a certeza de que pretende guardar o registo e concluir esta consulta?');"
                            >
                                Guardar e concluir consulta
                            </button>

                        </div>

                    </div>

                </form>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <a
        href="consultas.php"
        class="detalhes-botao detalhes-botao-voltar"
    >
        Voltar às consultas
    </a>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>