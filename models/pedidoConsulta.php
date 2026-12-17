<?php
declare(strict_types=1);

class PedidoConsulta extends Model
{
    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT pc.id_pedido, pc.data_preferida, pc.hora_preferida, pc.motivo, pc.estado,
                    pc.observacoes_recepcao, pc.data_pedido, pc.id_consulta,
                    e.nome AS especialidade
             FROM pedidos_consulta pc
             INNER JOIN especialidades e ON e.id_especialidade = pc.id_especialidade
             WHERE pc.id_paciente = ?
             ORDER BY pc.data_pedido DESC, pc.id_pedido DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        );
    }

    /**
     * Regista um pedido de consulta (estado Pendente). Devolve o id do pedido.
     * Campos: id_especialidade, data_preferida (AAAA-MM-DD), hora_preferida (HH:MM, opcional), motivo.
     *
     * @throws DomainException se os dados não forem válidos
     */
    public function criar(int $idPaciente, array $dados): int
    {
        $idEspecialidade = filter_var($dados['id_especialidade'] ?? null, FILTER_VALIDATE_INT);

        if (!$idEspecialidade || $idEspecialidade <= 0) {
            throw new DomainException('Selecciona uma especialidade válida.');
        }

        if (!(new Especialidade($this->pdo))->existe($idEspecialidade)) {
            throw new DomainException('A especialidade seleccionada não existe.');
        }

        $data = trim((string) ($dados['data_preferida'] ?? ''));
        $objecto = DateTime::createFromFormat('!Y-m-d', $data);

        if (!$objecto || $objecto->format('Y-m-d') !== $data) {
            throw new DomainException('Introduz uma data válida (AAAA-MM-DD).');
        }

        if ($objecto <= new DateTime('today')) {
            throw new DomainException('A data pretendida deve ser posterior ao dia de hoje.');
        }

        $hora = trim((string) ($dados['hora_preferida'] ?? ''));

        if ($hora !== '') {
            $objectoHora = DateTime::createFromFormat('!H:i', $hora);

            if (!$objectoHora || $objectoHora->format('H:i') !== $hora) {
                throw new DomainException('Introduz uma hora válida (HH:MM).');
            }

            $hora .= ':00';
        } else {
            $hora = null;
        }

        $motivo = trim((string) ($dados['motivo'] ?? ''));

        if ($motivo === '') {
            throw new DomainException('Indica o motivo do pedido de consulta.');
        }

        if (mb_strlen($motivo, 'UTF-8') > 2000) {
            throw new DomainException('O motivo não pode ultrapassar 2000 caracteres.');
        }

        $this->pdo->prepare(
            "INSERT INTO pedidos_consulta
                (id_paciente, id_especialidade, data_preferida, hora_preferida, motivo, estado)
             VALUES (?, ?, ?, ?, ?, 'Pendente')"
        )->execute([$idPaciente, $idEspecialidade, $data, $hora, $motivo]);

        $idPedido = (int) $this->pdo->lastInsertId();

        // Avisa a recepção (nunca falha: erros ficam no log).
        (new NotificacaoService($this->pdo))->pedidoConsultaCriado($idPaciente, $idEspecialidade, $data);

        return $idPedido;
    }
}
