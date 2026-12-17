<?php
declare(strict_types=1);

/**
 * Regras de negócio e validação dos filtros dos relatórios.
 */
class RelatorioService
{
    private Relatorio $relatorio;

    public function __construct(PDO $pdo)
    {
        $this->relatorio = new Relatorio($pdo);
    }

    /**
     * Normaliza e valida um intervalo de datas.
     *
     * @return array{data_inicio:string,data_fim:string}
     */
    public function validarPeriodo(?string $inicio, ?string $fim): array
    {
        $hoje = new DateTimeImmutable('today');
        $inicio = trim((string) $inicio);
        $fim = trim((string) $fim);

        if ($inicio === '') {
            $inicio = $hoje->modify('first day of this month')->format('Y-m-d');
        }
        if ($fim === '') {
            $fim = $hoje->format('Y-m-d');
        }

        $dataInicio = $this->dataValida($inicio);
        $dataFim = $this->dataValida($fim);

        if ($dataInicio === null || $dataFim === null) {
            throw new InvalidArgumentException('Indique um período com datas válidas.');
        }

        if ($dataInicio > $dataFim) {
            throw new InvalidArgumentException('A data inicial não pode ser posterior à data final.');
        }

        if ($dataFim > $hoje->format('Y-m-d')) {
            throw new InvalidArgumentException('A data final não pode ser posterior à data actual.');
        }

        $dias = (int) (new DateTimeImmutable($dataInicio))
            ->diff(new DateTimeImmutable($dataFim))->days;

        if ($dias > 366) {
            throw new InvalidArgumentException('O período do relatório não pode ultrapassar 367 dias.');
        }

        return [
            'data_inicio' => $dataInicio,
            'data_fim' => $dataFim,
        ];
    }

    /** Gera o conjunto de indicadores gerais para o período validado. */
    public function gerarResumo(?string $inicio, ?string $fim): array
    {
        $periodo = $this->validarPeriodo($inicio, $fim);

        return [
            'periodo' => $periodo,
            'resumo' => $this->relatorio->resumoGeral(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
            'consultas_por_estado' => $this->relatorio->consultasPorEstado(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
            'consultas_por_especialidade' => $this->relatorio->consultasPorEspecialidade(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
            'consultas_por_medico' => $this->relatorio->consultasPorMedico(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
            'receitas_por_forma' => $this->relatorio->receitasPorForma(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
            'exames_por_estado' => $this->relatorio->examesPorEstado(
                $periodo['data_inicio'],
                $periodo['data_fim']
            ),
        ];
    }

    /** Indicadores operacionais da farmácia, sem valores financeiros. */
    public function gerarResumoFarmacia(): array
    {
        return [
            'stock_baixo' => $this->relatorio->medicamentosAbaixoStock(),
            'lotes_proximos_vencimento' => $this->relatorio->lotesProximosVencimento(90),
        ];
    }

    private function dataValida(string $data): ?string
    {
        $dataObject = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        $erros = DateTimeImmutable::getLastErrors();

        if (
            $dataObject === false
            || ($erros !== false && ($erros['warning_count'] > 0 || $erros['error_count'] > 0))
            || $dataObject->format('Y-m-d') !== $data
        ) {
            return null;
        }

        return $data;
    }
}
