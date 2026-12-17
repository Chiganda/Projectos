<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/farmacia.php';

require_farmaceutico();

$pageTitle = 'Gestão de Medicamentos';
$menuActivo = 'farmacia/medicamentos.php';

$mensagem = '';
$tipoMensagem = 'success';
$editar = null;

/* ==========================================
   PROCESSAMENTO DOS FORMULÁRIOS
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    /* ======================================
       REGISTAR OU ACTUALIZAR MEDICAMENTO
    ====================================== */

    if ($acao === 'guardar') {

        $idMedicamento = (int) ($_POST['id_medicamento'] ?? 0);

        $nome = trim($_POST['nome'] ?? '');
        $principioActivo = trim($_POST['principio_activo'] ?? '');
        $dosagem = trim($_POST['dosagem'] ?? '');
        $formaFarmaceutica = trim($_POST['forma_farmaceutica'] ?? '');
        $apresentacao = trim($_POST['apresentacao'] ?? '');
        $unidadeMedida = trim($_POST['unidade_medida'] ?? '');
        $stockMinimoTexto = str_replace(',', '.', trim($_POST['stock_minimo'] ?? ''));

        if ($nome === '' || $unidadeMedida === '' || $stockMinimoTexto === '') {

            $mensagem = 'Preencha todos os campos obrigatórios.';
            $tipoMensagem = 'error';

        } elseif (
            mb_strlen($nome) > 150 ||
            mb_strlen($principioActivo) > 150 ||
            mb_strlen($dosagem) > 100 ||
            mb_strlen($formaFarmaceutica) > 100 ||
            mb_strlen($apresentacao) > 150 ||
            mb_strlen($unidadeMedida) > 50
        ) {

            $mensagem = 'Um ou mais campos ultrapassam o limite de caracteres permitido.';
            $tipoMensagem = 'error';

        } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $stockMinimoTexto)) {

            $mensagem = 'Introduza um valor válido para o stock mínimo.';
            $tipoMensagem = 'error';

        } elseif ((float) $stockMinimoTexto > 9999999999.99) {

            $mensagem = 'O stock mínimo ultrapassa o limite permitido.';
            $tipoMensagem = 'error';

        } else {

            $stockMinimo = round((float) $stockMinimoTexto, 2);

            // Verificar se já existe medicamento com a mesma identificação.
            $sqlDuplicado = "
                SELECT COUNT(*)
                FROM medicamentos
                WHERE LOWER(TRIM(nome)) = LOWER(TRIM(?))
                  AND COALESCE(LOWER(TRIM(dosagem)), '') = LOWER(TRIM(?))
                  AND COALESCE(LOWER(TRIM(forma_farmaceutica)), '') = LOWER(TRIM(?))
                  AND id_medicamento != ?
                  AND deleted_at IS NULL
            ";

            $stmt = $pdo->prepare($sqlDuplicado);
            $stmt->execute([
                $nome,
                $dosagem,
                $formaFarmaceutica,
                $idMedicamento
            ]);

            if ((int) $stmt->fetchColumn() > 0) {

                $mensagem = 'Já existe um medicamento com o mesmo nome, dosagem e forma farmacêutica.';
                $tipoMensagem = 'error';

            } else {

                if ($idMedicamento > 0) {

                    // Confirmar que o medicamento existe e não foi eliminado.
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM medicamentos
                        WHERE id_medicamento = ?
                          AND deleted_at IS NULL
                    ");

                    $stmt->execute([$idMedicamento]);

                    if ((int) $stmt->fetchColumn() === 0) {

                        $mensagem = 'Medicamento não encontrado.';
                        $tipoMensagem = 'error';

                    } else {

                        $sql = "
                            UPDATE medicamentos
                            SET nome = ?,
                                principio_activo = ?,
                                dosagem = ?,
                                forma_farmaceutica = ?,
                                apresentacao = ?,
                                unidade_medida = ?,
                                stock_minimo = ?
                            WHERE id_medicamento = ?
                              AND deleted_at IS NULL
                        ";

                        $stmt = $pdo->prepare($sql);

                        $stmt->execute([
                            $nome,
                            $principioActivo !== '' ? $principioActivo : null,
                            $dosagem !== '' ? $dosagem : null,
                            $formaFarmaceutica !== '' ? $formaFarmaceutica : null,
                            $apresentacao !== '' ? $apresentacao : null,
                            $unidadeMedida,
                            $stockMinimo,
                            $idMedicamento
                        ]);

                        $mensagem = 'Medicamento actualizado com sucesso.';
                    }

                } else {

                    $sql = "
                        INSERT INTO medicamentos (
                            nome,
                            principio_activo,
                            dosagem,
                            forma_farmaceutica,
                            apresentacao,
                            unidade_medida,
                            stock_minimo,
                            estado
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Activo')
                    ";

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        $nome,
                        $principioActivo !== '' ? $principioActivo : null,
                        $dosagem !== '' ? $dosagem : null,
                        $formaFarmaceutica !== '' ? $formaFarmaceutica : null,
                        $apresentacao !== '' ? $apresentacao : null,
                        $unidadeMedida,
                        $stockMinimo
                    ]);

                    $mensagem = 'Medicamento registado com sucesso.';
                }
            }
        }
    }

    /* ======================================
       ACTIVAR OU DESACTIVAR MEDICAMENTO
    ====================================== */

    elseif ($acao === 'alterar_estado') {

        $idMedicamento = (int) ($_POST['id_medicamento'] ?? 0);

        if ($idMedicamento <= 0) {

            $mensagem = 'Medicamento inválido.';
            $tipoMensagem = 'error';

        } else {

            $stmt = $pdo->prepare("
                UPDATE medicamentos
                SET estado = IF(estado = 'Activo', 'Inactivo', 'Activo')
                WHERE id_medicamento = ?
                  AND deleted_at IS NULL
            ");

            $stmt->execute([$idMedicamento]);

            if ($stmt->rowCount() > 0) {

                $mensagem = 'Estado do medicamento actualizado com sucesso.';

            } else {

                $mensagem = 'Não foi possível alterar o estado do medicamento.';
                $tipoMensagem = 'error';
            }
        }
    }
}

/* ==========================================
   POST / REDIRECT / GET
========================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $mensagem !== '' &&
    $tipoMensagem === 'success'
) {
    flash_set('sucesso', $mensagem);
    redirect('farmacia/medicamentos.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

/* ==========================================
   BUSCAR MEDICAMENTO PARA EDIÇÃO
========================================== */

if (isset($_GET['editar'])) {

    $idEditar = (int) $_GET['editar'];

    if ($idEditar > 0) {

        $stmt = $pdo->prepare("
            SELECT
                id_medicamento,
                nome,
                principio_activo,
                dosagem,
                forma_farmaceutica,
                apresentacao,
                unidade_medida,
                stock_minimo,
                estado
            FROM medicamentos
            WHERE id_medicamento = ?
              AND deleted_at IS NULL
        ");

        $stmt->execute([$idEditar]);
        $editar = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$editar) {
            $mensagem = 'Medicamento não encontrado.';
            $tipoMensagem = 'error';
        }
    }
}

/* ==========================================
   PESQUISA E LISTAGEM
========================================== */

$pesquisa = trim($_GET['pesquisa'] ?? '');

$sql = "
    SELECT
        id_medicamento,
        nome,
        principio_activo,
        dosagem,
        forma_farmaceutica,
        apresentacao,
        unidade_medida,
        stock_minimo,
        estado
    FROM medicamentos
    WHERE deleted_at IS NULL
";

$parametros = [];

if ($pesquisa !== '') {

    $sql .= "
        AND (
            nome LIKE ?
            OR principio_activo LIKE ?
        )
    ";

    $parametros[] = '%' . $pesquisa . '%';
    $parametros[] = '%' . $pesquisa . '%';
}

$sql .= " ORDER BY nome ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$medicamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ==========================================
   ESTATÍSTICAS
========================================== */

$totalMedicamentos = (int) $pdo->query("
    SELECT COUNT(*)
    FROM medicamentos
    WHERE deleted_at IS NULL
")->fetchColumn();

$totalActivos = (int) $pdo->query("
    SELECT COUNT(*)
    FROM medicamentos
    WHERE estado = 'Activo'
      AND deleted_at IS NULL
")->fetchColumn();

$totalInactivos = (int) $pdo->query("
    SELECT COUNT(*)
    FROM medicamentos
    WHERE estado = 'Inactivo'
      AND deleted_at IS NULL
")->fetchColumn();

/* ==========================================
   CABEÇALHO
========================================== */

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão de Medicamentos</h1>

    <p>Registo, consulta e gestão dos medicamentos disponíveis na farmácia.</p>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="stats-grid">

        <div class="stat-card">
            <h3>Total de Medicamentos</h3>
            <p><?= $totalMedicamentos ?></p>
        </div>

        <div class="stat-card">
            <h3>Medicamentos Activos</h3>
            <p><?= $totalActivos ?></p>
        </div>

        <div class="stat-card">
            <h3>Medicamentos Inactivos</h3>
            <p><?= $totalInactivos ?></p>
        </div>

    </section>

    <!-- FORMULÁRIO -->

    <section class="recent-section">

        <h2>
            <?= $editar ? 'Editar Medicamento' : 'Registar Novo Medicamento' ?>
        </h2>

        <form method="POST" action="medicamentos.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id_medicamento"
                value="<?= e($editar['id_medicamento'] ?? 0) ?>"
            >

            <div class="form-grid">

                <div>
                    <label for="nome">Nome do Medicamento *</label>

                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        maxlength="150"
                        required
                        value="<?= e($editar['nome'] ?? '') ?>"
                        placeholder="Ex.: Amoxicilina"
                    >
                </div>

                <div>
                    <label for="principio_activo">Princípio Activo</label>

                    <input
                        type="text"
                        id="principio_activo"
                        name="principio_activo"
                        maxlength="150"
                        value="<?= e($editar['principio_activo'] ?? '') ?>"
                        placeholder="Ex.: Amoxicilina"
                    >
                </div>

                <div>
                    <label for="dosagem">Dosagem</label>

                    <input
                        type="text"
                        id="dosagem"
                        name="dosagem"
                        maxlength="100"
                        value="<?= e($editar['dosagem'] ?? '') ?>"
                        placeholder="Ex.: 500 mg"
                    >
                </div>

                <div>
                    <label for="forma_farmaceutica">Forma Farmacêutica</label>

                    <input
                        type="text"
                        id="forma_farmaceutica"
                        name="forma_farmaceutica"
                        maxlength="100"
                        value="<?= e($editar['forma_farmaceutica'] ?? '') ?>"
                        placeholder="Ex.: Comprimido"
                    >
                </div>

                <div>
                    <label for="apresentacao">Apresentação</label>

                    <input
                        type="text"
                        id="apresentacao"
                        name="apresentacao"
                        maxlength="150"
                        value="<?= e($editar['apresentacao'] ?? '') ?>"
                        placeholder="Ex.: Caixa com 20 comprimidos"
                    >
                </div>

                <div>
                    <label for="unidade_medida">Unidade de Medida *</label>

                    <input
                        type="text"
                        id="unidade_medida"
                        name="unidade_medida"
                        maxlength="50"
                        required
                        value="<?= e($editar['unidade_medida'] ?? 'Unidade') ?>"
                        placeholder="Ex.: Unidade"
                    >
                </div>

                <div>
                    <label for="stock_minimo">Stock Mínimo *</label>

                    <input
                        type="number"
                        id="stock_minimo"
                        name="stock_minimo"
                        min="0"
                        max="9999999999.99"
                        step="0.01"
                        required
                        value="<?= e($editar['stock_minimo'] ?? '0.00') ?>"
                        placeholder="Ex.: 20"
                    >
                </div>

            </div>

            <div style="margin-top: 20px;">

                <button type="submit">
                    <?= $editar ? 'Actualizar Medicamento' : 'Guardar Medicamento' ?>
                </button>

                <?php if ($editar): ?>
                    <a href="medicamentos.php" class="btn-secondary">
                        Cancelar edição
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- PESQUISA E LISTAGEM -->

    <section class="recent-section">

        <h2>Lista de Medicamentos</h2>

        <form method="GET" action="medicamentos.php" class="search-form">

            <input
                type="text"
                name="pesquisa"
                placeholder="Pesquisar por nome ou princípio activo..."
                value="<?= e($pesquisa) ?>"
            >

            <button type="submit">Pesquisar</button>

            <a href="medicamentos.php" class="btn-secondary">
                Limpar
            </a>

        </form>

        <!-- TABELA -->

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Medicamento</th>
                        <th>Princípio Activo</th>
                        <th>Dosagem</th>
                        <th>Forma Farmacêutica</th>
                        <th>Unidade</th>
                        <th>Stock Mínimo</th>
                        <th>Estado</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($medicamentos) > 0): ?>

                        <?php foreach ($medicamentos as $medicamento): ?>

                            <tr>

                                <td><?= (int) $medicamento['id_medicamento'] ?></td>

                                <td><?= e($medicamento['nome']) ?></td>

                                <td>
                                    <?= e($medicamento['principio_activo'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= e($medicamento['dosagem'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= e($medicamento['forma_farmaceutica'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= e($medicamento['unidade_medida']) ?>
                                </td>

                                <td>
                                    <?= number_format((float) $medicamento['stock_minimo'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <?php if ($medicamento['estado'] === 'Activo'): ?>
                                        <span class="status-active">Activo</span>
                                    <?php else: ?>
                                        <span class="status-inactive">Inactivo</span>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <a
                                        href="medicamentos.php?editar=<?= (int) $medicamento['id_medicamento'] ?>"
                                        class="btn-edit"
                                    >
                                        Editar
                                    </a>

                                    <form
                                        method="POST"
                                        action="medicamentos.php"
                                        style="display:inline;"
                                        onsubmit="return confirm('Tem a certeza de que deseja alterar o estado deste medicamento?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="acao"
                                            value="alterar_estado"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_medicamento"
                                            value="<?= (int) $medicamento['id_medicamento'] ?>"
                                        >

                                        <button type="submit" class="btn-secondary">
                                            <?= $medicamento['estado'] === 'Activo' ? 'Desactivar' : 'Activar' ?>
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">
                                Nenhum medicamento encontrado.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
