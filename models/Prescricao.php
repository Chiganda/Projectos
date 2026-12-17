<?php
declare(strict_types=1);

class Prescricao extends Model
{
    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        return $this->comItens($this->todos(
            'SELECT pr.id_prescricao, pr.id_consulta, pr.data_prescricao, pr.observacoes,
                    pr.estado, u.nome AS medico
             FROM prescricoes pr
             INNER JOIN consultas c ON c.id_consulta = pr.id_consulta
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             WHERE c.id_paciente = ?
             ORDER BY pr.data_prescricao DESC, pr.id_prescricao DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        ));
    }

    public function doMedico(int $idMedico, int $limite, int $offset): array
    {
        return $this->comItens($this->todos(
            'SELECT pr.id_prescricao, pr.id_consulta, pr.data_prescricao, pr.observacoes,
                    pr.estado, c.id_paciente, u.nome AS paciente
             FROM prescricoes pr
             INNER JOIN consultas c ON c.id_consulta = pr.id_consulta
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE c.id_medico = ?
             ORDER BY pr.data_prescricao DESC, pr.id_prescricao DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idMedico]
        ));
    }

    /** Junta a cada prescrição a sua lista de medicamentos (uma só consulta). */
    private function comItens(array $prescricoes): array
    {
        if ($prescricoes === []) {
            return [];
        }

        $ids = array_map(static fn (array $p): int => (int) $p['id_prescricao'], $prescricoes);
        $marcas = implode(',', array_fill(0, count($ids), '?'));

        $itens = $this->todos(
            "SELECT id_prescricao, nome_medicamento, dosagem, frequencia, duracao, quantidade, instrucoes
             FROM itens_prescricao
             WHERE id_prescricao IN ($marcas)
             ORDER BY id_item_prescricao",
            $ids
        );

        $porPrescricao = [];

        foreach ($itens as $item) {
            $id = $item['id_prescricao'];
            unset($item['id_prescricao']);
            $porPrescricao[$id][] = $item;
        }

        foreach ($prescricoes as &$prescricao) {
            $prescricao['medicamentos'] = $porPrescricao[$prescricao['id_prescricao']] ?? [];
        }

        return $prescricoes;
    }
}
