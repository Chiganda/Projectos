
<?php

/**
 * Verifica se existe uma sessão autenticada.
 */
function exigir_autenticacao(): void
{
    if (!esta_autenticado()) {
        redirect('/TCC-VMC/sisclinic-vmc/login.php');
    }
}

/**
 * Exige que o utilizador tenha iniciado sessão.
 */
function require_login(): void
{
    exigir_autenticacao();
}