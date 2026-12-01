<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Histórico Clínico';

$historicos = [];
$mensagemErro = '';

$nomePaciente = trim($_GET['paciente'] ?? '');
$dataConsulta = trim($_GET['data'] ?? '');

$idPaciente = filter_input(
    INPUT_GET,
    'id_paciente',
    FILTER_VALIDATE_INT
);

$nomePacienteSelecionado = '';

try {

    // Identificar o médico autenticado
    $stmtMedico = $pdo->prepare("
        SELECT id_medico
        FROM medicos
        WHERE id_utilizador = :id_utilizador
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmtMedico->execute([
        ':id_utilizador' => utilizador_actual_id()
    ]);

    $medico = $stmtMedico->fetch();

    if (!$medico) {
        throw new RuntimeException(
            'Não foi possível identificar o médico autenticado.'
        );
    }

    $idMedico = (int) $medico['id_medico'];

    // Verificar se o paciente pertence ao acompanhamento deste médico
    if ($idPaciente !== null && $idPaciente !== false) {

        $stmtPaciente = $pdo->prepare("
            SELECT
                p.id_paciente,
                u.nome
            FROM pacientes p
            INNER JOIN utilizadores u
                ON u.id_utilizador = p.id_utilizador
            WHERE p.id_paciente = :id_paciente
              AND p.deleted_at IS NULL
              AND u.deleted_at IS NULL
              AND EXISTS (
                  SELECT 1
                  FROM consultas c
                  WHERE c.id_paciente = p.id_paciente
                    AND c.id_medico = :id_medico
              )
            LIMIT 1
        ");

        $stmtPaciente->execute([
            ':id_paciente' => $idPaciente,
            ':id_medico' => $idMedico
        ]);

        $pacienteSelecionado = $stmtPaciente->fetch();

        if (!$pacienteSelecionado) {
            throw new RuntimeException(
                'Paciente não encontrado ou sem consultas associadas a este médico.'
            );
        }

        $nomePacienteSelecionado = $pacienteSelecionado['nome'];
    }

    // Consulta principal dos históricos clínicos
    $sql = "
        SELECT
            h.id_historico,
            h.id_consulta,
            h.peso,
            h.altura,
            h.temperatura,
            h.pressao,
            h.diagnostico,
            h.tratamento,
            h.observacoes,
            h.created_at,

            c.data_consulta,
            c.hora,
            c.estado,

            p.id_paciente,
            u.nome AS nome_paciente,
            u.telefone AS telefone_paciente

        FROM historico_clinico h

        INNER JOIN consultas c
            ON c.id_consulta = h.id_consulta

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        WHERE c.id_medico = :id_medico
          AND p.deleted_at IS NULL
          AND u.deleted_at IS NULL
    ";

    $parametros = [
        ':id_medico' => $idMedico
    ];

    // Filtrar pelo ID do paciente, quando recebido
    if ($idPaciente !== null && $idPaciente !== false) {
        $sql .= "
            AND p.id_paciente = :id_paciente
        ";

        $parametros[':id_paciente'] = $idPaciente;
    }

    // Pesquisa por nome do paciente
    if ($nomePaciente !== '') {
        $sql .= "
            AND u.nome LIKE :nome_paciente
        ";

        $parametros[':nome_paciente'] = '%' . $nomePaciente . '%';
    }

    // Filtro por data da consulta
    if ($dataConsulta !== '') {

        $dataValida = DateTime::createFromFormat(
            '!Y-m-d',
            $dataConsulta
        );

        if (
            $dataValida &&
            $dataValida->format('Y-m-d') === $dataConsulta
        ) {
            $sql .= "
                AND c.data_consulta = :data_consulta
            ";

            $parametros[':data_consulta'] = $dataConsulta;

        } else {
            $dataConsulta = '';
        }
    }

    $sql .= "
        ORDER BY
            c.data_consulta DESC,
            c.hora DESC,
            h.id_historico DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $historicos = $stmt->fetchAll();

} catch (RuntimeException $e) {

    $mensagemErro = $e->getMessage();

} catch (PDOException $e) {

    error_log(
        'Erro ao consultar histórico clínico: ' . $e->getMessage()
    );

    $mensagemErro = 'Ocorreu um erro ao carregar o histórico clínico.';
}

$totalHistoricos = count($historicos);

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.historico-conteudo {
    padding: 24px;
}

.historico-cabecalho {
    margin-bottom: 24px;
}

.historico-cabecalho h1 {
    margin-bottom: 6px;
}

.historico-painel {
    background: #fff;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

.historico-filtros {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.historico-filtros label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-weight: 600;
}

.historico-filtros input {
    padding: 11px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    width: 100%;
    box-sizing: border-box;
}

.historico-botoes {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.historico-botao {
    display: inline-block;
    padding: 10px 16px;
    border: none;
    border-radius: 7px;
    background: #2563eb;
    color: #fff;
    text-decoration: none;
    cursor: pointer;
}

.historico-botao-secundario {
    background: #64748b;
}

.historico-tabela {
    width: 100%;
    border-collapse: collapse;
}

.historico-tabela th,
.historico-tabela td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: top;
}

.historico-tabela th {
    background: #f8fafc;
}

.historico-resumo {
    margin-bottom: 16px;
    color: #475569;
}

.historico-diagnostico {
    max-width: 250px;
    white-space: normal;
    overflow-wrap: anywhere;
}

.historico-estado {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 600;
}

.historico-vazio {
    text-align: center;
    padding: 25px;
    color: #64748b;
}

.historico-paciente-selecionado {
    margin-bottom: 18px;
    padding: 12px;
    background: #eff6ff;
    border-radius: 8px;
    color: #1e40af;
}

@media (max-width: 700px) {
    .historico-conteudo {
        padding: 14px;
    }

    .historico-filtros {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="historico-conteudo">

    <div class="historico-cabecalho">
        <h1>Histórico Clínico</h1>
        <p>
            Consulte os registos clínicos dos pacientes acompanhados por si.
        </p>
    </div>

    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>

    <?php else: ?>

        <?php if ($idPaciente !== null && $idPaciente !== false): ?>
            <div class="historico-paciente-selecionado">
                <strong>Paciente seleccionado:</strong>
                <?= e($nomePacienteSelecionado) ?>
            </div>
        <?php endif; ?>

        <!-- Filtros -->
        <section class="historico-painel">

            <h2>Pesquisar histórico clínico</h2>

            <form method="GET" action="historico-clinico.php">

                <?php if ($idPaciente !== null && $idPaciente !== false): ?>
                    <input
                        type="hidden"
                        name="id_paciente"
                        value="<?= (int) $idPaciente ?>"
                    >
                <?php endif; ?>

                <div class="historico-filtros">

                    <label for="paciente">
                        Nome do paciente

                        <input
                            type="text"
                            name="paciente"
                            id="paciente"
                            value="<?= e($nomePaciente) ?>"
                            placeholder="Introduza o nome do paciente"
                        >
                    </label>

                    <label for="data">
                        Data da consulta

                        <input
                            type="date"
                            name="data"
                            id="data"
                            value="<?= e($dataConsulta) ?>"
                        >
                    </label>

                </div>

                <div class="historico-botoes">

                    <button
                        type="submit"
                        class="historico-botao"
                    >
                        Pesquisar
                    </button>

                    <a
                        href="<?= $idPaciente !== null && $idPaciente !== false
                            ? 'historico-clinico.php?id_paciente=' . (int) $idPaciente
                            : 'historico-clinico.php' ?>"
                        class="historico-botao historico-botao-secundario"
                    >
                        Limpar filtros
                    </a>

                </div>

            </form>

        </section>

        <!-- Lista de históricos -->
        <section class="historico-painel">

            <h2>Registos clínicos</h2>

            <p class="historico-resumo">
                Total de registos encontrados:
                <strong><?= $totalHistoricos ?></strong>
            </p>

            <div class="table-responsive">

                <table class="historico-tabela">

                    <thead>
                        <tr>
                            <th>Paciente</th>
                            <th>Data</th>
                            <th>Hora</th>
                            <th>Diagnóstico</th>
                            <th>Estado da consulta</th>
                            <th>Acções</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($historicos)): ?>

                            <tr>
                                <td colspan="6" class="historico-vazio">
                                    Não existem registos clínicos para os filtros seleccionados.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($historicos as $historico): ?>

                                <tr>

                                    <td>
                                        <?= e($historico['nome_paciente']) ?>
                                    </td>

                                    <td>
                                        <?= e(date(
                                            'd/m/Y',
                                            strtotime($historico['data_consulta'])
                                        )) ?>
                                    </td>

                                    <td>
                                        <?= e(substr(
                                            $historico['hora'],
                                            0,
                                            5
                                        )) ?>
                                    </td>

                                    <td class="historico-diagnostico">
                                        <?= e(
                                            $historico['diagnostico']
                                            ?: 'Não registado'
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="historico-estado">
                                            <?= e($historico['estado']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="detalhes_consulta.php?id=<?= (int) $historico['id_consulta'] ?>"
                                            class="historico-botao"
                                        >
                                            Ver registo
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>