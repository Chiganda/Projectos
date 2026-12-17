<?php
declare(strict_types=1);

class Medico extends Model
{
    /** Registo de médico ligado a uma conta. */
    public function porUtilizador(int $idUtilizador): ?array
    {
        return $this->um(
            'SELECT m.id_medico, u.nome, u.email, u.telefone, u.username,
                    m.numero_ordem, e.nome AS especialidade
             FROM medicos m
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE m.id_utilizador = ? AND m.deleted_at IS NULL AND u.deleted_at IS NULL
             LIMIT 1',
            [$idUtilizador]
        );
    }

    /** Pacientes que já tiveram consultas com este médico. */
    public function pacientes(int $idMedico, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT p.id_paciente, u.nome, u.telefone, p.bi, p.sexo, p.data_nascimento,
                    p.tipo_sanguineo, p.alergias,
                    COUNT(c.id_consulta) AS total_consultas,
                    MAX(c.data_consulta) AS ultima_consulta
             FROM consultas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE c.id_medico = ? AND p.deleted_at IS NULL AND u.deleted_at IS NULL
             GROUP BY p.id_paciente, u.nome, u.telefone, p.bi, p.sexo, p.data_nascimento,
                      p.tipo_sanguineo, p.alergias
             ORDER BY u.nome
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idMedico]
        );
    }
}
