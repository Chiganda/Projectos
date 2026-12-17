<?php

require_once __DIR__ . '/includes/bootstrap.php';

// Só aceita POST com token CSRF (um link GET podia terminar a sessão
// por engano ou por um site externo).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(
        esta_autenticado()
            ? pagina_inicial(perfil_actual())
            : 'login.php'
    );
}

// Sessão já expirada: não há nada a validar, vai directo ao login.
if (!esta_autenticado()) {
    redirect('login.php');
}

csrf_validate();

Log::info('logout');

terminar_sessao();

redirect('login.php');
