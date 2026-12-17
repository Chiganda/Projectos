<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/laboratorio.php';

require_tecnico_laboratorio();

$pageTitle = 'Resultados dos Exames';
$menuActivo = 'laboratorio/resultados.php';

$mensagemErro = '';

function lab_resultados_e(mixed $valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$estado = trim((string)($_GET['estado'] ?? ''));
$pesquisa = trim((string)($_GET['pesquisa'] ?? ''));

$estadosValidos = [
    'Aguardando validação',
    'Validado',
    'Rejeitado'
];

if (!in_array($estado, $estadosValidos, true)) {
    $estado = '';
}

$resultados = [];

$estatisticas = [
    'total' => 0,
    'aguardando' => 0,
    'rejeitados' => 0,
    'validados' => 0
];

try {

    /*
     * Consulta dos resultados.
     * Os nomes dos pacientes e médicos são obtidos
     * através da tabela utilizadores.
     */
    $sql = "
        SELECT
            pe.id_pedido,
            pe.tipo_exame,
            pe.descricao,
            pe.resultado,
            pe.estado,
            pe.data_pedido,
            pe.data_validacao,

            up.nome AS nome_paciente,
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

        WHERE pe.estado IN (
            'Aguardando validação',
            'Validado',
            'Rejeitado'
        )
    ";

    $parametros = [];

    if ($estado !== '') {
        $sql .= " AND pe.estado = ?";
        $parametros[] = $estado;
    }

    if ($pesquisa !== '') {

        $sql .= "
            AND (
                up.nome LIKE ?
                OR um.nome LIKE ?
                OR pe.tipo_exame LIKE ?
                OR CAST(pe.id_pedido AS CHAR) LIKE ?
            )
        ";

        $termo = '%' . $pesquisa . '%';

        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $termo;
        $parametros[] = $termo;
    }

    $sql .= "
        ORDER BY
            CASE pe.estado
                WHEN 'Aguardando validação' THEN 1
                WHEN 'Rejeitado' THEN 2
                WHEN 'Validado' THEN 3
                ELSE 4
            END,
            pe.data_pedido DESC,
            pe.id_pedido DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
     * Estatísticas gerais.
     */
    $stmtEstatisticas = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(
                estado = 'Aguardando validação'
            ) AS aguardando,

            SUM(
                estado = 'Rejeitado'
            ) AS rejeitados,

            SUM(
                estado = 'Validado'
            ) AS validados

        FROM pedidos_exames

        WHERE estado IN (
            'Aguardando validação',
            'Rejeitado',
            'Validado'
        )
    ");

    $dadosEstatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);

    if ($dadosEstatisticas) {
        foreach ($estatisticas as $chave => $valor) {
            $estatisticas[$chave] = (int)($dadosEstatisticas[$chave] ?? 0);
        }
    }

} catch (Throwable $e) {

    error_log(
        'Erro em laboratorio/resultados.php: ' . $e->getMessage()
    );

    $resultados = [];

    $mensagemErro = 'Não foi possível carregar os resultados dos exames. Verifique os registos de erro do PHP.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h2 class="mb-1">Resultados dos Exames</h2>

            <p class="text-muted mb-0">
                Consulta e acompanhamento dos resultados laboratoriais.
            </p>
        </div>

        <a
            href="<?= $baseUrl ?>/laboratorio/pedidos.php"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-arrow-left"></i>
            Voltar aos pedidos
        </a>

    </div>


    <?php if ($mensagemErro !== ''): ?>

        <div class="alert alert-danger">
            <?= lab_resultados_e($mensagemErro) ?>
        </div>

    <?php endif; ?>


    <!-- Estatísticas -->

    <div class="row g-3 mb-4">

        <div class="col-md-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Total de resultados
                    </div>

                    <h3 class="mb-0">
                        <?= $estatisticas['total'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-warning h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Aguardando validação
                    </div>

                    <h3 class="mb-0 text-warning">
                        <?= $estatisticas['aguardando'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-danger h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Rejeitados
                    </div>

                    <h3 class="mb-0 text-danger">
                        <?= $estatisticas['rejeitados'] ?>
                    </h3>
                </div>
            </div>
        </div>


        <div class="col-md-3">
            <div class="card shadow-sm border-success h-100">
                <div class="card-body">
                    <div class="text-muted small">
                        Validados
                    </div>

                    <h3 class="mb-0 text-success">
                        <?= $estatisticas['validados'] ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>


    <!-- Pesquisa e filtros -->

    <div class="card shadow-sm mb-4">

        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-6">

                    <label for="pesquisa" class="form-label">
                        Pesquisar
                    </label>

                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        class="form-control"
                        placeholder="Paciente, médico, exame ou número do pedido"
                        value="<?= lab_resultados_e($pesquisa) ?>"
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

                        <option value="">
                            Todos os estados
                        </option>

                        <?php foreach ($estadosValidos as $opcao): ?>

                            <option
                                value="<?= lab_resultados_e($opcao) ?>"
                                <?= $estado === $opcao ? 'selected' : '' ?>
                            >
                                <?= lab_resultados_e($opcao) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="col-md-2 d-flex align-items-end">

                    <button
                        type="submit"
                        class="btn btn-primary w-100"
                    >
                        <i class="bi bi-search"></i>
                        Filtrar
                    </button>

                </div>


                <div class="col-12">

                    <a
                        href="<?= $baseUrl ?>/laboratorio/resultados.php"
                        class="btn btn-sm btn-outline-secondary"
                    >
                        Limpar filtros
                    </a>

                </div>

            </form>

        </div>

    </div>


    <!-- Lista de resultados -->

    <div class="card shadow-sm">

        <div class="card-header bg-white">

            <h5 class="mb-0">
                Lista de resultados
            </h5>

        </div>


        <div class="card-body">

            <?php if (empty($resultados)): ?>

                <div class="alert alert-info mb-0">
                    Não foram encontrados resultados para os critérios seleccionados.
                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>

                            <tr>
                                <th>N.º</th>
                                <th>Paciente</th>
                                <th>Exame</th>
                                <th>Médico</th>
                                <th>Data do pedido</th>
                                <th>Estado</th>
                                <th>Situação</th>
                                <th>Acção</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($resultados as $resultado): ?>

                                <?php

                                $classeEstado = match ($resultado['estado']) {

                                    'Validado' => 'bg-success',

                                    'Rejeitado' => 'bg-danger',

                                    'Aguardando validação' => 'bg-warning text-dark',

                                    default => 'bg-secondary'

                                };

                                $textoSituacao = match ($resultado['estado']) {

                                    'Validado' => 'Resultado validado',

                                    'Rejeitado' => 'Requer correcção',

                                    default => 'Pendente de validação'

                                };

                                ?>

                                <tr class="<?= $resultado['estado'] === 'Rejeitado' ? 'table-danger' : '' ?>">

                                    <td>
                                        #<?= (int)$resultado['id_pedido'] ?>
                                    </td>


                                    <td>
                                        <?= lab_resultados_e($resultado['nome_paciente']) ?>
                                    </td>


                                    <td>

                                        <strong>
                                            <?= lab_resultados_e($resultado['tipo_exame']) ?>
                                        </strong>

                                        <?php if (!empty($resultado['descricao'])): ?>

                                            <div class="small text-muted">
                                                <?= lab_resultados_e($resultado['descricao']) ?>
                                            </div>

                                        <?php endif; ?>

                                    </td>


                                    <td>
                                        <?= lab_resultados_e($resultado['nome_medico']) ?>
                                    </td>


                                    <td>

                                        <?= !empty($resultado['data_pedido'])
                                            ? date('d/m/Y', strtotime($resultado['data_pedido']))
                                            : '—' ?>

                                    </td>


                                    <td>

                                        <span class="badge <?= $classeEstado ?>">
                                            <?= lab_resultados_e($resultado['estado']) ?>
                                        </span>

                                    </td>


                                    <td>
                                        <?= lab_resultados_e($textoSituacao) ?>
                                    </td>


                                    <td>

                                        <a
                                            href="<?= $baseUrl ?>/laboratorio/detalhes_pedido.php?id=<?= (int)$resultado['id_pedido'] ?>"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            <i class="bi bi-eye"></i>
                                            Consultar
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <div class="text-muted small">

                    <?= count($resultados) ?>
                    resultado(s) encontrado(s).

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
