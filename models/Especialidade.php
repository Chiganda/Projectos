<?php
declare(strict_types=1);

class Especialidade extends Model
{
    public function todas(): array
    {
        return $this->todos('SELECT id_especialidade, nome FROM especialidades ORDER BY nome');
    }

    public function existe(int $idEspecialidade): bool
    {
        return $this->valor(
            'SELECT 1 FROM especialidades WHERE id_especialidade = ?',
            [$idEspecialidade]
        ) !== null;
    }
}
