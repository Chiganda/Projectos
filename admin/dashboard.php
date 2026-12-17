<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Painel do Administrador';

// ========================================
// 1. INDICADORES GERAIS
// ========================================

$totalUtilizadores = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM utilizadores
     WHERE deleted_at IS NULL"
)->fetchColumn();

$totalPacientes = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM pacientes
     WHERE deleted_at IS NULL"
)->fetchColumn();

$totalMedicos = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM medicos
     WHERE deleted_at IS NULL"
)->fetchColumn();

$totalConsultasHoje = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM consultas
     WHERE data_consulta = CURDATE()
       AND estado <> 'Cancelada'"
)->fetchColumn();

$consultasPendentes = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM consultas
     WHERE estado IN ('Marcada', 'Remarcada')
       AND data_consulta >= CURDATE()"
)->fetchColumn();

// Facturas por pagar (pendentes e parcialmente pagas) e valor em dívida.
$resumoFacturas = $pdo->query(
    "SELECT
        COUNT(*) AS quantidade,
        COALESCE(SUM(f.total - COALESCE(pg.pago, 0)), 0) AS em_divida
     FROM facturas f
     LEFT JOIN (
         SELECT id_factura, SUM(valor_pago) AS pago
         FROM pagamentos
         GROUP BY id_factura
     ) pg ON pg.id_factura = f.id_factura
     WHERE f.estado IN ('Pendente', 'Parcialmente paga')"
)->fetch(PDO::FETCH_ASSOC);

$facturasPendentes = (int) $resumoFacturas['quantidade'];
$valorEmDivida = (float) $resumoFacturas['em_divida'];

// Receitas (pagamentos recebidos) do mês corrente.
$receitasMes = (float) $pdo->query(
    "SELECT COALESCE(SUM(valor_pago), 0)
     FROM pagamentos
     WHERE data_pagamento >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
       AND data_pagamento < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')"
)->fetchColumn();

// Sem taxa de IVA aplicável hoje não é possível emitir facturas.
$semIvaActivo = !$pdo->query(
    "SELECT 1
     FROM configuracao_iva
     WHERE activo = 1
       AND data_inicio <= CURDATE()
     LIMIT 1"
)->fetchColumn();

// ========================================
// 2. CONSULTAS MAIS RECENTES
// ========================================

$sql = "
    SELECT
        c.id_consulta,
        c.data_consulta,
        c.hora,
        c.estado,
        up.nome AS nome_paciente,
        um.nome AS nome_medico
    FROM consultas c
    INNER JOIN pacientes p
        ON p.id_paciente = c.id_paciente
    INNER JOIN utilizadores up
        ON up.id_utilizador = p.id_utilizador
    INNER JOIN medicos m
        ON m.id_medico = c.id_medico
    INNER JOIN utilizadores um
        ON um.id_utilizador = m.id_utilizador
    ORDER BY c.data_consulta DESC, c.hora DESC
    LIMIT 8
";

$consultas = $pdo->query($sql)->fetchAll();

// ========================================
// 3. CARREGAR CABEÇALHO
// ========================================

require_once __DIR__ . '/../includes/header.php';

?>

<main class="dashboard-content">

    <h1>Visão geral</h1>

    <p>
        Bem-vindo,
        <strong><?= e($_SESSION['nome'] ?? 'Administrador') ?></strong>.
    </p>

    <p>Resumo da actividade clínica e administrativa.</p>

    <?php if ($semIvaActivo): ?>
        <div class="alert alert-danger">
            Não existe nenhuma taxa de IVA activa e aplicável à data de hoje:
            não é possível emitir facturas.
            <a href="iva.php">Configurar o IVA</a>.
        </div>
    <?php endif; ?>

    <!-- ========================================
         INDICADORES GERAIS
    ========================================= -->

    <section class="stats-grid">

        <article class="stat-card">
            <h2>Utilizadores activos</h2>
            <p><?= $totalUtilizadores ?></p>
        </article>

        <article class="stat-card">
            <h2>Pacientes registados</h2>
            <p><?= $totalPacientes ?></p>
        </article>

        <article class="stat-card">
            <h2>Médicos registados</h2>
            <p><?= $totalMedicos ?></p>
        </article>

        <article class="stat-card">
            <h2>Consultas de hoje</h2>
            <p><?= $totalConsultasHoje ?></p>
        </article>

        <article class="stat-card">
            <h2>Consultas por realizar</h2>
            <p><?= $consultasPendentes ?></p>
        </article>

        <article class="stat-card">
            <h2>Facturas por pagar</h2>
            <p><?= $facturasPendentes ?></p>
            <small>
                Em dívida:
                <?= number_format($valorEmDivida, 2, ',', '.') ?> MT
            </small>
        </article>

        <article class="stat-card">
            <h2>Receitas do mês</h2>
            <p><?= number_format($receitasMes, 2, ',', '.') ?> MT</p>
        </article>

    </section>

    <!-- ========================================
         ACESSO RÁPIDO AOS MÓDULOS
    ========================================= -->

    <section class="recent-section">

        <h2>Acesso rápido</h2>

        <p>Seleccione uma área para gerir o sistema.</p>

        <div class="stats-grid">

            <a href="utilizadores.php" class="stat-card">
                <h2>Utilizadores</h2>
                <p>Gerir contas e acessos</p>
            </a>

            <a href="pacientes.php" class="stat-card">
                <h2>Pacientes</h2>
                <p>Gerir dados dos pacientes</p>
            </a>

            <a href="medicos.php" class="stat-card">
                <h2>Médicos</h2>
                <p>Gerir médicos da clínica</p>
            </a>

            <a href="especialidades.php" class="stat-card">
                <h2>Especialidades</h2>
                <p>Gerir especialidades médicas</p>
            </a>

            <a href="consultas.php" class="stat-card">
                <h2>Consultas</h2>
                <p>Gerir marcações e consultas</p>
            </a>

            <a href="disponibilidade.php" class="stat-card">
                <h2>Disponibilidade</h2>
                <p>Horários de atendimento dos médicos</p>
            </a>

            <a href="servicos.php" class="stat-card">
                <h2>Serviços</h2>
                <p>Gerir serviços e preços</p>
            </a>

            <a href="facturas.php" class="stat-card">
                <h2>Facturas</h2>
                <p>Emitir e consultar facturas</p>
            </a>

            <a href="pagamentos.php" class="stat-card">
                <h2>Pagamentos</h2>
                <p>Acompanhar pagamentos recebidos</p>
            </a>

            <a href="relatorios.php" class="stat-card">
                <h2>Relatórios</h2>
                <p>Relatórios financeiros</p>
            </a>

            <a href="perfis.php" class="stat-card">
                <h2>Perfis</h2>
                <p>Perfis de acesso e permissões</p>
            </a>

            <a href="auditoria.php" class="stat-card">
                <h2>Auditoria</h2>
                <p>Consultar actividades do sistema</p>
            </a>

            <a href="iva.php" class="stat-card">
                <h2>Configuração do IVA</h2>
                <p>Gerir a configuração fiscal</p>
            </a>

            <a href="configuracoes.php" class="stat-card">
                <h2>Configurações</h2>
                <p>Configurar o sistema</p>
            </a>

        </div>

    </section>

    <!-- ========================================
         CONSULTAS RECENTES
    ========================================= -->

    <section class="recent-section">

        <h2>Consultas recentes</h2>

        <?php if (empty($consultas)): ?>

            <p>Ainda não existem consultas registadas.</p>

        <?php else: ?>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>N.º</th>
                            <th>Paciente</th>
                            <th>Médico</th>
                            <th>Data</th>
                            <th>Hora</th>
                            <th>Estado</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($consultas as $consulta): ?>

                            <tr>

                                <td>
                                    <?= (int) $consulta['id_consulta'] ?>
                                </td>

                                <td>
                                    <?= e($consulta['nome_paciente']) ?>
                                </td>

                                <td>
                                    <?= e($consulta['nome_medico']) ?>
                                </td>

                                <td>
                                    <?= e($consulta['data_consulta']) ?>
                                </td>

                                <td>
                                    <?= e(substr((string) $consulta['hora'], 0, 5)) ?>
                                </td>

                                <td>
                                    <?= e($consulta['estado']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
