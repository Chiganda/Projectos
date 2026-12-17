<?php

/**
 * Página inicial do projecto: encaminha para o painel do perfil (se já há
 * sessão) ou para o login.
 */

require_once __DIR__ . '/includes/bootstrap.php';

if (esta_autenticado()) {
    // Valida a sessão (inactividade, conta activa) antes de enviar para o painel.
    require_login();

    // Perfil sem painel: o login.php trata o caso (termina a sessão e avisa).
    redirect(pagina_inicial(perfil_actual()));
}

redirect('login.php');
