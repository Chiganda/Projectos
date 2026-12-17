<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Gestão de Facturas';
$menuActivo = 'recepcao/facturas.php';

// O controlador trata do pedido e devolve as variáveis usadas na vista.
extract((new FacturaController($pdo, 'recepcao'))->index());

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-content">

    <div class="page-header">
        <div>
            <h1>Gestão de Facturas</h1>
            <p>Emissão e consulta de facturas dos pacientes.</p>
        </div>
    </div>

    <?php if ($mensagem !== ''): ?>
        <div class="alert alert-<?= e($tipoMensagem) ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <?php if ($ivaActual === false): ?>
        <div class="alert alert-danger">
            Não existe uma taxa de IVA activa e aplicável à data actual.
            A emissão de facturas está temporariamente indisponível.
        </div>
    <?php endif; ?>

    <!-- Emissão de factura -->
    <section class="recent-section">

        <h2>Emitir nova factura</h2>

        <form method="POST" action="facturas.php">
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
                                <?= e(substr((string) $consulta['hora'], 0, 5)) ?>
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
                                        <?= number_format(
                                            (float) $servico['preco'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?>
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

    <!-- Facturas emitidas -->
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
                            <td colspan="9">
                                Ainda não existem facturas registadas.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($facturas as $factura): ?>
                            <tr>
                                <td><?= e($factura['numero_factura']) ?></td>

                                <td><?= e($factura['nome_paciente']) ?></td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y',
                                        strtotime($factura['data_factura'])
                                    )) ?>
                                </td>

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
                                    <?= e($factura['estado']) ?>
                                </td>

                                <td>
                                    <a
                                        href="<?= e($baseUrl . '/recepcao/detalhes_fatura.php?id=' . (int) $factura['id_factura']) ?>"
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

        <?php if (count($facturas) === 200): ?>
            <p>
                <small>São apresentadas as 200 facturas mais recentes.</small>
            </p>
        <?php endif; ?>

    </section>

</div>

<script>
// Activar ou desactivar a quantidade conforme a selecção.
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

// Mostrar apenas consultas do paciente seleccionado.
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
