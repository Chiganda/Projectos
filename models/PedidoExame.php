<?php
declare(strict_types=1);

class PedidoExame extends Model
{
    /**
     * Exames do paciente. O resultado só aparece depois de validado.
     */
    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        return $this->todos(
            "SELECT x.id_pedido, x.id_consulta, x.tipo_exame, x.descricao, x.data_pedido, x.estado,
                    CASE WHEN x.estado = 'Validado' THEN x.resultado END AS resultado,
                    CASE WHEN x.estado = 'Validado' THEN x.data_validacao END AS data_validacao,
                    u.nome AS medico
             FROM pedidos_exames x
             INNER JOIN consultas c ON c.id_consulta = x.id_consulta
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             WHERE c.id_paciente = ?
             ORDER BY x.data_pedido DESC, x.id_pedido DESC
             LIMIT " . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        );
    }

    public function doMedico(int $idMedico, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT x.id_pedido, x.id_consulta, x.tipo_exame, x.descricao, x.data_pedido, x.estado,
                    x.resultado, x.data_validacao, c.id_paciente, u.nome AS paciente
             FROM pedidos_exames x
             INNER JOIN consultas c ON c.id_consulta = x.id_consulta
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE c.id_medico = ?
             ORDER BY x.data_pedido DESC, x.id_pedido DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idMedico]
        );
    }
}
