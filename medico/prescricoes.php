<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Prescrições';
$menuActivo = 'medico/prescricoes.php';

$mensagemErro = '';
$mensagemSucesso = '';

$prescricoes = [];
$consultasDisponiveis = [];
$unidadesDispensaDisponiveis = [];
$opcoesUnidadesHtml = '';

$totalRegistos = 0;
$totalPaginas = 1;

$pesquisa = trim($_GET['pesquisa'] ?? '');
$dataSelecionada = trim($_GET['data'] ?? '');

$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT);
$pagina = ($pagina !== false && $pagina !== null && $pagina > 0) ? $pagina : 1;

$limite = 10;
$offset = ($pagina - 1) * $limite;

function prescricao_esc($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function prescricao_data(string $data): string
{
    if ($data === '') {
        return '—';
    }

    $dataObj = DateTime::createFromFormat('!Y-m-d', $data);

    return $dataObj ? $dataObj->format('d/m/Y') : $data;
}

$idUtilizador = utilizador_actual_id();

if (empty($_SESSION['csrf_prescricoes'])) {
    $_SESSION['csrf_prescricoes'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_prescricoes'];

if (!empty($_SESSION['flash_prescricoes'])) {
    $mensagemSucesso = $_SESSION['flash_prescricoes'];
    unset($_SESSION['flash_prescricoes']);
}

try {

    // Identificar médico autenticado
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

    // Obter unidades existentes no catálogo da farmácia
    $stmtUnidades = $pdo->query("
        SELECT DISTINCT TRIM(unidade_medida) AS unidade_medida
        FROM medicamentos
        WHERE deleted_at IS NULL
          AND unidade_medida IS NOT NULL
          AND TRIM(unidade_medida) <> ''
        ORDER BY unidade_medida ASC
    ");

    $unidadesEncontradas = $stmtUnidades->fetchAll(PDO::FETCH_COLUMN);

    foreach ($unidadesEncontradas as $unidade) {
        $unidade = trim((string) $unidade);

        if ($unidade !== '' && strlen($unidade) <= 50) {
            $unidadesDispensaDisponiveis[] = $unidade;
        }
    }

    $unidadesDispensaDisponiveis = array_values(
        array_unique($unidadesDispensaDisponiveis)
    );

    // Construir opções HTML a partir do catálogo
    $opcoesUnidadesHtml = '';

    foreach ($unidadesDispensaDisponiveis as $unidade) {
        $unidadeEscapada = prescricao_esc($unidade);

        $opcoesUnidadesHtml .=
            '<option value="' . $unidadeEscapada . '">' .
            $unidadeEscapada .
            '</option>';
    }

    // Processar formulário
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $tokenRecebido = $_POST['csrf_token'] ?? '';

        if (
            !is_string($tokenRecebido) ||
            !hash_equals($csrfToken, $tokenRecebido)
        ) {
            throw new RuntimeException(
                'Sessão inválida. Actualize a página e tente novamente.'
            );
        }

        $acao = $_POST['acao'] ?? '';

        // Registar prescrição
        if ($acao === 'criar') {

            $idConsulta = filter_var(
                $_POST['id_consulta'] ?? null,
                FILTER_VALIDATE_INT
            );

            $dataPrescricao = trim($_POST['data_prescricao'] ?? '');
            $observacoes = trim($_POST['observacoes'] ?? '');

            $dataValida = DateTime::createFromFormat('!Y-m-d', $dataPrescricao);

            if (!$idConsulta || $idConsulta <= 0) {
                throw new RuntimeException('Seleccione uma consulta válida.');
            }

            if (
                !$dataValida ||
                $dataValida->format('Y-m-d') !== $dataPrescricao
            ) {
                throw new RuntimeException('Seleccione uma data de prescrição válida.');
            }

            // Confirmar que a consulta pertence ao médico
            $stmtConsulta = $pdo->prepare("
                SELECT c.id_consulta
                FROM consultas c
                INNER JOIN pacientes pa
                    ON pa.id_paciente = c.id_paciente
                WHERE c.id_consulta = :id_consulta
                  AND c.id_medico = :id_medico
                  AND c.estado <> 'Cancelada'
                  AND pa.deleted_at IS NULL
                LIMIT 1
            ");

            $stmtConsulta->execute([
                'id_consulta' => $idConsulta,
                'id_medico' => $idMedico
            ]);

            if (!$stmtConsulta->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    'A consulta seleccionada não pertence ao seu perfil ou não está disponível.'
                );
            }

            // Validar medicamentos
            $nomes = $_POST['nome_medicamento'] ?? [];
            $dosagens = $_POST['dosagem'] ?? [];
            $frequencias = $_POST['frequencia'] ?? [];
            $duracoes = $_POST['duracao'] ?? [];
            $quantidades = $_POST['quantidade'] ?? [];
            $unidadesDispensa = $_POST['unidade_dispensa'] ?? [];
            $instrucoes = $_POST['instrucoes'] ?? [];

            if (
                !is_array($nomes) ||
                !is_array($dosagens) ||
                !is_array($frequencias) ||
                !is_array($duracoes) ||
                !is_array($quantidades) ||
                !is_array($unidadesDispensa) ||
                !is_array($instrucoes)
            ) {
                throw new RuntimeException('Dados dos medicamentos inválidos.');
            }

            if (empty($unidadesDispensaDisponiveis)) {
                throw new RuntimeException(
                    'Não existem unidades configuradas no catálogo da farmácia.'
                );
            }

            $itens = [];

            $totalLinhas = count($nomes);

            if ($totalLinhas > 20) {
                throw new RuntimeException(
                    'Pode adicionar no máximo 20 medicamentos por prescrição.'
                );
            }

            for ($i = 0; $i < $totalLinhas; $i++) {

                $nome = trim((string) ($nomes[$i] ?? ''));
                $dosagem = trim((string) ($dosagens[$i] ?? ''));
                $frequencia = trim((string) ($frequencias[$i] ?? ''));
                $duracao = trim((string) ($duracoes[$i] ?? ''));
                $quantidade = trim((string) ($quantidades[$i] ?? ''));
                $unidadeDispensa = trim((string) ($unidadesDispensa[$i] ?? ''));
                $instrucao = trim((string) ($instrucoes[$i] ?? ''));

                // Ignorar linhas completamente vazias
                if (
                    $nome === '' &&
                    $dosagem === '' &&
                    $frequencia === '' &&
                    $duracao === '' &&
                    $quantidade === '' &&
                    $unidadeDispensa === '' &&
                    $instrucao === ''
                ) {
                    continue;
                }

                if (
                    $nome === '' ||
                    $dosagem === '' ||
                    $frequencia === '' ||
                    $duracao === '' ||
                    $quantidade === '' ||
                    $unidadeDispensa === ''
                ) {
                    throw new RuntimeException(
                        'Preencha medicamento, dosagem, frequência, duração, quantidade e unidade de dispensa em cada linha utilizada.'
                    );
                }

                if (
                    strlen($nome) > 150 ||
                    strlen($dosagem) > 100 ||
                    strlen($frequencia) > 150 ||
                    strlen($duracao) > 100 ||
                    strlen($unidadeDispensa) > 50
                ) {
                    throw new RuntimeException(
                        'Um dos campos do medicamento ultrapassa o tamanho permitido.'
                    );
                }

                // Validar quantidade numérica positiva
                if (!preg_match('/^\d+(?:[.,]\d{1,2})?$/D', $quantidade)) {
                    throw new RuntimeException(
                        'A quantidade deve ser um número positivo, com no máximo duas casas decimais.'
                    );
                }

                $quantidadeNumerica = (float) str_replace(',', '.', $quantidade);

                if ($quantidadeNumerica <= 0) {
                    throw new RuntimeException(
                        'A quantidade a dispensar deve ser superior a zero.'
                    );
                }

                // Validar unidade contra o catálogo
                if (!in_array(
                    $unidadeDispensa,
                    $unidadesDispensaDisponiveis,
                    true
                )) {
                    throw new RuntimeException(
                        'A unidade de dispensa seleccionada não existe no catálogo da farmácia.'
                    );
                }

                $quantidadeFormatada = rtrim(
                    rtrim(number_format($quantidadeNumerica, 2, '.', ''), '0'),
                    '.'
                );

                $quantidadeComUnidade =
                    $quantidadeFormatada . ' ' . $unidadeDispensa;

                if (strlen($quantidadeComUnidade) > 100) {
                    throw new RuntimeException(
                        'A quantidade e a unidade ultrapassam o tamanho permitido.'
                    );
                }

                $itens[] = [
                    'nome' => $nome,
                    'dosagem' => $dosagem,
                    'frequencia' => $frequencia,
                    'duracao' => $duracao,
                    'quantidade' => $quantidadeComUnidade,
                    'instrucoes' => $instrucao !== '' ? $instrucao : null
                ];
            }

            if (empty($itens)) {
                throw new RuntimeException(
                    'Adicione pelo menos um medicamento à prescrição.'
                );
            }

            // Guardar prescrição e medicamentos numa transacção
            $pdo->beginTransaction();

            try {

                $stmtInserir = $pdo->prepare("
                    INSERT INTO prescricoes (
                        id_consulta,
                        data_prescricao,
                        observacoes,
                        estado
                    ) VALUES (
                        :id_consulta,
                        :data_prescricao,
                        :observacoes,
                        'Activa'
                    )
                ");

                $stmtInserir->execute([
                    'id_consulta' => $idConsulta,
                    'data_prescricao' => $dataPrescricao,
                    'observacoes' => $observacoes !== '' ? $observacoes : null
                ]);

                $idPrescricao = (int) $pdo->lastInsertId();

                $stmtItem = $pdo->prepare("
                    INSERT INTO itens_prescricao (
                        id_prescricao,
                        nome_medicamento,
                        dosagem,
                        frequencia,
                        duracao,
                        quantidade,
                        instrucoes
                    ) VALUES (
                        :id_prescricao,
                        :nome_medicamento,
                        :dosagem,
                        :frequencia,
                        :duracao,
                        :quantidade,
                        :instrucoes
                    )
                ");

                foreach ($itens as $item) {

                    $stmtItem->execute([
                        'id_prescricao' => $idPrescricao,
                        'nome_medicamento' => $item['nome'],
                        'dosagem' => $item['dosagem'],
                        'frequencia' => $item['frequencia'],
                        'duracao' => $item['duracao'],
                        'quantidade' => $item['quantidade'],
                        'instrucoes' => $item['instrucoes']
                    ]);
                }

                $pdo->commit();

                (new NotificacaoService($pdo))->prescricaoEmitida($idPrescricao);

                $_SESSION['flash_prescricoes'] =
                    'Prescrição registada com sucesso.';

                header('Location: prescricoes.php');
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }
        }

        // Cancelar prescrição
        elseif ($acao === 'cancelar') {

            $idPrescricao = filter_var(
                $_POST['id_prescricao'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$idPrescricao || $idPrescricao <= 0) {
                throw new RuntimeException('Prescrição inválida.');
            }

            $stmtCancelar = $pdo->prepare("
                UPDATE prescricoes p
                INNER JOIN consultas c
                    ON c.id_consulta = p.id_consulta
                SET p.estado = 'Cancelada'
                WHERE p.id_prescricao = :id_prescricao
                  AND c.id_medico = :id_medico
                  AND p.estado = 'Activa'
            ");

            $stmtCancelar->execute([
                'id_prescricao' => $idPrescricao,
                'id_medico' => $idMedico
            ]);

            if ($stmtCancelar->rowCount() === 0) {
                throw new RuntimeException(
                    'Não foi possível cancelar a prescrição. Verifique se ainda está activa.'
                );
            }

            $_SESSION['flash_prescricoes'] =
                'Prescrição cancelada com sucesso.';

            header('Location: prescricoes.php');
            exit;
        }

        else {
            throw new RuntimeException('Acção inválida.');
        }
    }

    // Consultas disponíveis para prescrição
    $stmtConsultas = $pdo->prepare("
        SELECT
            c.id_consulta,
            c.data_consulta,
            c.hora,
            c.estado,
            up.nome AS nome_paciente
        FROM consultas c
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
        WHERE c.id_medico = :id_medico
          AND c.estado <> 'Cancelada'
          AND pa.deleted_at IS NULL
          AND up.deleted_at IS NULL
        ORDER BY c.data_consulta DESC, c.hora DESC
    ");

    $stmtConsultas->execute([
        'id_medico' => $idMedico
    ]);

    $consultasDisponiveis = $stmtConsultas->fetchAll(PDO::FETCH_ASSOC);

    // Construir filtros da listagem
    $condicoes = [
        'c.id_medico = :id_medico',
        'pa.deleted_at IS NULL',
        'up.deleted_at IS NULL'
    ];

    $parametros = [
        'id_medico' => $idMedico
    ];

    if ($pesquisa !== '') {
        $condicoes[] = 'up.nome LIKE :pesquisa';
        $parametros['pesquisa'] = '%' . $pesquisa . '%';
    }

    if ($dataSelecionada !== '') {

        $dataFiltroValida = DateTime::createFromFormat(
            '!Y-m-d',
            $dataSelecionada
        );

        if (
            $dataFiltroValida &&
            $dataFiltroValida->format('Y-m-d') === $dataSelecionada
        ) {
            $condicoes[] = 'p.data_prescricao = :data';
            $parametros['data'] = $dataSelecionada;
        } else {
            $dataSelecionada = '';
        }
    }

    $where = implode(' AND ', $condicoes);

    // Contar prescrições
    $sqlContagem = "
        SELECT COUNT(*)
        FROM prescricoes p
        INNER JOIN consultas c
            ON c.id_consulta = p.id_consulta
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

    // Listar prescrições
    $sqlPrescricoes = "
        SELECT
            p.id_prescricao,
            p.id_consulta,
            p.data_prescricao,
            p.observacoes,
            p.estado,
            c.data_consulta,
            c.hora,
            up.nome AS nome_paciente,
            (
                SELECT COUNT(*)
                FROM itens_prescricao ip
                WHERE ip.id_prescricao = p.id_prescricao
            ) AS total_medicamentos
        FROM prescricoes p
        INNER JOIN consultas c
            ON c.id_consulta = p.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
        WHERE $where
        ORDER BY p.data_prescricao DESC, p.id_prescricao DESC
        LIMIT $limite OFFSET $offset
    ";

    $stmtPrescricoes = $pdo->prepare($sqlPrescricoes);
    $stmtPrescricoes->execute($parametros);

    $prescricoes = $stmtPrescricoes->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('Erro em prescricoes.php: ' . $e->getMessage());

    if ($mensagemErro === '') {
        $mensagemErro = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Não foi possível processar ou carregar as prescrições.';
    }
}
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="pagina-prescricoes">

    <main class="conteudo-prescricoes">

        <div class="cabecalho-pagina">
            <div>
                <h1>Prescrições</h1>
                <p>Registe e consulte as prescrições dos seus pacientes.</p>
            </div>
        </div>

        <?php if ($mensagemSucesso !== ''): ?>
            <div class="alerta-sucesso">
                <?= prescricao_esc($mensagemSucesso) ?>
            </div>
        <?php endif; ?>

        <?php if ($mensagemErro !== ''): ?>
            <div class="alerta-erro">
                <?= prescricao_esc($mensagemErro) ?>
            </div>
        <?php endif; ?>

        <!-- Formulário de nova prescrição -->
        <section class="card-prescricao">

            <div class="titulo-seccao">
                <h2>Nova prescrição</h2>
                <p>Associe a prescrição a uma consulta e adicione os medicamentos.</p>
            </div>

            <form method="POST" id="formPrescricao">

                <input type="hidden" name="csrf_token"
                       value="<?= prescricao_esc($csrfToken) ?>">

                <input type="hidden" name="acao" value="criar">

                <div class="grelha-formulario">

                    <div class="campo-formulario campo-completo">
                        <label for="id_consulta">Consulta / Paciente *</label>

                        <select name="id_consulta" id="id_consulta" required>
                            <option value="">Seleccione uma consulta</option>

                            <?php foreach ($consultasDisponiveis as $consulta): ?>
                                <option value="<?= (int) $consulta['id_consulta'] ?>">
                                    <?= prescricao_esc($consulta['nome_paciente']) ?>
                                    — <?= prescricao_data($consulta['data_consulta']) ?>
                                    às <?= prescricao_esc(substr((string) $consulta['hora'], 0, 5)) ?>
                                    (<?= prescricao_esc($consulta['estado']) ?>)
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <?php if (empty($consultasDisponiveis)): ?>
                            <small>Não existem consultas disponíveis para associar a uma prescrição.</small>
                        <?php endif; ?>
                    </div>

                    <div class="campo-formulario">
                        <label for="data_prescricao">Data da prescrição *</label>
                        <input
                            type="date"
                            name="data_prescricao"
                            id="data_prescricao"
                            value="<?= date('Y-m-d') ?>"
                            required
                        >
                    </div>

                    <div class="campo-formulario">
                        <label for="observacoes">Observações gerais</label>
                        <input
                            type="text"
                            name="observacoes"
                            id="observacoes"
                            maxlength="500"
                            placeholder="Observações adicionais..."
                        >
                    </div>

                </div>

                <div class="titulo-medicamentos">
                    <div>
                        <h3>Medicamentos</h3>
                        <p>Adicione um ou mais medicamentos.</p>
                    </div>

                    <button type="button" id="adicionarMedicamento"
                            class="botao-adicionar">
                        + Adicionar medicamento
                    </button>
                </div>

                <?php if (empty($unidadesDispensaDisponiveis)): ?>
                    <div class="alerta-erro">
                        Não existem unidades configuradas no catálogo da farmácia.
                        Configure pelo menos uma unidade antes de registar prescrições.
                    </div>
                <?php endif; ?>

                <div id="listaMedicamentos">

                    <div class="bloco-medicamento">

                        <div class="cabecalho-medicamento">
                            <strong>Medicamento 1</strong>
                            <span class="numero-medicamento">1</span>
                        </div>

                        <div class="grelha-medicamento">

                            <div class="campo-formulario campo-completo">
                                <label>Nome do medicamento *</label>
                                <input type="text"
                                       name="nome_medicamento[]"
                                       maxlength="150"
                                       placeholder="Nome do medicamento"
                                       required>
                            </div>

                            <div class="campo-formulario">
                                <label>Dosagem *</label>
                                <input type="text"
                                       name="dosagem[]"
                                       maxlength="100"
                                       placeholder="Indicação clínica"
                                       required>
                            </div>

                            <div class="campo-formulario">
                                <label>Frequência *</label>
                                <input type="text"
                                       name="frequencia[]"
                                       maxlength="150"
                                       placeholder="Conforme indicação clínica"
                                       required>
                            </div>

                            <div class="campo-formulario">
                                <label>Duração *</label>
                                <input type="text"
                                       name="duracao[]"
                                       maxlength="100"
                                       placeholder="Período indicado"
                                       required>
                            </div>

                            <div class="campo-formulario">
                                <label>Quantidade a dispensar *</label>
                                <input type="number"
                                       name="quantidade[]"
                                       min="0.01"
                                       step="0.01"
                                       placeholder="Quantidade numérica"
                                       required>
                            </div>

                            <div class="campo-formulario">
                                <label>Unidade de dispensa *</label>

                                <select name="unidade_dispensa[]" required>
                                    <option value="">Seleccione uma unidade</option>
                                    <?= $opcoesUnidadesHtml ?>
                                </select>

                                <small>
                                    As unidades disponíveis são obtidas do catálogo da farmácia.
                                </small>
                            </div>

                            <div class="campo-formulario campo-completo">
                                <label>Instruções adicionais</label>
                                <textarea name="instrucoes[]"
                                          rows="2"
                                          placeholder="Instruções específicas..."></textarea>
                            </div>

                        </div>

                    </div>

                </div>

                <div class="acoes-formulario">
                    <button
                        type="submit"
                        class="botao-guardar"
                        <?= empty($consultasDisponiveis) || empty($unidadesDispensaDisponiveis) ? 'disabled' : '' ?>
                    >
                        Registar prescrição
                    </button>
                </div>

            </form>

        </section>

        <!-- Lista de prescrições -->
        <section class="card-prescricao card-listagem">

            <div class="titulo-seccao">
                <h2>Prescrições registadas</h2>
                <p>Consulte as prescrições associadas às suas consultas.</p>
            </div>

            <form method="GET" class="form-filtros">

                <div class="campo-formulario">
                    <label for="pesquisa">Paciente</label>
                    <input
                        type="text"
                        name="pesquisa"
                        id="pesquisa"
                        value="<?= prescricao_esc($pesquisa) ?>"
                        placeholder="Pesquisar paciente..."
                    >
                </div>

                <div class="campo-formulario">
                    <label for="data">Data da prescrição</label>
                    <input
                        type="date"
                        name="data"
                        id="data"
                        value="<?= prescricao_esc($dataSelecionada) ?>"
                    >
                </div>

                <div class="botoes-filtro">
                    <button type="submit" class="botao-filtrar">
                        Filtrar
                    </button>

                    <a href="prescricoes.php" class="botao-limpar">
                        Limpar
                    </a>
                </div>

            </form>

            <div class="resumo-prescricoes">
                <?= $totalRegistos ?> prescrição(ões) encontrada(s).
            </div>

            <?php if (empty($prescricoes)): ?>

                <div class="estado-vazio">
                    <h3>Nenhuma prescrição encontrada</h3>
                    <p>As prescrições registadas aparecerão nesta área.</p>
                </div>

            <?php else: ?>

                <div class="tabela-responsive">

                    <table class="tabela-prescricoes">

                        <thead>
                            <tr>
                                <th>Paciente</th>
                                <th>Data</th>
                                <th>Consulta</th>
                                <th>Medicamentos</th>
                                <th>Estado</th>
                                <th>Acção</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($prescricoes as $p): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= prescricao_esc($p['nome_paciente']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= prescricao_data($p['data_prescricao']) ?>
                                    </td>

                                    <td>
                                        <?= prescricao_data($p['data_consulta']) ?>
                                        <div class="texto-secundario">
                                            <?= prescricao_esc(substr((string) $p['hora'], 0, 5)) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= (int) $p['total_medicamentos'] ?>
                                        medicamento(s)
                                    </td>

                                    <td>
                                        <?php if ($p['estado'] === 'Activa'): ?>
                                            <span class="estado-activo">Activa</span>
                                        <?php else: ?>
                                            <span class="estado-cancelado">Cancelada</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="acoes-tabela">

                                            <a
                                                href="detalhes_prescricao.php?id=<?= (int) $p['id_prescricao'] ?>"
                                                class="botao-ver-consulta"
                                            >
                                                Ver prescrição
                                            </a>

                                            <a
                                                href="detalhes_consulta.php?id=<?= (int) $p['id_consulta'] ?>"
                                                class="botao-ver-consulta"
                                            >
                                                Ver consulta
                                            </a>

                                            <?php if ($p['estado'] === 'Activa'): ?>

                                                <form method="POST"
                                                      onsubmit="return confirm('Tem a certeza de que pretende cancelar esta prescrição?');">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?= prescricao_esc($csrfToken) ?>">

                                                    <input type="hidden"
                                                           name="acao"
                                                           value="cancelar">

                                                    <input type="hidden"
                                                           name="id_prescricao"
                                                           value="<?= (int) $p['id_prescricao'] ?>">

                                                    <button type="submit"
                                                            class="botao-cancelar">
                                                        Cancelar
                                                    </button>

                                                </form>

                                            <?php endif; ?>

                                        </div>
                                    </td>

                                </tr>

                                <tr class="linha-observacoes">
                                    <td colspan="6">
                                        <strong>Observações:</strong>
                                        <?= prescricao_esc($p['observacoes'] ?: 'Sem observações.') ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <?php if ($totalPaginas > 1): ?>

                    <div class="paginacao-prescricoes">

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
.pagina-prescricoes {
    display: flex;
    min-height: 100vh;
}

.conteudo-prescricoes {
    flex: 1;
    min-width: 0;
    padding: 25px;
}

.cabecalho-pagina {
    margin-bottom: 24px;
}

.cabecalho-pagina h1 {
    margin: 0 0 8px;
    font-size: 26px;
}

.cabecalho-pagina p,
.titulo-seccao p,
.titulo-medicamentos p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.card-prescricao {
    background: #fff;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}

.titulo-seccao {
    margin-bottom: 22px;
}

.titulo-seccao h2 {
    margin: 0 0 7px;
    font-size: 19px;
}

.grelha-formulario,
.grelha-medicamento {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.campo-formulario {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}

.campo-completo {
    grid-column: 1 / -1;
}

.campo-formulario label {
    font-size: 13px;
    font-weight: 600;
    color: #334155;
}

.campo-formulario input,
.campo-formulario select,
.campo-formulario textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 10px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    font-size: 14px;
    color: #1e293b;
}

.campo-formulario input:focus,
.campo-formulario select:focus,
.campo-formulario textarea:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37,99,235,.10);
}

.campo-formulario small {
    color: #b45309;
    font-size: 12px;
}

.titulo-medicamentos {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin: 28px 0 16px;
}

.titulo-medicamentos h3 {
    margin: 0 0 5px;
    font-size: 17px;
}

.bloco-medicamento {
    padding: 18px;
    margin-bottom: 15px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
}

.cabecalho-medicamento {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    color: #334155;
}

.numero-medicamento {
    color: #64748b;
    font-size: 12px;
}

.botao-remover-medicamento {
    border: 0;
    background: transparent;
    color: #dc2626;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.botao-adicionar,
.botao-guardar,
.botao-filtrar,
.botao-limpar,
.botao-ver-consulta,
.botao-cancelar {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    padding: 10px 15px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    cursor: pointer;
    border: 1px solid transparent;
    white-space: nowrap;
}

.botao-adicionar,
.botao-filtrar,
.botao-guardar,
.botao-ver-consulta {
    background: #2563eb !important;
    color: #fff !important;
    border-color: #2563eb;
}

.botao-adicionar:hover,
.botao-filtrar:hover,
.botao-guardar:hover,
.botao-ver-consulta:hover {
    background: #1d4ed8 !important;
}

.botao-guardar:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.botao-limpar {
    background: #f1f5f9;
    color: #334155 !important;
    border-color: #e2e8f0;
}

.botao-cancelar {
    background: #fef2f2;
    color: #b91c1c !important;
    border-color: #fecaca;
}

.acoes-formulario {
    display: flex;
    justify-content: flex-end;
    margin-top: 22px;
}

.form-filtros {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 20px;
}

.form-filtros .campo-formulario {
    min-width: 200px;
}

.botoes-filtro {
    display: flex;
    gap: 8px;
}

.resumo-prescricoes {
    margin-bottom: 15px;
    color: #64748b;
    font-size: 13px;
}

.tabela-responsive {
    width: 100%;
    overflow-x: auto;
}

.tabela-prescricoes {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.tabela-prescricoes th,
.tabela-prescricoes td {
    padding: 13px 12px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
}

.tabela-prescricoes th {
    background: #f8fafc;
    color: #475569;
    font-weight: 600;
}

.texto-secundario {
    margin-top: 4px;
    color: #64748b;
    font-size: 12px;
}

.estado-activo,
.estado-cancelado {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.estado-activo {
    background: #dcfce7;
    color: #166534;
}

.estado-cancelado {
    background: #fee2e2;
    color: #991b1b;
}

.acoes-tabela {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    align-items: center;
}

.acoes-tabela form {
    margin: 0;
}

.linha-observacoes td {
    background: #fafafa;
    color: #64748b;
    font-size: 12px;
}

.estado-vazio {
    padding: 35px 15px;
    text-align: center;
    color: #64748b;
}

.estado-vazio h3 {
    color: #334155;
}

.paginacao-prescricoes {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding-top: 20px;
}

.paginacao-prescricoes a {
    padding: 8px 13px;
    background: #eff6ff;
    color: #2563eb;
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.paginacao-prescricoes span {
    color: #64748b;
    font-size: 13px;
}

.alerta-sucesso,
.alerta-erro {
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
}

.alerta-sucesso {
    background: #f0fdf4;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.alerta-erro {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

@media (max-width: 768px) {
    .conteudo-prescricoes {
        padding: 15px;
    }

    .card-prescricao {
        padding: 15px;
    }

    .grelha-formulario,
    .grelha-medicamento {
        grid-template-columns: 1fr;
    }

    .campo-completo {
        grid-column: auto;
    }

    .titulo-medicamentos {
        align-items: flex-start;
        flex-direction: column;
    }

    .form-filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .form-filtros .campo-formulario {
        width: 100%;
    }

    .botoes-filtro {
        width: 100%;
    }

    .botoes-filtro > * {
        flex: 1;
    }

    .acoes-formulario {
        justify-content: stretch;
    }

    .botao-guardar {
        width: 100%;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const lista = document.getElementById('listaMedicamentos');
    const botaoAdicionar = document.getElementById('adicionarMedicamento');

    // Opções de unidades obtidas do catálogo pelo PHP
    const opcoesUnidadesHTML = <?= json_encode(
        $opcoesUnidadesHtml,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    function actualizarNumeracao() {
        const blocos = lista.querySelectorAll('.bloco-medicamento');

        blocos.forEach(function (bloco, indice) {
            const numero = indice + 1;

            bloco.querySelector('.cabecalho-medicamento strong').textContent =
                'Medicamento ' + numero;

            bloco.querySelector('.numero-medicamento').textContent = numero;

            const botaoRemover = bloco.querySelector('.botao-remover-medicamento');

            if (botaoRemover) {
                botaoRemover.style.display =
                    blocos.length > 1 ? 'inline-block' : 'none';
            }
        });
    }

    botaoAdicionar.addEventListener('click', function () {

        if (lista.querySelectorAll('.bloco-medicamento').length >= 20) {
            alert('Pode adicionar no máximo 20 medicamentos.');
            return;
        }

        const bloco = document.createElement('div');
        bloco.className = 'bloco-medicamento';

        bloco.innerHTML = `
            <div class="cabecalho-medicamento">
                <strong>Medicamento</strong>
                <button type="button" class="botao-remover-medicamento">
                    Remover
                </button>
            </div>

            <div class="grelha-medicamento">

                <div class="campo-formulario campo-completo">
                    <label>Nome do medicamento *</label>
                    <input type="text" name="nome_medicamento[]"
                           maxlength="150" required>
                </div>

                <div class="campo-formulario">
                    <label>Dosagem *</label>
                    <input type="text" name="dosagem[]"
                           maxlength="100" required>
                </div>

                <div class="campo-formulario">
                    <label>Frequência *</label>
                    <input type="text" name="frequencia[]"
                           maxlength="150" required>
                </div>

                <div class="campo-formulario">
                    <label>Duração *</label>
                    <input type="text" name="duracao[]"
                           maxlength="100" required>
                </div>

                <div class="campo-formulario">
                    <label>Quantidade a dispensar *</label>
                    <input type="number" name="quantidade[]"
                           min="0.01" step="0.01"
                           placeholder="Quantidade numérica" required>
                </div>

                <div class="campo-formulario">
                    <label>Unidade de dispensa *</label>
                    <select name="unidade_dispensa[]" required>
                        <option value="">Seleccione uma unidade</option>
                        ${opcoesUnidadesHTML}
                    </select>
                    <small>Unidades disponíveis no catálogo da farmácia.</small>
                </div>

                <div class="campo-formulario campo-completo">
                    <label>Instruções adicionais</label>
                    <textarea name="instrucoes[]" rows="2"></textarea>
                </div>

            </div>
        `;

        lista.appendChild(bloco);
        actualizarNumeracao();
    });

    lista.addEventListener('click', function (evento) {

        if (evento.target.classList.contains('botao-remover-medicamento')) {
            evento.target.closest('.bloco-medicamento').remove();
            actualizarNumeracao();
        }

    });

    actualizarNumeracao();

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
