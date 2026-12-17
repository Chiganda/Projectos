<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Movimentos de Stock';
$menuActivo = 'farmacia/movimentos-stock.php';

$mensagemErro = '';
$movimentos = [];

$pesquisa = trim((string) ($_GET['pesquisa'] ?? ''));
$tipo = trim((string) ($_GET['tipo'] ?? ''));
$dataInicio = trim((string) ($_GET['data_inicio'] ?? ''));
$dataFim = trim((string) ($_GET['data_fim'] ?? ''));

$tiposValidos = ['Entrada', 'Saida', 'Ajuste', 'Devolucao'];

if ($tipo !== '' && !in_array($tipo, $tiposValidos, true)) {
    $tipo = '';
}

function farmacia_movimentos_e(mixed $valor): string
{
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES,
        'UTF-8'
    );
}

function farmacia_movimentos_data(?string $data): string
{
    if (!$data) {
        return '—';
    }

    try {
        return (new DateTime($data))->format('d/m/Y H:i');
    } catch (Throwable) {
        return '—';
    }
}

function farmacia_movimentos_tipo(string $tipo): string
{
    return match ($tipo) {
        'Entrada' => 'entrada',
        'Saida' => 'saida',
        'Ajuste' => 'ajuste',
        'Devolucao' => 'devolucao',
        default => 'neutro',
    };
}

function farmacia_movimentos_quantidade(mixed $valor): string
{
    return number_format((float) $valor, 2, ',', '.');
}

try {
    $sql = "
        SELECT
            ms.id_movimento,
            ms.tipo_movimento,
            ms.quantidade,
            ms.stock_anterior,
            ms.stock_posterior,
            ms.motivo,
            ms.observacoes,
            ms.data_movimento,

            sm.lote,
            sm.data_validade,

            m.id_medicamento,
            m.nome AS medicamento,
            m.dosagem,
            m.forma_farmaceutica,
            m.unidade_medida,

            f.id_farmaceutico,
            u.nome AS nome_farmaceutico

        FROM movimentos_stock ms

        INNER JOIN stock_medicamentos sm
            ON sm.id_stock = ms.id_stock

        INNER JOIN medicamentos m
            ON m.id_medicamento = sm.id_medicamento

        LEFT JOIN farmaceuticos f
            ON f.id_farmaceutico = ms.id_farmaceutico

        LEFT JOIN utilizadores u
            ON u.id_utilizador = f.id_utilizador

        WHERE 1 = 1
    ";

    $params = [];

    if ($pesquisa !== '') {
        $sql .= "
            AND (
                m.nome LIKE :pesquisa1
                OR sm.lote LIKE :pesquisa2
                OR ms.motivo LIKE :pesquisa3
                OR ms.observacoes LIKE :pesquisa4
                OR u.nome LIKE :pesquisa5
            )
        ";

        $termo = '%' . $pesquisa . '%';

        $params['pesquisa1'] = $termo;
        $params['pesquisa2'] = $termo;
        $params['pesquisa3'] = $termo;
        $params['pesquisa4'] = $termo;
        $params['pesquisa5'] = $termo;
    }

    if ($tipo !== '') {
        $sql .= " AND ms.tipo_movimento = :tipo ";
        $params['tipo'] = $tipo;
    }

    if ($dataInicio !== '') {
        $dataValida = DateTime::createFromFormat('!Y-m-d', $dataInicio);

        if (!$dataValida || $dataValida->format('Y-m-d') !== $dataInicio) {
            throw new InvalidArgumentException('A data inicial é inválida.');
        }

        $sql .= " AND ms.data_movimento >= :data_inicio ";
        $params['data_inicio'] = $dataInicio . ' 00:00:00';
    }

    if ($dataFim !== '') {
        $dataValida = DateTime::createFromFormat('!Y-m-d', $dataFim);

        if (!$dataValida || $dataValida->format('Y-m-d') !== $dataFim) {
            throw new InvalidArgumentException('A data final é inválida.');
        }

        $sql .= " AND ms.data_movimento <= :data_fim ";
        $params['data_fim'] = $dataFim . ' 23:59:59';
    }

    if ($dataInicio !== '' && $dataFim !== '' && $dataInicio > $dataFim) {
        throw new InvalidArgumentException(
            'A data inicial não pode ser posterior à data final.'
        );
    }

    $sql .= "
        ORDER BY ms.data_movimento DESC, ms.id_movimento DESC
        LIMIT 500
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $movimentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    if ($e instanceof InvalidArgumentException) {
        $mensagemErro = $e->getMessage();
    } else {
        error_log('Erro movimentos de stock: ' . $e->getMessage());
        $mensagemErro = 'Não foi possível carregar os movimentos de stock.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Movimentos de Stock</h1>
        <p>Histórico de entradas, saídas, ajustes e devoluções de medicamentos.</p>
    </div>
</div>

<?php if ($mensagemErro !== ''): ?>
    <div class="alert alert-danger">
        <?= farmacia_movimentos_e($mensagemErro) ?>
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <span>Total apresentado</span>
            <strong><?= count($movimentos) ?></strong>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <span>Entradas</span>
            <strong>
                <?= count(array_filter(
                    $movimentos,
                    fn($m) => $m['tipo_movimento'] === 'Entrada'
                )) ?>
            </strong>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <span>Saídas</span>
            <strong>
                <?= count(array_filter(
                    $movimentos,
                    fn($m) => $m['tipo_movimento'] === 'Saida'
                )) ?>
            </strong>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-info">
            <span>Ajustes e devoluções</span>
            <strong>
                <?= count(array_filter(
                    $movimentos,
                    fn($m) => in_array(
                        $m['tipo_movimento'],
                        ['Ajuste', 'Devolucao'],
                        true
                    )
                )) ?>
            </strong>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Pesquisar movimentos</h2>
    </div>

    <div class="card-body">
        <form method="GET" action="">
            <div class="form-row">

                <div class="form-group">
                    <label for="pesquisa">Pesquisar</label>
                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        class="form-control"
                        placeholder="Medicamento, lote, motivo ou farmacêutico"
                        value="<?= farmacia_movimentos_e($pesquisa) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="tipo">Tipo de movimento</label>
                    <select name="tipo" id="tipo" class="form-control">
                        <option value="">Todos os tipos</option>

                        <?php foreach ($tiposValidos as $tipoOpcao): ?>
                            <option
                                value="<?= farmacia_movimentos_e($tipoOpcao) ?>"
                                <?= $tipo === $tipoOpcao ? 'selected' : '' ?>
                            >
                                <?= farmacia_movimentos_e($tipoOpcao) ?>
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
                        class="form-control"
                        value="<?= farmacia_movimentos_e($dataInicio) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="data_fim">Data final</label>
                    <input
                        type="date"
                        name="data_fim"
                        id="data_fim"
                        class="form-control"
                        value="<?= farmacia_movimentos_e($dataFim) ?>"
                    >
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    Pesquisar
                </button>

                <a
                    href="<?= BASE_URL ?>/farmacia/movimentos-stock.php"
                    class="btn btn-secondary"
                >
                    Limpar filtros
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Histórico de movimentos</h2>
        <span><?= count($movimentos) ?> registo(s) apresentado(s)</span>
    </div>

    <div class="card-body">
        <?php if (empty($movimentos)): ?>

            <div class="empty-state">
                <h3>Nenhum movimento encontrado</h3>
                <p>
                    Ainda não existem movimentos correspondentes aos filtros
                    seleccionados.
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Medicamento</th>
                            <th>Lote</th>
                            <th>Tipo</th>
                            <th>Quantidade</th>
                            <th>Stock anterior</th>
                            <th>Stock posterior</th>
                            <th>Farmacêutico</th>
                            <th>Motivo</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($movimentos as $movimento): ?>

                            <tr>
                                <td>
                                    <?= farmacia_movimentos_e(
                                        farmacia_movimentos_data(
                                            $movimento['data_movimento']
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= farmacia_movimentos_e(
                                            $movimento['medicamento']
                                        ) ?>
                                    </strong>

                                    <?php if (!empty($movimento['dosagem'])): ?>
                                        <br>
                                        <small>
                                            <?= farmacia_movimentos_e(
                                                $movimento['dosagem']
                                            ) ?>
                                        </small>
                                    <?php endif; ?>

                                    <?php if (!empty($movimento['forma_farmaceutica'])): ?>
                                        <br>
                                        <small>
                                            <?= farmacia_movimentos_e(
                                                $movimento['forma_farmaceutica']
                                            ) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_e(
                                        $movimento['lote']
                                    ) ?>
                                </td>

                                <td>
                                    <span class="badge badge-<?= farmacia_movimentos_e(
                                        farmacia_movimentos_tipo(
                                            $movimento['tipo_movimento']
                                        )
                                    ) ?>">
                                        <?= farmacia_movimentos_e(
                                            $movimento['tipo_movimento']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_quantidade(
                                        $movimento['quantidade']
                                    ) ?>

                                    <?= farmacia_movimentos_e(
                                        $movimento['unidade_medida']
                                    ) ?>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_quantidade(
                                        $movimento['stock_anterior']
                                    ) ?>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_quantidade(
                                        $movimento['stock_posterior']
                                    ) ?>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_e(
                                        $movimento['nome_farmaceutico'] ?? 'Não identificado'
                                    ) ?>
                                </td>

                                <td>
                                    <?= farmacia_movimentos_e(
                                        $movimento['motivo'] ?: '—'
                                    ) ?>

                                    <?php if (!empty($movimento['observacoes'])): ?>
                                        <br>
                                        <small>
                                            <?= farmacia_movimentos_e(
                                                $movimento['observacoes']
                                            ) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="text-muted">
                São apresentados no máximo 500 movimentos, ordenados do mais
                recente para o mais antigo.
            </p>

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
