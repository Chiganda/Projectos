<?php

// 0. Configuração da aplicação (BASE_URL, ambiente, timeout)
require_once __DIR__ . '/../config/app.php';

// 0b. Registo de eventos e erros em logs/ (sistema.log e php-erros.log)
require_once __DIR__ . '/Log.php';
Log::iniciar();

// 1. Política de erros e codificação
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
// Fuso provisório (o definitivo vem das configurações, no passo 6): assim os
// logs de erros anteriores à base de dados já têm a hora local certa.
date_default_timezone_set(FUSO_HORARIO_PADRAO);
// Na API (API_REQUEST) os erros nunca vão para o ecrã: estragariam o JSON.
ini_set('display_errors', (APP_ENV === 'development' && !defined('API_REQUEST')) ? '1' : '0');
ini_set('log_errors', '1');   // destino: logs/php-erros.log (ver Log::iniciar)

// 2. Sessão com cookie seguro (a API usa tokens Bearer, não sessões)
if (defined('API_REQUEST')) {
    $_SESSION = [];
} elseif (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,   // activo automaticamente em HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// 3. Cabeçalhos de segurança e sem cache (o "Voltar" não mostra dados após logout)
if (!defined('API_REQUEST') && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// 4. Ligar à base de dados
require_once __DIR__ . '/../config/database.php';

// 4b. Models e controllers: carregados quando a classe é usada
require_once __DIR__ . '/autoload.php';

// 5. Segurança, funções gerais, autenticação e permissões
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';

// 6. Fuso horário vindo das configurações (com valor padrão seguro)
$fuso = (string) config('fuso_horario', FUSO_HORARIO_PADRAO);
if (!in_array($fuso, timezone_identifiers_list(), true)) {
    $fuso = FUSO_HORARIO_PADRAO;
}
date_default_timezone_set($fuso);
unset($fuso);

// A base de dados usa o mesmo fuso que o PHP (NOW(), CURDATE()...).
// Africa/Maputo não tem horário de verão, por isso o desvio é fixo.
try {
    $pdo->exec("SET time_zone = '" . (new DateTime('now'))->format('P') . "'");
} catch (Throwable $e) {
    error_log('Não foi possível definir o fuso da base de dados: ' . $e->getMessage());
}

// 7. Auditoria: identificar o utilizador actual
function definir_utilizador_auditoria(?int $idUtilizador = null): void
{
    global $pdo;

    // Páginas web: o utilizador vem da sessão. API: o router passa o id do token.
    $idUtilizador ??= (int) ($_SESSION['id_utilizador'] ?? 0);

    $stmt = $pdo->prepare('SET @id_utilizador_actual = :id');
    $stmt->execute([
        ':id' => $idUtilizador > 0 ? $idUtilizador : null,
    ]);
}

// 8. Auditoria: limpar o utilizador actual
function limpar_utilizador_auditoria(): void
{
    global $pdo;

    try {
        $pdo->exec('SET @id_utilizador_actual = NULL');
    } catch (Throwable $e) {
        // Ligação já fechada: nada a limpar.
    }
}

// 9. Auditoria: definida uma só vez para todas as páginas
if (esta_autenticado()) {
    definir_utilizador_auditoria();
    register_shutdown_function('limpar_utilizador_auditoria');
}
