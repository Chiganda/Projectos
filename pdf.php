<?php
declare(strict_types=1);

// Gera os documentos em PDF: pdf.php?tipo=factura|recibo|receita|exame&id=N
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pdf_documento.php';

$perfis = [
    'factura' => [PERFIL_ADMIN, PERFIL_RECEPCIONISTA],
    'recibo'  => [PERFIL_RECEPCIONISTA],
    'receita' => [PERFIL_MEDICO],
    'exame'   => [PERFIL_TECNICO_LABORATORIO, PERFIL_MEDICO],
];

require_login();

$tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!isset($perfis[$tipo]) || !$id || $id < 1) {
    http_response_code(400);
    exit('Pedido inválido.');
}

require_role($perfis[$tipo]);

function pdf_nao_disponivel(): never
{
    http_response_code(404);
    exit('Documento não disponível.');
}

/** Um médico só pode abrir documentos das suas próprias consultas. */
function pdf_confirmar_medico(PDO $pdo, int $idMedico): void
{
    $stmt = $pdo->prepare('SELECT id_medico FROM medicos WHERE id_utilizador = ? AND deleted_at IS NULL');
    $stmt->execute([utilizador_actual_id()]);
    $meu = $stmt->fetchColumn();

    if ($meu !== false && (int) $meu === $idMedico) {
        return;
    }

    // O técnico de laboratório não tem registo de médico e pode ver os exames.
    $stmt = $pdo->prepare('SELECT 1 FROM tecnicos_laboratorio WHERE id_utilizador = ? AND deleted_at IS NULL');
    $stmt->execute([utilizador_actual_id()]);

    if ($meu !== false || !$stmt->fetchColumn()) {
        pdf_nao_disponivel();
    }
}

function pdf_um(PDO $pdo, string $sql, int $id): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: pdf_nao_disponivel();
}

function pdf_todos(PDO $pdo, string $sql, int $id): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$config = $pdo->query('SELECT chave, valor FROM configuracoes')->fetchAll(PDO::FETCH_KEY_PAIR);

// Dados do paciente e do médico a partir da consulta.
$sqlConsulta = '
    JOIN consultas c ON c.id_consulta = x.id_consulta
    JOIN pacientes pa ON pa.id_paciente = c.id_paciente
    JOIN utilizadores up ON up.id_utilizador = pa.id_utilizador
    JOIN medicos m ON m.id_medico = c.id_medico
    JOIN utilizadores um ON um.id_utilizador = m.id_utilizador';
$campos = 'x.*, c.data_consulta, c.id_medico, up.nome AS paciente, pa.bi, pa.data_nascimento,
           um.nome AS medico, m.numero_ordem';

if ($tipo === 'factura' || $tipo === 'recibo') {
    $modeloFactura = new Factura($pdo);
    $modeloPagamento = new Pagamento($pdo);
    $pagamento = null;

    if ($tipo === 'recibo') {
        $pagamento = $modeloPagamento->recibo($id) ?? pdf_nao_disponivel();
        $idFactura = (int) $pagamento['id_factura'];
    } else {
        $idFactura = $id;
    }

    $f = $modeloFactura->obter($idFactura) ?? pdf_nao_disponivel();
    $f['paciente'] = $f['nome_paciente'];
    $itens = (new ItemFactura($pdo))->daFactura($idFactura);
    $pagamentos = $modeloPagamento->daFactura($idFactura);
    $pago = $modeloPagamento->totalPago($idFactura);

    if ($pagamento) {
        $numero = $pagamento['numero_recibo'];
        $pdf = new PdfDocumento($config, 'RECIBO ' . $numero);
    } else {
        $numero = $f['numero_factura'];
        $pdf = new PdfDocumento($config, 'FACTURA ' . $numero);
    }

    $pdf->campo('Paciente', $f['paciente']);
    $pdf->campo('BI', $f['bi']);
    $pdf->campo('Factura', $f['numero_factura'] . ' de ' . pdf_data($f['data_factura']));
    $pdf->campo('Estado da factura', $f['estado']);

    if ($pagamento) {
        $pdf->seccao('Pagamento');
        $pdf->campo('Valor recebido', pdf_dinheiro($pagamento['valor_pago']));
        $pdf->campo('Forma de pagamento', $pagamento['forma_pagamento']);
        $pdf->campo('Data', pdf_data($pagamento['data_pagamento'], true));
        $pdf->campo('Observações', $pagamento['observacoes']);
    }

    $pdf->seccao('Serviços');
    $col = [95, 20, 30, 35];
    $pdf->linha($col, ['Descrição', 'Qtd.', 'Preço', 'Subtotal'], true);
    foreach ($itens as $i) {
        $pdf->linha($col, [$i['descricao'], $i['quantidade'], pdf_dinheiro($i['preco']), pdf_dinheiro($i['subtotal'])]);
    }

    $pdf->Ln(3);
    $totais = [
        'Subtotal' => $f['subtotal'],
        'IVA (' . (float) $f['percentagem_iva'] . '%)' => $f['valor_iva'],
        'Total' => $f['total'],
        'Total pago' => $pago,
        'Saldo' => max(0, (float) $f['total'] - $pago),
    ];
    foreach ($totais as $rotulo => $valor) {
        $pdf->linha([145, 35], [$rotulo, pdf_dinheiro($valor)], $rotulo === 'Total');
    }
    if ($pagamento) {
        $pdf->assinatura('Recebido por');
    }
} elseif ($tipo === 'receita') {
    $r = pdf_um($pdo, "SELECT $campos FROM prescricoes x $sqlConsulta WHERE x.id_prescricao = ?", $id);
    pdf_confirmar_medico($pdo, (int) $r['id_medico']);

    if ($r['estado'] !== 'Activa') {
        pdf_nao_disponivel();
    }

    $itens = pdf_todos($pdo, 'SELECT * FROM itens_prescricao WHERE id_prescricao = ? ORDER BY id_item_prescricao', $id);
    $numero = 'RX-' . $id;
    $pdf = new PdfDocumento($config, 'RECEITA MÉDICA ' . $numero);
    $pdf->campo('Paciente', $r['paciente']);
    $pdf->campo('Data de nascimento', pdf_data($r['data_nascimento']));
    $pdf->campo('Data', pdf_data($r['data_prescricao']));

    $pdf->seccao('Medicamentos');
    foreach ($itens as $n => $i) {
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->MultiCell(0, 6, pdf_txt(($n + 1) . '. ' . $i['nome_medicamento'] . ' ' . $i['dosagem']));
        $pdf->paragrafo(implode('  |  ', array_filter([
            $i['frequencia'],
            $i['duracao'],
            $i['quantidade'] ? 'Quantidade: ' . $i['quantidade'] : '',
        ])));
        if ($i['instrucoes']) {
            $pdf->paragrafo($i['instrucoes']);
        }
        $pdf->Ln(2);
    }
    if ($r['observacoes']) {
        $pdf->seccao('Observações');
        $pdf->paragrafo($r['observacoes']);
    }
    $pdf->assinatura($r['medico'] . ' - N.º de Ordem ' . $r['numero_ordem']);
} else {
    $e = pdf_um($pdo, "SELECT $campos FROM pedidos_exames x $sqlConsulta WHERE x.id_pedido = ?", $id);
    pdf_confirmar_medico($pdo, (int) $e['id_medico']);

    // Só sai resultado depois de validado.
    if ($e['estado'] !== 'Validado') {
        pdf_nao_disponivel();
    }

    $numero = 'EX-' . $id;
    $pdf = new PdfDocumento($config, 'RESULTADO DE EXAME ' . $numero);
    $pdf->campo('Paciente', $e['paciente']);
    $pdf->campo('Data de nascimento', pdf_data($e['data_nascimento']));
    $pdf->campo('Médico requisitante', $e['medico']);
    $pdf->campo('Exame', $e['tipo_exame']);
    $pdf->campo('Data do pedido', pdf_data($e['data_pedido']));
    $pdf->campo('Validado em', pdf_data($e['data_validacao'], true));
    $pdf->seccao('Resultado');
    $pdf->paragrafo($e['resultado']);
    $pdf->assinatura('Responsável pela validação');
}

header('Cache-Control: private, no-store');
$pdf->Output('I', preg_replace('/[^A-Za-z0-9_-]/', '-', $numero) . '.pdf');
