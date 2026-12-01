
<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Gestão de Perfis';

/*
|--------------------------------------------------------------------------
| Consultar perfis e quantidade de utilizadores
|--------------------------------------------------------------------------
*/
try {
    $sql = "
        SELECT
            p.id_perfil,
            p.nome,
            p.created_at,
            p.updated_at,
            COUNT(u.id_utilizador) AS total_utilizadores
        FROM perfis p
        LEFT JOIN utilizadores u
            ON u.id_perfil = p.id_perfil
            AND u.deleted_at IS NULL
        GROUP BY
            p.id_perfil,
            p.nome,
            p.created_at,
            p.updated_at
        ORDER BY p.id_perfil ASC
    ";

    $stmt = $pdo->query($sql);
    $perfis = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Erro ao consultar perfis: ' . $e->getMessage());
    $perfis = [];
    $erro = 'Não foi possível carregar os perfis.';
}

/*
|--------------------------------------------------------------------------
| Descrições e permissões de cada perfil
|--------------------------------------------------------------------------
*/
$detalhesPerfis = [
    'administrador' => [
        'descricao' => 'Responsável pela administração geral do SisClinic VMC.',
        'permissoes' => [
            'Gerir utilizadores e perfis',
            'Gerir pacientes e médicos',
            'Gerir consultas e serviços',
            'Gerir facturas e pagamentos',
            'Consultar relatórios financeiros',
            'Aceder às configurações e auditoria'
        ]
    ],

    'recepcionista' => [
        'descricao' => 'Responsável pelo atendimento e gestão administrativa das consultas.',
        'permissoes' => [
            'Registar e actualizar pacientes',
            'Agendar e gerir consultas',
            'Consultar informações necessárias ao atendimento',
            'Gerir facturas e pagamentos conforme autorização',
            'Acompanhar o atendimento dos pacientes'
        ]
    ],

    'médico' => [
        'descricao' => 'Responsável pela prestação de cuidados e gestão da informação clínica.',
        'permissoes' => [
            'Consultar a sua agenda',
            'Consultar informações clínicas dos pacientes autorizados',
            'Registar diagnósticos e tratamentos',
            'Consultar histórico clínico autorizado',
            'Elaborar relatórios clínicos',
            'Sem acesso a facturas, pagamentos e relatórios financeiros'
        ]
    ],

    'medico' => [
        'descricao' => 'Responsável pela prestação de cuidados e gestão da informação clínica.',
        'permissoes' => [
            'Consultar a sua agenda',
            'Consultar informações clínicas dos pacientes autorizados',
            'Registar diagnósticos e tratamentos',
            'Consultar histórico clínico autorizado',
            'Elaborar relatórios clínicos',
            'Sem acesso a facturas, pagamentos e relatórios financeiros'
        ]
    ],

    'paciente' => [
        'descricao' => 'Utilizador que consulta os seus próprios dados e informações clínicas autorizadas.',
        'permissoes' => [
            'Consultar os seus dados pessoais',
            'Consultar as suas consultas',
            'Consultar o seu histórico clínico autorizado',
            'Consultar informações disponibilizadas pela clínica',
            'Sem acesso aos dados de outros pacientes',
            'Sem pagamentos directos através do sistema'
        ]
    ]
];

/*
|--------------------------------------------------------------------------
| Estatísticas
|--------------------------------------------------------------------------
*/
$totalPerfis = count($perfis);
$totalUtilizadores = 0;

foreach ($perfis as $perfil) {
    $totalUtilizadores += (int) $perfil['total_utilizadores'];
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.perfis-container {
    padding: 20px;
}

.perfis-intro {
    margin-bottom: 22px;
    color: #64748b;
}

.perfis-estatisticas {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.perfis-estatistica {
    background: #fff;
    padding: 20px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

.perfis-estatistica h3 {
    margin: 0 0 8px;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}

.perfis-estatistica strong {
    font-size: 27px;
    color: #1e293b;
}

.perfis-tabela-container {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 20px;
    overflow-x: auto;
}

.perfis-tabela {
    width: 100%;
    border-collapse: collapse;
}

.perfis-tabela th,
.perfis-tabela td {
    padding: 13px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
}

.perfis-tabela th {
    color: #475569;
    background: #f8fafc;
}

.perfis-identificador {
    font-weight: 600;
    color: #475569;
}

.perfis-nome {
    font-weight: 600;
    color: #1e293b;
    text-transform: capitalize;
}

.perfis-quantidade {
    display: inline-block;
    background: #eff6ff;
    color: #1d4ed8;
    padding: 5px 12px;
    border-radius: 20px;
    font-weight: 600;
}

.perfis-permissoes {
    margin-top: 25px;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 18px;
}

.perfis-cartao {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 20px;
}

.perfis-cartao h3 {
    margin-top: 0;
    margin-bottom: 8px;
    color: #1e293b;
    text-transform: capitalize;
}

.perfis-cartao p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.5;
}

.perfis-cartao ul {
    padding-left: 20px;
    margin-bottom: 0;
}

.perfis-cartao li {
    margin-bottom: 9px;
    color: #475569;
    font-size: 14px;
}

.perfis-aviso {
    margin-top: 20px;
    padding: 14px;
    border-radius: 8px;
    background: #eff6ff;
    color: #1e40af;
    font-size: 14px;
}

@media (max-width: 600px) {
    .perfis-container {
        padding: 10px;
    }

    .perfis-tabela th,
    .perfis-tabela td {
        padding: 9px;
        font-size: 13px;
    }
}
</style>

<div class="perfis-container">

    <h1>Gestão de Perfis</h1>

    <p class="perfis-intro">
        Consulte os perfis de acesso e as respectivas responsabilidades
        no sistema SisClinic VMC.
    </p>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-danger">
            <?= e($erro) ?>
        </div>
    <?php endif; ?>

    <div class="perfis-estatisticas">

        <div class="perfis-estatistica">
            <h3>Total de perfis</h3>
            <strong><?= $totalPerfis ?></strong>
        </div>

        <div class="perfis-estatistica">
            <h3>Utilizadores associados</h3>
            <strong><?= $totalUtilizadores ?></strong>
        </div>

    </div>

    <div class="perfis-tabela-container">

        <h2>Perfis registados</h2>

        <table class="perfis-tabela">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nome do perfil</th>
                    <th>Utilizadores activos</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($perfis)): ?>
                    <tr>
                        <td colspan="3">
                            Nenhum perfil encontrado.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($perfis as $perfil): ?>
                        <tr>
                            <td class="perfis-identificador">
                                #<?= (int) $perfil['id_perfil'] ?>
                            </td>

                            <td class="perfis-nome">
                                <?= e($perfil['nome']) ?>
                            </td>

                            <td>
                                <span class="perfis-quantidade">
                                    <?= (int) $perfil['total_utilizadores'] ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>
        </table>

    </div>

    <h2 style="margin-top: 30px;">
        Responsabilidades e permissões por perfil
    </h2>

    <div class="perfis-permissoes">

        <?php foreach ($perfis as $perfil): ?>

            <?php
            $nomePerfil = strtolower(trim($perfil['nome']));
            $detalhes = $detalhesPerfis[$nomePerfil] ?? [
                'descricao' => 'Perfil registado no sistema.',
                'permissoes' => ['Permissões ainda não documentadas.']
            ];
            ?>

            <div class="perfis-cartao">

                <h3><?= e($perfil['nome']) ?></h3>

                <p><?= e($detalhes['descricao']) ?></p>

                <ul>
                    <?php foreach ($detalhes['permissoes'] as $permissao): ?>
                        <li><?= e($permissao) ?></li>
                    <?php endforeach; ?>
                </ul>

            </div>

        <?php endforeach; ?>

    </div>

    <div class="perfis-aviso">
        <strong>Nota de segurança:</strong>
        As permissões apresentadas documentam as responsabilidades
        previstas para cada perfil. O controlo efectivo de acesso
        deve continuar a ser aplicado nos respectivos módulos PHP.
        Em particular, os médicos não devem ter acesso a informações
        financeiras.
    </div>

</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
