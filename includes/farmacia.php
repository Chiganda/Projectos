<?php
declare(strict_types=1);

if (!function_exists('require_farmaceutico')) {
    function require_farmaceutico(): void
    {
        require_role([PERFIL_FARMACEUTICO]);
    }
}

if (!function_exists('utilizador_e_farmaceutico')) {
    function utilizador_e_farmaceutico(): bool
    {
        return perfil_actual() === PERFIL_FARMACEUTICO;
    }
}