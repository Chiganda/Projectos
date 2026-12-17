<?php
declare(strict_types=1);

/**
 * Garantir que o utilizador autenticado possui o perfil
 * de técnico de laboratório.
 */
if (!function_exists('require_tecnico_laboratorio')) {
    function require_tecnico_laboratorio(): void
    {
        require_role([PERFIL_TECNICO_LABORATORIO]);
    }
}

/**
 * Verificar se o perfil actual é técnico de laboratório.
 */
if (!function_exists('utilizador_e_tecnico_laboratorio')) {
    function utilizador_e_tecnico_laboratorio(): bool
    {
        return perfil_actual() === PERFIL_TECNICO_LABORATORIO;
    }
}
