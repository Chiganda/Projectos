<?php
declare(strict_types=1);

class Pagamento extends Model
{
    public const FORMAS = ['Dinheiro', 'POS', 'Transferência', 'M-Pesa', 'e-Mola'];

    /**
     * Regista um pagamento e actualiza o estado da factura
     * (Pendente, Parcialmente paga ou Paga).
     *
     * @throws DomainException se alguma regra de negócio falhar
     */
    public function registar(
        int $idFactura,
        float $valor,
        string $forma,
        ?string $observacoes,
        int $idUtilizador
    ): int {
        if ($idFactura < 1) {
            throw new DomainException('Factura inválida.');
        }

        if ($valor <= 0) {
            throw new DomainException(
                'Introduza um valor válido, com vírgula nos cêntimos. Exemplo: 10.499,86 ou 500,00.'
            );
        }

        if (!in_array($forma, self::FORMAS, true)) {
            throw new DomainException('Seleccione uma forma de pagamento válida.');
        }

        if ($idUtilizador < 1) {
            throw new DomainException(
                'Não foi possível identificar o utilizador responsável pelo pagamento.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            // Bloqueia a factura enquanto o pagamento é registado.
            $factura = $this->um(
                'SELECT id_factura, total, estado FROM facturas WHERE id_factura = ? FOR UPDATE',
                [$idFactura]
            );

            if ($factura === null) {
                throw new DomainException('Factura não encontrada.');
            }

            if ($factura['estado'] === 'Cancelada') {
                throw new DomainException(
                    'Não é permitido efectuar pagamentos numa factura cancelada.'
                );
            }

            $total = round((float) $factura['total'], 2);
            $saldo = Factura::saldo($total, $this->totalPago($idFactura));

            if ($saldo <= 0) {
                throw new DomainException('Esta factura já se encontra totalmente paga.');
            }

            $valor = round($valor, 2);

            if ($valor > $saldo) {
                throw new DomainException(
                    'O valor introduzido ultrapassa o saldo em dívida de '
                    . number_format($saldo, 2, ',', '.') . ' MT.'
                );
            }

            $this->pdo->prepare(
                'INSERT INTO pagamentos
                    (id_factura, valor_pago, forma_pagamento, data_pagamento, id_utilizador, observacoes)
                 VALUES (?, ?, ?, NOW(), ?, ?)'
            )->execute([
                $idFactura,
                $valor,
                $forma,
                $idUtilizador,
                $observacoes !== null && $observacoes !== '' ? $observacoes : null,
            ]);

            $idPagamento = (int) $this->pdo->lastInsertId();

            $pago = $this->totalPago($idFactura);
            $estado = $pago >= $total ? 'Paga' : ($pago > 0 ? 'Parcialmente paga' : 'Pendente');

            $this->pdo->prepare('UPDATE facturas SET estado = ? WHERE id_factura = ?')
                ->execute([$estado, $idFactura]);

            $this->pdo->commit();

            return $idPagamento;
        } catch (Throwable $erro) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $erro;
        }
    }

    public function totalPago(int $idFactura): float
    {
        return round((float) $this->valor(
            'SELECT COALESCE(SUM(valor_pago), 0) FROM pagamentos WHERE id_factura = ?',
            [$idFactura]
        ), 2);
    }

    /** Pagamentos de uma factura, do mais recente para o mais antigo. */
    public function daFactura(int $idFactura): array
    {
        return $this->todos(
            'SELECT pg.id_pagamento, pg.valor_pago, pg.forma_pagamento,
                    pg.data_pagamento, pg.observacoes, u.nome AS nome_utilizador
             FROM pagamentos pg
             LEFT JOIN utilizadores u ON u.id_utilizador = pg.id_utilizador
             WHERE pg.id_factura = ?
             ORDER BY pg.data_pagamento DESC, pg.id_pagamento DESC',
            [$idFactura]
        );
    }

    /**
     * Lê e valida os filtros da pesquisa (pesquisa, forma_pagamento,
     * data_inicio, data_fim).
     *
     * @return array{0: array, 1: string} filtros válidos e mensagem de erro ('' se não houver)
     */
    public static function filtrosDe(array $dados): array
    {
        $filtros = [
            'pesquisa'        => trim((string) ($dados['pesquisa'] ?? '')),
            'forma_pagamento' => trim((string) ($dados['forma_pagamento'] ?? '')),
            'data_inicio'     => trim((string) ($dados['data_inicio'] ?? '')),
            'data_fim'        => trim((string) ($dados['data_fim'] ?? '')),
        ];
        $erro = '';

        if (!in_array($filtros['forma_pagamento'], self::FORMAS, true)) {
            $filtros['forma_pagamento'] = '';
        }

        if (!self::dataValida($filtros['data_inicio'])) {
            $filtros['data_inicio'] = '';
            $erro = 'A data inicial introduzida não é válida.';
        }

        if (!self::dataValida($filtros['data_fim'])) {
            $filtros['data_fim'] = '';
            $erro = 'A data final introduzida não é válida.';
        }

        if (
            $erro === ''
            && $filtros['data_inicio'] !== ''
            && $filtros['data_fim'] !== ''
            && $filtros['data_inicio'] > $filtros['data_fim']
        ) {
            $erro = 'A data inicial não pode ser posterior à data final.';
        }

        return [$filtros, $erro];
    }

    /**
     * Pagamentos que cumprem os filtros (ver filtrosDe).
     *
     * @return array{itens: array, quantidade: int, total: float}
     */
    public function pesquisar(array $filtros): array
    {
        $where = [];
        $params = [];

        if (($filtros['pesquisa'] ?? '') !== '') {
            $where[] = '(u.nome LIKE ? OR f.numero_factura LIKE ? OR responsavel.nome LIKE ?)';
            $termo = '%' . $filtros['pesquisa'] . '%';
            array_push($params, $termo, $termo, $termo);
        }

        if (($filtros['forma_pagamento'] ?? '') !== '') {
            $where[] = 'pg.forma_pagamento = ?';
            $params[] = $filtros['forma_pagamento'];
        }

        if (($filtros['data_inicio'] ?? '') !== '') {
            $where[] = 'pg.data_pagamento >= ?';
            $params[] = $filtros['data_inicio'] . ' 00:00:00';
        }

        if (($filtros['data_fim'] ?? '') !== '') {
            $where[] = 'pg.data_pagamento <= ?';
            $params[] = $filtros['data_fim'] . ' 23:59:59';
        }

        $condicao = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $itens = $this->todos(
            "SELECT pg.id_pagamento, pg.id_factura, pg.valor_pago, pg.forma_pagamento,
                    pg.data_pagamento, pg.observacoes,
                    f.numero_factura, f.estado AS estado_factura,
                    p.id_paciente, u.nome AS nome_paciente,
                    responsavel.nome AS nome_responsavel
             FROM pagamentos pg
             INNER JOIN facturas f ON f.id_factura = pg.id_factura
             INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             LEFT JOIN utilizadores responsavel ON responsavel.id_utilizador = pg.id_utilizador
             $condicao
             ORDER BY pg.data_pagamento DESC, pg.id_pagamento DESC",
            $params
        );

        $total = 0.0;

        foreach ($itens as $item) {
            $total += (float) $item['valor_pago'];
        }

        return [
            'itens'      => $itens,
            'quantidade' => count($itens),
            'total'      => round($total, 2),
        ];
    }

    /** Dados de um recibo (pagamento + factura + paciente), ou null. */
    public function recibo(int $idPagamento): ?array
    {
        $recibo = $this->um(
            'SELECT pg.id_pagamento, pg.id_factura, pg.valor_pago, pg.forma_pagamento,
                    pg.data_pagamento, pg.observacoes,
                    f.numero_factura, f.data_factura, f.subtotal, f.percentagem_iva,
                    f.valor_iva, f.total, f.estado AS estado_factura,
                    p.id_paciente, u.nome AS nome_paciente,
                    u.email AS email_paciente, u.telefone AS telefone_paciente,
                    ur.nome AS nome_responsavel,
                    (SELECT COALESCE(SUM(pg2.valor_pago), 0)
                     FROM pagamentos pg2 WHERE pg2.id_factura = f.id_factura) AS total_pago
             FROM pagamentos pg
             INNER JOIN facturas f ON f.id_factura = pg.id_factura
             INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             LEFT JOIN utilizadores ur ON ur.id_utilizador = pg.id_utilizador
             WHERE pg.id_pagamento = ?
             LIMIT 1',
            [$idPagamento]
        );

        if ($recibo === null) {
            return null;
        }

        $recibo['numero_recibo'] = self::numeroRecibo(
            (int) $recibo['id_pagamento'],
            (string) $recibo['data_pagamento']
        );
        $recibo['saldo'] = max(0, (float) $recibo['total'] - (float) $recibo['total_pago']);

        return $recibo;
    }

    public static function numeroRecibo(int $idPagamento, string $dataPagamento): string
    {
        return 'REC-' . date('Y', strtotime($dataPagamento)) . '-'
            . str_pad((string) $idPagamento, 6, '0', STR_PAD_LEFT);
    }

    private static function dataValida(string $data): bool
    {
        if ($data === '') {
            return true;
        }

        $objecto = DateTime::createFromFormat('!Y-m-d', $data);

        return $objecto !== false && $objecto->format('Y-m-d') === $data;
    }
}
