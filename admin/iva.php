<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão do IVA';

$mensagem = '';
$tipoMensagem = 'success';
$editar = null;

$hoje = date('Y-m-d');

// ==========================================
// FUNÇÕES AUXILIARES
// ==========================================

/**
 * Taxas já em vigor não se editam (alterariam facturas futuras de forma
 * retroactiva). Só se editam taxas com data de início futura.
 * Devolve uma mensagem de erro ou '' se a data for aceitável.
 */
function validar_regra_data_iva(PDO $pdo, int $idIVA, string $dataInicio, string $hoje): string
{
    if ($idIVA > 0) {
        $stmt = $pdo->prepare('SELECT data_inicio FROM configuracao_iva WHERE id = ?');
        $stmt->execute([$idIVA]);
        $dataActual = $stmt->fetchColumn();

        if ($dataActual === false) {
            return 'Configuração de IVA não encontrada.';
        }

        if ($dataActual <= $hoje) {
            return 'Taxas já em vigor não podem ser alteradas. Registe uma nova taxa com data de início futura e, se necessário, desactive a anterior.';
        }

        if ($dataInicio <= $hoje) {
            return 'A data de início de uma taxa editada deve ser futura.';
        }

        return '';
    }

    return $dataInicio < $hoje
        ? 'A data de início não pode estar no passado.'
        : '';
}

// ==========================================
// PROCESSAMENTO DOS FORMULÁRIOS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    // ======================================
    // REGISTAR OU ACTUALIZAR TAXA
    // ======================================

    if ($acao === 'guardar') {

        $idIVA = (int)($_POST['id'] ?? 0);

        $percentagemTexto = str_replace(
            ',',
            '.',
            trim($_POST['percentagem'] ?? '')
        );

        $dataInicio = trim($_POST['data_inicio'] ?? '');

        if ($percentagemTexto === '' || $dataInicio === '') {

            $mensagem = 'Preencha todos os campos obrigatórios.';
            $tipoMensagem = 'error';

        } elseif (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $percentagemTexto)) {

            $mensagem = 'Introduza uma percentagem válida.';
            $tipoMensagem = 'error';

        } elseif (
            (float)$percentagemTexto < 0 ||
            (float)$percentagemTexto > 100
        ) {

            $mensagem = 'A percentagem deve estar entre 0 e 100.';
            $tipoMensagem = 'error';

        } elseif (!validar_data($dataInicio)) {

            $mensagem = 'Introduza uma data válida.';
            $tipoMensagem = 'error';

        } elseif (($erroRegra = validar_regra_data_iva($pdo, $idIVA, $dataInicio, $hoje)) !== '') {

            $mensagem = $erroRegra;
            $tipoMensagem = 'error';

        } else {

            $percentagem = round((float)$percentagemTexto, 2);

            // Verificar se existe outra taxa com a mesma data.
            $sqlDuplicado = "
                SELECT COUNT(*)
                FROM configuracao_iva
                WHERE data_inicio = ?
                AND id != ?
            ";

            $stmt = $pdo->prepare($sqlDuplicado);
            $stmt->execute([$dataInicio, $idIVA]);

            if ((int)$stmt->fetchColumn() > 0) {

                $mensagem = 'Já existe uma configuração de IVA para essa data.';
                $tipoMensagem = 'error';

            } else {

                if ($idIVA > 0) {

                    $stmt = $pdo->prepare("
                        UPDATE configuracao_iva
                        SET percentagem = ?, data_inicio = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $percentagem,
                        $dataInicio,
                        $idIVA
                    ]);

                    $mensagem = 'Configuração do IVA actualizada com sucesso.';

                } else {

                    $stmt = $pdo->prepare("
                        INSERT INTO configuracao_iva
                        (percentagem, data_inicio, activo)
                        VALUES (?, ?, 1)
                    ");

                    $stmt->execute([
                        $percentagem,
                        $dataInicio
                    ]);

                    $mensagem = 'Nova taxa de IVA registada com sucesso.';
                }
            }
        }
    }

    // ======================================
    // ACTIVAR OU DESACTIVAR TAXA
    // ======================================

    elseif ($acao === 'alterar_estado') {

        $idIVA = (int)($_POST['id'] ?? 0);

        if ($idIVA <= 0) {

            $mensagem = 'Configuração inválida.';
            $tipoMensagem = 'error';

        } else {

            $stmt = $pdo->prepare("
                UPDATE configuracao_iva
                SET activo = IF(activo = 1, 0, 1)
                WHERE id = ?
            ");

            $stmt->execute([$idIVA]);

            if ($stmt->rowCount() > 0) {
                $mensagem = 'Estado da configuração actualizado com sucesso.';
            } else {
                $mensagem = 'Não foi possível alterar o estado da configuração.';
                $tipoMensagem = 'error';
            }
        }
    }
}

// Post/Redirect/Get: evita repetir a operação ao recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagem !== '' && $tipoMensagem === 'success') {
    flash_set('sucesso', $mensagem);
    redirect('admin/iva.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

// ==========================================
// BUSCAR CONFIGURAÇÃO PARA EDIÇÃO
// ==========================================

if (isset($_GET['editar'])) {

    $idEditar = (int)$_GET['editar'];

    if ($idEditar > 0) {

        $stmt = $pdo->prepare("
            SELECT id, percentagem, data_inicio, activo
            FROM configuracao_iva
            WHERE id = ?
        ");

        $stmt->execute([$idEditar]);

        $editar = $stmt->fetch();

        if (!$editar) {
            $mensagem = 'Configuração de IVA não encontrada.';
            $tipoMensagem = 'error';
        }
    }
}

// ==========================================
// TAXA ACTUALMENTE APLICÁVEL
// ==========================================

$stmt = $pdo->prepare("
    SELECT id, percentagem, data_inicio
    FROM configuracao_iva
    WHERE activo = 1
    AND data_inicio <= ?
    ORDER BY data_inicio DESC, id DESC
    LIMIT 1
");

$stmt->execute([$hoje]);

$ivaActual = $stmt->fetch();

// ==========================================
// ESTATÍSTICAS
// ==========================================

$totalConfiguracoes = (int)$pdo->query("
    SELECT COUNT(*)
    FROM configuracao_iva
")->fetchColumn();

$totalActivas = (int)$pdo->query("
    SELECT COUNT(*)
    FROM configuracao_iva
    WHERE activo = 1
")->fetchColumn();

$totalInactivas = (int)$pdo->query("
    SELECT COUNT(*)
    FROM configuracao_iva
    WHERE activo = 0
")->fetchColumn();

// ==========================================
// HISTÓRICO DE CONFIGURAÇÕES
// ==========================================

$stmt = $pdo->query("
    SELECT
        id,
        percentagem,
        data_inicio,
        activo,
        created_at
    FROM configuracao_iva
    ORDER BY data_inicio DESC, id DESC
");

$configuracoes = $stmt->fetchAll();

// ==========================================
// CABEÇALHO
// ==========================================

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão do IVA</h1>

    <p>
        Configuração das taxas de IVA e gestão do respectivo histórico.
    </p>

    <?php if ($mensagem !== ''): ?>

        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <?= e($mensagem) ?>
        </div>

    <?php endif; ?>

    <!-- TAXA ACTUAL -->

    <section class="recent-section">

        <h2>Taxa de IVA actualmente aplicável</h2>

        <?php if ($ivaActual): ?>

            <div class="iva-current-card">

                <span>Taxa actualmente aplicável</span>

                <strong>
                    <?= number_format(
                        (float)$ivaActual['percentagem'],
                        2,
                        ',',
                        '.'
                    ) ?>%
                </strong>

                <p>
                    Em vigor desde:
                    <?= date(
                        'd/m/Y',
                        strtotime($ivaActual['data_inicio'])
                    ) ?>
                </p>

            </div>

        <?php else: ?>

            <div class="alert alert-danger">
                Não existe uma taxa de IVA activa aplicável à data actual.
                Registe ou active uma configuração.
            </div>

        <?php endif; ?>

    </section>

    <!-- ESTATÍSTICAS -->

    <section class="stats-grid">

        <div class="stat-card">
            <h3>Total de Configurações</h3>
            <p><?= $totalConfiguracoes ?></p>
        </div>

        <div class="stat-card">
            <h3>Configurações Activas</h3>
            <p><?= $totalActivas ?></p>
        </div>

        <div class="stat-card">
            <h3>Configurações Inactivas</h3>
            <p><?= $totalInactivas ?></p>
        </div>

    </section>

    <!-- FORMULÁRIO -->

    <section class="recent-section">

        <h2>
            <?= $editar ? 'Editar Configuração' : 'Registar Nova Taxa' ?>
        </h2>

        <form method="POST" action="iva.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id"
                value="<?= (int)($editar['id'] ?? 0) ?>"
            >

            <div class="form-grid">

                <div>
                    <label for="percentagem">Percentagem do IVA (%) *</label>

                    <input
                        type="number"
                        id="percentagem"
                        name="percentagem"
                        min="0"
                        max="100"
                        step="0.01"
                        required
                        value="<?= e($editar['percentagem'] ?? '') ?>"
                        placeholder="Ex.: 16.00"
                    >
                </div>

                <div>
                    <label for="data_inicio">Data de início *</label>

                    <input
                        type="date"
                        id="data_inicio"
                        name="data_inicio"
                        required
                        value="<?= e($editar['data_inicio'] ?? $hoje) ?>"
                    >
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    <?= $editar ? 'Actualizar Configuração' : 'Guardar Taxa' ?>
                </button>

                <?php if ($editar): ?>

                    <a href="iva.php" class="btn-secondary">
                        Cancelar edição
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- HISTÓRICO -->

    <section class="recent-section">

        <h2>Histórico das Taxas de IVA</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Percentagem</th>
                        <th>Data de Início</th>
                        <th>Estado</th>
                        <th>Situação</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($configuracoes) > 0): ?>

                        <?php foreach ($configuracoes as $config): ?>

                            <?php
                            $activo = (int)$config['activo'] === 1;

                            $futura = $config['data_inicio'] > $hoje;

                            if (!$activo) {
                                $situacao = 'Inactiva';
                            } elseif ($futura) {
                                $situacao = 'Agendada';
                            } else {
                                $situacao = 'Disponível';
                            }
                            ?>

                            <tr>

                                <td><?= (int)$config['id'] ?></td>

                                <td>
                                    <?= number_format(
                                        (float)$config['percentagem'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>%
                                </td>

                                <td>
                                    <?= date(
                                        'd/m/Y',
                                        strtotime($config['data_inicio'])
                                    ) ?>
                                </td>

                                <td>

                                    <?php if ($activo): ?>
                                        <span class="status-active">Activa</span>
                                    <?php else: ?>
                                        <span class="status-inactive">Inactiva</span>
                                    <?php endif; ?>

                                </td>

                                <td><?= e($situacao) ?></td>

                                <td class="actions-cell">

                                    <a
                                        href="iva.php?editar=<?= (int)$config['id'] ?>"
                                        class="btn-edit"
                                    >
                                        Editar
                                    </a>

                                    <form
                                        method="POST"
                                        action="iva.php"
                                        onsubmit="return confirm('Confirma a alteração do estado desta configuração?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="acao"
                                            value="alterar_estado"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$config['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-secondary"
                                        >
                                            <?= $activo ? 'Desactivar' : 'Activar' ?>
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6">
                                Ainda não existem configurações de IVA.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
