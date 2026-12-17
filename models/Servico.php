<?php
declare(strict_types=1);

class Servico extends Model
{
    public function activos(): array
    {
        return $this->todos(
            'SELECT id_servico, nome, preco FROM servicos WHERE activo = 1 ORDER BY nome'
        );
    }

    public function activoPorId(int $idServico): ?array
    {
        return $this->um(
            'SELECT nome, preco FROM servicos WHERE id_servico = ? AND activo = 1 LIMIT 1',
            [$idServico]
        );
    }
}
