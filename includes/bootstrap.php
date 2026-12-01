<?php

// 1. Iniciar sessão
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 2. Ligar à base de dados
require_once __DIR__ . '/../config/database.php';

// 3. Carregar funções de segurança
require_once __DIR__ . '/../config/security.php';

// 4. Carregar funções gerais
require_once __DIR__ . '/functions.php';

// 5. Carregar autenticação
require_once __DIR__ . '/auth.php';

require_once __DIR__ . '/permissions.php';



// 8. Auditoria: identificar o utilizador actual
function definir_utilizador_auditoria(): void
{
    global $pdo;

    $idUtilizador = (int) ($_SESSION['id_utilizador'] ?? 0);

    $stmt = $pdo->prepare(
        'SET @id_utilizador_actual = :id'
    );

    $stmt->execute([
        ':id' => $idUtilizador > 0 ? $idUtilizador : null
    ]);
}

// 9. Auditoria: limpar o utilizador actual
function limpar_utilizador_auditoria(): void
{
    global $pdo;

    $pdo->exec('SET @id_utilizador_actual = NULL');
}
