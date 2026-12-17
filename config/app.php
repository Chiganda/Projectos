<?php

/**
 * Configuração da aplicação (config/app.php).
 * É o único sítio onde o URL base e o ambiente são definidos.
 */

if (!defined('BASE_URL')) {
    // URL base do projecto, sem barra final.
    define('BASE_URL', '/TCC-VMC/sisclinic-vmc');
}

if (!defined('APP_ENV')) {
    // 'development' mostra erros no ecrã; 'production' só os regista em log.
    define('APP_ENV', 'development');
}

if (!defined('SESSION_TIMEOUT')) {
    // Inactividade máxima, em segundos (30 minutos).
    define('SESSION_TIMEOUT', 1800);
}

if (!defined('FUSO_HORARIO_PADRAO')) {
    define('FUSO_HORARIO_PADRAO', 'Africa/Maputo');
}
