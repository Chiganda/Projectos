<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Pedidos de Exames';
$menuActivo = 'laboratorio/pedidos.php';

$pedidos = [];
$totalRegistos = 0;
$totalPaginas = 1;
$estatisticas = [];

$mensagemErro = '';

/* Escape de valores */
function lab_pedidos_e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/* Filtros */
$pesquisa = trim((string) ($_GET['q'] ?? ''));
$estadoFiltro = trim((string) ($_GET['estado'] ?? ''));

$estadosValidos = [
    'Pendente',
    'Em processamento',
    'Aguardando validação',
    'Rejeitado',
    'Validado',
    'Cancelado'
];

if (!in_array($estadoFiltro, $estadosValidos, true)) {
    $estadoFiltro = '';
}

/* Paginação */
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$limite = 10;
$offset = ($pagina - 1) * $limite;

/* Construção dos filtros SQL */
$where = [];
$params = [];

if ($pesquisa !== '') {
    $where[] = "(
        up.nome LIKE ?
        OR um.nome LIKE ?
        OR pe.tipo_exame LIKE ?
        OR pe.descricao LIKE ?
        OR CAST(pe.id_pedido AS CHAR) LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($estadoFiltro !== '') {
    $where[] = 'pe.estado = ?';
    $params[] = $estadoFiltro;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    /* Estatísticas gerais */
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(pe.estado = 'Pendente'), 0) AS pendentes,
            COALESCE(SUM(pe.estado = 'Em processamento'), 0) AS em_processamento,
            COALESCE(SUM(pe.estado = 'Aguardando validação'), 0) AS aguardando_validacao,
            COALESCE(SUM(pe.estado = 'Rejeitado'), 0) AS rejeitados,
            COALESCE(SUM(pe.estado = 'Validado'), 0) AS validados,
            COALESCE(SUM(pe.estado = 'Cancelado'), 0) AS cancelados
        FROM pedidos_exames pe
    ");

    $estatisticas = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    /* Contar resultados para paginação */
    $sqlContagem = "
        SELECT COUNT(*)
        FROM pedidos_exames pe
        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta
        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador
        INNER JOIN medicos m
            ON m.id_medico = c.id_medico
        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador
        $whereSql
    ";

    $stmt = $pdo->prepare($sqlContagem);
    $stmt->execute($params);

    $totalRegistos = (int) $stmt->fetchColumn();

    $totalPaginas = max(1, (int) ceil($totalRegistos / $limite));

    if ($pagina > $totalPaginas) {
        $pagina = $totalPaginas;
        $offset = ($pagina - 1) * $limite;
    }

    /* Listar pedidos */
    $sqlPedidos = "
        SELECT
            pe.id_pedido,
            pe.id_consulta,
            pe.tipo_exame,
            pe.descricao,
            pe.data_pedido,
            pe.estado,
            pe.resultado,

            c.data_consulta,
            c.hora,

            p.id_paciente,
            up.nome AS nome_paciente,

            m.id_medico,
            um.nome AS nome_medico

        FROM pedidos_exames pe

        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores up
            ON up.id_utilizador = p.id_utilizador

        INNER JOIN medicos m
            ON m.id_medico = c.id_medico

        INNER JOIN utilizadores um
            ON um.id_utilizador = m.id_utilizador

        $whereSql

        ORDER BY
            CASE pe.estado
                WHEN 'Pendente' THEN 1
                WHEN 'Em processamento' THEN 2
                WHEN 'Aguardando validação' THEN 3
                WHEN 'Rejeitado' THEN 4
                WHEN 'Validado' THEN 5
                WHEN 'Cancelado' THEN 6
                ELSE 7
            END,
            pe.data_pedido DESC,
            pe.id_pedido DESC

        LIMIT $limite OFFSET $offset
    ";

    $stmt = $pdo->prepare($sqlPedidos);
    $stmt->execute($params);

    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Erro em laboratorio/pedidos.php: ' . $e->getMessage());
    $mensagemErro = 'Não foi possível carregar os pedidos de exames. Tente novamente.';
}

/* Preparar parâmetros da paginação */
$queryBase = [];

if ($pesquisa !== '') {
    $queryBase['q'] = $pesquisa;
}

if ($estadoFiltro !== '') {
    $queryBase['estado'] = $estadoFiltro;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">

    <div class="row">

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 pb-3">

                <div>
                    <h2>Pedidos de Exames</h2>
                    <p class="text-muted mb-0">
                        Consulta e acompanhamento dos pedidos enviados pelos médicos.
                    </p>
                </div>

            </div>

            <?php if ($mensagemErro !== ''): ?>
                <div class="alert alert-danger">
                    <?= lab_pedidos_e($mensagemErro) ?>
                </div>
            <?php endif; ?>

            <!-- Estatísticas -->

            <div class="row g-3 mb-4">

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Total de pedidos</h6>
                            <h3><?= (int) ($estatisticas['total'] ?? 0) ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Pendentes</h6>
                            <h3 class="text-warning">
                                <?= (int) ($estatisticas['pendentes'] ?? 0) ?>
                            </h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Em processamento</h6>
                            <h3 class="text-primary">
                                <?= (int) ($estatisticas['em_processamento'] ?? 0) ?>
                            </h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Aguardando validação</h6>
                            <h3 class="text-info">
                                <?= (int) ($estatisticas['aguardando_validacao'] ?? 0) ?>
                            </h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Rejeitados</h6>
                            <h3 class="text-danger">
                                <?= (int) ($estatisticas['rejeitados'] ?? 0) ?>
                            </h3>
                            <small class="text-muted">
                                Necessitam de correcção
                            </small>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Validados</h6>
                            <h3 class="text-success">
                                <?= (int) ($estatisticas['validados'] ?? 0) ?>
                            </h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 col-lg">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6 class="text-muted">Cancelados</h6>
                            <h3 class="text-secondary">
                                <?= (int) ($estatisticas['cancelados'] ?? 0) ?>
                            </h3>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Pesquisa e filtros -->

            <div class="card shadow-sm mb-4">

                <div class="card-header">
                    <h5 class="mb-0">Pesquisar pedidos</h5>
                </div>

                <div class="card-body">

                    <form method="GET" class="row g-3">

                        <div class="col-md-7">

                            <label for="q" class="form-label">
                                Paciente, médico, exame ou número do pedido
                            </label>

                            <input
                                type="text"
                                name="q"
                                id="q"
                                class="form-control"
                                value="<?= lab_pedidos_e($pesquisa) ?>"
                                placeholder="Introduza o termo de pesquisa..."
                            >

                        </div>

                        <div class="col-md-3">

                            <label for="estado" class="form-label">
                                Estado
                            </label>

                            <select
                                name="estado"
                                id="estado"
                                class="form-select"
                            >

                                <option value="">Todos os estados</option>

                                <?php foreach ($estadosValidos as $estado): ?>

                                    <option
                                        value="<?= lab_pedidos_e($estado) ?>"
                                        <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                                    >
                                        <?= lab_pedidos_e($estado) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-2 d-flex align-items-end">

                            <button
                                type="submit"
                                class="btn btn-primary w-100"
                            >
                                Pesquisar
                            </button>

                        </div>

                    </form>

                    <?php if ($pesquisa !== '' || $estadoFiltro !== ''): ?>

                        <div class="mt-3">
                            <a
                                href="<?= lab_pedidos_e($baseUrl . '/laboratorio/pedidos.php') ?>"
                                class="btn btn-sm btn-outline-secondary"
                            >
                                Limpar filtros
                            </a>
                        </div>

                    <?php endif; ?>

                </div>

            </div>

            <!-- Lista de pedidos -->

            <div class="card shadow-sm mb-4">

                <div class="card-header d-flex justify-content-between align-items-center">

                    <h5 class="mb-0">Pedidos registados</h5>

                    <span class="badge bg-secondary">
                        <?= $totalRegistos ?> registo(s)
                    </span>

                </div>

                <div class="card-body">

                    <?php if (empty($pedidos)): ?>

                        <div class="alert alert-info mb-0">
                            Não existem pedidos de exames para apresentar.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">

                            <table class="table table-striped table-hover align-middle">

                                <thead>
                                    <tr>
                                        <th>N.º</th>
                                        <th>Paciente</th>
                                        <th>Exame</th>
                                        <th>Médico</th>
                                        <th>Data do pedido</th>
                                        <th>Estado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($pedidos as $pedido): ?>

                                        <?php
                                        $corEstado = match ($pedido['estado']) {
                                            'Pendente' => 'warning',
                                            'Em processamento' => 'primary',
                                            'Aguardando validação' => 'info',
                                            'Rejeitado' => 'danger',
                                            'Validado' => 'success',
                                            'Cancelado' => 'secondary',
                                            default => 'secondary'
                                        };
                                        ?>

                                        <tr class="<?= $pedido['estado'] === 'Rejeitado' ? 'table-danger' : '' ?>">

                                            <td>
                                                #<?= (int) $pedido['id_pedido'] ?>
                                            </td>

                                            <td>
                                                <strong>
                                                    <?= lab_pedidos_e($pedido['nome_paciente']) ?>
                                                </strong>

                                                <small class="d-block text-muted">
                                                    Paciente #<?= (int) $pedido['id_paciente'] ?>
                                                </small>
                                            </td>

                                            <td>
                                                <strong>
                                                    <?= lab_pedidos_e($pedido['tipo_exame']) ?>
                                                </strong>

                                                <?php if (!empty($pedido['descricao'])): ?>
                                                    <small class="d-block text-muted">
                                                        Possui observações
                                                    </small>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?= lab_pedidos_e($pedido['nome_medico']) ?>
                                            </td>

                                            <td>
                                                <?= lab_pedidos_e(
                                                    date(
                                                        'd/m/Y H:i',
                                                        strtotime($pedido['data_pedido'])
                                                    )
                                                ) ?>
                                            </td>

                                            <td>
                                                <span class="badge bg-<?= $corEstado ?>">
                                                    <?= lab_pedidos_e($pedido['estado']) ?>
                                                </span>

                                                <?php if ($pedido['estado'] === 'Rejeitado'): ?>
                                                    <small class="d-block text-danger mt-1">
                                                        Requer correcção
                                                    </small>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <a
                                                    href="<?= lab_pedidos_e(
                                                        $baseUrl . '/laboratorio/detalhes_pedido.php?id=' . (int) $pedido['id_pedido']
                                                    ) ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                >
                                                    Ver detalhes
                                                </a>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

            <!-- Paginação -->

            <?php if ($totalPaginas > 1): ?>

                <nav aria-label="Paginação dos pedidos">

                    <ul class="pagination justify-content-center">

                        <?php if ($pagina > 1): ?>

                            <li class="page-item">

                                <a
                                    class="page-link"
                                    href="?<?= lab_pedidos_e(
                                        http_build_query(
                                            array_merge($queryBase, ['pagina' => $pagina - 1])
                                        )
                                    ) ?>"
                                >
                                    Anterior
                                </a>

                            </li>

                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>

                            <li class="page-item <?= $i === $pagina ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= lab_pedidos_e(
                                        http_build_query(
                                            array_merge($queryBase, ['pagina' => $i])
                                        )
                                    ) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <?php if ($pagina < $totalPaginas): ?>

                            <li class="page-item">

                                <a
                                    class="page-link"
                                    href="?<?= lab_pedidos_e(
                                        http_build_query(
                                            array_merge($queryBase, ['pagina' => $pagina + 1])
                                        )
                                    ) ?>"
                                >
                                    Próxima
                                </a>

                            </li>

                        <?php endif; ?>

                    </ul>

                </nav>

            <?php endif; ?>

        </main>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
