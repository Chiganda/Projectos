<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Auditoria do Sistema';

$mensagem = '';
$registos = [];

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');
$pesquisa = trim($_GET['pesquisa'] ?? '');
$tabela = trim($_GET['tabela'] ?? '');

$quantidadeRegistos = 0;
$tabelasDisponiveis = [];
$utilizadoresDisponiveis = [];
$idUtilizadorFiltro = (int) (filter_input(INPUT_GET, 'utilizador', FILTER_VALIDATE_INT) ?: 0);

if (!validar_data($dataInicio) || !validar_data($dataFim)) {
    $mensagem = 'Introduza datas válidas.';
    $dataInicio = '';
    $dataFim = '';
}

if (
    $dataInicio !== ''
    && $dataFim !== ''
    && $dataInicio > $dataFim
) {
    $mensagem = 'A data inicial não pode ser posterior à data final.';
    $dataInicio = '';
    $dataFim = '';
}

try {

    // Construir filtros.
    $where = [];
    $params = [];

    if ($dataInicio !== '') {
        $where[] = 'a.data_hora >= ?';
        $params[] = $dataInicio . ' 00:00:00';
    }

    if ($dataFim !== '') {
        $where[] = 'a.data_hora <= ?';
        $params[] = $dataFim . ' 23:59:59';
    }

    if ($pesquisa !== '') {
        $where[] = "(
            u.nome LIKE ?
            OR a.acao LIKE ?
            OR a.tabela LIKE ?
        )";

        $termo = '%' . $pesquisa . '%';

        $params[] = $termo;
        $params[] = $termo;
        $params[] = $termo;
    }

    if ($tabela !== '') {
        $where[] = 'a.tabela = ?';
        $params[] = $tabela;
    }

    if ($idUtilizadorFiltro > 0) {
        $where[] = 'a.id_utilizador = ?';
        $params[] = $idUtilizadorFiltro;
    }

    $whereSQL = $where
        ? 'WHERE ' . implode(' AND ', $where)
        : '';

    // Quantidade de registos encontrados.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM auditoria a
        LEFT JOIN utilizadores u
            ON u.id_utilizador = a.id_utilizador
        $whereSQL
    ");

    $stmt->execute($params);

    $quantidadeRegistos = (int) $stmt->fetchColumn();

    // Consultar registos de auditoria.
    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.id_utilizador,
            a.acao,
            a.tabela,
            a.valor_anterior,
            a.valor_novo,
            a.data_hora,
            u.nome AS nome_utilizador
        FROM auditoria a
        LEFT JOIN utilizadores u
            ON u.id_utilizador = a.id_utilizador
        $whereSQL
        ORDER BY a.data_hora DESC, a.id DESC
        LIMIT 200
    ");

    $stmt->execute($params);

    $registos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Obter as tabelas disponíveis para o filtro.
    $stmt = $pdo->query("
        SELECT DISTINCT tabela
        FROM auditoria
        WHERE tabela IS NOT NULL
          AND tabela <> ''
        ORDER BY tabela ASC
    ");

    $tabelasDisponiveis = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Utilizadores que têm actividade registada (filtro por utilizador).
    $stmt = $pdo->query("
        SELECT DISTINCT u.id_utilizador, u.nome
        FROM auditoria a
        INNER JOIN utilizadores u
            ON u.id_utilizador = a.id_utilizador
        ORDER BY u.nome ASC
    ");

    $utilizadoresDisponiveis = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $erro) {

    error_log('Erro ao carregar auditoria: ' . $erro->getMessage());

    $mensagem = 'Não foi possível carregar os registos de auditoria. Verifique a estrutura da tabela auditoria.';
}

// Preparar valores JSON para apresentação.
function formatarAuditoriaJSON($valor)
{
    if ($valor === null || $valor === '') {
        return 'Sem informação';
    }

    $dados = json_decode($valor, true);

    if (json_last_error() === JSON_ERROR_NONE) {
        return json_encode(
            $dados,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        );
    }

    return $valor;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h2>Auditoria do Sistema</h2>
            <p>Histórico das operações e alterações realizadas no SisClinic VMC.</p>
        </div>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert alert-danger">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMO -->
    <div class="stats-grid">

        <div class="stat-card">
            <h4>Registos encontrados</h4>
            <h2><?= $quantidadeRegistos ?></h2>
        </div>

        <div class="stat-card">
            <h4>Registos apresentados</h4>
            <h2><?= count($registos) ?></h2>
        </div>

    </div>

    <!-- FILTROS -->
    <section class="recent-section">

        <h3>Pesquisar actividades</h3>

        <form method="GET" action="auditoria.php">

            <div class="form-grid">

                <div class="form-group">
                    <label for="pesquisa">Utilizador ou operação</label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        value="<?= e($pesquisa) ?>"
                        placeholder="Pesquisar..."
                    >
                </div>

                <div class="form-group">
                    <label for="tabela">Tabela afectada</label>

                    <select name="tabela" id="tabela">
                        <option value="">Todas as tabelas</option>

                        <?php foreach ($tabelasDisponiveis as $nomeTabela): ?>
                            <option
                                value="<?= e($nomeTabela) ?>"
                                <?= $tabela === $nomeTabela ? 'selected' : '' ?>
                            >
                                <?= e($nomeTabela) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="utilizador">Utilizador</label>

                    <select name="utilizador" id="utilizador">
                        <option value="">Todos os utilizadores</option>

                        <?php foreach ($utilizadoresDisponiveis as $u): ?>
                            <option
                                value="<?= (int) $u['id_utilizador'] ?>"
                                <?= $idUtilizadorFiltro === (int) $u['id_utilizador'] ? 'selected' : '' ?>
                            >
                                <?= e($u['nome']) ?>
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
                    Pesquisar
                </button>

                <a href="auditoria.php" class="btn-secondary">
                    Limpar filtros
                </a>

            </div>

        </form>

    </section>

    <!-- HISTÓRICO -->
    <section class="recent-section">

        <h3>Histórico de actividades</h3>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Utilizador</th>
                        <th>Operação</th>
                        <th>Tabela</th>
                        <th>Data e hora</th>
                        <th>Detalhes</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($registos)): ?>

                        <tr>
                            <td colspan="5">
                                Ainda não existem registos de auditoria para apresentar.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($registos as $registo): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $registo['nome_utilizador']
                                        ?: 'Utilizador indisponível'
                                    ) ?>
                                </td>

                                <td>
                                    <?= e($registo['acao']) ?>
                                </td>

                                <td>
                                    <?= e($registo['tabela']) ?>
                                </td>

                                <td>
                                    <?= date(
                                        'd/m/Y H:i:s',
                                        strtotime($registo['data_hora'])
                                    ) ?>
                                </td>

                                <td>
                                    <details>
                                        <summary>Ver alterações</summary>

                                        <div style="min-width:250px; margin-top:12px;">

                                            <strong>Identificador:</strong>
                                            <?= (int) $registo['id'] ?>

                                            <p>
                                                <strong>Valores anteriores:</strong>
                                            </p>

                                            <pre style="white-space:pre-wrap; overflow-wrap:anywhere;"><?= e(formatarAuditoriaJSON($registo['valor_anterior'])) ?></pre>

                                            <p>
                                                <strong>Valores novos:</strong>
                                            </p>

                                            <pre style="white-space:pre-wrap; overflow-wrap:anywhere;"><?= e(formatarAuditoriaJSON($registo['valor_novo'])) ?></pre>

                                        </div>

                                    </details>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <?php if ($quantidadeRegistos > 200): ?>
            <p>
                <small>
                    São apresentados os 200 registos mais recentes.
                    Utilize os filtros para localizar outros registos.
                </small>
            </p>
        <?php endif; ?>

    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
