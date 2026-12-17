<?php
declare(strict_types=1);

/**
 * Relatórios do SisClinic VMC.
 *
 * Este model contém exclusivamente consultas de leitura para relatórios.
 * Não altera registos clínicos, facturas, pagamentos ou stock.
 */
class Relatorio extends Model
{
    /**
     * Indicadores gerais do período.
     *
     * A actividade clínica é calculada pela data da consulta; os novos
     * pacientes pela data de registo; as receitas pela data do pagamento.
     */
    public function resumoGeral(string $dataInicio, string $dataFim): array
    {
        $consultas = $this->um(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(estado = 'Marcada'), 0) AS marcadas,
                COALESCE(SUM(estado = 'Remarcada'), 0) AS remarcadas,
                COALESCE(SUM(estado = 'Concluída'), 0) AS concluidas,
                COALESCE(SUM(estado = 'Cancelada'), 0) AS canceladas
             FROM consultas
             WHERE data_consulta >= ? AND data_consulta <= ?",
            [$dataInicio, $dataFim]
        ) ?? [];

        $pacientes = $this->um(
            "SELECT
                COUNT(*) AS novos,
                (SELECT COUNT(*) FROM pacientes WHERE deleted_at IS NULL) AS activos
             FROM pacientes
             WHERE deleted_at IS NULL
               AND created_at >= ?
               AND created_at < DATE_ADD(?, INTERVAL 1 DAY)",
            [$dataInicio, $dataFim]
        ) ?? [];

        $exames = $this->um(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(estado = 'Pendente'), 0) AS pendentes,
                COALESCE(SUM(estado = 'Em processamento'), 0) AS processamento,
                COALESCE(SUM(estado = 'Aguardando validação'), 0) AS aguardando_validacao,
                COALESCE(SUM(estado = 'Validado'), 0) AS validados,
                COALESCE(SUM(estado = 'Rejeitado'), 0) AS rejeitados,
                COALESCE(SUM(estado = 'Cancelado'), 0) AS cancelados
             FROM pedidos_exames
             WHERE data_pedido >= ?
               AND data_pedido < DATE_ADD(?, INTERVAL 1 DAY)",
            [$dataInicio, $dataFim]
        ) ?? [];

        $financeiro = $this->um(
            "SELECT
                COUNT(*) AS quantidade_pagamentos,
                COALESCE(SUM(pg.valor_pago), 0) AS total_recebido
             FROM pagamentos pg
             WHERE pg.data_pagamento >= ?
               AND pg.data_pagamento < DATE_ADD(?, INTERVAL 1 DAY)",
            [$dataInicio, $dataFim]
        ) ?? [];

        return [
            'consultas' => $this->normalizarContagens($consultas),
            'pacientes' => [
                'novos' => (int) ($pacientes['novos'] ?? 0),
                'activos' => (int) ($pacientes['activos'] ?? 0),
            ],
            'exames' => $this->normalizarContagens($exames),
            'financeiro' => [
                'quantidade_pagamentos' => (int) ($financeiro['quantidade_pagamentos'] ?? 0),
                'total_recebido' => (float) ($financeiro['total_recebido'] ?? 0),
            ],
        ];
    }

    /** Consultas agrupadas por estado no período. */
    public function consultasPorEstado(string $dataInicio, string $dataFim): array
    {
        return $this->todos(
            "SELECT estado, COUNT(*) AS quantidade
             FROM consultas
             WHERE data_consulta >= ? AND data_consulta <= ?
             GROUP BY estado
             ORDER BY quantidade DESC, estado ASC",
            [$dataInicio, $dataFim]
        );
    }

    /** Consultas agrupadas por especialidade. */
    public function consultasPorEspecialidade(string $dataInicio, string $dataFim): array
    {
        return $this->todos(
            "SELECT
                e.nome AS especialidade,
                COUNT(c.id_consulta) AS quantidade,
                COALESCE(SUM(c.estado = 'Concluída'), 0) AS concluidas,
                COALESCE(SUM(c.estado = 'Cancelada'), 0) AS canceladas
             FROM consultas c
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE c.data_consulta >= ? AND c.data_consulta <= ?
             GROUP BY e.id_especialidade, e.nome
             ORDER BY quantidade DESC, e.nome ASC",
            [$dataInicio, $dataFim]
        );
    }

    /** Consultas agrupadas por médico, sem expor dados clínicos dos pacientes. */
    public function consultasPorMedico(string $dataInicio, string $dataFim): array
    {
        return $this->todos(
            "SELECT
                m.id_medico,
                u.nome AS nome_medico,
                e.nome AS especialidade,
                COUNT(c.id_consulta) AS total,
                COALESCE(SUM(c.estado = 'Concluída'), 0) AS concluidas,
                COALESCE(SUM(c.estado = 'Cancelada'), 0) AS canceladas
             FROM consultas c
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE c.data_consulta >= ? AND c.data_consulta <= ?
             GROUP BY m.id_medico, u.nome, e.nome
             ORDER BY total DESC, u.nome ASC",
            [$dataInicio, $dataFim]
        );
    }

    /** Receitas agrupadas por forma de pagamento. */
    public function receitasPorForma(string $dataInicio, string $dataFim): array
    {
        return $this->todos(
            "SELECT
                forma_pagamento,
                COUNT(*) AS quantidade,
                COALESCE(SUM(valor_pago), 0) AS total
             FROM pagamentos
             WHERE data_pagamento >= ?
               AND data_pagamento < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY forma_pagamento
             ORDER BY total DESC, forma_pagamento ASC",
            [$dataInicio, $dataFim]
        );
    }

    /** Exames agrupados por estado. */
    public function examesPorEstado(string $dataInicio, string $dataFim): array
    {
        return $this->todos(
            "SELECT estado, COUNT(*) AS quantidade
             FROM pedidos_exames
             WHERE data_pedido >= ?
               AND data_pedido < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY estado
             ORDER BY quantidade DESC, estado ASC",
            [$dataInicio, $dataFim]
        );
    }

    /** Medicamentos cujo stock total está abaixo do mínimo configurado. */
    public function medicamentosAbaixoStock(): array
    {
        return $this->todos(
            "SELECT
                m.id_medicamento,
                m.nome,
                m.unidade_medida,
                m.stock_minimo,
                COALESCE(SUM(s.quantidade), 0) AS stock_actual
             FROM medicamentos m
             LEFT JOIN stock_medicamentos s
               ON s.id_medicamento = m.id_medicamento
              AND s.data_validade >= CURDATE()
             WHERE m.deleted_at IS NULL
               AND m.estado = 'Activo'
             GROUP BY m.id_medicamento, m.nome, m.unidade_medida, m.stock_minimo
             HAVING stock_actual <= m.stock_minimo
             ORDER BY m.nome ASC"
        );
    }

    /** Lotes próximos do vencimento (janela configurável, por omissão 90 dias). */
    public function lotesProximosVencimento(int $dias = 90): array
    {
        $dias = max(1, min(365, $dias));

        return $this->todos(
            "SELECT
                m.nome AS medicamento,
                s.lote,
                s.quantidade,
                s.data_validade,
                DATEDIFF(s.data_validade, CURDATE()) AS dias_ate_validade
             FROM stock_medicamentos s
             INNER JOIN medicamentos m ON m.id_medicamento = s.id_medicamento
             WHERE s.quantidade > 0
               AND s.data_validade >= CURDATE()
               AND s.data_validade <= DATE_ADD(CURDATE(), INTERVAL {$dias} DAY)
               AND m.deleted_at IS NULL
             ORDER BY s.data_validade ASC, m.nome ASC"
        );
    }

    /** Valores facturados por serviço (exclui facturas canceladas). */
    public function facturadoPorServico(string $ini, string $fim): array
    {
        return $this->todos(
            "SELECT i.descricao, SUM(i.quantidade) AS quantidade, SUM(i.subtotal) AS total
             FROM itens_factura i
             INNER JOIN facturas f ON f.id_factura = i.id_factura
             WHERE f.estado <> 'Cancelada' AND f.data_factura BETWEEN ? AND ?
             GROUP BY i.descricao ORDER BY total DESC", [$ini, $fim]);
    }

    /** Facturas com saldo em aberto, hoje, com a idade da dívida em dias. */
    public function contasAReceber(): array
    {
        return $this->todos(
            "SELECT f.numero_factura, u.nome AS paciente, f.data_factura,
                    DATEDIFF(CURDATE(), f.data_factura) AS dias,
                    f.total - COALESCE(SUM(pg.valor_pago), 0) AS saldo
             FROM facturas f
             INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             LEFT JOIN pagamentos pg ON pg.id_factura = f.id_factura
             WHERE f.estado IN ('Pendente', 'Parcialmente paga')
             GROUP BY f.id_factura, f.numero_factura, u.nome, f.data_factura, f.total
             HAVING saldo > 0 ORDER BY dias DESC");
    }

    public function receitasPorMes(int $ano): array
    {
        return $this->todos(
            "SELECT MONTH(data_pagamento) AS mes, COUNT(*) AS quantidade, SUM(valor_pago) AS total
             FROM pagamentos WHERE YEAR(data_pagamento) = ?
             GROUP BY MONTH(data_pagamento) ORDER BY mes", [$ano]);
    }

    /** Dez diagnósticos mais registados, sem identificar pacientes. */
    public function diagnosticosFrequentes(string $ini, string $fim): array
    {
        return $this->todos(
            "SELECT TRIM(h.diagnostico) AS diagnostico, COUNT(*) AS quantidade
             FROM historico_clinico h
             INNER JOIN consultas c ON c.id_consulta = h.id_consulta
             WHERE c.data_consulta BETWEEN ? AND ? AND TRIM(COALESCE(h.diagnostico, '')) <> ''
             GROUP BY TRIM(h.diagnostico) ORDER BY quantidade DESC LIMIT 10", [$ini, $fim]);
    }

    private function normalizarContagens(array $dados): array
    {
        $resultado = [];
        foreach ($dados as $chave => $valor) {
            $resultado[$chave] = (int) ($valor ?? 0);
        }
        return $resultado;
    }
}
