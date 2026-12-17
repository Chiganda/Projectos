<?php
declare(strict_types=1);

/**
 * Erro previsto da API. O router transforma-o numa resposta JSON com o
 * código HTTP, um código curto para a aplicação móvel e a mensagem.
 *
 *   throw new ApiException(404, 'nao_encontrado', 'Consulta não encontrada.');
 */
class ApiException extends RuntimeException
{
    public function __construct(
        private int $estado,
        private string $codigo,
        string $mensagem
    ) {
        parent::__construct($mensagem);
    }

    public function estado(): int
    {
        return $this->estado;
    }

    public function codigo(): string
    {
        return $this->codigo;
    }
}
