
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão de Facturas';
$mensagem = '';
$tipoMensagem = '';

/*
|--------------------------------------------------------------------------
| Processamento do formulário
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();

    $acao = $_POST['acao'] ?? '';

    if ($acao === 'criar') {
        $idPaciente = filter_input(INPUT_POST, 'id_paciente', FILTER_VALIDATE_INT);
        $idConsulta = !empty($_POST['id_consulta'])
            ? filter_var($_POST['id_consulta'], FILTER_VALIDATE_INT)
            : null;

        $servicosSelecionados = $_POST['servicos'] ?? [];

        try {
            if (!$idPaciente) {
                throw new Exception('Seleccione um paciente válido.');
            }

            if (empty($servicosSelecionados) || !is_array($servicosSelecionados)) {
                throw new Exception('Adicione pelo menos um serviço à factura.');
            }

            // Confirmar se o paciente existe e não foi eliminado.
            $stmt = $pdo->prepare("
                SELECT id_paciente
                FROM pacientes
                WHERE id_paciente = ?
                  AND deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute([$idPaciente]);

            if (!$stmt->fetchColumn()) {
                throw new Exception('O paciente seleccionado não existe ou está inactivo.');
            }

            // Se existir consulta, confirmar que pertence ao paciente.
            if ($idConsulta) {
                $stmt = $pdo->prepare("
                    SELECT id_consulta
                    FROM consultas
                    WHERE id_consulta = ?
                      AND id_paciente = ?
                      AND estado <> 'Cancelada'
                    LIMIT 1
                ");
                $stmt->execute([$idConsulta, $idPaciente]);

                if (!$stmt->fetchColumn()) {
                    throw new Exception('A consulta seleccionada não pertence ao paciente ou está cancelada.');
                }
            }

            // Obter o IVA aplicável à data actual.
            $hoje = date('Y-m-d');

            $stmt = $pdo->prepare("
                SELECT percentagem
                FROM configuracao_iva
                WHERE activo = 1
                  AND data_inicio <= ?
                ORDER BY data_inicio DESC, id DESC
                LIMIT 1
            ");
            $stmt->execute([$hoje]);

            $percentagemIVA = $stmt->fetchColumn();

            if ($percentagemIVA === false) {
                throw new Exception(
                    'Não existe uma taxa de IVA activa e aplicável à data actual. Verifique a configuração do IVA.'
                );
            }

            $pdo->beginTransaction();

            /*
             * Inserir a factura.
             * Não enviamos numero_factura porque o trigger
             * trg_factura_numeracao_sequencial deve gerá-lo.
             */
            $stmt = $pdo->prepare("
                INSERT INTO facturas (
                    id_paciente,
                    id_consulta,
                    data_factura,
                    subtotal,
                    percentagem_iva,
                    valor_iva,
                    total,
                    estado
                ) VALUES (?, ?, ?, 0, ?, 0, 0, 'Pendente')
            ");

            $stmt->execute([
                $idPaciente,
                $idConsulta,
                $hoje,
                $percentagemIVA
            ]);

            $idFactura = (int) $pdo->lastInsertId();

            if ($idFactura <= 0) {
                throw new Exception('Não foi possível obter o identificador da factura.');
            }

            // Inserir os serviços seleccionados.
            $stmtServico = $pdo->prepare("
                SELECT nome, preco
                FROM servicos
                WHERE id_servico = ?
                  AND activo = 1
                LIMIT 1
            ");

            $stmtItem = $pdo->prepare("
                INSERT INTO itens_factura (
                    id_factura,
                    descricao,
                    quantidade,
                    preco
                ) VALUES (?, ?, ?, ?)
            ");

            $itensInseridos = 0;

            foreach ($servicosSelecionados as $idServico => $quantidade) {
                $idServico = filter_var($idServico, FILTER_VALIDATE_INT);
                $quantidade = filter_var($quantidade, FILTER_VALIDATE_INT);

                if (!$idServico || !$quantidade || $quantidade < 1 || $quantidade > 1000) {
                    continue;
                }

                $stmtServico->execute([$idServico]);
                $servico = $stmtServico->fetch(PDO::FETCH_ASSOC);

                if (!$servico) {
                    continue;
                }

                $stmtItem->execute([
                    $idFactura,
                    $servico['nome'],
                    $quantidade,
                    $servico['preco']
                ]);

                $itensInseridos++;
            }

            if ($itensInseridos === 0) {
                throw new Exception('Nenhum serviço válido foi adicionado à factura.');
            }

            // Calcular subtotal usando os valores guardados na base de dados.
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(subtotal), 0)
                FROM itens_factura
                WHERE id_factura = ?
            ");
            $stmt->execute([$idFactura]);

            $subtotal = round((float) $stmt->fetchColumn(), 2);

            $valorIVA = round(
                $subtotal * ((float) $percentagemIVA / 100),
                2
            );

            $total = round($subtotal + $valorIVA, 2);

            // Actualizar os valores finais da factura.
            $stmt = $pdo->prepare("
                UPDATE facturas
                SET subtotal = ?,
                    percentagem_iva = ?,
                    valor_iva = ?,
                    total = ?
                WHERE id_factura = ?
            ");

            $stmt->execute([
                $subtotal,
                $percentagemIVA,
                $valorIVA,
                $total,
                $idFactura
            ]);

            $pdo->commit();

            $mensagem = 'Factura emitida com sucesso!';
            $tipoMensagem = 'success';

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $mensagem = $e instanceof PDOException
                ? 'Ocorreu um erro na base de dados ao emitir a factura. Verifique a configuração e tente novamente.'
                : $e->getMessage();

            $tipoMensagem = 'danger';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Carregar dados para os formulários
|--------------------------------------------------------------------------
*/

// Pacientes activos.
$stmt = $pdo->query("
    SELECT
        p.id_paciente,
        u.nome
    FROM pacientes p
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE p.deleted_at IS NULL
      AND u.deleted_at IS NULL
    ORDER BY u.nome
");
$pacientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Consultas que podem ser associadas a uma factura.
$stmt = $pdo->query("
    SELECT
        c.id_consulta,
        c.id_paciente,
        c.data_consulta,
        c.hora,
        c.estado,
        u.nome AS nome_paciente
    FROM consultas c
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    WHERE c.estado <> 'Cancelada'
      AND p.deleted_at IS NULL
    ORDER BY c.data_consulta DESC, c.hora DESC
");
$consultas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Serviços activos.
$stmt = $pdo->query("
    SELECT id_servico, nome, preco
    FROM servicos
    WHERE activo = 1
    ORDER BY nome
");
$servicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Taxa de IVA aplicável.
$stmt = $pdo->prepare("
    SELECT percentagem
    FROM configuracao_iva
    WHERE activo = 1
      AND data_inicio <= ?
    ORDER BY data_inicio DESC, id DESC
    LIMIT 1
");
$stmt->execute([date('Y-m-d')]);
$ivaActual = $stmt->fetchColumn();

// Facturas emitidas.
$stmt = $pdo->query("
    SELECT
        f.id_factura,
        f.numero_factura,
        f.data_factura,
        f.subtotal,
        f.percentagem_iva,
        f.valor_iva,
        f.total,
        f.estado,
        u.nome AS nome_paciente
    FROM facturas f
    INNER JOIN pacientes p
        ON p.id_paciente = f.id_paciente
    INNER JOIN utilizadores u
        ON u.id_utilizador = p.id_utilizador
    ORDER BY f.id_factura DESC
");
$facturas = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h1>Gestão de Facturas</h1>
            <p>Emissão e consulta de facturas dos pacientes.</p>
        </div>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <?php if ($ivaActual === false): ?>
        <div class="alert alert-danger">
            Não existe uma taxa de IVA activa e aplicável à data actual.
            A emissão de facturas está temporariamente indisponível.
            Verifique a página de configuração do IVA.
        </div>
    <?php endif; ?>

    <!-- Formulário de emissão -->
    <section class="recent-section">

        <h2>Emitir nova factura</h2>

        <form method="POST" action="">
            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="criar">

            <div class="form-grid">

                <div class="form-group">
                    <label for="id_paciente">Paciente *</label>

                    <select name="id_paciente" id="id_paciente" required>
                        <option value="">Seleccione o paciente</option>

                        <?php foreach ($pacientes as $paciente): ?>
                            <option value="<?= (int) $paciente['id_paciente'] ?>">
                                <?= e($paciente['nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="id_consulta">Consulta (opcional)</label>

                    <select name="id_consulta" id="id_consulta">
                        <option value="">Sem consulta associada</option>

                        <?php foreach ($consultas as $consulta): ?>
                            <option
                                value="<?= (int) $consulta['id_consulta'] ?>"
                                data-paciente="<?= (int) $consulta['id_paciente'] ?>"
                            >
                                <?= e($consulta['nome_paciente']) ?>
                                -
                                <?= e($consulta['data_consulta']) ?>
                                <?= e(substr($consulta['hora'], 0, 5)) ?>
                                (<?= e($consulta['estado']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

            </div>

            <h3>Serviços</h3>

            <?php if (empty($servicos)): ?>
                <p>Não existem serviços activos. Registe primeiro um serviço.</p>
            <?php else: ?>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Seleccionar</th>
                                <th>Serviço</th>
                                <th>Preço (MT)</th>
                                <th>Quantidade</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($servicos as $servico): ?>
                                <tr>
                                    <td>
                                        <input
                                            type="checkbox"
                                            class="servico-check"
                                            data-id="<?= (int) $servico['id_servico'] ?>"
                                        >
                                    </td>

                                    <td><?= e($servico['nome']) ?></td>

                                    <td>
                                        <?= number_format((float) $servico['preco'], 2, ',', '.') ?>
                                    </td>

                                    <td>
                                        <input
                                            type="number"
                                            class="quantidade-servico"
                                            data-id="<?= (int) $servico['id_servico'] ?>"
                                            name="servicos[<?= (int) $servico['id_servico'] ?>]"
                                            value="1"
                                            min="1"
                                            max="1000"
                                            disabled
                                        >
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-actions">
                    <button
                        type="submit"
                        class="btn-primary"
                        <?= $ivaActual === false ? 'disabled' : '' ?>
                    >
                        Emitir factura
                    </button>
                </div>

            <?php endif; ?>

        </form>
    </section>

    <!-- Lista de facturas -->
    <section class="recent-section">

        <h2>Facturas emitidas</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>N.º Factura</th>
                        <th>Paciente</th>
                        <th>Data</th>
                        <th>Subtotal (MT)</th>
                        <th>IVA (%)</th>
                        <th>Valor IVA (MT)</th>
                        <th>Total (MT)</th>
                        <th>Estado</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($facturas)): ?>
                        <tr>
                            <td colspan="8">
                                Ainda não existem facturas registadas.
                            </td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($facturas as $factura): ?>
                            <tr>
                                <td><?= e($factura['numero_factura']) ?></td>

                                <td><?= e($factura['nome_paciente']) ?></td>

                                <td><?= e($factura['data_factura']) ?></td>

                                <td>
                                    <?= number_format((float) $factura['subtotal'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <?= number_format((float) $factura['percentagem_iva'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <?= number_format((float) $factura['valor_iva'], 2, ',', '.') ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= number_format((float) $factura['total'], 2, ',', '.') ?>
                                    </strong>
                                </td>

                                <td>
                                    <span class="status-<?= strtolower($factura['estado']) ?>">
                                        <?= e($factura['estado']) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                            href="detalhes_fatura.php?id=<?= (int) $factura['id_factura'] ?>"
                                            class="btn-secondary"
                                        >
                                            Ver detalhes
                                        </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </section>

</div>

<script>
// Activar/desactivar a quantidade conforme a selecção do serviço.
document.querySelectorAll('.servico-check').forEach(function (checkbox) {

    checkbox.addEventListener('change', function () {

        const id = this.dataset.id;

        const quantidade = document.querySelector(
            '.quantidade-servico[data-id="' + id + '"]'
        );

        quantidade.disabled = !this.checked;
        quantidade.required = this.checked;

        if (!this.checked) {
            quantidade.value = 1;
        }
    });

});

// Filtrar consultas de acordo com o paciente seleccionado.
const pacienteSelect = document.getElementById('id_paciente');
const consultaSelect = document.getElementById('id_consulta');

pacienteSelect.addEventListener('change', function () {

    const pacienteId = this.value;

    consultaSelect.value = '';

    Array.from(consultaSelect.options).forEach(function (option, index) {

        if (index === 0) {
            option.hidden = false;
            return;
        }

        option.hidden = option.dataset.paciente !== pacienteId;
    });

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
