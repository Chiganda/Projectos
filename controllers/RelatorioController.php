<?php
declare(strict_types=1);

/** Monta os relatórios e apresenta-os no ecrã, em PDF ou em CSV (Excel). */
class RelatorioController
{
    private const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    private const TITULOS = [
        'financeiro' => 'Relatório financeiro',
        'mensal' => 'Receitas mensais',
        'clinico' => 'Relatório clínico',
        'farmacia' => 'Relatório da farmácia',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function mostrar(string $tipo): void
    {
        $titulo = self::TITULOS[$tipo];
        $modelo = new Relatorio($this->pdo);
        $servico = new RelatorioService($this->pdo);
        $periodo = null;
        $ano = null;
        $tabelas = [];
        $subtitulo = 'Situação em ' . date('d/m/Y');
        $erro = '';

        try {
            if ($tipo === 'mensal') {
                $ano = filter_input(INPUT_GET, 'ano', FILTER_VALIDATE_INT) ?: (int) date('Y');
                $ano = max(2000, min((int) date('Y'), $ano));
                $subtitulo = 'Ano ' . $ano;
                $tabelas = $this->mensal($modelo->receitasPorMes($ano));
            } elseif ($tipo === 'farmacia') {
                $tabelas = $this->farmacia($servico->gerarResumoFarmacia());
            } else {
                $texto = static fn(string $c): string => is_string($_GET[$c] ?? null) ? $_GET[$c] : '';
                $periodo = $servico->validarPeriodo($texto('data_inicio'), $texto('data_fim'));
                [$i, $f] = array_values($periodo);
                $subtitulo = 'De ' . $this->data($i) . ' a ' . $this->data($f);
                $tabelas = $tipo === 'financeiro'
                    ? $this->financeiro($modelo, $i, $f)
                    : $this->clinico($modelo, $i, $f);
            }
        } catch (InvalidArgumentException $e) {
            $erro = $e->getMessage();
        } catch (PDOException $e) {
            error_log('Relatório ' . $tipo . ': ' . $e->getMessage());
            $erro = 'Não foi possível gerar o relatório.';
        }

        $formato = $_GET['formato'] ?? '';
        if ($erro === '' && $formato === 'pdf') {
            $this->pdf($titulo, $subtitulo, $tabelas);
        }
        if ($erro === '' && $formato === 'csv') {
            $this->csv($tipo, $titulo, $subtitulo, $tabelas);
        }

        $this->ecra($titulo, $subtitulo, $tabelas, $periodo, $ano, $erro);
    }

    /* Cada tabela: [título, cabeçalhos, linhas] */
    private function financeiro(Relatorio $m, string $i, string $f): array
    {
        $formas = $m->receitasPorForma($i, $f);
        $dividas = $m->contasAReceber();
        $idades = ['0 a 30 dias' => 0.0, '31 a 60 dias' => 0.0, '61 a 90 dias' => 0.0, 'Mais de 90 dias' => 0.0];
        foreach ($dividas as $d) {
            $chave = $d['dias'] <= 30 ? '0 a 30 dias' : ($d['dias'] <= 60 ? '31 a 60 dias'
                : ($d['dias'] <= 90 ? '61 a 90 dias' : 'Mais de 90 dias'));
            $idades[$chave] += (float) $d['saldo'];
        }

        return [
            ['Resumo', ['Indicador', 'Valor'], [
                ['Total recebido no período', $this->mt(array_sum(array_column($formas, 'total')))],
                ['Total em dívida (hoje)', $this->mt(array_sum($idades))],
            ]],
            ['Recebimentos por forma de pagamento', ['Forma', 'Pagamentos', 'Total'],
                array_map(fn($l) => [$l['forma_pagamento'], $l['quantidade'], $this->mt($l['total'])], $formas)],
            ['Facturado por serviço (sem IVA)', ['Serviço', 'Quantidade', 'Total'],
                array_map(fn($l) => [$l['descricao'], $l['quantidade'], $this->mt($l['total'])],
                    $m->facturadoPorServico($i, $f))],
            ['Dívidas por antiguidade (hoje)', ['Idade', 'Saldo'],
                array_map(fn($k, $v) => [$k, $this->mt($v)], array_keys($idades), $idades)],
            ['Contas a receber (hoje)', ['Paciente', 'Factura', 'Data', 'Saldo'],
                array_map(fn($l) => [$l['paciente'], $l['numero_factura'], $this->data($l['data_factura']),
                    $this->mt($l['saldo'])], $dividas)],
        ];
    }

    private function mensal(array $dados): array
    {
        $linhas = array_map(fn($l) => [self::MESES[$l['mes'] - 1], $l['quantidade'], $this->mt($l['total'])], $dados);
        if ($linhas) {
            $linhas[] = ['Total do ano', array_sum(array_column($dados, 'quantidade')),
                $this->mt(array_sum(array_column($dados, 'total')))];
        }
        return [['Receitas por mês', ['Mês', 'Pagamentos', 'Total'], $linhas]];
    }

    private function clinico(Relatorio $m, string $i, string $f): array
    {
        $linhas = static fn(array $dados, array $campos): array => array_map(
            static fn($l) => array_map(static fn($c) => $l[$c], $campos), $dados);

        return [
            ['Consultas por estado', ['Estado', 'Quantidade'],
                $linhas($m->consultasPorEstado($i, $f), ['estado', 'quantidade'])],
            ['Consultas por especialidade', ['Especialidade', 'Total', 'Concluídas', 'Canceladas'],
                $linhas($m->consultasPorEspecialidade($i, $f), ['especialidade', 'quantidade', 'concluidas', 'canceladas'])],
            ['Consultas por médico', ['Médico', 'Total', 'Concluídas', 'Canceladas'],
                $linhas($m->consultasPorMedico($i, $f), ['nome_medico', 'total', 'concluidas', 'canceladas'])],
            ['Diagnósticos mais frequentes', ['Diagnóstico', 'Casos'],
                $linhas($m->diagnosticosFrequentes($i, $f), ['diagnostico', 'quantidade'])],
            ['Exames por estado', ['Estado', 'Quantidade'],
                $linhas($m->examesPorEstado($i, $f), ['estado', 'quantidade'])],
        ];
    }

    private function farmacia(array $d): array
    {
        return [
            ['Medicamentos com stock baixo', ['Medicamento', 'Stock actual', 'Mínimo'],
                array_map(static fn($l) => [$l['nome'], (float) $l['stock_actual'], (float) $l['stock_minimo']],
                    $d['stock_baixo'])],
            ['Lotes a vencer em 90 dias', ['Medicamento', 'Lote', 'Quantidade', 'Validade'],
                array_map(fn($l) => [$l['medicamento'], $l['lote'], (float) $l['quantidade'],
                    $this->data($l['data_validade'])], $d['lotes_proximos_vencimento'])],
        ];
    }

    private function mt(mixed $v): string
    {
        return number_format((float) $v, 2, ',', '.') . ' MT';
    }

    private function data(string $d): string
    {
        return date('d/m/Y', strtotime($d));
    }

    private function pdf(string $titulo, string $subtitulo, array $tabelas): never
    {
        require_once __DIR__ . '/../includes/pdf_documento.php';
        $config = $this->pdo->query('SELECT chave, valor FROM configuracoes')->fetchAll(PDO::FETCH_KEY_PAIR);
        $pdf = new PdfDocumento($config, mb_strtoupper($titulo));
        $pdf->paragrafo($subtitulo);

        foreach ($tabelas as [$nome, $cab, $linhas]) {
            $n = count($cab);
            $larguras = array_merge([180 - 33 * ($n - 1)], array_fill(0, $n - 1, 33));
            $pdf->seccao($nome);
            $pdf->linha($larguras, $cab, true);
            foreach ($linhas as $l) {
                $pdf->linha($larguras, $l);
            }
            if (!$linhas) {
                $pdf->paragrafo('Sem registos.');
            }
        }

        $pdf->Output('I', 'relatorio.pdf');
        exit;
    }

    private function csv(string $tipo, string $titulo, string $subtitulo, array $tabelas): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="relatorio-' . $tipo . '-' . date('Y-m-d') . '.csv"');
        $saida = fopen('php://output', 'w');
        fwrite($saida, "\xEF\xBB\xBF");
        // Neutraliza texto que o Excel interpretaria como fórmula.
        $escrever = static fn(array $l) => fputcsv($saida, array_map(
            static fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $l), ';', '"', '');

        $escrever([$titulo, $subtitulo]);
        foreach ($tabelas as [$nome, $cab, $linhas]) {
            $escrever([]);
            $escrever([$nome]);
            $escrever($cab);
            array_map($escrever, $linhas);
        }
        exit;
    }

    private function ecra(string $titulo, string $subtitulo, array $tabelas, ?array $periodo, ?int $ano, string $erro): void
    {
        global $pdo;
        $pageTitle = $titulo;
        $query = array_filter($_GET, 'is_string');
        unset($query['formato']);
        require __DIR__ . '/../includes/header.php';
        ?>
<div class="dashboard-content">
    <div class="page-header"><div><h2><?= e($titulo) ?></h2><p><?= e($subtitulo) ?></p></div></div>
    <?php if ($erro): ?><div class="alert alert-danger"><?= e($erro) ?></div><?php endif; ?>

    <?php if ($periodo || $ano || ($erro && !$tabelas)): ?>
    <section class="recent-section">
        <form method="GET">
            <div class="form-grid">
            <?php if ($ano): ?>
                <div class="form-group"><label for="ano">Ano</label>
                    <input type="number" id="ano" name="ano" min="2000" max="<?= date('Y') ?>" value="<?= $ano ?>"></div>
            <?php else: ?>
                <?php foreach (['data_inicio' => 'Data inicial', 'data_fim' => 'Data final'] as $campo => $rotulo): ?>
                <div class="form-group"><label for="<?= $campo ?>"><?= $rotulo ?></label>
                    <input type="date" id="<?= $campo ?>" name="<?= $campo ?>" value="<?= e($periodo[$campo] ?? '') ?>"></div>
                <?php endforeach; ?>
            <?php endif; ?>
            </div>
            <div class="form-actions"><button type="submit" class="btn-primary">Gerar relatório</button></div>
        </form>
    </section>
    <?php endif; ?>

    <?php if (!$erro): ?>
    <div class="form-actions">
        <a class="btn-primary" target="_blank" href="?<?= e(http_build_query($query + ['formato' => 'pdf'])) ?>">Abrir PDF</a>
        <a class="btn-secondary" href="?<?= e(http_build_query($query + ['formato' => 'csv'])) ?>">Exportar para Excel (CSV)</a>
    </div>
    <?php endif; ?>

    <?php foreach ($tabelas as [$nome, $cab, $linhas]): ?>
    <section class="recent-section">
        <h3><?= e($nome) ?></h3>
        <div class="table-wrapper"><table>
            <thead><tr><?php foreach ($cab as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($linhas as $l): ?>
                <tr><?php foreach ($l as $v): ?><td><?= e((string) $v) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            <?php if (!$linhas): ?><tr><td colspan="<?= count($cab) ?>">Sem registos.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <?php endforeach; ?>
</div>
<?php
        require __DIR__ . '/../includes/footer.php';
    }
}
