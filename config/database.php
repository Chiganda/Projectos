<?php

require_once __DIR__ . '/../includes/Log.php';

$host       = '127.0.0.1';
$base_dados = 'vmcdb';
$utilizador = 'root';   // Em produção: criar um utilizador próprio com permissões limitadas.
$password   = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$base_dados;charset=utf8mb4",
        $utilizador,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    Log::excepcao('bd_ligacao', $e);

    http_response_code(500);

    if (defined('API_REQUEST')) {
        header('Content-Type: application/json; charset=utf-8');
        exit('{"erro":{"codigo":"erro_interno","mensagem":"Serviço temporariamente indisponível."}}');
    }

    exit('Não foi possível ligar à base de dados.');
}

// Não deixar as credenciais em variáveis globais acessíveis às páginas.
unset($host, $base_dados, $utilizador, $password);
