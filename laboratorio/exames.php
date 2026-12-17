<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Exames';
$menuActivo = 'laboratorio/exames.php';

$estados = [
    'Pendente',
    'Em processamento',
    'Aguardando validação',
    'Rejeitado',
    'Validado',
    'Cancelado'
];

$estadoFiltro = trim((string) ($_GET['estado'] ?? ''));
$tipoFiltro = trim((string) ($_GET['tipo'] ?? ''));

if (!in_array($estadoFiltro, $estados, true)) {
    $estadoFiltro = '';
}

$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT);
$pagina = ($pagina && $pagina > 0) ? $pagina : 1;

$limite = 10;
$offset = ($pagina - 1) * $limite;

$mensagemErro = '';
$exames = [];
$totalRegistos = 0;
$totalPaginas = 1;
$tiposExame = [];
$estatisticas = [];

try {
    /* Tipos de exames disponíveis */
    $stmtTipos = $pdo->query("
        SELECT DISTINCT tipo_exame
        FROM pedidos_exames
        WHERE tipo_exame IS NOT NULL
          AND tipo_exame <> ''
        ORDER BY tipo_exame ASC
    ");

    $tiposExame = $stmtTipos->fetchAll(PDO::FETCH_COLUMN);

    /* Estatísticas dos exames */
    $stmtEstatisticas = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(estado = 'Pendente'), 0) AS pendentes,
            COALESCE(SUM(estado = 'Em processamento'), 0) AS em_processamento,
            COALESCE(SUM(estado = 'Aguardando validação'), 0) AS aguardando_validacao,
            COALESCE(SUM(estado = 'Rejeitado'), 0) AS rejeitados,
            COALESCE(SUM(estado = 'Validado'), 0) AS validados,
            COALESCE(SUM(estado = 'Cancelado'), 0) AS cancelados
        FROM pedidos_exames
    ");

    $estatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC) ?: [];

    /* Construção dos filtros */
    $condicoes = [];
    $parametros = [];

    if ($estadoFiltro !== '') {
        $condicoes[] = 'pe.estado = ?';
        $parametros[] = $estadoFiltro;
    }

    if ($tipoFiltro !== '') {
        $condicoes[] = 'pe.tipo_exame = ?';
        $parametros[] = $tipoFiltro;
    }

    $where = $condicoes
        ? 'WHERE ' . implode(' AND ', $condicoes)
        : '';

    /* Total de registos */
    $stmtTotal = $pdo->prepare("
        SELECT COUNT(*)
        FROM pedidos_exames pe
        $where
    ");

    $stmtTotal->execute($parametros);
    $totalRegistos = (int) $stmtTotal->fetchColumn();

    $totalPaginas = max(1, (int) ceil($totalRegistos / $limite));

    if ($pagina > $totalPaginas) {
        $pagina = $totalPaginas;
        $offset = ($pagina - 1) * $limite;
    }

    /* Lista de exames */
    $sql = "
        SELECT
            pe.id_pedido,
            pe.id_consulta,
            pe.tipo_exame,
            pe.descricao,
            pe.data_pedido,
            pe.estado,
            p.nome AS nome_paciente,
            m.nome AS nome_medico
        FROM pedidos_exames pe
        INNER JOIN consultas c
            ON c.id_consulta = pe.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores p
            ON p.id_utilizador = pa.id_utilizador
        INNER JOIN medicos md
            ON md.id_medico = c.id_medico
        INNER JOIN utilizadores m
            ON m.id_utilizador = md.id_utilizador
        $where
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

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $exames = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Erro em laboratorio/exames.php: ' . $e->getMessage());
    $mensagemErro = 'Não foi possível carregar os exames. Tente novamente.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">

    <div class="page-header">
        <div>
            <h1>Gestão de Exames</h1>
            <p>Acompanhe os exames solicitados pelos médicos.</p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- Estatísticas -->

    <div class="row g-3 mb-4">

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Total de exames</small>
                    <h3><?= (int) ($estatisticas['total'] ?? 0) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Pendentes</small>
                    <h3 class="text-warning">
                        <?= (int) ($estatisticas['pendentes'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Em processamento</small>
                    <h3 class="text-primary">
                        <?= (int) ($estatisticas['em_processamento'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Aguardam validação</small>
                    <h3 class="text-info">
                        <?= (int) ($estatisticas['aguardando_validacao'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card border-danger">
                <div class="card-body">
                    <small>Rejeitados</small>
                    <h3 class="text-danger">
                        <?= (int) ($estatisticas['rejeitados'] ?? 0) ?>
                    </h3>
                    <small class="text-muted">
                        Necessitam de correcção
                    </small>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Validados</small>
                    <h3 class="text-success">
                        <?= (int) ($estatisticas['validados'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4 col-lg-2">
            <div class="card">
                <div class="card-body">
                    <small>Cancelados</small>
                    <h3 class="text-secondary">
                        <?= (int) ($estatisticas['cancelados'] ?? 0) ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>

    <!-- Filtros -->

    <div class="card mb-4">
        <div class="card-body">

            <h5 class="mb-3">Filtrar exames</h5>

            <form method="GET" action="">

                <div class="row g-3">

                    <div class="col-md-5">
                        <label for="tipo" class="form-label">
                            Tipo de exame
                        </label>

                        <select name="tipo" id="tipo" class="form-select">
                            <option value="">Todos os tipos</option>

                            <?php foreach ($tiposExame as $tipo): ?>
                                <option
                                    value="<?= e($tipo) ?>"
                                    <?= $tipoFiltro === $tipo ? 'selected' : '' ?>
                                >
                                    <?= e($tipo) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label for="estado" class="form-label">
                            Estado
                        </label>

                        <select name="estado" id="estado" class="form-select">
                            <option value="">Todos os estados</option>

                            <?php foreach ($estados as $estado): ?>
                                <option
                                    value="<?= e($estado) ?>"
                                    <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                                >
                                    <?= e($estado) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            Filtrar
                        </button>
                    </div>

                </div>

                <?php if ($estadoFiltro !== '' || $tipoFiltro !== ''): ?>
                    <div class="mt-3">
                        <a
                            href="<?= e($baseUrl . '/laboratorio/exames.php') ?>"
                            class="btn btn-sm btn-outline-secondary"
                        >
                            Limpar filtros
                        </a>
                    </div>
                <?php endif; ?>

            </form>

        </div>
    </div>

    <!-- Lista de exames -->

    <div class="card">

        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Lista de exames</h5>
            <span class="badge bg-secondary">
                <?= $totalRegistos ?> registo(s)
            </span>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Pedido</th>
                            <th>Paciente</th>
                            <th>Médico</th>
                            <th>Tipo de exame</th>
                            <th>Data do pedido</th>
                            <th>Estado</th>
                            <th>Acção</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!$exames): ?>

                        <tr>
                            <td colspan="7" class="text-center py-4">
                                Não existem exames para apresentar.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($exames as $exame): ?>

                            <?php
                            $classesEstado = [
                                'Pendente' => 'bg-warning text-dark',
                                'Em processamento' => 'bg-info text-dark',
                                'Aguardando validação' => 'bg-primary',
                                'Rejeitado' => 'bg-danger',
                                'Validado' => 'bg-success',
                                'Cancelado' => 'bg-secondary'
                            ];

                            $classe = $classesEstado[$exame['estado']]
                                ?? 'bg-secondary';

                            $rejeitado = $exame['estado'] === 'Rejeitado';
                            ?>

                            <tr class="<?= $rejeitado ? 'table-danger' : '' ?>">

                                <td>
                                    #<?= (int) $exame['id_pedido'] ?>
                                </td>

                                <td>
                                    <?= e($exame['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($exame['nome_medico']) ?>
                                </td>

                                <td>
                                    <strong><?= e($exame['tipo_exame']) ?></strong>

                                    <?php if (!empty($exame['descricao'])): ?>
                                        <br>
                                        <small class="text-muted">
                                            <?= e($exame['descricao']) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($exame['data_pedido'])
                                    )) ?>
                                </td>

                                <td>
                                    <span class="badge <?= e($classe) ?>">
                                        <?= e($exame['estado']) ?>
                                    </span>

                                    <?php if ($rejeitado): ?>
                                        <small class="d-block text-danger mt-1">
                                            Requer correcção
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <a
                                        href="<?= e($baseUrl . '/laboratorio/detalhes_pedido.php?id=' . (int) $exame['id_pedido']) ?>"
                                        class="btn btn-sm btn-outline-primary"
                                    >
                                        Ver detalhes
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

                <nav aria-label="Paginação dos exames">
                    <ul class="pagination justify-content-center mt-3">

                        <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>

                            <li class="page-item <?= $pagina === $i ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= e(http_build_query([
                                        'tipo' => $tipoFiltro,
                                        'estado' => $estadoFiltro,
                                        'pagina' => $i
                                    ])) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                    </ul>
                </nav>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
