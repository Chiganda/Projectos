<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão de Especialidades';

$mensagem = '';
$tipoMensagem = 'success';

// ========================================
// PROCESSAR FORMULÁRIOS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    // REGISTAR OU ACTUALIZAR ESPECIALIDADE
    if ($acao === 'guardar') {

        $idEspecialidade = (int)($_POST['id_especialidade'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');

        if ($nome === '') {

            $mensagem = 'Introduz o nome da especialidade.';
            $tipoMensagem = 'error';

        } elseif (mb_strlen($nome) > 100) {

            $mensagem = 'O nome da especialidade não pode ultrapassar 100 caracteres.';
            $tipoMensagem = 'error';

        } else {

            try {

                // VERIFICAR SE JÁ EXISTE
                $stmt = $pdo->prepare(
                    "SELECT id_especialidade
                     FROM especialidades
                     WHERE LOWER(nome) = LOWER(?)
                     AND id_especialidade != ?
                     LIMIT 1"
                );

                $stmt->execute([$nome, $idEspecialidade]);

                if ($stmt->fetchColumn()) {

                    throw new Exception(
                        'Esta especialidade já está registada.'
                    );
                }

                if ($idEspecialidade > 0) {

                    // VERIFICAR SE EXISTE
                    $stmt = $pdo->prepare(
                        "SELECT id_especialidade
                         FROM especialidades
                         WHERE id_especialidade = ?
                         LIMIT 1"
                    );

                    $stmt->execute([$idEspecialidade]);

                    if (!$stmt->fetchColumn()) {
                        throw new Exception('Especialidade não encontrada.');
                    }

                    // ACTUALIZAR
                    $stmt = $pdo->prepare(
                        "UPDATE especialidades
                         SET nome = ?
                         WHERE id_especialidade = ?"
                    );

                    $stmt->execute([
                        $nome,
                        $idEspecialidade
                    ]);

                    $mensagem = 'Especialidade actualizada com sucesso.';

                } else {

                    // REGISTAR
                    $stmt = $pdo->prepare(
                        "INSERT INTO especialidades (nome)
                         VALUES (?)"
                    );

                    $stmt->execute([$nome]);

                    $mensagem = 'Especialidade registada com sucesso.';
                }

            } catch (PDOException $e) {

                error_log(
                    'Erro ao guardar especialidade: ' . $e->getMessage()
                );

                $mensagem = 'Não foi possível guardar a especialidade.';
                $tipoMensagem = 'error';

            } catch (Exception $e) {

                $mensagem = $e->getMessage();
                $tipoMensagem = 'error';
            }
        }
    }

    // EXCLUIR ESPECIALIDADE
    if ($acao === 'excluir') {

        $id = (int)($_POST['id_especialidade'] ?? 0);

        try {

            $pdo->beginTransaction();

            // VERIFICAR SE EXISTE
            $stmt = $pdo->prepare(
                "SELECT id_especialidade
                 FROM especialidades
                 WHERE id_especialidade = ?
                 LIMIT 1"
            );

            $stmt->execute([$id]);

            if (!$stmt->fetchColumn()) {
                throw new Exception('Especialidade não encontrada.');
            }

            // VERIFICAR MÉDICOS ASSOCIADOS
            // Conta todos os médicos (activos e desactivados): a chave
            // estrangeira impede a exclusão em ambos os casos.
            $stmt = $pdo->prepare(
                "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(deleted_at IS NULL), 0) AS activos
                 FROM medicos
                 WHERE id_especialidade = ?"
            );

            $stmt->execute([$id]);

            $associados = $stmt->fetch(PDO::FETCH_ASSOC);

            if ((int)$associados['total'] > 0) {

                throw new Exception(
                    (int)$associados['activos'] > 0
                        ? 'Não é possível excluir: existem ' . (int)$associados['activos']
                            . ' médico(s) activo(s) com esta especialidade.'
                        : 'Não é possível excluir: existem médicos desactivados com esta especialidade (registos históricos).'
                );
            }

            // EXCLUIR
            $stmt = $pdo->prepare(
                "DELETE FROM especialidades
                 WHERE id_especialidade = ?"
            );

            $stmt->execute([$id]);

            $pdo->commit();

            $mensagem = 'Especialidade excluída com sucesso.';

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erro ao excluir especialidade: ' . $e->getMessage()
            );

            $mensagem = 'Não foi possível excluir a especialidade.';
            $tipoMensagem = 'error';

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $mensagem = $e->getMessage();
            $tipoMensagem = 'error';
        }
    }
}

// Post/Redirect/Get: evita repetir a operação ao recarregar a página.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mensagem !== '' && $tipoMensagem === 'success') {
    flash_set('sucesso', $mensagem);
    redirect('admin/especialidades.php');
}

$flash = flash_get();

if ($flash !== null) {
    $mensagem = $flash['mensagem'];
    $tipoMensagem = $flash['tipo'] === 'sucesso' ? 'success' : 'error';
}

// ========================================
// BUSCAR ESPECIALIDADE PARA EDIÇÃO
// ========================================

$especialidadeEditar = null;

if (isset($_GET['editar'])) {

    $idEditar = (int)$_GET['editar'];

    $stmt = $pdo->prepare(
        "SELECT id_especialidade, nome
         FROM especialidades
         WHERE id_especialidade = ?
         LIMIT 1"
    );

    $stmt->execute([$idEditar]);

    $especialidadeEditar = $stmt->fetch();

    if (!$especialidadeEditar) {

        $mensagem = 'Especialidade não encontrada.';
        $tipoMensagem = 'error';
    }
}

// ========================================
// PESQUISAR ESPECIALIDADES
// ========================================

$pesquisa = trim($_GET['pesquisa'] ?? '');

$stmt = $pdo->prepare(
    "SELECT
        e.id_especialidade,
        e.nome,
        e.created_at,
        (
            SELECT COUNT(*)
            FROM medicos m
            WHERE m.id_especialidade = e.id_especialidade
            AND m.deleted_at IS NULL
        ) AS total_medicos
     FROM especialidades e
     WHERE e.nome LIKE :pesquisa
     ORDER BY e.nome ASC"
);

$stmt->execute([
    'pesquisa' => '%' . $pesquisa . '%'
]);

$especialidades = $stmt->fetchAll();

// ========================================
// ESTATÍSTICAS
// ========================================

$totalEspecialidades = (int)$pdo->query(
    "SELECT COUNT(*) FROM especialidades"
)->fetchColumn();

$totalMedicos = (int)$pdo->query(
    "SELECT COUNT(*)
     FROM medicos
     WHERE deleted_at IS NULL"
)->fetchColumn();

// ========================================
// CARREGAR CABEÇALHO
// ========================================

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-content">

    <h1>Gestão de Especialidades</h1>

    <p>
        Registo, consulta, actualização e gestão das especialidades médicas.
    </p>

    <?php if ($mensagem !== ''): ?>

        <div class="alert <?= e(classe_alerta($tipoMensagem)) ?>">
            <?= e($mensagem) ?>
        </div>

    <?php endif; ?>

    <!-- ESTATÍSTICAS -->

    <section class="stats-grid">

        <div class="stat-card">
            <h3>Total de Especialidades</h3>
            <p><?= e($totalEspecialidades) ?></p>
        </div>

        <div class="stat-card">
            <h3>Médicos Activos</h3>
            <p><?= e($totalMedicos) ?></p>
        </div>

    </section>

    <!-- FORMULÁRIO -->

    <section class="recent-section">

        <h2>
            <?= $especialidadeEditar
                ? 'Editar Especialidade'
                : 'Registar Nova Especialidade' ?>
        </h2>

        <form method="POST" action="especialidades.php">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input
                type="hidden"
                name="id_especialidade"
                value="<?= e($especialidadeEditar['id_especialidade'] ?? '') ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label for="nome">
                        Nome da Especialidade *
                    </label>

                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        maxlength="100"
                        required
                        placeholder="Ex.: Cardiologia"
                        value="<?= e($especialidadeEditar['nome'] ?? '') ?>"
                    >

                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn-primary">
                    <?= $especialidadeEditar
                        ? 'Actualizar Especialidade'
                        : 'Registar Especialidade' ?>
                </button>

                <?php if ($especialidadeEditar): ?>

                    <a
                        href="especialidades.php"
                        class="btn-secondary"
                    >
                        Cancelar
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- LISTAGEM -->

    <section class="recent-section">

        <h2>Especialidades Registadas</h2>

        <form
            method="GET"
            action="especialidades.php"
            class="search-form"
        >

            <input
                type="search"
                name="pesquisa"
                placeholder="Pesquisar especialidade..."
                value="<?= e($pesquisa) ?>"
            >

            <button type="submit" class="btn-primary">
                Pesquisar
            </button>

            <?php if ($pesquisa !== ''): ?>

                <a
                    href="especialidades.php"
                    class="btn-secondary"
                >
                    Limpar
                </a>

            <?php endif; ?>

        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Especialidade</th>
                        <th>Médicos Activos</th>
                        <th>Data de Registo</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($especialidades)): ?>

                        <tr>
                            <td colspan="5">
                                Nenhuma especialidade encontrada.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($especialidades as $especialidade): ?>

                            <tr>

                                <td>
                                    <?= e($especialidade['id_especialidade']) ?>
                                </td>

                                <td>
                                    <?= e($especialidade['nome']) ?>
                                </td>

                                <td>
                                    <?= e($especialidade['total_medicos']) ?>
                                </td>

                                <td>
                                    <?= e($especialidade['created_at']) ?>
                                </td>

                                <td class="actions-cell">

                                    <a
                                        href="especialidades.php?editar=<?= e($especialidade['id_especialidade']) ?>"
                                        class="btn-edit"
                                    >
                                        Editar
                                    </a>

                                    <form
                                        method="POST"
                                        action="especialidades.php"
                                        onsubmit="return confirm('Tens a certeza de que pretendes excluir esta especialidade?');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="acao"
                                            value="excluir"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_especialidade"
                                            value="<?= e($especialidade['id_especialidade']) ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-delete"
                                        >
                                            Excluir
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
