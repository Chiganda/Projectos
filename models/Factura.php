<?php
declare(strict_types=1);

class Factura extends Model
{
    /**
     * Emite uma factura com os serviços indicados ([id_servico => quantidade]).
     * Devolve o id da factura. O número é gerado pelo trigger da base de dados.
     *
     * @throws DomainException se alguma regra de negócio falhar
     */
    public function emitir(int $idPaciente, ?int $idConsulta, array $servicos): int
    {
        if ($idPaciente < 1) {
            throw new DomainException('Seleccione um paciente válido.');
        }

        if ($servicos === []) {
            throw new DomainException('Adicione pelo menos um serviço à factura.');
        }

        if (!(new Paciente($this->pdo))->existeActivo($idPaciente)) {
            throw new DomainException('O paciente não existe ou está inactivo.');
        }

        $hoje = date('Y-m-d');
        $percentagemIva = (new Iva($this->pdo))->actual($hoje);

        if ($percentagemIva === null) {
            throw new DomainException(
                'Não existe uma taxa de IVA activa e aplicável à data actual. Verifique a configuração do IVA.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            if ($idConsulta !== null) {
                $this->validarConsultaPorFacturar($idPaciente, $idConsulta);
            }

            $this->pdo->prepare(
                "INSERT INTO facturas
                    (id_paciente, id_consulta, data_factura, subtotal,
                     percentagem_iva, valor_iva, total, estado)
                 VALUES (?, ?, ?, 0, ?, 0, 0, 'Pendente')"
            )->execute([$idPaciente, $idConsulta, $hoje, $percentagemIva]);

            $idFactura = (int) $this->pdo->lastInsertId();

            if ($idFactura <= 0) {
                throw new DomainException('Não foi possível criar a factura.');
            }

            $this->adicionarItens($idFactura, $servicos);
            $this->actualizarTotais($idFactura, $percentagemIva);

            $this->pdo->commit();

            return $idFactura;
        } catch (Throwable $erro) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $erro;
        }
    }

    /** Factura com os dados do paciente, ou null se não existir. */
    public function obter(int $idFactura): ?array
    {
        return $this->um(
            'SELECT f.id_factura, f.numero_factura, f.id_paciente, f.id_consulta,
                    f.data_factura, f.subtotal, f.percentagem_iva, f.valor_iva,
                    f.total, f.estado,
                    u.nome AS nome_paciente, u.email, u.telefone, p.bi
             FROM facturas f
             INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE f.id_factura = ?
             LIMIT 1',
            [$idFactura]
        );
    }

    /** Facturas mais recentes primeiro. */
    public function listar(int $limite = 200): array
    {
        return $this->todos(
            'SELECT f.id_factura, f.numero_factura, f.data_factura, f.subtotal,
                    f.percentagem_iva, f.valor_iva, f.total, f.estado,
                    u.nome AS nome_paciente
             FROM facturas f
             INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             ORDER BY f.id_factura DESC
             LIMIT ' . max(1, $limite)
        );
    }

    /** Facturas de um paciente, com o total já pago e o saldo em dívida. */
    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        $facturas = $this->todos(
            'SELECT f.id_factura, f.numero_factura, f.id_consulta, f.data_factura, f.subtotal,
                    f.percentagem_iva, f.valor_iva, f.total, f.estado,
                    (SELECT COALESCE(SUM(pg.valor_pago), 0)
                     FROM pagamentos pg WHERE pg.id_factura = f.id_factura) AS total_pago
             FROM facturas f
             WHERE f.id_paciente = ?
             ORDER BY f.id_factura DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        );

        foreach ($facturas as &$factura) {
            $factura['saldo'] = number_format(
                max(0, self::saldo($factura['total'], (float) $factura['total_pago'])),
                2,
                '.',
                ''
            );
        }

        return $facturas;
    }

    /** Consultas não canceladas que ainda não têm factura. */
    public function consultasPorFacturar(int $limite = 500): array
    {
        return $this->todos(
            "SELECT c.id_consulta, c.id_paciente, c.data_consulta, c.hora, c.estado,
                    u.nome AS nome_paciente
             FROM consultas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE c.estado <> 'Cancelada'
               AND p.deleted_at IS NULL
               AND u.deleted_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM facturas fx
                   WHERE fx.id_consulta = c.id_consulta AND fx.estado <> 'Cancelada'
               )
             ORDER BY c.data_consulta DESC, c.hora DESC
             LIMIT " . max(1, $limite)
        );
    }

    public static function saldo(float|string $total, float $totalPago): float
    {
        return round((float) $total - $totalPago, 2);
    }

    /**
     * A consulta tem de ser do paciente, não estar cancelada e não ter factura.
     * O FOR UPDATE impede que dois pedidos simultâneos facturem a mesma consulta.
     */
    private function validarConsultaPorFacturar(int $idPaciente, int $idConsulta): void
    {
        $existe = $this->valor(
            "SELECT id_consulta FROM consultas
             WHERE id_consulta = ? AND id_paciente = ? AND estado <> 'Cancelada'
             LIMIT 1 FOR UPDATE",
            [$idConsulta, $idPaciente]
        );

        if ($existe === null) {
            throw new DomainException(
                'A consulta não pertence ao paciente seleccionado ou está cancelada.'
            );
        }

        $numero = $this->valor(
            "SELECT numero_factura FROM facturas
             WHERE id_consulta = ? AND estado <> 'Cancelada'
             LIMIT 1",
            [$idConsulta]
        );

        if ($numero !== null) {
            throw new DomainException('Esta consulta já possui a factura ' . $numero . '.');
        }
    }

    private function adicionarItens(int $idFactura, array $servicos): void
    {
        $servico = new Servico($this->pdo);
        $item = new ItemFactura($this->pdo);
        $inseridos = 0;

        foreach ($servicos as $idServico => $quantidade) {
            $idServico = filter_var($idServico, FILTER_VALIDATE_INT);
            $quantidade = filter_var($quantidade, FILTER_VALIDATE_INT);

            if (!$idServico || !$quantidade || $quantidade < 1 || $quantidade > 1000) {
                continue;
            }

            $dados = $servico->activoPorId($idServico);

            if ($dados === null) {
                continue;
            }

            $item->criar($idFactura, $dados['nome'], $quantidade, $dados['preco']);
            $inseridos++;
        }

        if ($inseridos === 0) {
            throw new DomainException('Nenhum serviço válido foi seleccionado.');
        }
    }

    /** Calcula subtotal, IVA e total a partir dos itens guardados. */
    private function actualizarTotais(int $idFactura, string $percentagemIva): void
    {
        $subtotal = (new ItemFactura($this->pdo))->subtotal($idFactura);
        $valorIva = round($subtotal * ((float) $percentagemIva / 100), 2);
        $total = round($subtotal + $valorIva, 2);

        $this->pdo->prepare(
            'UPDATE facturas
             SET subtotal = ?, percentagem_iva = ?, valor_iva = ?, total = ?
             WHERE id_factura = ?'
        )->execute([$subtotal, $percentagemIva, $valorIva, $total, $idFactura]);
    }
}
