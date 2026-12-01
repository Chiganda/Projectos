
<?php

/**
 * Redirecciona o utilizador para outra página.
 */
if (!function_exists('redirect')) {
    function redirect(string $pagina): void
    {
        header('Location: ' . $pagina);
        exit;
    }
}

/**
 * Verifica se existe um utilizador autenticado.
 */
if (!function_exists('esta_autenticado')) {
    function esta_autenticado(): bool
    {
        return !empty($_SESSION['id_utilizador']);
    }
}

/**
 * Devolve o ID do utilizador autenticado.
 */
if (!function_exists('utilizador_actual_id')) {
    function utilizador_actual_id(): ?int
    {
        if (!esta_autenticado()) {
            return null;
        }

        return (int) $_SESSION['id_utilizador'];
    }
}

/**
 * Devolve o nome do utilizador autenticado.
 */
if (!function_exists('utilizador_actual_nome')) {
    function utilizador_actual_nome(): string
    {
        return (string) ($_SESSION['nome'] ?? 'Utilizador');
    }
}

/**
 * Devolve o nome do perfil actual.
 */
if (!function_exists('utilizador_actual_perfil')) {
    function utilizador_actual_perfil(): string
    {
        return strtolower(trim(
            (string) ($_SESSION['perfil'] ?? '')
        ));
    }
}
