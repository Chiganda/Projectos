<?php
declare(strict_types=1);

class Notificacao extends Model
{
    public function doUtilizador(int $idUtilizador, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT id_notificacao, mensagem, lida, data_envio
             FROM notificacoes
             WHERE id_utilizador = ?
             ORDER BY data_envio DESC, id_notificacao DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idUtilizador]
        );
    }

    public function naoLidas(int $idUtilizador): int
    {
        return (int) $this->valor(
            'SELECT COUNT(*) FROM notificacoes WHERE id_utilizador = ? AND lida = 0',
            [$idUtilizador]
        );
    }

    /** Devolve false se a notificação não existir ou não for deste utilizador. */
    public function marcarLida(int $idNotificacao, int $idUtilizador): bool
    {
        $existe = $this->valor(
            'SELECT 1 FROM notificacoes WHERE id_notificacao = ? AND id_utilizador = ?',
            [$idNotificacao, $idUtilizador]
        );

        if ($existe === null) {
            return false;
        }

        $this->pdo->prepare(
            'UPDATE notificacoes SET lida = 1 WHERE id_notificacao = ? AND id_utilizador = ?'
        )->execute([$idNotificacao, $idUtilizador]);

        return true;
    }

    public function marcarTodasLidas(int $idUtilizador): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE notificacoes SET lida = 1 WHERE id_utilizador = ? AND lida = 0'
        );
        $stmt->execute([$idUtilizador]);

        return $stmt->rowCount();
    }
}
