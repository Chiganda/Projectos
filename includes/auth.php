<?php

/**
 * Termina a sessão por completo (dados + cookie + ficheiro de sessão).
 */
function terminar_sessao(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Exige sessão válida. Em cada pedido:
 *  - termina a sessão após inactividade (SESSION_TIMEOUT);
 *  - confirma na base de dados que o utilizador continua activo;
 *  - actualiza o perfil (se o admin o mudou, aplica-se logo).
 */
function require_login(): void
{
    static $validado = false;

    if ($validado) {
        return;
    }

    if (!esta_autenticado()) {
        redirect('login.php');
    }

    $agora  = time();
    $ultima = (int) ($_SESSION['ultima_actividade'] ?? $agora);

    if ($agora - $ultima > SESSION_TIMEOUT) {
        terminar_sessao();
        redirect('login.php?expirou=1');
    }

    global $pdo;

    $stmt = $pdo->prepare(
        'SELECT p.nome
         FROM utilizadores u
         INNER JOIN perfis p ON p.id_perfil = u.id_perfil
         WHERE u.id_utilizador = ?
           AND u.deleted_at IS NULL'
    );
    $stmt->execute([utilizador_actual_id()]);
    $perfil = $stmt->fetchColumn();

    if ($perfil === false) {
        terminar_sessao();
        redirect('login.php?desactivado=1');
    }

    $_SESSION['perfil']            = $perfil;
    $_SESSION['ultima_actividade'] = $agora;
    $validado = true;
}

/**
 * Obsoleta: usa require_login(). Mantida como alias para não partir
 * páginas que ainda a chamam.
 */
function exigir_autenticacao(): void
{
    require_login();
}
