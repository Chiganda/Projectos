<?php

/**
 * Devolve o id_medico do utilizador autenticado (sempre a partir da sessão,
 * nunca de GET/POST). Só aceita médicos e contas activos; caso contrário
 * termina o pedido com 403.
 */
if (!function_exists('medico_actual_id')) {
    function medico_actual_id(): int
    {
        static $idMedico = null;

        if ($idMedico !== null) {
            return $idMedico;
        }

        global $pdo;

        $stmt = $pdo->prepare(
            'SELECT m.id_medico
             FROM medicos m
             INNER JOIN utilizadores u
                 ON u.id_utilizador = m.id_utilizador
             WHERE m.id_utilizador = ?
               AND m.deleted_at IS NULL
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([utilizador_actual_id()]);

        $id = $stmt->fetchColumn();

        if ($id === false) {
            http_response_code(403);
            exit('Não foi encontrado um registo de médico activo associado a esta conta.');
        }

        return $idMedico = (int) $id;
    }
}

/**
 * Garantir que o utilizador autenticado é um médico activo.
 */
if (!function_exists('require_medico')) {
    function require_medico(): void
    {
        require_role([PERFIL_MEDICO]);
        medico_actual_id();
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