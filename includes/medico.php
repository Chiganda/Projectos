
<?php

/**
 * Garantir que o utilizador autenticado
 * pertence ao perfil médico.
 */
if (!function_exists('require_medico')) {
    function require_medico(): void
    {
        require_role([PERFIL_MEDICO]);
    }
}

/**
 * Verificar se o perfil actual é médico.
 */
if (!function_exists('utilizador_e_medico')) {
    function utilizador_e_medico(): bool
    {
        return perfil_actual() === PERFIL_MEDICO;
    }
}
