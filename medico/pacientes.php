<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Meus Pacientes';
$menuActivo = 'medico/pacientes.php';

$pesquisa = trim($_GET['q'] ?? '');
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = 15;
$pacientes = [];
$total = 0;
$totalPaginas = 1;
$mensagemErro = '';

try {

    // Identificar o médico autenticado
    $stmtMedico = $pdo->prepare("
        SELECT id_medico
        FROM medicos
        WHERE id_utilizador = ?
        LIMIT 1
    ");

    $stmtMedico->execute([utilizador_actual_id()]);
    $medico = $stmtMedico->fetch(PDO::FETCH_ASSOC);

    if (!$medico) {
        throw new RuntimeException(
            'Não foi possível identificar o médico autenticado.'
        );
    }

    $idMedico = (int) $medico['id_medico'];

    // Base da consulta
    $from = "
        FROM consultas c
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
    ";

    $where = "
        WHERE c.id_medico = ?
          AND c.estado <> 'Cancelada'
          AND pa.deleted_at IS NULL
          AND up.deleted_at IS NULL
    ";

    $params = [$idMedico];

    // Pesquisa por nome
    if ($pesquisa !== '') {
        $where .= " AND up.nome LIKE ? ";
        $params[] = '%' . $pesquisa . '%';
    }

    // Total de pacientes
    $stmtTotal = $pdo->prepare("
        SELECT COUNT(DISTINCT pa.id_paciente)
        $from
        $where
    ");

    $stmtTotal->execute($params);
    $total = (int) $stmtTotal->fetchColumn();

    // Paginação
    $totalPaginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $totalPaginas);
    $offset = ($pagina - 1) * $porPagina;

    // Listagem de pacientes
    $sql = "
        SELECT
            pa.id_paciente,
            up.nome,
            pa.sexo,
            pa.data_nascimento,
            COUNT(c.id_consulta) AS total_consultas,
            MAX(c.data_consulta) AS ultima_consulta

        $from

        $where

        GROUP BY
            pa.id_paciente,
            up.nome,
            pa.sexo,
            pa.data_nascimento

        ORDER BY up.nome ASC

        LIMIT $porPagina OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $pacientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('Erro na página de pacientes do médico: ' . $e->getMessage());

    $mensagemErro = 'Ocorreu um erro ao carregar os pacientes.';
}

// Escape de texto
function escapar_paciente($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Calcular idade
function idade_paciente($dataNascimento): string
{
    if (empty($dataNascimento)) {
        return 'N/D';
    }

    try {
        $data = new DateTime($dataNascimento);
        $hoje = new DateTime();

        return (string) $data->diff($hoje)->y;

    } catch (Throwable $e) {
        return 'N/D';
    }
}

// Formatar data
function formatar_data_paciente($data): string
{
    if (empty($data)) {
        return 'N/D';
    }

    $timestamp = strtotime((string) $data);

    if ($timestamp === false) {
        return 'N/D';
    }

    return date('d/m/Y', $timestamp);
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Pacientes</h1>
        <p>Pacientes com consultas associadas a si.</p>
    </div>
</section>

<?php if ($mensagemErro !== ''): ?>

    <section class="panel">
        <div class="alerta erro">
            <?= escapar_paciente($mensagemErro) ?>
        </div>
    </section>

<?php else: ?>

    <section class="panel">

        <!-- Pesquisa -->
        <form class="filters" method="get">

            <div class="field">
                <label for="q">Pesquisar paciente</label>

                <input
                    type="text"
                    id="q"
                    name="q"
                    value="<?= escapar_paciente($pesquisa) ?>"
                    placeholder="Nome do paciente"
                >
            </div>

            <button class="btn btn-light" type="submit">
                Filtrar
            </button>

            <?php if ($pesquisa !== ''): ?>

                <a
                    href="pacientes.php"
                    class="btn btn-light"
                >
                    Limpar
                </a>

            <?php endif; ?>

        </form>

        <!-- Estatística -->
        <div class="resumo-pacientes">
            <strong>Total de pacientes:</strong>
            <?= $total ?>
        </div>

        <!-- Tabela -->
        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Paciente</th>
                        <th>Idade</th>
                        <th>Consultas</th>
                        <th>Última consulta</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($pacientes)): ?>

                        <tr>
                            <td colspan="5" class="empty">
                                Nenhum paciente encontrado.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($pacientes as $p): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= escapar_paciente($p['nome']) ?>
                                    </strong>

                                    <br>

                                    <small>
                                        <?= escapar_paciente($p['sexo']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= idade_paciente(
                                        $p['data_nascimento']
                                    ) ?> anos
                                </td>

                                <td>
                                    <?= (int) $p['total_consultas'] ?>
                                </td>

                                <td>
                                    <?= formatar_data_paciente(
                                        $p['ultima_consulta']
                                    ) ?>
                                </td>

                                <td class="actions">

                                    <a
                                        href="historico-clinico.php?id_paciente=<?= (int) $p['id_paciente'] ?>"
                                        class="botao-historico-paciente"
                                    >
                                        Histórico clínico
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- Paginação -->
        <?php if ($totalPaginas > 1): ?>

            <div class="paginacao-pacientes">

                <?php if ($pagina > 1): ?>

                    <a
                        class="btn btn-light"
                        href="?q=<?= urlencode($pesquisa) ?>&pagina=<?= $pagina - 1 ?>"
                    >
                        Anterior
                    </a>

                <?php endif; ?>

                <span>
                    Página <?= $pagina ?> de <?= $totalPaginas ?>
                </span>

                <?php if ($pagina < $totalPaginas): ?>

                    <a
                        class="btn btn-light"
                        href="?q=<?= urlencode($pesquisa) ?>&pagina=<?= $pagina + 1 ?>"
                    >
                        Próxima
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

<?php endif; ?>

<style>

    .resumo-pacientes {
        padding: 15px 0;
        margin-top: 10px;
    }

    .paginacao-pacientes {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 15px;
        flex-wrap: wrap;
        margin-top: 20px;
    }

    .alerta.erro {
        padding: 15px;
        border-radius: 8px;
        background: #fee2e2;
        color: #991b1b;
    }

    /* Botão Histórico Clínico */
    .botao-historico-paciente {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;

        padding: 9px 14px;
        border-radius: 8px;

        background-color: #2563eb !important;
        color: #ffffff !important;

        text-decoration: none !important;
        font-size: 13px;
        font-weight: 600;

        border: 1px solid #2563eb;
        white-space: nowrap;

        cursor: pointer;

        transition:
            background-color .2s ease,
            transform .2s ease,
            box-shadow .2s ease;
    }

    .botao-historico-paciente:hover {
        background-color: #1d4ed8 !important;
        border-color: #1d4ed8;
        color: #ffffff !important;

        transform: translateY(-1px);

        box-shadow: 0 4px 8px rgba(37, 99, 235, .20);
    }

    .botao-historico-paciente:focus {
        outline: 3px solid rgba(37, 99, 235, .25);
        outline-offset: 2px;
    }

    .botao-historico-paciente:active {
        transform: translateY(0);
    }

</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
