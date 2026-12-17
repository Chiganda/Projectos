<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Configurações do Sistema';

$mensagem = '';
$tipoMensagem = 'success';

$baseUrl = BASE_URL;

$uploadDir = __DIR__ . '/../public/uploads/logotipos/';
$uploadUrl = $baseUrl . '/public/uploads/logotipos/';

$chavesPermitidas = [
    'nome_instituicao',
    'endereco',
    'telefone',
    'email',
    'logotipo',
    'nome_sistema',
    'moeda',
    'fuso_horario',
    'formato_data',
    'duracao_consulta'
];

// Valores padrão para apresentar caso alguma configuração não exista.
$valoresPadrao = [
    'nome_instituicao' => 'Centro de Saúde VMC',
    'endereco' => '',
    'telefone' => '',
    'email' => '',
    'logotipo' => '',
    'nome_sistema' => 'SisClinic VMC',
    'moeda' => 'MT',
    'fuso_horario' => 'Africa/Maputo',
    'formato_data' => 'd/m/Y',
    'duracao_consulta' => '30'
];

// ==========================================
// PROCESSAR FORMULÁRIO
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $novoLogotipo = null;

    try {
        csrf_validate();

        $dados = [];

        foreach ($chavesPermitidas as $chave) {
            if ($chave === 'logotipo') {
                continue;
            }

            $dados[$chave] = trim((string)($_POST[$chave] ?? ''));
        }

        // Validações obrigatórias.
        if (
            $dados['nome_instituicao'] === '' ||
            $dados['nome_sistema'] === ''
        ) {
            throw new RuntimeException(
                'O nome da instituição e o nome do sistema são obrigatórios.'
            );
        }

        if (
            $dados['email'] !== '' &&
            !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)
        ) {
            throw new RuntimeException(
                'Introduza um endereço de e-mail válido.'
            );
        }

        // Validar moeda.
        $moedasPermitidas = ['MT', 'USD', 'EUR'];

        if (!in_array($dados['moeda'], $moedasPermitidas, true)) {
            throw new RuntimeException('A moeda seleccionada é inválida.');
        }

        // Validar fuso horário.
        $fusosPermitidos = [
            'Africa/Maputo',
            'Africa/Johannesburg',
            'UTC'
        ];

        if (!in_array($dados['fuso_horario'], $fusosPermitidos, true)) {
            throw new RuntimeException('O fuso horário seleccionado é inválido.');
        }

        // Validar formato de data.
        $formatosPermitidos = [
            'd/m/Y',
            'Y-m-d',
            'd-m-Y'
        ];

        if (!in_array($dados['formato_data'], $formatosPermitidos, true)) {
            throw new RuntimeException('O formato de data seleccionado é inválido.');
        }

        // Validar duração da consulta.
        $duracao = filter_var(
            $dados['duracao_consulta'],
            FILTER_VALIDATE_INT
        );

        if ($duracao === false || $duracao < 10 || $duracao > 180) {
            throw new RuntimeException(
                'A duração da consulta deve estar entre 10 e 180 minutos.'
            );
        }

        $dados['duracao_consulta'] = (string)$duracao;

        // ======================================
        // PROCESSAR LOGÓTIPO
        // ======================================

        $ficheiro = $_FILES['logotipo'] ?? null;

        if (
            $ficheiro &&
            isset($ficheiro['error']) &&
            $ficheiro['error'] !== UPLOAD_ERR_NO_FILE
        ) {
            if ($ficheiro['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException(
                    'Ocorreu um erro durante o envio do logótipo.'
                );
            }

            if ($ficheiro['size'] > 2 * 1024 * 1024) {
                throw new RuntimeException(
                    'O logótipo não pode ultrapassar 2 MB.'
                );
            }

            if (!is_uploaded_file($ficheiro['tmp_name'])) {
                throw new RuntimeException(
                    'O ficheiro enviado não é válido.'
                );
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($ficheiro['tmp_name']);

            $tiposPermitidos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($tiposPermitidos[$mime])) {
                throw new RuntimeException(
                    'Formato inválido. Envie uma imagem JPG, PNG ou WEBP.'
                );
            }

            $imagem = getimagesize($ficheiro['tmp_name']);

            if ($imagem === false || $imagem['mime'] !== $mime) {
                throw new RuntimeException(
                    'O ficheiro enviado não é uma imagem válida.'
                );
            }

            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0755, true)) {
                    throw new RuntimeException(
                        'Não foi possível criar a pasta de logótipos.'
                    );
                }
            }

            $nomeFicheiro = bin2hex(random_bytes(16))
                . '.'
                . $tiposPermitidos[$mime];

            $destino = $uploadDir . $nomeFicheiro;

            if (!move_uploaded_file($ficheiro['tmp_name'], $destino)) {
                throw new RuntimeException(
                    'Não foi possível guardar o logótipo.'
                );
            }

            $novoLogotipo = 'public/uploads/logotipos/' . $nomeFicheiro;
        }

        // ======================================
        // GUARDAR NA BASE DE DADOS
        // ======================================

        $pdo->beginTransaction();

        $idUtilizador = (int)($_SESSION['id_utilizador'] ?? 0);

        // Logótipo actual (o ficheiro antigo só é apagado depois do commit).
        $stmt = $pdo->prepare("
            SELECT valor
            FROM configuracoes
            WHERE chave = 'logotipo'
        ");
        $stmt->execute();
        $logotipoAntigo = trim((string)$stmt->fetchColumn());

        // A chave é única na tabela: INSERT ... ON DUPLICATE KEY UPDATE grava
        // sempre (cria a chave se não existir). A coluna "grupo" é obrigatória.
        $grupos = [
            'nome_instituicao' => 'instituicao',
            'endereco'         => 'instituicao',
            'telefone'         => 'instituicao',
            'email'            => 'instituicao',
            'logotipo'         => 'instituicao',
            'nome_sistema'     => 'sistema',
            'moeda'            => 'sistema',
            'fuso_horario'     => 'sistema',
            'formato_data'     => 'sistema',
            'duracao_consulta' => 'sistema',
        ];

        $gravarStmt = $pdo->prepare("
            INSERT INTO configuracoes (chave, valor, grupo, atualizado_por)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                valor = VALUES(valor),
                atualizado_por = VALUES(atualizado_por)
        ");

        $gravar = static function (string $chave, string $valor) use (
            $gravarStmt,
            $grupos,
            $idUtilizador
        ): void {
            $gravarStmt->execute([$chave, $valor, $grupos[$chave] ?? 'geral', $idUtilizador]);
        };

        foreach ($dados as $chave => $valor) {
            $gravar((string)$chave, (string)$valor);
        }

        if ($novoLogotipo !== null) {
            $gravar('logotipo', $novoLogotipo);
        }

        $pdo->commit();

        // Forçar nova leitura das configurações neste pedido.
        config_cache(true);

        // Apagar o logótipo antigo (só dentro da pasta de logótipos).
        if (
            $novoLogotipo !== null
            && $logotipoAntigo !== ''
            && $logotipoAntigo !== $novoLogotipo
        ) {
            $pastaLogotipos = realpath($uploadDir);
            $caminhoAntigo = realpath(__DIR__ . '/../' . ltrim($logotipoAntigo, '/'));

            if (
                $pastaLogotipos !== false
                && $caminhoAntigo !== false
                && str_starts_with($caminhoAntigo, $pastaLogotipos . DIRECTORY_SEPARATOR)
                && is_file($caminhoAntigo)
            ) {
                @unlink($caminhoAntigo);
            }
        }

        $mensagem = 'Configurações actualizadas com sucesso.';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Remover o novo ficheiro se a gravação falhar.
        if ($novoLogotipo !== null) {
            $caminhoNovo = __DIR__ . '/../' . $novoLogotipo;

            if (is_file($caminhoNovo)) {
                unlink($caminhoNovo);
            }
        }

        error_log('Erro nas configurações: ' . $e->getMessage());

        $mensagem = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Não foi possível guardar as configurações. Verifique os dados e tente novamente.';

        $tipoMensagem = 'error';
    }
}

// Post/Redirect/Get: evita repetir a operação ao recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagem !== '' && $tipoMensagem === 'success') {
    flash_set('sucesso', $mensagem);
    redirect('admin/configuracoes.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

// ==========================================
// CARREGAR CONFIGURAÇÕES
// ==========================================

$stmt = $pdo->query("
    SELECT chave, valor
    FROM configuracoes
");

$registos = $stmt->fetchAll();

$config = $valoresPadrao;

foreach ($registos as $registo) {
    if (array_key_exists($registo['chave'], $config)) {
        $config[$registo['chave']] = $registo['valor'] ?? '';
    }
}

$logotipoActual = trim((string)$config['logotipo']);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Configurações do Sistema</h1>

    <p>
        Gerir os dados institucionais e as preferências gerais do SisClinic VMC.
    </p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <form
        method="POST"
        action="configuracoes.php"
        enctype="multipart/form-data"
    >

        <?= csrf_field() ?>

        <!-- DADOS DA INSTITUIÇÃO -->

        <section class="recent-section">

            <h2>Dados da Instituição</h2>

            <div class="form-grid">

                <div>
                    <label for="nome_instituicao">
                        Nome da instituição *
                    </label>

                    <input
                        type="text"
                        id="nome_instituicao"
                        name="nome_instituicao"
                        maxlength="255"
                        required
                        value="<?= e($config['nome_instituicao']) ?>"
                    >
                </div>

                <div>
                    <label for="telefone">Telefone</label>

                    <input
                        type="text"
                        id="telefone"
                        name="telefone"
                        maxlength="50"
                        value="<?= e($config['telefone']) ?>"
                    >
                </div>

                <div>
                    <label for="email">E-mail institucional</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="255"
                        value="<?= e($config['email']) ?>"
                    >
                </div>

                <div>
                    <label for="endereco">Endereço</label>

                    <input
                        type="text"
                        id="endereco"
                        name="endereco"
                        maxlength="255"
                        value="<?= e($config['endereco']) ?>"
                    >
                </div>

            </div>

        </section>

        <!-- LOGÓTIPO -->

        <section class="recent-section">

            <h2>Logótipo da Instituição</h2>

            <?php if ($logotipoActual !== ''): ?>

                <div style="margin-bottom: 15px;">

                    <p>Logótipo actual:</p>

                    <img
                        src="<?= e($baseUrl . '/' . ltrim($logotipoActual, '/')) ?>"
                        alt="Logótipo actual"
                        style="max-width: 180px; max-height: 120px; object-fit: contain;"
                    >

                </div>

            <?php else: ?>

                <p>Ainda não existe um logótipo carregado.</p>

            <?php endif; ?>

            <div>
                <label for="logotipo">
                    Seleccionar novo logótipo
                </label>

                <input
                    type="file"
                    id="logotipo"
                    name="logotipo"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >

                <small>
                    Formatos permitidos: JPG, PNG e WEBP. Tamanho máximo: 2 MB.
                </small>
            </div>

        </section>

        <!-- IDENTIDADE DO SISTEMA -->

        <section class="recent-section">

            <h2>Identidade do Sistema</h2>

            <div class="form-grid">

                <div>
                    <label for="nome_sistema">
                        Nome do sistema *
                    </label>

                    <input
                        type="text"
                        id="nome_sistema"
                        name="nome_sistema"
                        maxlength="255"
                        required
                        value="<?= e($config['nome_sistema']) ?>"
                    >
                </div>

            </div>

        </section>

        <!-- REGIONALIZAÇÃO -->

        <section class="recent-section">

            <h2>Regionalização</h2>

            <div class="form-grid">

                <div>
                    <label for="moeda">Moeda</label>

                    <select id="moeda" name="moeda">

                        <option value="MT" <?= $config['moeda'] === 'MT' ? 'selected' : '' ?>>
                            Metical (MT)
                        </option>

                        <option value="USD" <?= $config['moeda'] === 'USD' ? 'selected' : '' ?>>
                            Dólar (USD)
                        </option>

                        <option value="EUR" <?= $config['moeda'] === 'EUR' ? 'selected' : '' ?>>
                            Euro (EUR)
                        </option>

                    </select>
                </div>

                <div>
                    <label for="fuso_horario">Fuso horário</label>

                    <select id="fuso_horario" name="fuso_horario">

                        <option value="Africa/Maputo" <?= $config['fuso_horario'] === 'Africa/Maputo' ? 'selected' : '' ?>>
                            Moçambique (Africa/Maputo)
                        </option>

                        <option value="Africa/Johannesburg" <?= $config['fuso_horario'] === 'Africa/Johannesburg' ? 'selected' : '' ?>>
                            África do Sul (Africa/Johannesburg)
                        </option>

                        <option value="UTC" <?= $config['fuso_horario'] === 'UTC' ? 'selected' : '' ?>>
                            UTC
                        </option>

                    </select>
                </div>

                <div>
                    <label for="formato_data">Formato da data</label>

                    <select id="formato_data" name="formato_data">

                        <option value="d/m/Y" <?= $config['formato_data'] === 'd/m/Y' ? 'selected' : '' ?>>
                            DD/MM/AAAA
                        </option>

                        <option value="Y-m-d" <?= $config['formato_data'] === 'Y-m-d' ? 'selected' : '' ?>>
                            AAAA-MM-DD
                        </option>

                        <option value="d-m-Y" <?= $config['formato_data'] === 'd-m-Y' ? 'selected' : '' ?>>
                            DD-MM-AAAA
                        </option>

                    </select>
                </div>

            </div>

        </section>

        <!-- PARÂMETROS DAS CONSULTAS -->

        <section class="recent-section">

            <h2>Parâmetros das Consultas</h2>

            <div class="form-grid">

                <div>
                    <label for="duracao_consulta">
                        Duração padrão (minutos)
                    </label>

                    <input
                        type="number"
                        id="duracao_consulta"
                        name="duracao_consulta"
                        min="10"
                        max="180"
                        step="5"
                        required
                        value="<?= e($config['duracao_consulta']) ?>"
                    >

                    <small>
                        Define a duração padrão utilizada como referência para novas consultas.
                    </small>
                </div>

            </div>

        </section>

        <!-- ACÇÕES -->

        <div class="form-actions">

            <button type="submit" class="btn-primary">
                Guardar Configurações
            </button>

            <a href="dashboard.php" class="btn-secondary">
                Voltar ao Dashboard
            </a>

        </div>

    </form>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
