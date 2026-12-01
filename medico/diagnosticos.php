<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Diagnósticos';
$menuActivo = 'medico/diagnosticos.php';

$mensagemErro = '';
$diagnosticos = [];
$totalRegistos = 0;

$pesquisa = trim($_GET['pesquisa'] ?? '');
$dataSelecionada = trim($_GET['data'] ?? '');

$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT);
$pagina = ($pagina !== false && $pagina !== null && $pagina > 0) ? $pagina : 1;

$limite = 15;
$offset = ($pagina - 1) * $limite;

function diagnostico_esc($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function diagnostico_data(string $data): string
{
    if (!$data) {
        return '—';
    }

    $dataObj = DateTime::createFromFormat('Y-m-d', $data);

    return $dataObj ? $dataObj->format('d/m/Y') : $data;
}

try {
    $idUtilizador = utilizador_actual_id();

    // Identificar o médico autenticado
    $stmtMedico = $pdo->prepare("
        SELECT id_medico
        FROM medicos
        WHERE id_utilizador = :id_utilizador
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmtMedico->execute([
        'id_utilizador' => $idUtilizador
    ]);

    $medico = $stmtMedico->fetch(PDO::FETCH_ASSOC);

    if (!$medico) {
        throw new RuntimeException('Perfil médico não encontrado.');
    }

    $idMedico = (int) $medico['id_medico'];

    // Construção dos filtros
    $condicoes = [
        "c.id_medico = :id_medico",
        "h.diagnostico IS NOT NULL",
        "TRIM(h.diagnostico) <> ''",
        "pa.deleted_at IS NULL",
        "up.deleted_at IS NULL"
    ];

    $parametros = [
        'id_medico' => $idMedico
    ];

    if ($pesquisa !== '') {
        $condicoes[] = "up.nome LIKE :pesquisa";
        $parametros['pesquisa'] = '%' . $pesquisa . '%';
    }

    if ($dataSelecionada !== '') {
        $dataValida = DateTime::createFromFormat('!Y-m-d', $dataSelecionada);

        if ($dataValida && $dataValida->format('Y-m-d') === $dataSelecionada) {
            $condicoes[] = "DATE(c.data_consulta) = :data";
            $parametros['data'] = $dataSelecionada;
        } else {
            $dataSelecionada = '';
        }
    }

    $where = implode(' AND ', $condicoes);

    // Contar registos
    $sqlContagem = "
        SELECT COUNT(*) 
        FROM historico_clinico h
        INNER JOIN consultas c
            ON c.id_consulta = h.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
        WHERE $where
    ";

    $stmtContagem = $pdo->prepare($sqlContagem);
    $stmtContagem->execute($parametros);

    $totalRegistos = (int) $stmtContagem->fetchColumn();

    $totalPaginas = max(1, (int) ceil($totalRegistos / $limite));

    if ($pagina > $totalPaginas) {
        $pagina = $totalPaginas;
        $offset = ($pagina - 1) * $limite;
    }

    // Listar diagnósticos
    $sql = "
        SELECT
            h.id_historico,
            h.id_consulta,
            h.diagnostico,
            h.tratamento,
            h.observacoes,
            h.created_at,
            c.data_consulta,
            c.hora,
            c.estado,
            pa.id_paciente,
            up.nome AS nome_paciente
        FROM historico_clinico h
        INNER JOIN consultas c
            ON c.id_consulta = h.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
        WHERE $where
        ORDER BY c.data_consulta DESC, c.hora DESC
        LIMIT $limite OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $diagnosticos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Erro em diagnosticos.php: ' . $e->getMessage());
    $mensagemErro = 'Não foi possível carregar os diagnósticos.';
}
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="pagina-diagnosticos">

    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="conteudo-diagnosticos">

        <div class="cabecalho-pagina">
            <div>
                <h1>Diagnósticos</h1>
                <p>Consulte os diagnósticos registados nas suas consultas.</p>
            </div>
        </div>

        <?php if ($mensagemErro !== ''): ?>
            <div class="alerta-erro">
                <?= diagnostico_esc($mensagemErro) ?>
            </div>
        <?php endif; ?>

        <section class="card-diagnosticos">

            <form method="GET" class="form-filtros">

                <div class="campo-filtro">
                    <label for="pesquisa">Nome do paciente</label>
                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        value="<?= diagnostico_esc($pesquisa) ?>"
                        placeholder="Pesquisar paciente..."
                    >
                </div>

                <div class="campo-filtro">
                    <label for="data">Data da consulta</label>
                    <input
                        type="date"
                        name="data"
                        id="data"
                        value="<?= diagnostico_esc($dataSelecionada) ?>"
                    >
                </div>

                <div class="botoes-filtro">
                    <button type="submit" class="botao-filtrar">
                        Filtrar
                    </button>

                    <a href="diagnosticos.php" class="botao-limpar">
                        Limpar
                    </a>
                </div>

            </form>

            <div class="resumo-diagnosticos">
                <span>
                    <strong><?= $totalRegistos ?></strong>
                    diagnóstico(s) encontrado(s)
                </span>
            </div>

            <?php if (empty($diagnosticos)): ?>

                <div class="estado-vazio">
                    <h3>Nenhum diagnóstico encontrado</h3>
                    <p>
                        Não existem diagnósticos registados com os
                        filtros seleccionados.
                    </p>
                </div>

            <?php else: ?>

                <div class="tabela-responsive">

                    <table class="tabela-diagnosticos">

                        <thead>
                            <tr>
                                <th>Paciente</th>
                                <th>Data</th>
                                <th>Diagnóstico</th>
                                <th>Tratamento</th>
                                <th>Observações</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($diagnosticos as $d): ?>

                                <tr>
                                    <td>
                                        <strong>
                                            <?= diagnostico_esc($d['nome_paciente']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= diagnostico_data($d['data_consulta']) ?>
                                        <div class="hora-consulta">
                                            <?= diagnostico_esc(substr((string) $d['hora'], 0, 5)) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="texto-tabela">
                                            <?= diagnostico_esc($d['diagnostico']) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="texto-tabela">
                                            <?= diagnostico_esc($d['tratamento'] ?: '—') ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="texto-tabela">
                                            <?= diagnostico_esc($d['observacoes'] ?: '—') ?>
                                        </div>
                                    </td>

                                    <td>
                                        <a
                                            href="detalhes_consulta.php?id=<?= (int) $d['id_consulta'] ?>"
                                            class="botao-detalhes-diagnostico"
                                        >
                                            Ver consulta
                                        </a>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <?php if ($totalPaginas > 1): ?>

                    <div class="paginacao-diagnosticos">

                        <?php if ($pagina > 1): ?>
                            <a href="?pesquisa=<?= urlencode($pesquisa) ?>&data=<?= urlencode($dataSelecionada) ?>&pagina=<?= $pagina - 1 ?>">
                                &laquo; Anterior
                            </a>
                        <?php endif; ?>

                        <span>
                            Página <?= $pagina ?> de <?= $totalPaginas ?>
                        </span>

                        <?php if ($pagina < $totalPaginas): ?>
                            <a href="?pesquisa=<?= urlencode($pesquisa) ?>&data=<?= urlencode($dataSelecionada) ?>&pagina=<?= $pagina + 1 ?>">
                                Próxima &raquo;
                            </a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

<style>
.pagina-diagnosticos {
    display: flex;
    min-height: 100vh;
}

.conteudo-diagnosticos {
    flex: 1;
    padding: 25px;
    min-width: 0;
}

.cabecalho-pagina {
    margin-bottom: 25px;
}

.cabecalho-pagina h1 {
    margin: 0 0 8px;
    font-size: 26px;
}

.cabecalho-pagina p {
    margin: 0;
    color: #64748b;
}

.card-diagnosticos {
    background: #ffffff;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}

.form-filtros {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.campo-filtro {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 200px;
}

.campo-filtro label {
    font-size: 13px;
    font-weight: 600;
}

.campo-filtro input {
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
}

.botoes-filtro {
    display: flex;
    gap: 8px;
}

.botao-filtrar,
.botao-limpar {
    padding: 10px 16px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    border: 1px solid transparent;
}

.botao-filtrar {
    background: #2563eb;
    color: #fff;
}

.botao-filtrar:hover {
    background: #1d4ed8;
}

.botao-limpar {
    background: #f1f5f9;
    color: #334155;
    border-color: #e2e8f0;
}

.botao-limpar:hover {
    background: #e2e8f0;
}

.resumo-diagnosticos {
    margin-bottom: 15px;
    color: #64748b;
    font-size: 14px;
}

.tabela-responsive {
    width: 100%;
    overflow-x: auto;
}

.tabela-diagnosticos {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.tabela-diagnosticos th,
.tabela-diagnosticos td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: top;
}

.tabela-diagnosticos th {
    background: #f8fafc;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
}

.tabela-diagnosticos td {
    font-size: 13px;
}

.texto-tabela {
    max-width: 250px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.hora-consulta {
    color: #64748b;
    font-size: 12px;
    margin-top: 4px;
}

.botao-detalhes-diagnostico {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    padding: 9px 13px;
    background: #2563eb !important;
    border: 1px solid #2563eb;
    color: #ffffff !important;
    border-radius: 8px;
    text-decoration: none !important;
    font-weight: 600;
    font-size: 12px;
    white-space: nowrap;
    transition: .2s;
}

.botao-detalhes-diagnostico:hover {
    background: #1d4ed8 !important;
    color: #ffffff !important;
    transform: translateY(-1px);
}

.estado-vazio {
    padding: 40px 20px;
    text-align: center;
    color: #64748b;
}

.estado-vazio h3 {
    color: #334155;
}

.paginacao-diagnosticos {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 18px;
    padding-top: 20px;
    flex-wrap: wrap;
}

.paginacao-diagnosticos a {
    display: inline-block;
    padding: 8px 13px;
    background: #eff6ff;
    color: #2563eb;
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.paginacao-diagnosticos a:hover {
    background: #dbeafe;
}

.paginacao-diagnosticos span {
    font-size: 13px;
    color: #64748b;
}

.alerta-erro {
    padding: 14px;
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
    border-radius: 8px;
    margin-bottom: 20px;
}

@media (max-width: 768px) {
    .conteudo-diagnosticos {
        padding: 15px;
    }

    .card-diagnosticos {
        padding: 15px;
    }

    .form-filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .campo-filtro {
        width: 100%;
    }

    .botoes-filtro {
        width: 100%;
    }

    .botao-filtrar,
    .botao-limpar {
        flex: 1;
    }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>