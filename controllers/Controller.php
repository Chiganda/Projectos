<?php
declare(strict_types=1);

/**
 * Base dos controladores.
 *
 * Um controlador recebe o pedido (GET/POST), valida os dados de entrada,
 * pede ao model que faça o trabalho e devolve à página (a vista) os dados
 * já preparados. Não contém HTML nem SQL.
 *
 * $area indica a pasta de onde o pedido veio ('admin' ou 'recepcao'); serve
 * para redireccionar para a página certa depois de gravar.
 */
abstract class Controller
{
    public function __construct(protected PDO $pdo, protected string $area)
    {
    }

    /** Redirecciona para uma página da mesma área (ex.: 'facturas.php'). */
    protected function redirecionar(string $pagina): never
    {
        redirect($this->area . '/' . $pagina);
    }

    /**
     * Mensagem de sucesso/erro guardada antes de um redirect.
     *
     * @return array{0: string, 1: string} mensagem e tipo ('success' ou 'danger')
     */
    protected function mensagemGuardada(): array
    {
        $flash = flash_get();

        if (!$flash) {
            return ['', 'success'];
        }

        return [$flash['mensagem'], $flash['tipo'] === 'sucesso' ? 'success' : 'danger'];
    }

    /**
     * Texto a mostrar ao utilizador para um erro.
     * Regras de negócio (DomainException) mostram a sua própria mensagem;
     * erros de base de dados ficam no registo e mostram um texto genérico.
     */
    protected function mensagemDeErro(Throwable $erro, string $textoBaseDados, string $prefixoLog): string
    {
        if ($erro instanceof PDOException) {
            error_log($prefixoLog . $erro->getMessage());

            return $textoBaseDados;
        }

        return $erro->getMessage();
    }
}
