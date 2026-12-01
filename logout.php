
<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Guardar os parâmetros do cookie.
$cookieParams = session_get_cookie_params();

// Limpar os dados da sessão.
$_SESSION = [];

// Remover o cookie da sessão.
if (ini_get('session.use_cookies')) {
    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $cookieParams['path'],
            'domain' => $cookieParams['domain'],
            'secure' => $cookieParams['secure'],
            'httponly' => $cookieParams['httponly'],
            'samesite' => 'Lax'
        ]
    );
}

// Destruir a sessão.
session_destroy();

// Redireccionar para o login.
header('Location: /TCC-VMC/sisclinic-vmc/login.php');
exit;
