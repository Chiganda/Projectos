<?php
declare(strict_types=1);

/**
 * Tokens de acesso da aplicação móvel.
 * O token em claro só existe na resposta do login; na base de dados fica
 * apenas o seu hash SHA-256.
 */
class ApiToken extends Model
{
    public const VALIDADE_DIAS = 30;

    /** @return array{token: string, expira_em: string} */
    public function criar(int $idUtilizador, ?string $dispositivo): array
    {
        $token = bin2hex(random_bytes(32));
        $expiraEm = date('Y-m-d H:i:s', strtotime('+' . self::VALIDADE_DIAS . ' days'));

        $this->pdo->prepare(
            'INSERT INTO api_tokens (id_utilizador, token_hash, dispositivo, expira_em)
             VALUES (?, ?, ?, ?)'
        )->execute([
            $idUtilizador,
            hash('sha256', $token),
            $dispositivo !== null ? mb_substr($dispositivo, 0, 100) : null,
            $expiraEm,
        ]);

        // Limpeza ocasional de tokens expirados há mais de uma semana.
        if (random_int(1, 50) === 1) {
            $this->pdo->exec('DELETE FROM api_tokens WHERE expira_em < (NOW() - INTERVAL 7 DAY)');
        }

        return ['token' => $token, 'expira_em' => $expiraEm];
    }

    /** Utilizador dono do token, se o token estiver válido; senão null. */
    public function validar(string $token): ?array
    {
        $hash = hash('sha256', $token);

        $utilizador = $this->um(
            'SELECT t.id_token, u.id_utilizador, u.nome, u.username, u.email, p.nome AS perfil
             FROM api_tokens t
             INNER JOIN utilizadores u ON u.id_utilizador = t.id_utilizador
             INNER JOIN perfis p ON p.id_perfil = u.id_perfil
             WHERE t.token_hash = ?
               AND t.revogado_em IS NULL
               AND t.expira_em > NOW()
               AND u.deleted_at IS NULL
             LIMIT 1',
            [$hash]
        );

        if ($utilizador === null) {
            return null;
        }

        $this->pdo->prepare(
            'UPDATE api_tokens SET ultimo_uso = NOW()
             WHERE id_token = ? AND (ultimo_uso IS NULL OR ultimo_uso < (NOW() - INTERVAL 5 MINUTE))'
        )->execute([$utilizador['id_token']]);

        $utilizador['perfil'] = perfil_chave($utilizador['perfil']);

        return $utilizador;
    }

    public function revogar(string $token): void
    {
        $this->pdo->prepare(
            'UPDATE api_tokens SET revogado_em = NOW()
             WHERE token_hash = ? AND revogado_em IS NULL'
        )->execute([hash('sha256', $token)]);
    }
}
