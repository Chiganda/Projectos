<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/medico.php';

require_medico();

$pageTitle = 'Detalhes da Prescrição';
$menuActivo = 'medico/prescricoes.php';

$mensagemErro = '';
$prescricao = null;
$medicamentos = [];

function detalhes_prescricao_esc($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function detalhes_prescricao_data(?string $data): string
{
    if (!$data) {
        return '—';
    }

    $dataObj = DateTime::createFromFormat('!Y-m-d', $data);

    return $dataObj ? $dataObj->format('d/m/Y') : $data;
}

$idPrescricao = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

try {
    if (!$idPrescricao || $idPrescricao <= 0) {
        throw new RuntimeException('Prescrição inválida.');
    }

    // Identificar o médico autenticado
    $idUtilizador = utilizador_actual_id();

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

    // Buscar a prescrição e confirmar que pertence ao médico
    $stmtPrescricao = $pdo->prepare("
        SELECT
            p.id_prescricao,
            p.id_consulta,
            p.data_prescricao,
            p.observacoes,
            p.estado,
            c.data_consulta,
            c.hora,
            up.nome AS nome_paciente
        FROM prescricoes p
        INNER JOIN consultas c
            ON c.id_consulta = p.id_consulta
        INNER JOIN pacientes pa
            ON pa.id_paciente = c.id_paciente
        INNER JOIN utilizadores up
            ON up.id_utilizador = pa.id_utilizador
        WHERE p.id_prescricao = :id_prescricao
          AND c.id_medico = :id_medico
          AND pa.deleted_at IS NULL
          AND up.deleted_at IS NULL
        LIMIT 1
    ");

    $stmtPrescricao->execute([
        'id_prescricao' => $idPrescricao,
        'id_medico' => $idMedico
    ]);

    $prescricao = $stmtPrescricao->fetch(PDO::FETCH_ASSOC);

    if (!$prescricao) {
        throw new RuntimeException(
            'Prescrição não encontrada ou não tem autorização para a consultar.'
        );
    }

    // Buscar todos os medicamentos registados
    $stmtMedicamentos = $pdo->prepare("
        SELECT
            id_item_prescricao,
            nome_medicamento,
            dosagem,
            frequencia,
            duracao,
            quantidade,
            instrucoes
        FROM itens_prescricao
        WHERE id_prescricao = :id_prescricao
        ORDER BY id_item_prescricao ASC
    ");

    $stmtMedicamentos->execute([
        'id_prescricao' => $idPrescricao
    ]);

    $medicamentos = $stmtMedicamentos->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('Erro em detalhes_prescricao.php: ' . $e->getMessage());

    $mensagemErro = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Não foi possível carregar os detalhes da prescrição.';
}
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="pagina-detalhes-prescricao">

    <main class="conteudo-detalhes-prescricao">

        <div class="cabecalho-detalhes">
            <div>
                <h1>Detalhes da prescrição</h1>
                <p>Consulte os medicamentos e as informações registadas.</p>
            </div>

            <a href="prescricoes.php" class="botao-voltar">
                Voltar às prescrições
            </a>
        </div>

        <?php if ($mensagemErro !== ''): ?>

            <div class="alerta-erro">
                <?= detalhes_prescricao_esc($mensagemErro) ?>
            </div>

        <?php elseif ($prescricao): ?>

            <section class="cartao-detalhes">

                <div class="titulo-cartao">
                    <div>
                        <h2>Informações gerais</h2>
                        <p>Dados da prescrição e da consulta associada.</p>
                    </div>

                    <?php if ($prescricao['estado'] === 'Activa'): ?>
                        <span class="estado-activo">Activa</span>
                    <?php else: ?>
                        <span class="estado-cancelado">
                            <?= detalhes_prescricao_esc($prescricao['estado']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="grelha-informacoes">

                    <div class="informacao">
                        <span>Paciente</span>
                        <strong>
                            <?= detalhes_prescricao_esc($prescricao['nome_paciente']) ?>
                        </strong>
                    </div>

                    <div class="informacao">
                        <span>Data da prescrição</span>
                        <strong>
                            <?= detalhes_prescricao_data($prescricao['data_prescricao']) ?>
                        </strong>
                    </div>

                    <div class="informacao">
                        <span>Data da consulta</span>
                        <strong>
                            <?= detalhes_prescricao_data($prescricao['data_consulta']) ?>
                        </strong>
                    </div>

                    <div class="informacao">
                        <span>Hora da consulta</span>
                        <strong>
                            <?= detalhes_prescricao_esc(substr((string) $prescricao['hora'], 0, 5)) ?>
                        </strong>
                    </div>

                    <div class="informacao">
                        <span>Número da prescrição</span>
                        <strong>
                            #<?= (int) $prescricao['id_prescricao'] ?>
                        </strong>
                    </div>

                    <div class="informacao">
                        <span>Número da consulta</span>
                        <strong>
                            #<?= (int) $prescricao['id_consulta'] ?>
                        </strong>
                    </div>

                </div>

                <div class="observacoes-gerais">
                    <h3>Observações gerais</h3>

                    <p>
                        <?= nl2br(
                            detalhes_prescricao_esc(
                                $prescricao['observacoes'] ?: 'Sem observações registadas.'
                            )
                        ) ?>
                    </p>
                </div>

            </section>

            <section class="cartao-detalhes">

                <div class="titulo-cartao">
                    <div>
                        <h2>Medicamentos prescritos</h2>
                        <p>
                            <?= count($medicamentos) ?>
                            medicamento(s) registado(s) nesta prescrição.
                        </p>
                    </div>
                </div>

                <?php if (empty($medicamentos)): ?>

                    <div class="estado-vazio">
                        Não foram encontrados medicamentos nesta prescrição.
                    </div>

                <?php else: ?>

                    <div class="lista-detalhes-medicamentos">

                        <?php foreach ($medicamentos as $indice => $medicamento): ?>

                            <article class="cartao-medicamento">

                                <div class="cabecalho-medicamento">
                                    <h3>
                                        Medicamento <?= $indice + 1 ?>:
                                        <?= detalhes_prescricao_esc($medicamento['nome_medicamento']) ?>
                                    </h3>
                                </div>

                                <div class="grelha-medicamento-detalhes">

                                    <div class="campo-detalhe">
                                        <span>Nome registado</span>
                                        <strong>
                                            <?= detalhes_prescricao_esc($medicamento['nome_medicamento'] ?: '—') ?>
                                        </strong>
                                    </div>

                                    <div class="campo-detalhe">
                                        <span>Dosagem registada</span>
                                        <strong>
                                            <?= detalhes_prescricao_esc($medicamento['dosagem'] ?: '—') ?>
                                        </strong>
                                    </div>

                                    <div class="campo-detalhe">
                                        <span>Frequência registada</span>
                                        <strong>
                                            <?= detalhes_prescricao_esc($medicamento['frequencia'] ?: '—') ?>
                                        </strong>
                                    </div>

                                    <div class="campo-detalhe">
                                        <span>Duração registada</span>
                                        <strong>
                                            <?= detalhes_prescricao_esc($medicamento['duracao'] ?: '—') ?>
                                        </strong>
                                    </div>

                                    <div class="campo-detalhe">
                                        <span>Quantidade registada</span>
                                        <strong>
                                            <?= detalhes_prescricao_esc($medicamento['quantidade'] ?: '—') ?>
                                        </strong>
                                    </div>

                                    <div class="campo-detalhe campo-instrucoes">
                                        <span>Instruções registadas</span>
                                        <p>
                                            <?= nl2br(
                                                detalhes_prescricao_esc(
                                                    $medicamento['instrucoes'] ?: 'Sem instruções adicionais.'
                                                )
                                            ) ?>
                                        </p>
                                    </div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <div class="acoes-detalhes">
                <a
                    href="detalhes_consulta.php?id=<?= (int) $prescricao['id_consulta'] ?>"
                    class="botao-consulta"
                >
                    Ver consulta associada
                </a>

                <?php if ($prescricao['estado'] === 'Activa'): ?>
                    <a href="<?= htmlspecialchars(url('pdf.php?tipo=receita&id=' . (int) $prescricao['id_prescricao']), ENT_QUOTES) ?>" class="botao-consulta" target="_blank">
                        Gerar receita em PDF
                    </a>

                <?php endif; ?>

                <a href="prescricoes.php" class="botao-voltar">
                    Voltar às prescrições
                </a>
            </div>

        <?php endif; ?>

    </main>

</div>

<style>
.pagina-detalhes-prescricao {
    display: flex;
    min-height: 100vh;
}

.conteudo-detalhes-prescricao {
    flex: 1;
    min-width: 0;
    padding: 25px;
}

.cabecalho-detalhes {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 24px;
}

.cabecalho-detalhes h1 {
    margin: 0 0 7px;
    font-size: 26px;
}

.cabecalho-detalhes p,
.titulo-cartao p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.cartao-detalhes {
    padding: 22px;
    margin-bottom: 22px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}

.titulo-cartao {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.titulo-cartao h2 {
    margin: 0 0 6px;
    font-size: 19px;
}

.grelha-informacoes,
.grelha-medicamento-detalhes {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}

.informacao,
.campo-detalhe {
    display: flex;
    flex-direction: column;
    gap: 7px;
    padding: 13px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    min-width: 0;
}

.informacao span,
.campo-detalhe span {
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
}

.informacao strong,
.campo-detalhe strong {
    color: #1e293b;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.observacoes-gerais {
    margin-top: 22px;
    padding: 16px;
    border-radius: 8px;
    background: #f8fafc;
}

.observacoes-gerais h3 {
    margin: 0 0 9px;
    font-size: 15px;
}

.observacoes-gerais p,
.campo-instrucoes p {
    margin: 0;
    color: #475569;
    font-size: 14px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.cartao-medicamento {
    margin-bottom: 16px;
    padding: 18px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

.cartao-medicamento:last-child {
    margin-bottom: 0;
}

.cabecalho-medicamento {
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e2e8f0;
}

.cabecalho-medicamento h3 {
    margin: 0;
    color: #1e40af;
    font-size: 16px;
}

.campo-instrucoes {
    grid-column: 1 / -1;
}

.estado-activo,
.estado-cancelado {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.estado-activo {
    color: #166534;
    background: #dcfce7;
}

.estado-cancelado {
    color: #991b1b;
    background: #fee2e2;
}

.botao-voltar,
.botao-consulta {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 15px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

.botao-voltar {
    color: #334155;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
}

.botao-consulta {
    color: #fff;
    background: #2563eb;
}

.acoes-detalhes {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 10px;
    margin-bottom: 20px;
}

.estado-vazio {
    padding: 25px;
    text-align: center;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
}

.alerta-erro {
    padding: 14px;
    color: #b91c1c;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 8px;
}

@media (max-width: 768px) {
    .conteudo-detalhes-prescricao {
        padding: 15px;
    }

    .cartao-detalhes {
        padding: 15px;
    }

    .grelha-informacoes,
    .grelha-medicamento-detalhes {
        grid-template-columns: 1fr;
    }

    .campo-instrucoes {
        grid-column: auto;
    }

    .acoes-detalhes {
        flex-direction: column;
    }

    .acoes-detalhes a {
        width: 100%;
        box-sizing: border-box;
    }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
