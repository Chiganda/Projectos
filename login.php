<?php

require_once __DIR__ . '/includes/bootstrap.php';

// Já autenticado: segue para o painel do perfil.
if (esta_autenticado()) {
    $destino = pagina_inicial(perfil_actual());

    // Perfil sem página inicial: termina a sessão em vez de entrar em ciclo.
    if ($destino === 'login.php') {
        terminar_sessao();
        redirect('login.php?semperfil=1');
    }

    redirect($destino);
}

$erro = '';

if (isset($_GET['expirou'])) {
    $erro = 'A sessão expirou por inactividade. Inicia sessão novamente.';
} elseif (isset($_GET['desactivado'])) {
    $erro = 'A tua conta já não está activa. Contacta o administrador.';
} elseif (isset($_GET['semperfil'])) {
    $erro = 'O teu perfil não tem acesso configurado. Contacta o administrador.';
}

// Limite de tentativas falhadas (tabela tentativas_login, ver database/sisclinic_vmc.sql).
const LOGIN_MAX_TENTATIVAS = 5;
const LOGIN_JANELA_MINUTOS = 15;
const LOGIN_MAX_POR_IP = 30;   // contra tentativas com muitos nomes de utilizador
$ipCliente = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $bloqueado = false;

    if ($username !== '') {
        try {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM tentativas_login
                 WHERE username = ?
                   AND ip = ?
                   AND data_hora >= (NOW() - INTERVAL ' . LOGIN_JANELA_MINUTOS . ' MINUTE)'
            );
            $stmt->execute([mb_substr($username, 0, 100), $ipCliente]);
            $bloqueado = (int) $stmt->fetchColumn() >= LOGIN_MAX_TENTATIVAS;
        } catch (PDOException $e) {
            // Tabela ainda não criada: o login continua a funcionar sem limite.
            error_log('tentativas_login indisponível: ' . $e->getMessage());
        }
    }

    // Limite por IP (várias contas testadas a partir do mesmo sítio).
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM tentativas_login
             WHERE ip = ?
               AND data_hora >= (NOW() - INTERVAL ' . LOGIN_JANELA_MINUTOS . ' MINUTE)'
        );
        $stmt->execute([$ipCliente]);

        if ((int) $stmt->fetchColumn() >= LOGIN_MAX_POR_IP) {
            $bloqueado = true;
        }
    } catch (PDOException $e) {
        error_log('tentativas_login indisponível: ' . $e->getMessage());
    }

    if ($username === '' || $password === '') {
        $erro = 'Preenche o utilizador e a palavra-passe.';
    } elseif ($bloqueado) {
        $erro = 'Demasiadas tentativas falhadas. Aguarda ' . LOGIN_JANELA_MINUTOS . ' minutos e tenta novamente.';
        Log::aviso('login_bloqueado', 'Demasiadas tentativas falhadas.', ['username' => $username]);
    } else {
        $sql = "
            SELECT
                u.id_utilizador,
                u.nome,
                u.username,
                u.senha,
                p.nome AS perfil
            FROM utilizadores u
            INNER JOIN perfis p ON p.id_perfil = u.id_perfil
            WHERE (u.username = :username OR u.email = :email)
              AND u.deleted_at IS NULL
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'username' => $username,
            'email'    => $username,
        ]);

        $utilizador = $stmt->fetch();

        // Se a conta não existe, faz na mesma um cálculo de hash para que o
        // tempo de resposta não revele que o utilizador não existe.
        if (!$utilizador) {
            password_hash($password, PASSWORD_DEFAULT);
        }

        if ($utilizador && password_verify($password, $utilizador['senha'])) {
            $destino = pagina_inicial(perfil_chave($utilizador['perfil']));

            if ($destino === 'login.php') {
                $erro = 'O teu perfil não tem acesso configurado. Contacta o administrador.';
                Log::aviso('login_sem_perfil', 'Perfil sem página inicial.', [
                    'id_utilizador' => (int) $utilizador['id_utilizador'],
                    'perfil'        => $utilizador['perfil'],
                ]);
            } else {
                try {
                    $pdo->prepare('DELETE FROM tentativas_login WHERE username = ? AND ip = ?')
                        ->execute([mb_substr($username, 0, 100), $ipCliente]);
                } catch (PDOException $e) {
                    error_log('tentativas_login indisponível: ' . $e->getMessage());
                }

                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);   // novo token após o login

                $_SESSION['id_utilizador']     = (int) $utilizador['id_utilizador'];
                $_SESSION['nome']              = $utilizador['nome'];
                $_SESSION['perfil']            = $utilizador['perfil'];
                $_SESSION['ultima_actividade'] = time();

                Log::info('login_ok', '', [
                    'id_utilizador' => (int) $utilizador['id_utilizador'],
                    'perfil'        => $utilizador['perfil'],
                ]);

                redirect($destino);
            }
        } else {
            try {
                $pdo->prepare('INSERT INTO tentativas_login (username, ip) VALUES (?, ?)')
                    ->execute([mb_substr($username, 0, 100), $ipCliente]);

                // Limpeza ocasional de registos com mais de um dia.
                if (random_int(1, 50) === 1) {
                    $pdo->exec('DELETE FROM tentativas_login WHERE data_hora < (NOW() - INTERVAL 1 DAY)');
                }
            } catch (PDOException $e) {
                error_log('tentativas_login indisponível: ' . $e->getMessage());
            }

            $erro = 'Credenciais inválidas.';
            Log::aviso('login_falhado', 'Credenciais inválidas.', ['username' => $username]);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar | SisClinic VMC</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #f1f5f9;
            font-family: Arial, sans-serif;
        }

        .login-box {
            background: white;
            width: min(420px, 92%);
            padding: 32px;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, .08);
        }

        h1 { color: #153a63; }

        label {
            display: block;
            margin: 16px 0 6px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        button {
            width: 100%;
            padding: 12px;
            margin-top: 22px;
            border: 0;
            border-radius: 6px;
            background: #153a63;
            color: white;
            cursor: pointer;
        }

        .erro {
            padding: 10px;
            color: #991b1b;
            background: #fee2e2;
            border-radius: 6px;
        }
    </style>
</head>
<body>
    <main class="login-box">
        <h1>SisClinic VMC</h1>
        <p>Inicia sessão para continuar.</p>

        <?php if ($erro !== ''): ?>
            <p class="erro"><?= e($erro) ?></p>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrf_field() ?>

            <label for="username">Utilizador ou email</label>
            <input
                type="text"
                id="username"
                name="username"
                autocomplete="username"
                autofocus
                required
            >

            <label for="password">Palavra-passe</label>
            <input
                type="password"
                id="password"
                name="password"
                autocomplete="current-password"
                required
            >

            <button type="submit">Entrar</button>
        </form>
    </main>
</body>
</html>
