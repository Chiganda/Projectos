<?php
declare(strict_types=1);

/**
 * Base de todos os models.
 *
 * Um model concentra o acesso à base de dados e as regras de negócio de uma
 * entidade. As páginas (controladores) só validam os pedidos, chamam o model
 * e mostram o resultado.
 *
 * Erros de regra de negócio (ex.: "factura já paga") são lançados como
 * DomainException, cuja mensagem pode ser mostrada ao utilizador.
 * Erros de base de dados continuam a ser PDOException.
 */
abstract class Model
{
    public function __construct(protected PDO $pdo)
    {
    }

    /** Executa uma consulta e devolve todas as linhas. */
    protected function todos(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Executa uma consulta e devolve a primeira linha (ou null). */
    protected function um(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);

        return $linha === false ? null : $linha;
    }

    /** Executa uma consulta e devolve o valor da primeira coluna (ou null). */
    protected function valor(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $valor = $stmt->fetchColumn();

        return $valor === false ? null : $valor;
    }
}
