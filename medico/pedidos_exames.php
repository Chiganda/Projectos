<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Pedidos de Exames';
$menuActivo = 'medico/pedidos_exames.php';

$mensagemErro = '';
$mensagemSucesso = '';

$pedidos = [];
$consultasDisponiveis = [];
$totalRegistos = 0;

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

/* Token CSRF */
if (empty($_SESSION['csrf_pedidos_exames'])) {
    $_SESSION['csrf_pedidos_exames'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_pedidos_exames'];

/* Função de escape */
function exame_e(mixed $valor): string
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* Registar ou cancelar pedidos */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenRecebido = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecebido) ||
        !hash_equals($csrfToken, $tokenRecebido)
    ) {
        $mensagemErro = 'Sessão inválida. Actualize a página e tente novamente.';
    } else {

        $acao = $_POST['acao'] ?? '';

        try {

            if ($acao === 'registar') {

                $idConsulta = (int) ($_POST['id_consulta'] ?? 0);
                $tipoExame = trim($_POST['tipo_exame'] ?? '');
                $descricao = trim($_POST['descricao'] ?? '');

                if ($idConsulta <= 0) {
                    throw new RuntimeException('Seleccione uma consulta.');
                }

                if ($tipoExame === '') {
                    throw new RuntimeException('Indique o tipo de exame.');
                }

                if (mb_strlen($tipoExame) > 150) {
                    throw new RuntimeException('O tipo de exame não pode exceder 150 caracteres.');
                }

                if (mb_strlen($descricao) > 5000) {
                    throw new RuntimeException('A descrição é demasiado longa.');
                }

                /* Verificar se a consulta pertence ao médico */
                $stmt = $pdo->prepare("
                    SELECT id_consulta
                    FROM consultas
                    WHERE id_consulta = ?
                      AND id_medico = ?
                      AND estado <> 'Cancelada'
                    LIMIT 1
                ");

                $stmt->execute([$idConsulta, $idMedico]);

                if (!$stmt->fetch()) {
                    throw new RuntimeException(
                        'Consulta inválida ou não pertence ao médico autenticado.'
                    );
                }

                /* Inserir pedido */
                $stmt = $pdo->prepare("
                    INSERT INTO pedidos_exames (
                        id_consulta,
                        tipo_exame,
                        descricao,
                        estado
                    ) VALUES (?, ?, ?, 'Pendente')
                ");

                $stmt->execute([
                    $idConsulta,
                    $tipoExame,
                    $descricao !== '' ? $descricao : null
                ]);

                $mensagemSucesso = 'Pedido de exame registado com sucesso.';

            } elseif ($acao === 'cancelar') {

                $idPedido = (int) ($_POST['id_pedido'] ?? 0);

                if ($idPedido <= 0) {
                    throw new RuntimeException('Pedido inválido.');
                }

                /* Cancelar apenas pedidos do próprio médico */
                $stmt = $pdo->prepare("
                    UPDATE pedidos_exames pe
                    INNER JOIN consultas c
                        ON c.id_consulta = pe.id_consulta
                    SET pe.estado = 'Cancelado'
                    WHERE pe.id_pedido = ?
                      AND c.id_medico = ?
                      AND pe.estado = 'Pendente'
                ");

                $stmt->execute([$idPedido, $idMedico]);

                if ($stmt->rowCount() === 0) {
                    throw new RuntimeException(
                        'O pedido não pode ser cancelado ou não pertence ao médico.'
                    );
                }

                $mensagemSucesso = 'Pedido cancelado com sucesso.';

            } else {
                throw new RuntimeException('Operação inválida.');
            }

        } catch (Throwable $e) {

            if ($e instanceof RuntimeException) {
                $mensagemErro = $e->getMessage();
            } else {
                $mensagemErro = 'Ocorreu um erro ao processar o pedido.';
            }
        }
    }
}

// Post/Redirect/Get: recarregar a página já não repete o pedido.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagemSucesso !== '') {
    flash_set('sucesso', $mensagemSucesso);
    redirect('medico/pedidos_exames.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagemSucesso = $flash['mensagem'];
}

/* Consultas disponíveis para pedidos */
$stmt = $pdo->prepare("
    SELECT
        c.id_consulta,
        c.data_consulta,
        c.hora,
        c.estado,
        p.id_paciente,
        u.nome AS nome_paciente
    FROM consultas c
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE c.id_medico = ?
      AND c.estado <> 'Cancelada'
    ORDER BY c.data_consulta DESC, c.hora DESC
");

$stmt->execute([$idMedico]);
$consultasDisponiveis = $stmt->fetchAll();

/* Filtros */
$pesquisa = trim($_GET['q'] ?? '');
$estadoFiltro = trim($_GET['estado'] ?? '');

$estadosValidos = ['Pendente', 'Realizado', 'Cancelado'];

if (!in_array($estadoFiltro, $estadosValidos, true)) {
    $estadoFiltro = '';
}

/* Paginação */
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$limite = 10;
$offset = ($pagina - 1) * $limite;

/* Construir filtros */
$where = ["c.id_medico = ?"];
$params = [$idMedico];

if ($pesquisa !== '') {
    $where[] = "(
        u.nome LIKE ?
        OR pe.tipo_exame LIKE ?
        OR pe.descricao LIKE ?
    )";

    $termo = '%' . $pesquisa . '%';

    $params[] = $termo;
    $params[] = $termo;
    $params[] = $termo;
}

if ($estadoFiltro !== '') {
    $where[] = "pe.estado = ?";
    $params[] = $estadoFiltro;
}

$whereSql = implode(' AND ', $where);

/* Contar pedidos */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM pedidos_exames pe
    INNER JOIN consultas c
        ON c.id_consulta = pe.id_consulta
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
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

/* Listar pedidos */
$stmt = $pdo->prepare("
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
        u.nome AS nome_paciente
    FROM pedidos_exames pe
    INNER JOIN consultas c
        ON c.id_consulta = pe.id_consulta
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE $whereSql
    ORDER BY pe.data_pedido DESC, pe.id_pedido DESC
    LIMIT $limite OFFSET $offset
");

$stmt->execute($params);
$pedidos = $stmt->fetchAll();

/* Estatísticas */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(pe.estado = 'Pendente'), 0) AS pendentes,
        COALESCE(SUM(pe.estado = 'Realizado'), 0) AS realizados,
        COALESCE(SUM(pe.estado = 'Cancelado'), 0) AS cancelados
    FROM pedidos_exames pe
    INNER JOIN consultas c
        ON c.id_consulta = pe.id_consulta
    WHERE c.id_medico = ?
");

$stmt->execute([$idMedico]);
$estatisticas = $stmt->fetch();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">

        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 pb-3">
                <div>
                    <h2>Pedidos de Exames</h2>
                    <p class="text-muted">
                        Registo e acompanhamento de pedidos de exames.
                    </p>
                </div>
            </div>

            <?php if ($mensagemErro !== ''): ?>
                <div class="alert alert-danger">
                    <?= exame_e($mensagemErro) ?>
                </div>
            <?php endif; ?>

            <?php if ($mensagemSucesso !== ''): ?>
                <div class="alert alert-success">
                    <?= exame_e($mensagemSucesso) ?>
                </div>
            <?php endif; ?>

            <!-- Estatísticas -->
            <div class="row g-3 mb-4">

                <div class="col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6>Total de pedidos</h6>
                            <h3><?= (int) $estatisticas['total'] ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6>Pendentes</h6>
                            <h3><?= (int) $estatisticas['pendentes'] ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6>Realizados</h6>
                            <h3><?= (int) $estatisticas['realizados'] ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card shadow-sm h-100">
                        <div class="card-body">
                            <h6>Cancelados</h6>
                            <h3><?= (int) $estatisticas['cancelados'] ?></h3>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Formulário de registo -->
            <div class="card shadow-sm mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Registar pedido de exame</h5>
                </div>

                <div class="card-body">

                    <?php if (count($consultasDisponiveis) > 0): ?>

                        <form method="POST">

                            <input type="hidden" name="acao" value="registar">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= exame_e($csrfToken) ?>"
                            >

                            <div class="mb-3">
                                <label for="id_consulta" class="form-label">
                                    Consulta / Paciente
                                </label>

                                <select
                                    name="id_consulta"
                                    id="id_consulta"
                                    class="form-select"
                                    required
                                >
                                    <option value="">
                                        Seleccione a consulta
                                    </option>

                                    <?php foreach ($consultasDisponiveis as $consulta): ?>

                                        <option value="<?= (int) $consulta['id_consulta'] ?>">
                                            <?= exame_e($consulta['nome_paciente']) ?>
                                            |
                                            <?= exame_e($consulta['data_consulta']) ?>
                                            |
                                            <?= exame_e(substr((string) $consulta['hora'], 0, 5)) ?>
                                            |
                                            Consulta #<?= (int) $consulta['id_consulta'] ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="tipo_exame" class="form-label">
                                    Tipo de exame
                                </label>

                                <input
                                    type="text"
                                    name="tipo_exame"
                                    id="tipo_exame"
                                    class="form-control"
                                    maxlength="150"
                                    required
                                    placeholder="Ex.: Hemograma, radiografia..."
                                >
                            </div>

                            <div class="mb-3">
                                <label for="descricao" class="form-label">
                                    Descrição / Observações
                                </label>

                                <textarea
                                    name="descricao"
                                    id="descricao"
                                    class="form-control"
                                    rows="3"
                                    maxlength="5000"
                                    placeholder="Detalhes adicionais do pedido..."
                                ></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                Registar pedido
                            </button>

                        </form>

                    <?php else: ?>

                        <div class="alert alert-info mb-0">
                            Não existem consultas disponíveis para registar pedidos de exames.
                        </div>

                    <?php endif; ?>

                </div>
            </div>

            <!-- Pesquisa e filtros -->
            <div class="card shadow-sm mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Pesquisar pedidos</h5>
                </div>

                <div class="card-body">

                    <form method="GET" class="row g-3">

                        <div class="col-md-6">
                            <label for="q" class="form-label">
                                Paciente ou exame
                            </label>

                            <input
                                type="text"
                                name="q"
                                id="q"
                                class="form-control"
                                value="<?= exame_e($pesquisa) ?>"
                                placeholder="Pesquisar..."
                            >
                        </div>

                        <div class="col-md-4">
                            <label for="estado" class="form-label">
                                Estado
                            </label>

                            <select
                                name="estado"
                                id="estado"
                                class="form-select"
                            >
                                <option value="">Todos</option>

                                <?php foreach ($estadosValidos as $estado): ?>

                                    <option
                                        value="<?= exame_e($estado) ?>"
                                        <?= $estadoFiltro === $estado ? 'selected' : '' ?>
                                    >
                                        <?= exame_e($estado) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-primary w-100" type="submit">
                                Pesquisar
                            </button>
                        </div>

                    </form>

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
                            Nenhum pedido de exame encontrado.
                        </div>

                    <?php else: ?>

                        <div class="table-responsive">

                            <table class="table table-striped table-hover align-middle">

                                <thead>
                                    <tr>
                                        <th>Paciente</th>
                                        <th>Exame</th>
                                        <th>Consulta</th>
                                        <th>Data do pedido</th>
                                        <th>Estado</th>
                                        <th>Descrição</th>
                                        <th>Resultado</th>
                                        <th>Acções</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($pedidos as $pedido): ?>

                                        <tr>

                                            <td>
                                                <?= exame_e($pedido['nome_paciente']) ?>
                                                <small class="d-block text-muted">
                                                    Paciente #<?= (int) $pedido['id_paciente'] ?>
                                                </small>
                                            </td>

                                            <td>
                                                <strong>
                                                    <?= exame_e($pedido['tipo_exame']) ?>
                                                </strong>
                                            </td>

                                            <td>
                                                #<?= (int) $pedido['id_consulta'] ?>
                                                <small class="d-block text-muted">
                                                    <?= exame_e($pedido['data_consulta']) ?>
                                                </small>
                                            </td>

                                            <td>
                                                <?= exame_e(
                                                    date(
                                                        'd/m/Y H:i',
                                                        strtotime($pedido['data_pedido'])
                                                    )
                                                ) ?>
                                            </td>

                                            <td>

                                                <?php
                                                $corEstado = match ($pedido['estado']) {
                                                    'Pendente' => 'warning',
                                                    'Realizado' => 'success',
                                                    'Cancelado' => 'danger',
                                                    default => 'secondary'
                                                };
                                                ?>

                                                <span class="badge bg-<?= $corEstado ?>">
                                                    <?= exame_e($pedido['estado']) ?>
                                                </span>

                                            </td>

                                            <td>
                                                <?= exame_e($pedido['descricao'] ?: '—') ?>
                                            </td>

                                            <td>
                                                <?= exame_e($pedido['resultado'] ?: '—') ?>
                                            </td>

                                            <td>

                                                <?php if ($pedido['estado'] === 'Pendente'): ?>

                                                    <form
                                                        method="POST"
                                                        onsubmit="return confirm('Tem certeza que deseja cancelar este pedido?');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="acao"
                                                            value="cancelar"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= exame_e($csrfToken) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="id_pedido"
                                                            value="<?= (int) $pedido['id_pedido'] ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn btn-sm btn-outline-danger"
                                                        >
                                                            Cancelar
                                                        </button>

                                                    </form>

                                                <?php else: ?>

                                                    <span class="text-muted">—</span>

                                                <?php endif; ?>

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

                <nav aria-label="Paginação">

                    <ul class="pagination justify-content-center">

                        <?php
                        $queryBase = [
                            'q' => $pesquisa,
                            'estado' => $estadoFiltro
                        ];
                        ?>

                        <?php if ($pagina > 1): ?>

                            <li class="page-item">
                                <a
                                    class="page-link"
                                    href="?<?= exame_e(http_build_query(array_merge($queryBase, ['pagina' => $pagina - 1]))) ?>"
                                >
                                    Anterior
                                </a>
                            </li>

                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>

                            <li class="page-item <?= $i === $pagina ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= exame_e(http_build_query(array_merge($queryBase, ['pagina' => $i]))) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <?php if ($pagina < $totalPaginas): ?>

                            <li class="page-item">
                                <a
                                    class="page-link"
                                    href="?<?= exame_e(http_build_query(array_merge($queryBase, ['pagina' => $pagina + 1]))) ?>"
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
