<?php
declare(strict_types=1);

class Consulta extends Model
{
    public const ESTADOS = ['Marcada', 'Remarcada', 'Concluída', 'Cancelada'];

    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT c.id_consulta, c.data_consulta, c.hora, c.hora_fim, c.estado, c.motivo,
                    u.nome AS medico, e.nome AS especialidade
             FROM consultas c
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE c.id_paciente = ?
             ORDER BY c.data_consulta DESC, c.hora DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        );
    }

    /** Uma consulta do paciente (null se não existir ou for de outro paciente). */
    public function detalheDoPaciente(int $idPaciente, int $idConsulta): ?array
    {
        return $this->um(
            'SELECT c.id_consulta, c.data_consulta, c.hora, c.hora_fim, c.duracao_minutos,
                    c.estado, c.motivo, u.nome AS medico, e.nome AS especialidade
             FROM consultas c
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE c.id_consulta = ? AND c.id_paciente = ?
             LIMIT 1',
            [$idConsulta, $idPaciente]
        );
    }

    /**
     * Consultas do médico. Filtros opcionais: estado, data_inicio, data_fim.
     * Os filtros inválidos são ignorados.
     */
    public function doMedico(int $idMedico, array $filtros, int $limite, int $offset): array
    {
        $condicoes = ['c.id_medico = ?'];
        $params = [$idMedico];

        if (in_array($filtros['estado'] ?? '', self::ESTADOS, true)) {
            $condicoes[] = 'c.estado = ?';
            $params[] = $filtros['estado'];
        }

        foreach (['data_inicio' => '>=', 'data_fim' => '<='] as $campo => $operador) {
            if (self::dataValida($filtros[$campo] ?? '')) {
                $condicoes[] = "c.data_consulta $operador ?";
                $params[] = $filtros[$campo];
            }
        }

        return $this->todos(
            'SELECT c.id_consulta, c.data_consulta, c.hora, c.hora_fim, c.duracao_minutos,
                    c.estado, c.motivo, c.id_paciente, u.nome AS paciente
             FROM consultas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE ' . implode(' AND ', $condicoes) . '
             ORDER BY c.data_consulta DESC, c.hora DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            $params
        );
    }

    /** Consultas do médico num dia, por ordem de hora. */
    public function agendaDoMedico(int $idMedico, string $data): array
    {
        return $this->todos(
            "SELECT c.id_consulta, c.data_consulta, c.hora, c.hora_fim, c.duracao_minutos,
                    c.estado, c.motivo, c.id_paciente, u.nome AS paciente
             FROM consultas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE c.id_medico = ? AND c.data_consulta = ? AND c.estado <> 'Cancelada'
             ORDER BY c.hora",
            [$idMedico, $data]
        );
    }

    /** Uma consulta do médico, com dados clínicos do paciente (null se não for dele). */
    public function detalheDoMedico(int $idMedico, int $idConsulta): ?array
    {
        return $this->um(
            'SELECT c.id_consulta, c.id_paciente, c.data_consulta, c.hora, c.hora_fim,
                    c.duracao_minutos, c.estado, c.motivo,
                    p.bi, p.sexo, p.data_nascimento, p.endereco, p.tipo_sanguineo, p.alergias,
                    up.nome AS paciente, up.telefone AS telefone_paciente
             FROM consultas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores up ON up.id_utilizador = p.id_utilizador
             WHERE c.id_consulta = ? AND c.id_medico = ?
               AND p.deleted_at IS NULL AND up.deleted_at IS NULL
             LIMIT 1',
            [$idConsulta, $idMedico]
        );
    }

    public static function dataValida(string $data): bool
    {
        $objecto = DateTime::createFromFormat('!Y-m-d', $data);

        return $objecto !== false && $objecto->format('Y-m-d') === $data;
    }
}
