<?php
declare(strict_types=1);

class Utilizador extends Model
{
    public const MAX_TENTATIVAS = 5;      // por utilizador e IP
    public const MAX_POR_IP = 30;         // contra muitos nomes de utilizador
    public const JANELA_MINUTOS = 15;

    /** Utilizador com perfil, se as credenciais estiverem certas; senão null. */
    public function autenticar(string $username, string $password): ?array
    {
        $utilizador = $this->um(
            'SELECT u.id_utilizador, u.nome, u.username, u.email, u.senha, p.nome AS perfil
             FROM utilizadores u
             INNER JOIN perfis p ON p.id_perfil = u.id_perfil
             WHERE (u.username = ? OR u.email = ?) AND u.deleted_at IS NULL
             LIMIT 1',
            [$username, $username]
        );

        // Se a conta não existe, faz na mesma um cálculo de hash para que o
        // tempo de resposta não revele que o utilizador não existe.
        if ($utilizador === null) {
            password_hash($password, PASSWORD_DEFAULT);
            return null;
        }

        if (!password_verify($password, $utilizador['senha'])) {
            return null;
        }

        unset($utilizador['senha']);
        $utilizador['perfil'] = perfil_chave($utilizador['perfil']);

        return $utilizador;
    }

    public function bloqueado(string $username, string $ip): bool
    {
        $janela = '(NOW() - INTERVAL ' . self::JANELA_MINUTOS . ' MINUTE)';

        $porConta = (int) $this->valor(
            "SELECT COUNT(*) FROM tentativas_login WHERE username = ? AND ip = ? AND data_hora >= $janela",
            [mb_substr($username, 0, 100), $ip]
        );

        $porIp = (int) $this->valor(
            "SELECT COUNT(*) FROM tentativas_login WHERE ip = ? AND data_hora >= $janela",
            [$ip]
        );

        return $porConta >= self::MAX_TENTATIVAS || $porIp >= self::MAX_POR_IP;
    }

    public function registarFalha(string $username, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO tentativas_login (username, ip) VALUES (?, ?)')
            ->execute([mb_substr($username, 0, 100), $ip]);

        // Limpeza ocasional de registos com mais de um dia.
        if (random_int(1, 50) === 1) {
            $this->pdo->exec('DELETE FROM tentativas_login WHERE data_hora < (NOW() - INTERVAL 1 DAY)');
        }
    }

    public function limparFalhas(string $username, string $ip): void
    {
        $this->pdo->prepare('DELETE FROM tentativas_login WHERE username = ? AND ip = ?')
            ->execute([mb_substr($username, 0, 100), $ip]);
    }
}
