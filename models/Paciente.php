<?php
declare(strict_types=1);

class Paciente extends Model
{
    /** Pacientes com conta activa, por ordem alfabética. */
    public function activos(): array
    {
        return $this->todos(
            'SELECT p.id_paciente, u.nome
             FROM pacientes p
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE p.deleted_at IS NULL AND u.deleted_at IS NULL
             ORDER BY u.nome'
        );
    }

    public function existeActivo(int $idPaciente): bool
    {
        return $this->valor(
            'SELECT p.id_paciente
             FROM pacientes p
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE p.id_paciente = ? AND p.deleted_at IS NULL AND u.deleted_at IS NULL
             LIMIT 1',
            [$idPaciente]
        ) !== null;
    }

    /** Registo de paciente ligado a uma conta (id_paciente e dados de perfil). */
    public function porUtilizador(int $idUtilizador): ?array
    {
        return $this->um(
            'SELECT p.id_paciente, u.nome, u.email, u.telefone, u.username,
                    p.bi, p.sexo, p.data_nascimento, p.endereco, p.tipo_sanguineo,
                    p.alergias, p.contacto_emergencia, p.telefone_emergencia
             FROM pacientes p
             INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
             WHERE p.id_utilizador = ? AND p.deleted_at IS NULL AND u.deleted_at IS NULL
             LIMIT 1',
            [$idUtilizador]
        );
    }
}
