<?php
declare(strict_types=1);

/**
 * Carrega models/, controllers/, services/ e includes/api/ (NomeDaClasse.php)
 * quando a classe é usada pela primeira vez.
 */
spl_autoload_register(static function (string $classe): void {
    if (!preg_match('/^[A-Za-z]+$/', $classe)) {
        return;
    }

    foreach (['models', 'controllers', 'services', 'includes/api'] as $pasta) {
        $ficheiro = __DIR__ . '/../' . $pasta . '/' . $classe . '.php';

        if (is_file($ficheiro)) {
            require_once $ficheiro;
            return;
        }
    }
});
