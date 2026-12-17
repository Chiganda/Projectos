<?php
declare(strict_types=1);

/**
 * Base dos controladores da API. Recebe o pedido e o utilizador autenticado
 * (null nas rotas públicas) e responde sempre com Resposta::dados() ou
 * Resposta::erro().
 */
abstract class ApiController
{
    public const LIMITE_PADRAO = 50;
    public const LIMITE_MAXIMO = 200;

    public function __construct(
        protected PDO $pdo,
        protected Pedido $pedido,
        protected ?array $utilizador
    ) {
    }

    /**
     * Paginação a partir de ?pagina=1&limite=50.
     *
     * @return array{0: int, 1: int, 2: int} limite, offset e número da página
     */
    protected function paginacao(): array
    {
        $pagina = max(1, (int) ($this->pedido->query('pagina') ?? 1));
        $limite = (int) ($this->pedido->query('limite') ?? self::LIMITE_PADRAO);
        $limite = min(self::LIMITE_MAXIMO, max(1, $limite));

        return [$limite, ($pagina - 1) * $limite, $pagina];
    }

    /** Responde com uma lista paginada. */
    protected function lista(array $linhas, int $limite, int $pagina): never
    {
        Resposta::dados($linhas, 200, [
            'pagina' => $pagina,
            'limite' => $limite,
            'quantidade' => count($linhas),
            'tem_mais' => count($linhas) === $limite,
        ]);
    }

    protected function idUtilizador(): int
    {
        return (int) $this->utilizador['id_utilizador'];
    }
}
