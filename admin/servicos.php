<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão de Serviços';

$mensagem = '';
$tipoMensagem = 'success';

$editar = null;

// ==========================================
// PROCESSAMENTO DOS FORMULÁRIOS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    // ======================================
    // REGISTAR OU ACTUALIZAR SERVIÇO
    // ======================================

    if ($acao === 'guardar') {

        $idServico = (int)($_POST['id_servico'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $precoTexto = str_replace(',', '.', trim($_POST['preco'] ?? ''));

        if ($nome === '' || $precoTexto === '') {

            $mensagem = 'Preencha todos os campos obrigatórios.';
            $tipoMensagem = 'error';

        } elseif (mb_strlen($nome) > 150) {

            $mensagem = 'O nome do serviço não pode ultrapassar 150 caracteres.';
            $tipoMensagem = 'error';

        } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $precoTexto)) {

            $mensagem = 'Introduza um preço válido.';
            $tipoMensagem = 'error';

        } elseif ((float)$precoTexto <= 0 || (float)$precoTexto > 99999999.99) {

            $mensagem = 'O preço deve ser superior a zero e válido para a base de dados.';
            $tipoMensagem = 'error';

        } else {

            $preco = round((float)$precoTexto, 2);

            // Verificar se já existe outro serviço com o mesmo nome.
            $sqlDuplicado = "
                SELECT COUNT(*)
                FROM servicos
                WHERE LOWER(TRIM(nome)) = LOWER(TRIM(?))
                AND id_servico != ?
            ";

            $stmt = $pdo->prepare($sqlDuplicado);
            $stmt->execute([$nome, $idServico]);

            if ((int)$stmt->fetchColumn() > 0) {

                $mensagem = 'Já existe um serviço com esse nome.';
                $tipoMensagem = 'error';

            } else {

                if ($idServico > 0) {

                    $sql = "
                        UPDATE servicos
                        SET nome = ?, preco = ?
                        WHERE id_servico = ?
                    ";

                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$nome, $preco, $idServico]);

                    $mensagem = 'Serviço actualizado com sucesso.';

                } else {

                    $sql = "
                        INSERT INTO servicos (nome, preco, activo)
                        VALUES (?, ?, 1)
                    ";

                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$nome, $preco]);

                    $mensagem = 'Serviço registado com sucesso.';
                }
            }
        }
    }

    // ======================================
    // ACTIVAR OU DESACTIVAR SERVIÇO
    // ======================================

    elseif ($acao === 'alterar_estado') {

        $idServico = (int)($_POST['id_servico'] ?? 0);

        if ($idServico <= 0) {

            $mensagem = 'Serviço inválido.';
            $tipoMensagem = 'error';

        } else {

            $stmt = $pdo->prepare("
                UPDATE servicos
                SET activo = IF(activo = 1, 0, 1)
                WHERE id_servico = ?
            ");

            $stmt->execute([$idServico]);

            if ($stmt->rowCount() > 0) {
                $mensagem = 'Estado do serviço actualizado com sucesso.';
            } else {
                $mensagem = 'Não foi possível alterar o estado ou o serviço já estava nesse estado.';
                $tipoMensagem = 'error';
            }
        }
    }
}

// Post/Redirect/Get: evita repetir a operação ao recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagem !== '' && $tipoMensagem === 'success') {
    flash_set('sucesso', $mensagem);
    redirect('admin/servicos.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

// ==========================================
// BUSCAR SERVIÇO PARA EDIÇÃO
// ==========================================

if (isset($_GET['editar'])) {

    $idEditar = (int)$_GET['editar'];

    if ($idEditar > 0) {

        $stmt = $pdo->prepare("
            SELECT id_servico, nome, preco, activo
            FROM servicos
            WHERE id_servico = ?
        ");

        $stmt->execute([$idEditar]);
        $editar = $stmt->fetch();

        if (!$editar) {
            $mensagem = 'Serviço não encontrado.';
            $tipoMensagem = 'error';
        }
    }
}

// ==========================================
// PESQUISA E LISTAGEM
// ==========================================

$pesquisa = trim($_GET['pesquisa'] ?? '');

$sql = "
    SELECT
        id_servico,
        nome,
        preco,
        activo
    FROM servicos
    WHERE 1 = 1
";

$parametros = [];

if ($pesquisa !== '') {
    $sql .= " AND nome LIKE ?";
    $parametros[] = '%' . $pesquisa . '%';
}

$sql .= " ORDER BY nome ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$servicos = $stmt->fetchAll();

// ==========================================
// ESTATÍSTICAS
// ==========================================

$totalServicos = (int)$pdo->query("
    SELECT COUNT(*) FROM servicos
")->fetchColumn();

$totalActivos = (int)$pdo->query("
    SELECT COUNT(*) FROM servicos WHERE activo = 1
")->fetchColumn();

$totalInactivos = (int)$pdo->query("
    SELECT COUNT(*) FROM servicos WHERE activo = 0
")->fetchColumn();

// ==========================================
// CABEÇALHO
// ==========================================

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão de Serviços</h1>

    <p>Registo, consulta e gestão dos serviços disponibilizados pelo centro de saúde.</p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="stats-grid">

        <div class="stat-card">
            <h3>Total de Serviços</h3>
            <p><?= $totalServicos ?></p>
        </div>

        <div class="stat-card">
            <h3>Serviços Activos</h3>
            <p><?= $totalActivos ?></p>
        </div>

        <div class="stat-card">
            <h3>Serviços Inactivos</h3>
            <p><?= $totalInactivos ?></p>
        </div>

    </section>

    <!-- FORMULÁRIO -->

    <section class="recent-section">

        <h2>
            <?= $editar ? 'Editar Serviço' : 'Registar Novo Serviço' ?>
        </h2>

        <form method="POST" action="servicos.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id_servico"
                value="<?= e($editar['id_servico'] ?? 0) ?>"
            >

            <div class="form-grid">

                <div>
                    <label for="nome">Nome do Serviço *</label>

                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        maxlength="150"
                        required
                        value="<?= e($editar['nome'] ?? '') ?>"
                        placeholder="Ex.: Consulta de Clínica Geral"
                    >
                </div>

                <div>
                    <label for="preco">Preço (MT) *</label>

                    <input
                        type="number"
                        id="preco"
                        name="preco"
                        min="0.01"
                        max="99999999.99"
                        step="0.01"
                        required
                        value="<?= e($editar['preco'] ?? '') ?>"
                        placeholder="Ex.: 500.00"
                    >
                </div>

            </div>

            <div style="margin-top: 20px;">

                <button type="submit">
                    <?= $editar ? 'Actualizar Serviço' : 'Guardar Serviço' ?>
                </button>

                <?php if ($editar): ?>
                    <a href="servicos.php" class="btn-secondary">
                        Cancelar edição
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- PESQUISA -->

    <section class="recent-section">

        <h2>Lista de Serviços</h2>

        <form method="GET" action="servicos.php" class="search-form">

            <input
                type="text"
                name="pesquisa"
                placeholder="Pesquisar serviço pelo nome..."
                value="<?= e($pesquisa) ?>"
            >

            <button type="submit">Pesquisar</button>

            <a href="servicos.php" class="btn-secondary">
                Limpar
            </a>

        </form>

        <!-- TABELA -->

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome do Serviço</th>
                        <th>Preço (MT)</th>
                        <th>Estado</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($servicos) > 0): ?>

                        <?php foreach ($servicos as $servico): ?>

                            <tr>

                                <td><?= (int)$servico['id_servico'] ?></td>

                                <td><?= e($servico['nome']) ?></td>

                                <td>
                                    <?= number_format((float)$servico['preco'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <?php if ((int)$servico['activo'] === 1): ?>
                                        <span class="status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <a
                                        href="servicos.php?editar=<?= (int)$servico['id_servico'] ?>"
                                        class="btn-edit"
                                    >
                                        Editar
                                    </a>

                                    <form
                                        method="POST"
                                        action="servicos.php"
                                        style="display:inline;"
                                        onsubmit="return confirm('Tem a certeza de que deseja alterar o estado deste serviço?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="acao"
                                            value="alterar_estado"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_servico"
                                            value="<?= (int)$servico['id_servico'] ?>"
                                        >

                                        <button type="submit" class="btn-secondary">
                                            <?= (int)$servico['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5">
                                Nenhum serviço encontrado.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
