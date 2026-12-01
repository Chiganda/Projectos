<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Relatórios Médicos';
$menuActivo = 'medico/relatorios.php';

$mensagemErro = '';

$relatorios = [];
$estatisticas = [];

$idUtilizador = utilizador_actual_id();

/* Identificar o médico autenticado */
$stmt = $pdo->prepare("
    SELECT id_medico
    FROM medicos
    WHERE id_utilizador = ?
      AND deleted_at IS NULL
    LIMIT 1
");

$stmt->execute([$idUtilizador]);
$medico = $stmt->fetch();

if (!$medico) {
    http_response_code(403);
    exit('Perfil médico não encontrado.');
}

$idMedico = (int) $medico['id_medico'];

/* Função de escape */
function relatorio_e(mixed $valor): string
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* Validar datas */
function relatorio_data_valida(string $data): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return false;
    }

    $partes = explode('-', $data);

    return checkdate(
        (int) $partes[1],
        (int) $partes[2],
        (int) $partes[0]
    );
}

/* Receber filtros */
$dataInicial = trim($_GET['data_inicial'] ?? '');
$dataFinal = trim($_GET['data_final'] ?? '');
$pesquisa = trim($_GET['q'] ?? '');
$estadoFiltro = trim($_GET['estado'] ?? '');

$estadosValidos = [
    'Marcada',
    'Remarcada',
    'Cancelada',
    'Concluída'
];

/* Validar estado */
if (!in_array($estadoFiltro, $estadosValidos, true)) {
    $estadoFiltro = '';
}

/* Validar intervalo de datas */
if ($dataInicial !== '' && !relatorio_data_valida($dataInicial)) {
    $mensagemErro = 'A data inicial indicada é inválida.';
}

if ($mensagemErro === '' && $dataFinal !== '' && !relatorio_data_valida($dataFinal)) {
    $mensagemErro = 'A data final indicada é inválida.';
}

if (
    $mensagemErro === '' &&
    $dataInicial !== '' &&
    $dataFinal !== '' &&
    $dataInicial > $dataFinal
) {
    $mensagemErro = 'A data inicial não pode ser posterior à data final.';
}

if (mb_strlen($pesquisa) > 150) {
    $mensagemErro = 'O texto de pesquisa é demasiado longo.';
}

/* Construir condições */
$where = [
    'c.id_medico = ?'
];

$params = [$idMedico];

if ($dataInicial !== '') {
    $where[] = 'c.data_consulta >= ?';
    $params[] = $dataInicial;
}

if ($dataFinal !== '') {
    $where[] = 'c.data_consulta <= ?';
    $params[] = $dataFinal;
}

if ($pesquisa !== '') {
    $where[] = "(
        u.nome LIKE ?
        OR h.diagnostico LIKE ?
        OR h.tratamento LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($estadoFiltro !== '') {
    $where[] = 'c.estado = ?';
    $params[] = $estadoFiltro;
}

$whereSql = implode(' AND ', $where);

/* Valores padrão */
$totalConsultas = 0;
$totalConcluidas = 0;
$totalMarcadas = 0;
$totalRemarcadas = 0;
$totalCanceladas = 0;
$totalPacientes = 0;
$totalDiagnosticos = 0;

$totalRegistos = 0;
$totalPaginas = 1;
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));

/* Executar consultas apenas se os filtros forem válidos */
if ($mensagemErro === '') {

    /*
     * Estatísticas gerais
     * Os resultados respeitam o período seleccionado.
     */
    $stmt = $pdo->prepare("
        SELECT
            COUNT(c.id_consulta) AS total_consultas,

            COALESCE(
                SUM(c.estado = 'Concluída'),
                0
            ) AS concluidas,

            COALESCE(
                SUM(c.estado = 'Marcada'),
                0
            ) AS marcadas,

            COALESCE(
                SUM(c.estado = 'Remarcada'),
                0
            ) AS remarcadas,

            COALESCE(
                SUM(c.estado = 'Cancelada'),
                0
            ) AS canceladas,

            COUNT(DISTINCT c.id_paciente) AS pacientes,

            COUNT(DISTINCT h.id_historico) AS diagnosticos

        FROM consultas c

        LEFT JOIN historico_clinico h
            ON h.id_consulta = c.id_consulta

        WHERE c.id_medico = ?
          AND (
              ? = ''
              OR c.data_consulta >= ?
          )
          AND (
              ? = ''
              OR c.data_consulta <= ?
          )
    ");

    $stmt->execute([
        $idMedico,
        $dataInicial,
        $dataInicial,
        $dataFinal,
        $dataFinal
    ]);

    $estatisticas = $stmt->fetch();

    $totalConsultas = (int) $estatisticas['total_consultas'];
    $totalConcluidas = (int) $estatisticas['concluidas'];
    $totalMarcadas = (int) $estatisticas['marcadas'];
    $totalRemarcadas = (int) $estatisticas['remarcadas'];
    $totalCanceladas = (int) $estatisticas['canceladas'];
    $totalPacientes = (int) $estatisticas['pacientes'];
    $totalDiagnosticos = (int) $estatisticas['diagnosticos'];

    /* Paginação */
    $limite = 10;
    $offset = ($pagina - 1) * $limite;

    /* Contar registos */
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM consultas c

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        LEFT JOIN historico_clinico h
            ON h.id_consulta = c.id_consulta

        WHERE $whereSql
    ");

    $stmt->execute($params);

    $totalRegistos = (int) $stmt->fetchColumn();

    $totalPaginas = max(
        1,
        (int) ceil($totalRegistos / $limite)
    );

    if ($pagina > $totalPaginas) {
        $pagina = $totalPaginas;
        $offset = ($pagina - 1) * $limite;
    }

    /* Listar consultas */
    $stmt = $pdo->prepare("
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.estado,

            p.id_paciente,

            u.nome AS nome_paciente,

            h.id_historico,
            h.diagnostico,
            h.tratamento,
            h.observacoes

        FROM consultas c

        INNER JOIN pacientes p
            ON p.id_paciente = c.id_paciente

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        LEFT JOIN historico_clinico h
            ON h.id_consulta = c.id_consulta

        WHERE $whereSql

        ORDER BY
            c.data_consulta DESC,
            c.hora DESC,
            c.id_consulta DESC

        LIMIT $limite OFFSET $offset
    ");

    $stmt->execute($params);

    $relatorios = $stmt->fetchAll();
}

/* Preparar filtros da paginação */
$queryBase = [
    'data_inicial' => $dataInicial,
    'data_final' => $dataFinal,
    'q' => $pesquisa,
    'estado' => $estadoFiltro
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">

        <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">

            <!-- Cabeçalho -->
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 pb-3">

                <div>
                    <h2>Relatórios Médicos</h2>

                    <p class="text-muted">
                        Acompanhe a actividade clínica e consulte os seus registos.
                    </p>
                </div>

            </div>

            <?php if ($mensagemErro !== ''): ?>

                <div class="alert alert-danger">
                    <?= relatorio_e($mensagemErro) ?>
                </div>

            <?php endif; ?>

            <?php if ($mensagemErro === ''): ?>

                <!-- Estatísticas -->
                <div class="row g-3 mb-4">

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Consultas</h6>
                                <h3><?= $totalConsultas ?></h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Concluídas</h6>
                                <h3 class="text-success">
                                    <?= $totalConcluidas ?>
                                </h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Marcadas</h6>
                                <h3 class="text-primary">
                                    <?= $totalMarcadas ?>
                                </h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Remarcadas</h6>
                                <h3><?= $totalRemarcadas ?></h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Canceladas</h6>
                                <h3 class="text-danger">
                                    <?= $totalCanceladas ?>
                                </h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 col-lg-2">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
                                <h6 class="text-muted">Pacientes</h6>
                                <h3><?= $totalPacientes ?></h3>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Diagnósticos -->
                <div class="card shadow-sm mb-4">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">

                        <div>
                            <h6 class="text-muted mb-1">
                                Registos de histórico clínico
                            </h6>

                            <h3 class="mb-0">
                                <?= $totalDiagnosticos ?>
                            </h3>
                        </div>

                        <div class="text-muted">
                            <i class="bi bi-clipboard2-pulse"></i>
                            Diagnósticos associados às consultas
                        </div>

                    </div>
                </div>

                <!-- Filtros -->
                <div class="card shadow-sm mb-4">

                    <div class="card-header">
                        <h5 class="mb-0">Filtrar relatórios</h5>
                    </div>

                    <div class="card-body">

                        <form method="GET" class="row g-3">

                            <div class="col-md-3">
                                <label for="data_inicial" class="form-label">
                                    Data inicial
                                </label>

                                <input
                                    type="date"
                                    name="data_inicial"
                                    id="data_inicial"
                                    class="form-control"
                                    value="<?= relatorio_e($dataInicial) ?>"
                                >
                            </div>

                            <div class="col-md-3">
                                <label for="data_final" class="form-label">
                                    Data final
                                </label>

                                <input
                                    type="date"
                                    name="data_final"
                                    id="data_final"
                                    class="form-control"
                                    value="<?= relatorio_e($dataFinal) ?>"
                                >
                            </div>

                            <div class="col-md-3">
                                <label for="estado" class="form-label">
                                    Estado da consulta
                                </label>

                                <select
                                    name="estado"
                                    id="estado"
                                    class="form-select"
                                >
                                    <option value="">Todos os estados</option>

                                    <?php foreach ($estadosValidos as $estado): ?>

                                        <option
                                            value="<?= relatorio_e($estado) ?>"
                                            <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                                        >
                                            <?= relatorio_e($estado) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="q" class="form-label">
                                    Paciente ou diagnóstico
                                </label>

                                <input
                                    type="text"
                                    name="q"
                                    id="q"
                                    class="form-control"
                                    maxlength="150"
                                    value="<?= relatorio_e($pesquisa) ?>"
                                    placeholder="Pesquisar..."
                                >
                            </div>

                            <div class="col-12 d-flex flex-wrap gap-2">

                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-search"></i>
                                    Aplicar filtros
                                </button>

                                <a
                                    href="relatorios.php"
                                    class="btn btn-outline-secondary"
                                >
                                    Limpar filtros
                                </a>

                            </div>

                        </form>

                    </div>
                </div>

                <!-- Tabela de relatórios -->
                <div class="card shadow-sm mb-4">

                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">

                        <h5 class="mb-0">
                            Relatório de consultas
                        </h5>

                        <span class="badge bg-secondary">
                            <?= $totalRegistos ?> registo(s)
                        </span>

                    </div>

                    <div class="card-body">

                        <?php if (empty($relatorios)): ?>

                            <div class="alert alert-info mb-0">
                                Não foram encontrados registos para os filtros seleccionados.
                            </div>

                        <?php else: ?>

                            <div class="table-responsive">

                                <table class="table table-striped table-hover align-middle">

                                    <thead>
                                        <tr>
                                            <th>Consulta</th>
                                            <th>Data</th>
                                            <th>Paciente</th>
                                            <th>Estado</th>
                                            <th>Diagnóstico</th>
                                            <th>Tratamento</th>
                                            <th>Acção</th>
                                        </tr>
                                    </thead>

                                    <tbody>

                                        <?php foreach ($relatorios as $relatorio): ?>

                                            <tr>

                                                <td>
                                                    #<?= (int) $relatorio['id_consulta'] ?>
                                                </td>

                                                <td>
                                                    <?= relatorio_e(
                                                        date(
                                                            'd/m/Y',
                                                            strtotime($relatorio['data_consulta'])
                                                        )
                                                    ) ?>

                                                    <small class="d-block text-muted">
                                                        <?= relatorio_e(
                                                            substr((string) $relatorio['hora'], 0, 5)
                                                        ) ?>
                                                    </small>
                                                </td>

                                                <td>
                                                    <?= relatorio_e($relatorio['nome_paciente']) ?>

                                                    <small class="d-block text-muted">
                                                        Paciente #<?= (int) $relatorio['id_paciente'] ?>
                                                    </small>
                                                </td>

                                                <td>

                                                    <?php
                                                    $corEstado = match ($relatorio['estado']) {
                                                        'Concluída' => 'success',
                                                        'Marcada' => 'primary',
                                                        'Remarcada' => 'warning',
                                                        'Cancelada' => 'danger',
                                                        default => 'secondary'
                                                    };
                                                    ?>

                                                    <span class="badge bg-<?= $corEstado ?>">
                                                        <?= relatorio_e($relatorio['estado']) ?>
                                                    </span>

                                                </td>

                                                <td>
                                                    <?= relatorio_e(
                                                        $relatorio['diagnostico'] ?: 'Não registado'
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= relatorio_e(
                                                        $relatorio['tratamento'] ?: 'Não registado'
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <a
                                                        href="detalhes_consulta.php?id=<?= (int) $relatorio['id_consulta'] ?>"
                                                        class="btn btn-sm btn-outline-primary"
                                                    >
                                                        Ver consulta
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

                    <nav aria-label="Paginação dos relatórios">

                        <ul class="pagination justify-content-center">

                            <?php if ($pagina > 1): ?>

                                <li class="page-item">

                                    <a
                                        class="page-link"
                                        href="?<?= relatorio_e(http_build_query(array_merge(
                                            $queryBase,
                                            ['pagina' => $pagina - 1]
                                        ))) ?>"
                                    >
                                        Anterior
                                    </a>

                                </li>

                            <?php endif; ?>

                            <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>

                                <li class="page-item <?= $i === $pagina ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="?<?= relatorio_e(http_build_query(array_merge(
                                            $queryBase,
                                            ['pagina' => $i]
                                        ))) ?>"
                                    >
                                        <?= $i ?>
                                    </a>

                                </li>

                            <?php endfor; ?>

                            <?php if ($pagina < $totalPaginas): ?>

                                <li class="page-item">

                                    <a
                                        class="page-link"
                                        href="?<?= relatorio_e(http_build_query(array_merge(
                                            $queryBase,
                                            ['pagina' => $pagina + 1]
                                        ))) ?>"
                                    >
                                        Próxima
                                    </a>

                                </li>

                            <?php endif; ?>

                        </ul>

                    </nav>

                <?php endif; ?>

            <?php endif; ?>

        </main>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
